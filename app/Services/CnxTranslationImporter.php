<?php

namespace App\Services;

use App\Models\Game;
use App\Models\ModuleBuild;
use App\Models\Translation;
use App\Models\TranslationBuild;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CnxTranslationImporter
{
    public const DEFAULT_FEED_URL = 'https://raw.githubusercontent.com/gamemoddesignbr/nx-links/master/nx-links-v204.json';

    public function __construct(
        private TranslationArchiveInspector $inspector,
        private B2StorageProvider $b2,
    ) {
    }

    public function import(array $options = []): array
    {
        $feedUrl = trim((string) ($options['feed_url'] ?? self::DEFAULT_FEED_URL));
        $timeout = max(10, (int) ($options['timeout'] ?? 90));
        $limit = max(0, (int) ($options['limit'] ?? 0));
        $refresh = (bool) ($options['refresh'] ?? false);
        $titleIdFilter = nps_normalize_titleid((string) ($options['title_id'] ?? ''));

        $systemUserId = $this->resolveSystemUserId();
        if ($systemUserId === null) {
            return [
                'ok' => false,
                'error' => 'missing_system_user',
            ];
        }

        $entries = $this->loadFeedEntries($feedUrl, $timeout);
        if ($entries->isEmpty()) {
            return [
                'ok' => true,
                'summary' => $this->emptySummary($feedUrl),
                'items' => [],
            ];
        }

        if ($titleIdFilter !== null) {
            $entries = $entries->filter(fn (array $entry) => $entry['title_id'] === $titleIdFilter)->values();
        }

        if ($limit > 0) {
            $entries = $entries->take($limit)->values();
        }

        $summary = $this->emptySummary($feedUrl);
        $items = [];

        foreach ($entries as $entry) {
            $summary['processed']++;
            $result = $this->importEntry($entry, $systemUserId, $timeout, $refresh);
            $items[] = $result;

            match ($result['status']) {
                'created' => $summary['created']++,
                'updated' => $summary['updated']++,
                'skipped' => $summary['skipped']++,
                default => $summary['failed']++,
            };

            if (($result['visibility'] ?? null) === 'public') {
                $summary['public']++;
            }
            if (($result['visibility'] ?? null) === 'private') {
                $summary['private']++;
            }
        }

        return [
            'ok' => true,
            'summary' => $summary,
            'items' => $items,
        ];
    }

    private function importEntry(array $entry, int $systemUserId, int $timeout, bool $refresh): array
    {
        $download = $this->downloadArchive($entry['link'], $timeout);
        if (!($download['ok'] ?? false)) {
            return [
                'status' => 'failed',
                'title' => $entry['title'],
                'title_id' => $entry['title_id'],
                'reason' => 'download_failed',
                'message' => $download['message'] ?? null,
            ];
        }

        $inspection = $this->inspector->inspect($download['archive_path'], $entry['title_id']);
        if (!($inspection['ok'] ?? false)) {
            File::delete($download['archive_path']);

            return [
                'status' => 'failed',
                'title' => $entry['title'],
                'title_id' => $entry['title_id'],
                'reason' => (string) ($inspection['error'] ?? 'inspection_failed'),
            ];
        }

        $normalizedArchivePath = (string) ($inspection['normalized_archive_path'] ?? $download['archive_path']);
        $archiveHash = hash_file('sha256', $normalizedArchivePath) ?: null;

        if (!$refresh && $archiveHash !== null) {
            $existing = Translation::query()
                ->where('titleid', $entry['title_id'])
                ->where('archive_sha256', $archiveHash)
                ->first();

            if ($existing) {
                $this->cleanupTemporaryArtifacts($download['archive_path'], $inspection['cleanup_path'] ?? null);

                return [
                    'status' => 'skipped',
                    'title' => $entry['title'],
                    'title_id' => $entry['title_id'],
                    'reason' => 'already_imported',
                    'translation_id' => $existing->id,
                    'visibility' => $existing->visibility,
                ];
            }
        }

        $buildMap = ModuleBuild::query()
            ->whereRaw('UPPER(TRIM(title_id)) = ?', [$entry['title_id']])
            ->get(['id', 'build_id'])
            ->filter(fn (ModuleBuild $build) => preg_match('/^[A-F0-9]{16}$/', strtoupper((string) $build->build_id)) === 1)
            ->keyBy(fn (ModuleBuild $build) => strtoupper((string) $build->build_id));

        $buildIds = $buildMap->keys()->values()->all();
        $hasKnownBuilds = $buildIds !== [];
        $visibility = $hasKnownBuilds ? 'public' : 'private';
        $isActive = $hasKnownBuilds;

        $gameId = Game::query()
            ->where('titleid', $entry['title_id'])
            ->value('id');

        $archivePath = 'site/translations/' . strtoupper($entry['title_id']) . '/' . strtolower($entry['title_id']) . '.zip';
        $stored = $this->b2->uploadLocalFileMultipart($normalizedArchivePath, $archivePath)
            || $this->b2->uploadLocalFile($normalizedArchivePath, $archivePath);

        if (!$stored) {
            $this->cleanupTemporaryArtifacts($download['archive_path'], $inspection['cleanup_path'] ?? null);

            return [
                'status' => 'failed',
                'title' => $entry['title'],
                'title_id' => $entry['title_id'],
                'reason' => 'store_failed',
            ];
        }

        $downloadName = $entry['title_id'] . '.zip';
        $archiveSize = (int) (filesize($normalizedArchivePath) ?: 0);
        $metadata = [
            'source' => 'cnx_updater',
            'source_feed_url' => self::DEFAULT_FEED_URL,
            'source_download_url' => $entry['link'],
            'source_size_label' => $entry['size_label'],
            'source_hash_file' => $entry['hash_file'],
            'source_hash_size' => $entry['hash_size'],
            'source_uninstall_paths' => $entry['uninstall_paths'],
            'entry_count' => (int) ($inspection['entry_count'] ?? 0),
            'roots' => $inspection['roots'] ?? [],
            'source_root_relative' => $inspection['source_root_relative'] ?? null,
            'source_root_type' => $inspection['source_root_type'] ?? null,
            'sample_files' => $inspection['sample_files'] ?? [],
            'auto_build_binding' => $hasKnownBuilds ? 'module_builds' : 'pending',
        ];

        $status = 'created';

        DB::transaction(function () use (
            $entry,
            $archiveHash,
            $gameId,
            $archivePath,
            $downloadName,
            $archiveSize,
            $metadata,
            $visibility,
            $isActive,
            $systemUserId,
            $buildMap,
            &$status
        ) {
            $translation = Translation::query()
                ->where('titleid', $entry['title_id'])
                ->where('archive_sha256', $archiveHash)
                ->first();

            if (!$translation) {
                $translation = Translation::create([
                    'game_id' => $gameId,
                    'title' => $entry['title'],
                    'titleid' => $entry['title_id'],
                    'description' => 'Importado automaticamente do feed de traduções do CNX-Updater.',
                    'archive_path' => $archivePath,
                    'archive_name' => $downloadName,
                    'archive_size' => $archiveSize,
                    'archive_sha256' => $archiveHash,
                    'metadata' => $metadata,
                    'is_active' => $isActive,
                    'visibility' => $visibility,
                    'created_by' => $systemUserId,
                    'approved_by' => $systemUserId,
                ]);
            } else {
                $translation->fill([
                    'game_id' => $gameId ?: $translation->game_id,
                    'title' => $entry['title'],
                    'description' => 'Importado automaticamente do feed de traduções do CNX-Updater.',
                    'archive_path' => $archivePath,
                    'archive_name' => $downloadName,
                    'archive_size' => $archiveSize,
                    'metadata' => $metadata,
                    'is_active' => $isActive,
                    'visibility' => $visibility,
                    'approved_by' => $systemUserId,
                ])->save();
                $status = 'updated';
            }

            if ($buildMap->isNotEmpty()) {
                foreach ($buildMap as $buildId => $moduleBuild) {
                    TranslationBuild::updateOrCreate(
                        [
                            'translation_id' => $translation->id,
                            'build_id' => $buildId,
                        ],
                        [
                            'module_build_id' => $moduleBuild->id,
                            'build_label' => $buildId,
                            'compatibility_notes' => 'Associado automaticamente via module_builds',
                        ]
                    );
                }
            }
        });

        $this->cleanupTemporaryArtifacts($download['archive_path'], $inspection['cleanup_path'] ?? null);

        return [
            'status' => $status,
            'title' => $entry['title'],
            'title_id' => $entry['title_id'],
            'visibility' => $visibility,
            'known_builds' => count($buildIds),
        ];
    }

    private function loadFeedEntries(string $feedUrl, int $timeout): Collection
    {
        $response = Http::timeout($timeout)->acceptJson()->get($feedUrl);
        if (!$response->successful()) {
            return collect();
        }

        $payload = $response->json();
        if (!is_array($payload) || !is_array($payload['translations'] ?? null)) {
            return collect();
        }

        return collect($payload['translations'])
            ->filter(fn ($entry) => is_array($entry) && (bool) ($entry['enabled'] ?? false))
            ->map(function (array $entry, string $title) {
                $link = trim((string) ($entry['link'] ?? ''));
                $hashFile = trim((string) data_get($entry, 'installed.hash_file', ''));
                $titleId = $this->extractTitleId($link, $hashFile);
                $uninstallPaths = collect((array) data_get($entry, 'installed.uninstall', []))
                    ->filter(fn ($item) => is_string($item) && trim($item) !== '')
                    ->values()
                    ->all();

                return [
                    'title' => trim($title) !== '' ? trim($title) : ($titleId ?? 'Traducao sem nome'),
                    'title_id' => $titleId,
                    'link' => $link,
                    'size_label' => trim((string) ($entry['size'] ?? '')),
                    'hash_file' => $hashFile,
                    'hash_size' => (int) data_get($entry, 'installed.hash_size', 0),
                    'uninstall_paths' => $uninstallPaths,
                ];
            })
            ->filter(fn (array $entry) => $entry['title_id'] !== null && $entry['link'] !== '')
            ->values();
    }

    private function extractTitleId(string $link, string $hashFile): ?string
    {
        foreach ([$link, $hashFile] as $source) {
            if (preg_match('/([A-F0-9]{16})/i', $source, $matches)) {
                return strtoupper($matches[1]);
            }
        }

        return null;
    }

    private function downloadArchive(string $url, int $timeout): array
    {
        $tempPath = storage_path('app/tmp/translations-feed/' . (string) Str::uuid() . '.zip');
        File::ensureDirectoryExists(dirname($tempPath));

        $response = Http::timeout($timeout)->withOptions(['sink' => $tempPath])->get($url);
        if (!$response->successful() || !File::exists($tempPath) || (int) File::size($tempPath) <= 0) {
            File::delete($tempPath);

            return [
                'ok' => false,
                'message' => 'download_failed',
            ];
        }

        return [
            'ok' => true,
            'archive_path' => $tempPath,
        ];
    }

    private function cleanupTemporaryArtifacts(?string $archivePath, ?string $workspace): void
    {
        if ($archivePath) {
            File::delete($archivePath);
        }

        if ($workspace) {
            File::deleteDirectory($workspace);
        }
    }

    private function resolveSystemUserId(): ?int
    {
        return DB::table('users')->orderBy('id')->value('id');
    }

    private function emptySummary(string $feedUrl): array
    {
        return [
            'feed_url' => $feedUrl,
            'processed' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'failed' => 0,
            'public' => 0,
            'private' => 0,
        ];
    }
}
