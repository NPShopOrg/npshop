<?php

namespace App\Services;

use App\Models\Game;
use App\Models\ModuleBuild;
use App\Models\Translation;
use App\Models\User;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TranslationImportService
{
    public function __construct(
        private TranslationArchiveInspector $inspector,
        private B2StorageProvider           $b2
    )
    {
    }

    /**
     * Fluxo completo: arquivo local → inspect → persist
     */
    public function importFromLocalFile(string $localPath, string $sourceName, array $options = []): array
    {
        $expectedTitleId = nps_normalize_titleid((string) ($options['expected_title_id'] ?? ''));
        $inspection = $this->inspector->inspect($localPath, $expectedTitleId);

        if (!($inspection['ok'] ?? false)) {
            return [
                'ok' => false,
                'error' => $inspection,
            ];
        }

        $titleId = (string)($inspection['title_id'] ?? '');
        $normalizedPath = (string)($inspection['normalized_archive_path'] ?? $localPath);

        $suggested = $this->buildTranslationSuggestions($titleId, $sourceName, $inspection);
        try {
            $source = trim((string) ($options['source'] ?? ''));
            $metadataOverrides = is_array($options['metadata_overrides'] ?? null)
                ? $options['metadata_overrides']
                : [];
            $ownerUserId = isset($options['owner_user_id']) ? (int) $options['owner_user_id'] : null;
            $result = $this->persistTranslationPackage(
                titleId: $titleId,
                normalizedArchivePath: $normalizedPath,
                sourceArchiveName: $sourceName,
                inspection: $inspection,
                title: (string) ($options['title'] ?? $suggested['title']),
                description: array_key_exists('description', $options)
                    ? $options['description']
                    : ($suggested['description'] ?? null),
                visibility: (string) ($options['visibility'] ?? ($suggested['visibility'] ?? 'private')),
                hasDubbing: (bool) ($options['has_dubbing'] ?? ($suggested['has_dubbing'] ?? false)),
                buildIds: $this->knownBuildIdsForTitleId($titleId),
                buildLabel: array_key_exists('build_label', $options)
                    ? $options['build_label']
                    : ($suggested['build_label'] ?? null),
                compatibilityNotes: array_key_exists('compatibility_notes', $options)
                    ? $options['compatibility_notes']
                    : ($suggested['compat_notes'] ?? null),
                ownerUserId: $ownerUserId,
                source: $source !== '' ? $source : null,
                metadataOverrides: $metadataOverrides,
            );
        } finally {
            if (!empty($inspection['cleanup_path'])) {
                \File::deleteDirectory($inspection['cleanup_path']);
            }
        }

        return [
            'ok' => true,
            'title_id' => $titleId,
            'result' => $result,
        ];
    }

    /**
     * CORE: persistência completa (copiado do controller, isolado)
     */
    public function persistTranslationPackage(
        string  $titleId,
        string  $normalizedArchivePath,
        string  $sourceArchiveName,
        array   $inspection,
        string  $title,
        ?string $description,
        string  $visibility,
        bool    $hasDubbing,
        array   $buildIds,
        ?string $buildLabel,
        ?string $compatibilityNotes,
        ?int    $ownerUserId = null,
        ?string $source = null,
        array   $metadataOverrides = [],
    ): array
    {
        $lockKey = 'translation_import_' . md5($titleId . $sourceArchiveName);

        return Cache::lock($lockKey, 10)->block(3, function () use (
            $titleId,
            $title,
            $description,
            $visibility,
            $hasDubbing,
            $inspection,
            $sourceArchiveName,
            $normalizedArchivePath,
            $buildIds,
            $buildLabel,
            $compatibilityNotes,
            $ownerUserId,
            $source,
            $metadataOverrides
        ) {
            $gameId = Game::query()->where('titleid', $titleId)->value('id');
            $archiveSize = is_file($normalizedArchivePath)
                ? (int) filesize($normalizedArchivePath)
                : 0;
            $archiveHash = $this->hashArchive($normalizedArchivePath, $archiveSize);
            $archivePath = 'site/translations/' . strtoupper($titleId) . '/' . strtolower($titleId) . '.zip';
            $summary = ['created' => 0, 'updated' => 0, 'skipped' => 0];

            DB::transaction(function () use (
                &$summary,
                $titleId,
                $gameId,
                $archivePath,
                $normalizedArchivePath,
                $archiveHash,
                $archiveSize,
                $title,
                $description,
                $visibility,
                $hasDubbing,
                $inspection,
                $sourceArchiveName,
                $buildIds,
                $buildLabel,
                $compatibilityNotes,
                $ownerUserId,
                $source,
                $metadataOverrides
            ) {
                $metadata = [
                    'source' => $source ?: 'b2_import',
                    'source_archive_name' => $sourceArchiveName,
                    'entry_count' => (int)($inspection['entry_count'] ?? 0),
                    'has_dubbing' => $hasDubbing,
                ];
                $metadata = array_merge($metadata, $metadataOverrides);

                $translation = null;
                $sourceDownloadUrl = trim((string) ($metadata['source_download_url'] ?? ''));

                if ($archiveHash) {
                    $translation = Translation::query()
                        ->where('titleid', $titleId)
                        ->where('archive_sha256', $archiveHash)
                        ->first();
                }

                if (!$translation) {
                    if ($sourceDownloadUrl !== '') {
                        $translation = Translation::query()
                            ->where('titleid', $titleId)
                            ->where('metadata->source_download_url', $sourceDownloadUrl)
                            ->first();
                    }
                }

                if (!$translation) {
                    $translation = Translation::query()
                        ->where('titleid', $titleId)
                        ->where('metadata->source_archive_name', $sourceArchiveName)
                        ->first();
                }

                if ($translation) {
                    $existingMetadata = is_array($translation->metadata) ? $translation->metadata : [];
                    $mergedMetadata = array_merge($metadata, $existingMetadata);
                    if (!empty($existingMetadata['source'])) {
                        $mergedMetadata['source'] = $existingMetadata['source'];
                    }

                    $translation->update([
                        'archive_size' => $archiveSize,
                        'archive_sha256' => $archiveHash,
                        'metadata' => $mergedMetadata,
                    ]);

                    $summary['skipped']++;
                } else {
                    $stored = $this->putFile($archivePath, $normalizedArchivePath);
                    if (!$stored) {
                        $targetAbsolutePath = Storage::path($archivePath);
                        $targetDirectory = dirname($targetAbsolutePath);

                        throw new \RuntimeException(sprintf(
                            'Falha ao salvar ZIP. source=%s source_exists=%s source_readable=%s target=%s target_dir=%s target_dir_exists=%s target_dir_writable=%s',
                            $normalizedArchivePath,
                            is_file($normalizedArchivePath) ? 'yes' : 'no',
                            is_readable($normalizedArchivePath) ? 'yes' : 'no',
                            $archivePath,
                            $targetDirectory,
                            is_dir($targetDirectory) ? 'yes' : 'no',
                            is_writable($targetDirectory) ? 'yes' : 'no'
                        ));
                    }

                    $translation = Translation::create([
                        'game_id' => $gameId,
                        'title' => $title,
                        'titleid' => $titleId,
                        'description' => $description,
                        'archive_path' => $archivePath,
                        'archive_name' => $sourceArchiveName,
                        'archive_size' => $archiveSize,
                        'archive_sha256' => $archiveHash,
                        'has_dubbing' => $hasDubbing,
                        'metadata' => $metadata,
                        'visibility' => $visibility,
                        'created_by' => $ownerUserId ?? Auth::id() ?? 4809,
                        'approved_by' => $ownerUserId ?? Auth::id() ?? 4809,
                        'is_active' => true,
                    ]);

                    $summary['created']++;
                }

                $this->syncBuilds(
                    $translation,
                    $titleId,
                    $title,
                    $buildIds,
                    $buildLabel,
                    $compatibilityNotes
                );
            });

            return ['summary' => $summary];
        });
    }

    public function syncBuilds(
        Translation $translation,
        string      $titleId,
        string      $title,
        array       $buildIds,
        ?string     $buildLabel,
        ?string     $compatibilityNotes
    ): void
    {
        foreach ($buildIds as $buildId) {
            $moduleBuild = ModuleBuild::updateOrCreate(
                ['title_id' => $titleId, 'build_id' => $buildId],
                ['name' => $title]
            );

            $translation->builds()->updateOrCreate(
                ['build_id' => $buildId],
                [
                    'module_build_id' => $moduleBuild->id,
                    'build_label' => $buildLabel,
                    'compatibility_notes' => $compatibilityNotes,
                ]
            );
        }
    }

    private function putFile(string $path, string $source): bool
    {
        // Homebrew translations must always be stored in B2. Local disk remains
        // only a legacy read fallback in the delivery layer.
        return $this->b2->uploadLocalFileMultipart($source, $path)
            || $this->b2->uploadLocalFile($source, $path);
    }

    private function hashArchive(string $path, int $size): ?string
    {
        if (!is_file($path)) {
            return null;
        }

        if ($size > 64 * 1024 * 1024) {
            return null;
        }

        return @hash_file('sha256', $path) ?: null;
    }

    public function knownBuildIdsForTitleId(string $titleId): array
    {
        return ModuleBuild::query()
            ->whereRaw('UPPER(TRIM(title_id)) = ?', [$titleId])
            ->pluck('build_id')
            ->map(fn($id) => strtoupper(trim((string)$id)))
            ->filter(fn($id) => preg_match('/^[A-F0-9]{16}$/', $id))
            ->unique()
            ->values()
            ->all();
    }

    public function buildTranslationSuggestions(string $titleId, string $archiveName, array $inspection): array
    {
        $gameTitle = Game::resolveTitleByTitleId($titleId, pathinfo($archiveName, PATHINFO_FILENAME));

        $knownBuilds = collect($this->knownBuildIdsForTitleId($titleId));

        return [
            'title' => $gameTitle ?: $titleId,
            'description' => "{$gameTitle} translation",
            'visibility' => $knownBuilds->isNotEmpty() ? 'public' : 'private',
            'has_dubbing' => false,
            'build_label' => $knownBuilds->count() === 1 ? $knownBuilds->first() : null,
            'compat_notes' => "Auto-detected package",
        ];
    }
}
