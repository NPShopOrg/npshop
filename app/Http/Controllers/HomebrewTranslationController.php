<?php

namespace App\Http\Controllers;

use App\Models\Translation;
use App\Models\Setting;
use App\Models\User;
use App\Services\DeviceAuth;
use App\Services\Storage\B2StorageProvider;
use App\Services\SwitchTranslationResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class HomebrewTranslationController extends Controller
{
    public function __construct(
        private DeviceAuth $deviceAuth,
        private SwitchTranslationResolver $resolver
    ) {
    }

    public function resolve(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth, true), $auth['code'] ?? 400);
        }

        $titleId = (string) $request->query('title_id', '');
        $buildId = (string) $request->query('build_id', '');
        $includeAll = $request->boolean('include_all');

        $resolved = $this->resolver->resolve($titleId, $buildId, $includeAll);
        $status = match ($resolved['error'] ?? null) {
            'invalid_title_id' => 422,
            'no_translations_found', 'no_translation_builds_found', 'translation_payload_unavailable' => 404,
            default => 200,
        };

        return response()->json($resolved, $status);
    }

    public function status(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth, true), $auth['code'] ?? 400);
        }

        $payload = $request->validate([
            'titles' => 'required|array|max:200',
            'titles.*.title_id' => 'required|string|size:16',
            'titles.*.active_build_id' => 'nullable|string|max:32',
            'titles.*.local_build_ids' => 'nullable|array',
            'titles.*.local_build_ids.*' => 'nullable|string|max:32',
            'titles.*.local_installed' => 'nullable|boolean',
        ]);

        $data = [];
        foreach ($payload['titles'] as $item) {
            $titleId = (string) ($item['title_id'] ?? '');
            $activeBuildId = $this->normalizeBuildId($item['active_build_id'] ?? null);
            $localBuildIds = collect($item['local_build_ids'] ?? [])
                ->map(fn ($buildId) => $this->normalizeBuildId($buildId))
                ->filter()
                ->unique()
                ->values()
                ->all();
            $localInstalled = (bool) ($item['local_installed'] ?? false);

            $resolved = $this->resolver->status($titleId, $activeBuildId, true);
            $availableBuildIds = collect($resolved['available_build_ids'] ?? [])
                ->map(fn ($buildId) => $this->normalizeBuildId($buildId))
                ->filter()
                ->unique()
                ->values()
                ->all();
            $hasBuildlessTranslation = (bool) ($resolved['has_buildless_translation'] ?? false);
            $hasTrackedLocalBuilds = !empty($localBuildIds);
            $hasLocalInstallation = $localInstalled || $hasTrackedLocalBuilds;
            $hasAnyCompatibleInstalled = !empty(array_intersect($availableBuildIds, $localBuildIds));

            $missingBuildIds = array_values(array_diff($availableBuildIds, $localBuildIds));
            $hasExactAvailable = $activeBuildId !== null && in_array($activeBuildId, $availableBuildIds, true);
            $hasExactInstalled = $activeBuildId !== null && in_array($activeBuildId, $localBuildIds, true);
            $hasTranslationsAvailable = (bool) ($resolved['ok'] ?? false)
                && (!empty($availableBuildIds) || $hasBuildlessTranslation);
            $hasTranslationUpdate = $hasTranslationsAvailable
                ? ($hasBuildlessTranslation
                    ? !$hasLocalInstallation
                    : ($hasTrackedLocalBuilds
                        ? ($activeBuildId === null
                            ? !$hasAnyCompatibleInstalled
                            : (!empty($missingBuildIds) || ($hasExactAvailable && !$hasExactInstalled)))
                        : !$hasLocalInstallation))
                : false;
            $reportedExactInstalled = $hasBuildlessTranslation
                ? $hasLocalInstallation
                : ($activeBuildId === null
                    ? $hasAnyCompatibleInstalled
                    : ($hasTrackedLocalBuilds ? $hasExactInstalled : $hasLocalInstallation));

            $data[] = [
                'title_id' => $resolved['title_id'] ?? $titleId,
                'title' => $resolved['title'] ?? null,
                'ok' => (bool) ($resolved['ok'] ?? false),
                'active_build_id' => $activeBuildId,
                'selected_build_id' => $resolved['selected_build_id'] ?? null,
                'latest_build_id' => $resolved['latest_build_id'] ?? null,
                'available_build_ids' => $availableBuildIds,
                'local_build_ids' => $localBuildIds,
                'local_installed' => $localInstalled,
                'missing_build_ids' => $missingBuildIds,
                'has_translations_available' => $hasTranslationsAvailable,
                'has_exact_available' => $hasExactAvailable,
                'has_exact_installed' => $reportedExactInstalled,
                'has_translation_update' => $hasTranslationUpdate,
                'has_buildless_translation' => $hasBuildlessTranslation,
                'available_variants' => $resolved['available_variants'] ?? [],
                'has_dubbing_variant' => (bool) ($resolved['has_dubbing_variant'] ?? false),
                'match_type' => $resolved['match_type'] ?? null,
                'error' => $resolved['error'] ?? null,
            ];
        }

        Log::info('hb_translations_status', [
            'device_id' => (string) ($auth['device_id'] ?? ''),
            'user_id' => (int) ($auth['user']?->id ?? 0),
            'requested_titles_count' => count($payload['titles'] ?? []),
            'resolved_titles_count' => count($data),
            'available_titles_count' => collect($data)->where('has_translations_available', true)->count(),
            'update_titles_count' => collect($data)->where('has_translation_update', true)->count(),
            'sample' => collect($data)->take(10)->map(fn (array $row) => [
                'title_id' => (string) ($row['title_id'] ?? ''),
                'active_build_id' => (string) ($row['active_build_id'] ?? ''),
                'selected_build_id' => (string) ($row['selected_build_id'] ?? ''),
                'match_type' => (string) ($row['match_type'] ?? ''),
                'has_translations_available' => (bool) ($row['has_translations_available'] ?? false),
                'has_translation_update' => (bool) ($row['has_translation_update'] ?? false),
                'local_build_ids' => array_values((array) ($row['local_build_ids'] ?? [])),
                'error' => (string) ($row['error'] ?? ''),
            ])->values()->all(),
        ]);

        return response()->json([
            'ok' => true,
            'count' => count($data),
            'data' => $data,
        ]);
    }

    public function download(Request $request, Translation $translation)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth, true), $auth['code'] ?? 400);
        }

        abort_unless($translation->is_active && $translation->visibility === 'public', 404);
        $b2Key = $this->resolveExistingB2TranslationKey($translation);
        if ($b2Key !== null) {
            // B2 encerrado: exists() LANÇA em vez de devolver false (a credencial
            // remanescente não faz HeadObject). Sem o catch, a exceção sobe e vira
            // 500 na rota. Trata falha de storage como "não existe".
            try {
                if (Storage::disk('b2')->exists($b2Key)) {
                    /** @var B2StorageProvider $b2 */
                    $b2 = app(B2StorageProvider::class);
                    $signed = $b2->temporaryOriginUrl($b2Key, 6 * 3600);
                    return redirect()->away($signed);
                }
            } catch (\Throwable) {
                // storage indisponível → cai no 404 abaixo
            }
        }

        abort(404);
    }

    /**
     * @return array<int,User>
     */
    private function resolveTranslationStorageOwners(Translation $translation): array
    {
        $owners = [];

        if (!empty($translation->created_by)) {
            $creator = User::query()->find((int) $translation->created_by);
            if ($creator) {
                $owners[] = $creator;
            }
        }

        if (!empty($translation->approved_by)) {
            $approver = User::query()->find((int) $translation->approved_by);
            if ($approver) {
                $owners[] = $approver;
            }
        }

        if (empty($owners)) {
            $fallbackOwner = nps_resolve_backend_owner_user([], false);
            if ($fallbackOwner) {
                $owners[] = $fallbackOwner;
            }
        }

        $unique = [];
        $seen = [];
        foreach ($owners as $owner) {
            if (isset($seen[$owner->id])) {
                continue;
            }
            $seen[$owner->id] = true;
            $unique[] = $owner;
        }

        return $unique;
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
            foreach ($this->discoverTranslationArchives($titleId) as $discoveredPath) {
                $push($paths, $discoveredPath);
            }
        }

        return array_values(array_unique($paths));
    }

    private function resolveExistingLocalArchivePath(Translation $translation): ?string
    {
        foreach ($this->archiveCandidatePaths($translation) as $path) {
            if (Storage::disk('local')->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    private function resolveExistingB2TranslationKey(Translation $translation): ?string
    {
        foreach ($this->b2TranslationCandidateKeys($translation) as $key) {
            try {
                if (Storage::disk('b2')->exists($key)) {
                    return $key;
                }
            } catch (\Throwable) {
                break;   // B2 fora do ar: nenhuma chave será verificável
            }
        }

        return null;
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

    /**
     * @return array<int,string>
     */
    private function discoverTranslationArchives(string $titleId): array
    {
        $relativePaths = [];
        $variants = array_values(array_unique([$titleId, strtolower($titleId)]));
        foreach ($variants as $variant) {
            $baseDir = storage_path("translations/{$variant}");
            if (!is_dir($baseDir)) {
                continue;
            }
            $files = glob($baseDir . '/*.zip') ?: [];
            usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
            foreach ($files as $absPath) {
                if (!File::exists($absPath)) {
                    continue;
                }
                $prefix = rtrim(storage_path('/'), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
                if (str_starts_with($absPath, $prefix)) {
                    $relativePaths[] = ltrim(substr($absPath, strlen($prefix)), '/');
                }
            }
        }

        return array_values(array_unique($relativePaths));
    }
}
