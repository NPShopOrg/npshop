<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GameDlc;
use App\Models\GameUpdate;
use App\Models\Translation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class SwitchTranslationResolver
{
    public function statusMany(array $titleIds): array
    {
        $requestedMap = collect($titleIds)
            ->map(function ($titleId) {
                $normalizedRequested = nps_normalize_titleid((string) $titleId);
                if ($normalizedRequested === null) {
                    return null;
                }

                $canonicalBase = $this->canonicalBaseTitleId($normalizedRequested);
                if ($canonicalBase === null) {
                    return null;
                }

                return [
                    'requested' => $normalizedRequested,
                    'canonical' => $canonicalBase,
                ];
            })
            ->filter()
            ->unique()
            ->values()
            ->all();

        $canonicalTitleIds = collect($requestedMap)
            ->pluck('canonical')
            ->unique()
            ->values()
            ->all();

        if ($canonicalTitleIds === []) {
            return [];
        }

        if (!$this->translationTablesReady()) {
            $result = [];
            foreach ($requestedMap as $item) {
                $requestedTitleId = (string) ($item['requested'] ?? '');
                $canonicalTitleId = (string) ($item['canonical'] ?? '');
                if ($requestedTitleId === '' || $canonicalTitleId === '') {
                    continue;
                }

                $result[$requestedTitleId] = $this->emptyStatus($canonicalTitleId, 'translations_unavailable');
            }

            return $result;
        }

        $translationsByTitleId = Translation::query()
            ->public()
            ->with('builds')
            ->whereIn(DB::raw('UPPER(TRIM(titleid))'), $canonicalTitleIds)
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (Translation $translation) => $this->translationHasAccessibleArchive($translation))
            ->groupBy(fn (Translation $translation) => nps_normalize_titleid($translation->titleid));

        $baseResult = [];
        foreach ($canonicalTitleIds as $titleId) {
            $translations = collect($translationsByTitleId->get($titleId, collect()));
            if ($translations->isEmpty()) {
                $baseResult[$titleId] = $this->emptyStatus($titleId, 'no_translations_found');
                continue;
            }

            $baseResult[$titleId] = $this->buildBaseStatus($titleId, $translations);
        }

        $result = [];
        foreach ($requestedMap as $item) {
            $requestedTitleId = (string) ($item['requested'] ?? '');
            $canonicalTitleId = (string) ($item['canonical'] ?? '');
            if ($requestedTitleId === '' || $canonicalTitleId === '') {
                continue;
            }

            $result[$requestedTitleId] = $baseResult[$canonicalTitleId] ?? $this->emptyStatus($canonicalTitleId, 'no_translations_found');
        }

        return $result;
    }

    public function status(string $titleId, ?string $buildId = null, bool $includeAll = false): array
    {
        $titleId = nps_normalize_titleid($titleId) ?? '';

        if ($titleId === '') {
            return [
                'ok' => false,
                'error' => 'invalid_title_id',
                'title_id' => null,
                'available_build_ids' => [],
            ];
        }

        $statusMap = $this->statusMany([$titleId]);
        $baseStatus = $statusMap[$titleId] ?? $this->emptyStatus($titleId, 'no_translations_found');

        return $this->statusFromBase($baseStatus, $buildId, $includeAll);
    }

    public function statusFromBase(array $baseStatus, ?string $buildId = null, bool $includeAll = false): array
    {
        if (!((bool) ($baseStatus['ok'] ?? false))) {
            return [
                'ok' => false,
                'error' => (string) ($baseStatus['error'] ?? 'no_translations_found'),
                'title_id' => $baseStatus['title_id'] ?? null,
                'available_build_ids' => [],
            ];
        }

        $buildId = $this->normalizeBuildId($buildId);
        $availableBuildIds = array_values(array_filter(
            array_map(fn ($item) => $this->normalizeBuildId((string) $item), (array) ($baseStatus['available_build_ids'] ?? []))
        ));
        $hasBuildlessTranslations = (bool) ($baseStatus['has_buildless_translation'] ?? false);
        $selectedBuildId = null;
        $matchType = $hasBuildlessTranslations ? 'title_id' : 'latest';

        if ($buildId !== null && in_array($buildId, $availableBuildIds, true)) {
            $selectedBuildId = $buildId;
            $matchType = 'exact';
        }

        if ($selectedBuildId === null && !$includeAll && $availableBuildIds !== []) {
            $selectedBuildId = $availableBuildIds[0] ?? null;
        } elseif ($selectedBuildId === null && $includeAll) {
            $matchType = 'all';
        }

        return [
            'ok' => true,
            'title_id' => $baseStatus['title_id'] ?? null,
            'title' => (string) ($baseStatus['title'] ?? ''),
            'requested_build_id' => $this->buildIdOrEmpty($buildId),
            'selected_build_id' => $this->buildIdOrEmpty($matchType === 'all' ? null : $selectedBuildId),
            'latest_build_id' => $this->buildIdOrEmpty($availableBuildIds[0] ?? null),
            'match_type' => $matchType,
            'available_build_ids' => $availableBuildIds,
            'has_buildless_translation' => $hasBuildlessTranslations,
            'available_variants' => $baseStatus['available_variants'] ?? [],
            'has_dubbing_variant' => (bool) ($baseStatus['has_dubbing_variant'] ?? false),
            'files' => [],
        ];
    }

    public function resolve(string $titleId, ?string $buildId = null, bool $includeAll = false): array
    {
        $status = $this->status($titleId, $buildId, $includeAll);
        if (!($status['ok'] ?? false)) {
            $status['files'] = [];
            return $status;
        }

        $titleId = (string) $status['title_id'];
        $selectedBuildId = $status['selected_build_id'] ?? null;
        $matchType = (string) ($status['match_type'] ?? 'latest');

        $query = Translation::query()
            ->public()
            ->with(['builds' => fn ($builds) => $builds->orderBy('build_id')])
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
            ->orderByDesc('created_at');

        $translations = $query->get();
        $files = [];

        foreach ($translations as $translation) {
            if (!$this->translationHasAccessibleArchive($translation)) {
                continue;
            }
            $matchingBuilds = $translation->builds
                ->filter(function ($build) use ($matchType, $selectedBuildId) {
                    if ($matchType === 'all') {
                        return true;
                    }

                    return strtoupper((string) $build->build_id) === strtoupper((string) $selectedBuildId);
                })
                ->values();

            $isBuildless = $translation->builds->isEmpty();
            if ($matchingBuilds->isEmpty() && !($isBuildless && $matchType !== 'exact')) {
                continue;
            }

            $files[] = [
                'translation_id' => $translation->id,
                'title' => $translation->title,
                'title_id' => $translation->titleid,
                'description' => $translation->description,
                'archive_name' => $translation->archive_name,
                'archive_size' => (int) $translation->archive_size,
                'archive_sha256' => $translation->archive_sha256,
                'has_dubbing' => (bool) $translation->has_dubbing,
                'variant' => $translation->has_dubbing ? 'translation_with_dubbing' : 'translation_only',
                'download_url' => URL::route('hb.translations.download', ['translation' => $translation->id]),
                'builds' => $matchingBuilds->map(fn ($build) => [
                    'build_id' => strtoupper((string) $build->build_id),
                    'build_label' => $build->build_label,
                    'compatibility_notes' => $build->compatibility_notes,
                ])->values()->all(),
                'is_buildless' => $isBuildless,
                'metadata' => $translation->metadata ?? [],
            ];
        }

        if ($files === []) {
            return [
                'ok' => false,
                'error' => 'translation_payload_unavailable',
                'title_id' => $titleId,
                'requested_build_id' => $this->buildIdOrEmpty($buildId),
                'available_build_ids' => $status['available_build_ids'] ?? [],
                'files' => [],
            ];
        }

        return [
            'ok' => true,
            'title_id' => $titleId,
            'title' => $status['title'] ?? null,
            'requested_build_id' => $this->buildIdOrEmpty($status['requested_build_id'] ?? null),
            'selected_build_id' => $this->buildIdOrEmpty($selectedBuildId),
            'latest_build_id' => $this->buildIdOrEmpty($status['latest_build_id'] ?? null),
            'match_type' => $matchType,
            'available_build_ids' => $status['available_build_ids'] ?? [],
            'available_variants' => $status['available_variants'] ?? [],
            'has_dubbing_variant' => (bool) ($status['has_dubbing_variant'] ?? false),
            'files' => $files,
        ];
    }

    private function buildIdOrEmpty(?string $buildId): string
    {
        return $this->normalizeBuildId($buildId) ?? '';
    }

    private function normalizeBuildId(?string $buildId): ?string
    {
        $raw = strtoupper(trim((string) $buildId));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/([A-F0-9]{16})/', $raw, $matches)) {
            return $matches[1];
        }

        return null;
    }

    private function translationTablesReady(): bool
    {
        return Schema::hasTable('translations') && Schema::hasTable('translation_builds');
    }

    private function buildBaseStatus(string $titleId, $translations): array
    {
        $availableBuildIds = $translations
            ->flatMap(fn (Translation $translation) => $translation->builds->pluck('build_id'))
            ->map(fn ($item) => $this->normalizeBuildId((string) $item))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $hasBuildlessTranslations = $translations->contains(
            fn (Translation $translation) => $translation->builds->isEmpty()
        );
        $availableVariants = $translations
            ->map(fn (Translation $translation) => $translation->has_dubbing ? 'translation_with_dubbing' : 'translation_only')
            ->unique()
            ->values()
            ->all();
        $hasDubbingVariant = $translations->contains(fn (Translation $translation) => $translation->has_dubbing);

        return [
            'ok' => true,
            'title_id' => $titleId,
            'title' => (string) ($translations->first()?->title ?? ''),
            'available_build_ids' => $availableBuildIds,
            'has_buildless_translation' => $hasBuildlessTranslations,
            'available_variants' => $availableVariants,
            'has_dubbing_variant' => $hasDubbingVariant,
        ];
    }

    private function emptyStatus(string $titleId, string $error): array
    {
        return [
            'ok' => false,
            'error' => $error,
            'title_id' => $titleId,
            'available_build_ids' => [],
            'has_buildless_translation' => false,
            'available_variants' => [],
            'has_dubbing_variant' => false,
        ];
    }

    private function translationHasAccessibleArchive(Translation $translation): bool
    {
        $archivePath = ltrim((string) $translation->archive_path, '/');
        if ($archivePath === '') {
            return false;
        }

        $cacheKey = sprintf(
            'switch_translations:archive_exists:%d:%s',
            (int) $translation->id,
            (string) ($translation->updated_at?->timestamp ?? 0)
        );

        return $this->rememberSafe($cacheKey, now()->addMinutes(10), function () use ($translation, $archivePath): bool {
            // O B2 foi encerrado e a credencial remanescente nem faz HeadObject:
            // exists() LANÇA em vez de devolver false. Sem este catch a exceção
            // sobe e derruba /api/hb/content/status inteiro com 500 — era a causa
            // do erro que o console reportava a cada boot.
            foreach ($this->b2TranslationCandidateKeys($translation) as $b2Key) {
                try {
                    if (Storage::disk('b2')->exists($b2Key)) {
                        return true;
                    }
                } catch (\Throwable) {
                    break;   // storage indisponível: trata como ausente e segue no local
                }
            }

            foreach ($this->archiveCandidatePaths($translation) as $candidatePath) {
                if (Storage::disk('local')->exists($candidatePath)) {
                    return true;
                }
            }

            return false;
        });
    }

    private function canonicalBaseTitleId(string $titleId): ?string
    {
        $normalized = nps_normalize_titleid($titleId);
        if ($normalized === null) {
            return null;
        }

        $catalogBase = $this->resolveBaseTitleIdFromCatalog($normalized);
        if ($catalogBase !== null) {
            return $catalogBase;
        }

        $prefix = substr($normalized, 0, 13);
        $suffix = substr($normalized, -3);
        if ($prefix !== '' && preg_match('/^[0-9A-F]{13}$/', $prefix) === 1 && preg_match('/^[0-9A-F]{3}$/', $suffix) === 1) {
            $baseSuffix = strtoupper(str_pad(dechex(hexdec($suffix) & 0x7FF), 3, '0', STR_PAD_LEFT));
            $base = $prefix . $baseSuffix;
            return nps_normalize_titleid($base) ?? $normalized;
        }

        return $normalized;
    }

    private function resolveBaseTitleIdFromCatalog(string $normalizedTitleId): ?string
    {
        $cacheKey = 'switch_translations:base_title_by_program:' . $normalizedTitleId;

        return $this->rememberSafe($cacheKey, now()->addMinutes(30), function () use ($normalizedTitleId): ?string {
            try {
                $base = Game::query()
                    ->whereRaw('UPPER(TRIM(titleid)) = ?', [$normalizedTitleId])
                    ->value('titleid');
                $base = nps_normalize_titleid((string) $base);
                if ($base !== null) {
                    return $base;
                }

                $updateBase = GameUpdate::query()
                    ->whereRaw('UPPER(TRIM(program_id)) = ?', [$normalizedTitleId])
                    ->value('base_title_id');
                $updateBase = nps_normalize_titleid((string) $updateBase);
                if ($updateBase !== null) {
                    return $updateBase;
                }

                $dlcBase = GameDlc::query()
                    ->whereRaw('UPPER(TRIM(program_id)) = ?', [$normalizedTitleId])
                    ->value('base_title_id');
                $dlcBase = nps_normalize_titleid((string) $dlcBase);
                if ($dlcBase !== null) {
                    return $dlcBase;
                }

                $asBaseInUpdates = GameUpdate::query()
                    ->whereRaw('UPPER(TRIM(base_title_id)) = ?', [$normalizedTitleId])
                    ->exists();
                if ($asBaseInUpdates) {
                    return $normalizedTitleId;
                }

                $asBaseInDlcs = GameDlc::query()
                    ->whereRaw('UPPER(TRIM(base_title_id)) = ?', [$normalizedTitleId])
                    ->exists();
                if ($asBaseInDlcs) {
                    return $normalizedTitleId;
                }
            } catch (\Throwable) {
                return null;
            }

            return null;
        });
    }

    private function rememberSafe(string $key, \DateTimeInterface|\DateInterval|int|null $ttl, callable $resolver)
    {
        try {
            return Cache::remember($key, $ttl, $resolver);
        } catch (\Throwable $e) {
            Log::warning('switch_translation_cache_failed', [
                'key' => $key,
                'error' => $e->getMessage(),
            ]);

            return $resolver();
        }
    }

    /**
     * @return array<int,string>
     */
    private function archiveCandidatePaths(Translation $translation): array
    {
        $paths = [];
        $push = static function (array &$target, ?string $value): void {
            $normalized = ltrim(trim((string) $value), '/');
            if ($normalized !== '') {
                $target[] = $normalized;
            }
        };

        $push($paths, $translation->archive_path);

        $titleId = strtoupper(trim((string) ($translation->titleid ?? '')));
        $sourceArchiveName = trim((string) (($translation->metadata ?? [])['source_archive_name'] ?? ''));
        $archiveName = trim((string) ($translation->archive_name ?? ''));
        if ($titleId !== '') {
            $push($paths, "translations/{$titleId}/{$archiveName}");
            $push($paths, "translations/{$titleId}/{$sourceArchiveName}");
            $push($paths, "translations/" . strtolower($titleId) . "/{$archiveName}");
            $push($paths, "translations/" . strtolower($titleId) . "/{$sourceArchiveName}");
        }

        return array_values(array_unique($paths));
    }

    /**
     * @return array<int,string>
     */
    private function b2TranslationCandidateKeys(Translation $translation): array
    {
        $keys = [];
        $titleId = strtoupper(trim((string) ($translation->titleid ?? '')));
        $sourceArchiveName = trim((string) (($translation->metadata ?? [])['source_archive_name'] ?? ''));
        $archiveName = trim((string) ($translation->archive_name ?? ''));
        if ($titleId === '') {
            return $keys;
        }

        $prefixes = [
            "site/translations/{$titleId}/",
            "site/translations/" . strtolower($titleId) . "/",
        ];

        foreach ($prefixes as $prefix) {
            foreach ([$archiveName, $sourceArchiveName] as $name) {
                $name = trim((string) $name);
                if ($name === '') {
                    continue;
                }
                $keys[] = $prefix . $name;
            }
        }

        return array_values(array_unique($keys));
    }
}
