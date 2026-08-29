<?php

namespace App\Jobs;

use App\Models\Game;
use App\Models\GameDlc;
use App\Models\GameUpdate;
use App\Models\Forwarder;
use App\Models\User;
use App\Services\GameFileHandler;
use App\Services\GameUpdateSanitizerService;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ScanB2StorageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, Concerns\JobProgress;

    // Full B2 scans can exceed 1h on large buckets; keep below redis.retry_after (7200s).
    public int $timeout = 7100;
    public bool $failOnTimeout = true;
    public int $tries = 1;
    private const TITLEID_SCAN_ROOT = 'games';
    private const TITLEID_SCAN_MAX_DEPTH = 3;
    private const TITLEID_FOLDER_CACHE_TTL_SECONDS = 21600;
    private const FORWARDER_ICON_TTL_SECONDS = 157680000;
    /** @var array<string,bool> */
    private array $touchedUpdateBaseTitleIds = [];
    /** @var array<string,array<string,mixed>|null> */
    private array $forwarderMetaCache = [];

    public function __construct(
        public string $jobId,
        public int $userId = 15906,
        public int|string|null $requestedByUserId = null,
        public string $mode = 'complete',
        public bool $strictMetadata = true,
        public bool $forceRescan = false
    )
    {
        if ($this->requestedByUserId === 'NPShopPipeline') {
            $this->requestedByUserId = 15906;
        }

        $this->onQueue('high');
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('scan-b2-storage:user:' . $this->userId))
                ->dontRelease()
                ->expireAfter(7200),
        ];
    }

    public function handle(): void
    {
        try {
            ini_set('memory_limit', '512M');
            set_time_limit(0);

            // Clean up memory before starting
            gc_collect_cycles();

            $this->initProgress($this->jobId, 0, 'running', $this->requestedByUserId);
            $scanRoot = $this->resolveTitleIdScanRoot();
            $this->updateProgress($this->jobId, [
                'current' => $this->isOnlyNewMode()
                    ? "Listando titleids no B2 (root {$scanRoot}) e comparando com banco..."
                    : 'Listando arquivos do B2 Storage...',
            ]);
            $this->appendUiLog($this->isOnlyNewMode()
                ? "Iniciando importação B2 (apenas novos) com validação de titleids por pastas (root {$scanRoot})."
                : 'Iniciando varredura completa do B2 Storage.'
            );

            $user = $this->resolveImportUser();
            if (!$user) {
                $this->finishProgress($this->jobId, [
                    'current' => 'Nenhum usuário disponível para processar a importação do B2.',
                ]);
                return;
            }

            $provider = app(B2StorageProvider::class);
            $handler = app(GameFileHandler::class);

            $ok = $skip = $err = $processed = 0;

            $batchBase = [];
            $batchUpd = [];
            $batchDlc = [];

            $batchSize = 300;
            $lastProgressUpdate = microtime(true);

            foreach ($this->iterateFiles($provider, $user) as $file) {
                if ($this->isJobCanceled($this->jobId)) {
                    return;
                }

                $processed++;

                if ($processed % 500 === 0) {
                    Log::info('ScanB2 progress', compact('processed', 'ok', 'skip', 'err'));
                    $this->appendUiLog("Processados {$processed} arquivos (ok={$ok}, skip={$skip}, err={$err}).");
                }

                $fileId = (string)($file->id ?? '');
                $fileName = (string)($file->name ?? '');
                $fileSize = max(0, (int) ($file->size ?? 0));
                if ($fileSize <= 0 && $fileId !== '') {
                    $metaFile = $provider->getFileMeta($user, $fileId);
                    $fileSize = max(0, (int) ($metaFile?->size ?? 0));
                }
                if ($fileSize <= 0) {
                    $skip++;
                    Log::warning('ScanB2 skipped file without resolved size', [
                        'file_id' => $fileId,
                        'file_name' => $fileName,
                    ]);
                    continue;
                }

                if (!$fileId || !$fileName) {
                    $skip++;
                    continue;
                }

                // Skip ultra rápido (já completo)
                if (!$this->forceRescan && $this->isAlreadyComplete($fileId)) {
                    $skip++;
                    continue;
                }

                try {

                    // Fast-only import: usa apenas nome + hierarquia de pastas.
                    // Não faz fallback técnico por header/cnmt.
                    $meta = $handler->resolveFromFilename($fileName);
                    $meta = $this->enrichMetaFromB2Hierarchy($meta, $fileId, $fileName);

                    if (!$meta || empty($meta['self_titleid'])) {
                        $skip++;
                        continue;
                    }

                    $type = $meta['type'];
                    $selfTid = strtoupper($meta['self_titleid']);
                    $baseTid = strtoupper($meta['base_titleid'] ?? $selfTid);

                    if (!preg_match('/^0100[A-F0-9]{12}$/', $baseTid)) {
                        $baseTid = $selfTid;
                    }                    $rawVersion = $meta['version'] ?? null;

                    if (is_string($rawVersion)) {
                        if (preg_match('/(\d+)/', $rawVersion, $m)) {
                            $version = (int) $m[1];
                        } else {
                            $version = 0;
                        }
                    } elseif (is_numeric($rawVersion)) {
                        $version = (int) $rawVersion;
                    } else {
                        $version = 0;
                    }

                    $title = Game::resolveTitleByTitleId($selfTid, $handler->normalizeGameTitle($fileName));
                    $size = $fileSize;
                    $console = (string) ($meta['console'] ?? 'Switch');
                    if (preg_match('/^05[A-F0-9]{14}$/', $selfTid) === 1) {
                        $forwarderMeta = $this->ensureForwarderMetadata($selfTid, $title, $size);
                        if (is_array($forwarderMeta)) {
                            $title = trim((string) ($forwarderMeta['name'] ?? $title)) ?: $title;
                            $console = trim((string) ($forwarderMeta['console_display'] ?? $console)) ?: $console;
                        }
                    }

                    if ($type === 'base') {
                        $batchBase[] = [
                            'user_id' => $user->id,
                            'url' => $fileId,
                            'titleid' => $selfTid,
                            'title' => $title,
                            'filename' => $fileName,
                            'fileSize' => $size,
                            'console' => $console,
                            'storage_provider' => 'b2',
                            'shared' => 1,
                            'status' => 'active',
                            'updated_at' => now(),
                            'created_at' => now(),
                        ];
                    } elseif ($type === 'update') {
                        $batchUpd[] = [
                            'url' => $fileId,
                            'base_title_id' => $baseTid,
                            'program_id' => $selfTid,
                            'version_int' => $version,
                            'version' => 'v' . $version,
                            'filename' => $fileName,
                            'size_bytes' => $size,
                            'fileSize' => $size,
                            'storage_provider' => 'b2',
                            'updated_at' => now(),
                            'created_at' => now(),
                        ];
                    } elseif ($type === 'dlc') {
                        $batchDlc[] = [
                            'url' => $fileId,
                            'base_title_id' => $baseTid,
                            'program_id' => $selfTid,
                            'filename' => $fileName,
                            'name' => $title,
                            'size_bytes' => $size,
                            'fileSize' => $size,
                            'storage_provider' => 'b2',
                            'updated_at' => now(),
                            'created_at' => now(),
                        ];
                    }

                    $ok++;

                    if (count($batchBase) + count($batchUpd) + count($batchDlc) >= $batchSize) {
                        $this->flush($batchBase, $batchUpd, $batchDlc);
                    }

                } catch (\Throwable $e) {
                    $err++;
                    Log::error('ScanB2 v3 item error', [
                        'file' => $fileName,
                        'error' => $e->getMessage(),
                    ]);
                }

                if (($processed % 10 === 0) || (microtime(true) - $lastProgressUpdate) > 1.0) {
                    $this->updateProgress($this->jobId, [
                        'processed' => $processed,
                        'ok' => $ok,
                        'skip' => $skip,
                        'err' => $err,
                        'current' => $fileName,
                    ]);
                    $lastProgressUpdate = microtime(true);
                }
            }

            $this->flush($batchBase, $batchUpd, $batchDlc);
            $this->sanitizeTouchedUpdates();

            Log::info("ScanB2 v3 finished", compact('processed', 'ok', 'skip', 'err'));
            $this->finishProgress($this->jobId, [
                'processed' => $processed,
                'ok' => $ok,
                'skip' => $skip,
                'err' => $err,
                'current' => 'Sincronizacao do B2 concluida!',
            ]);
            $this->appendUiLog("Concluído: processados={$processed}, ok={$ok}, skip={$skip}, err={$err}.");

        } catch (\Throwable $e) {
            $this->failProgress($this->jobId, $e);
            throw $e;
        } finally {
        }
    }

    private function iterateFiles($provider, User $user): \Generator
    {
        if ($this->isOnlyNewMode()) {
            yield from $this->iterateOnlyNewFiles($provider, $user);
            return;
        }

        yield from $this->iterateAllFiles($provider);
    }

    private function iterateAllFiles($provider): \Generator
    {
        $files = $provider->listFilesRecursive('');

        if (!is_array($files)) {
            Log::error('B2 listFilesRecursive failed');
            return;
        }

        foreach ($files as $file) {
            $name = $file['ObjectName'] ?? '';

            if (!preg_match('/\.(nsp|nsz|xci|xcz)$/i', $name)) {
                continue;
            }

            yield (object)[
                'id' => $file['FullPath'],
                'name' => $name,
                'size' => $file['Size'] ?? 0,
            ];
        }
    }

    private function iterateOnlyNewFiles($provider, User $user): \Generator
    {
        $roots = $this->discoverTitleIdFolders($provider, $user);
        if ($roots === []) {
            $this->appendUiLog(sprintf(
                'Nenhuma pasta de titleid encontrada no root "%s".',
                $this->resolveTitleIdScanRoot()
            ));
            return;
        }

        $bucketTitleIds = array_keys($roots);
        sort($bucketTitleIds);
        $dbTitleIds = $this->loadDbTitleIds($user);

        $dbMap = array_fill_keys($dbTitleIds, true);
        $bucketMap = array_fill_keys($bucketTitleIds, true);
        $missingTitleIds = array_values(array_filter($bucketTitleIds, fn (string $titleId) => !isset($dbMap[$titleId])));
        $existingTitleIds = array_values(array_filter($bucketTitleIds, fn (string $titleId) => isset($dbMap[$titleId])));
        $dbOnlyTitleIds = array_values(array_filter($dbTitleIds, fn (string $titleId) => !isset($bucketMap[$titleId])));
        $scanExistingChildren = (bool) env('B2_IMPORT_ONLY_NEW_SCAN_EXISTING_CHILDREN', false);

        $this->updateProgress($this->jobId, [
            'total' => count($missingTitleIds),
            'processed' => 0,
            'ok' => 0,
            'skip' => 0,
            'err' => 0,
            'current' => 'Comparação titleid bucket x banco concluída.',
        ]);

        $this->appendUiLog(sprintf(
            'Comparação concluída: bucket=%d titleids, banco=%d titleids, novos=%d, somente-banco=%d.',
            count($bucketTitleIds),
            count($dbTitleIds),
            count($missingTitleIds),
            count($dbOnlyTitleIds)
        ));

        if ($missingTitleIds === []) {
            $this->appendUiLog($scanExistingChildren
                ? 'Nenhum titleid novo encontrado; verificando filhos faltantes (UPD/DLC) em titleids existentes por opção.'
                : 'Nenhum titleid novo encontrado no cache do bucket; finalizando sem varrer titleids existentes.'
            );
        }

        $seenFiles = [];

        foreach ($missingTitleIds as $index => $titleId) {
            if ($this->isJobCanceled($this->jobId)) {
                return;
            }

            $paths = $roots[$titleId] ?? [];
            $this->appendUiLog(sprintf(
                'Importando titleid novo %s (%d/%d) em %d pasta(s).',
                $titleId,
                $index + 1,
                count($missingTitleIds),
                count($paths)
            ));

            foreach ($paths as $path) {
                $files = $provider->listFilesRecursive($path);
                if (!is_array($files)) {
                    continue;
                }

                foreach ($files as $file) {
                    $fullPath = (string) ($file['FullPath'] ?? '');
                    $name = (string) ($file['ObjectName'] ?? '');
                    if ($fullPath === '' || $name === '') {
                        continue;
                    }

                    if (!preg_match('/\.(nsp|nsz|xci|xcz)$/i', $name)) {
                        continue;
                    }

                    if (isset($seenFiles[$fullPath])) {
                        continue;
                    }
                    $seenFiles[$fullPath] = true;

                    yield (object) [
                        'id' => $fullPath,
                        'name' => $name,
                        'size' => $file['Size'] ?? 0,
                    ];
                }
            }
        }

        if (!$scanExistingChildren || $existingTitleIds === []) {
            return;
        }

        $knownUrls = $this->loadKnownB2UrlsForUser($user);
        foreach ($existingTitleIds as $titleId) {
            if ($this->isJobCanceled($this->jobId)) {
                return;
            }

            $paths = $roots[$titleId] ?? [];
            foreach ($paths as $path) {
                $files = $provider->listFilesRecursive($path);
                if (!is_array($files)) {
                    continue;
                }

                foreach ($files as $file) {
                    $fullPath = trim((string) ($file['FullPath'] ?? ''));
                    $name = trim((string) ($file['ObjectName'] ?? ''));
                    if ($fullPath === '' || $name === '') {
                        continue;
                    }
                    if (!preg_match('/\.(nsp|nsz|xci|xcz)$/i', $name)) {
                        continue;
                    }
                    if (isset($seenFiles[$fullPath])) {
                        continue;
                    }

                    $normalized = strtolower(str_replace('\\', '/', $fullPath));
                    $isChild = str_contains($normalized, '/updates/')
                        || str_contains($normalized, '/update/')
                        || str_contains($normalized, '/dlc/')
                        || str_contains($normalized, '/dlcs/');
                    if (!$isChild) {
                        continue;
                    }

                    if (isset($knownUrls[$fullPath])) {
                        continue;
                    }

                    $seenFiles[$fullPath] = true;
                    yield (object) [
                        'id' => $fullPath,
                        'name' => $name,
                        'size' => $file['Size'] ?? 0,
                    ];
                }
            }
        }
    }

    /**
     * @return array<string,array<int,string>> titleId => paths
     */
    private function discoverTitleIdFolders($provider, User $user): array
    {
        $scanRoot = $this->resolveTitleIdScanRoot();
        $maxDepth = max(1, (int) env('B2_IMPORT_TITLEID_SCAN_MAX_DEPTH', self::TITLEID_SCAN_MAX_DEPTH));
        $cacheKey = $this->titleIdFolderCacheKey($scanRoot, $maxDepth);

        if (!$this->forceRescan) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                $normalized = $this->normalizeTitleIdFolderCache($cached);
                if ($normalized !== []) {
                    $this->appendUiLog(sprintf(
                        'Usando cache de titleids B2 (%d titleids, root "%s").',
                        count($normalized),
                        $scanRoot
                    ));

                    return $normalized;
                }
            }
        }

        $rootPath = $scanRoot === '' ? 'root' : $scanRoot;
        $visited = [];
        $queue = [[$rootPath, 0]];
        $titleFolders = [];

        while (!empty($queue)) {
            [$path, $depth] = array_shift($queue);
            $path = trim((string) $path, '/');
            $key = $path === '' ? 'root' : $path;
            if (isset($visited[$key])) {
                continue;
            }
            $visited[$key] = true;

            $folders = $provider->listFolders($user, $key === 'root' ? 'root' : $key);
            if (!is_array($folders)) {
                continue;
            }

            foreach ($folders as $folder) {
                $folderId = trim((string) ($folder['id'] ?? ''), '/');
                if ($folderId === '') {
                    continue;
                }

                $normalizedTitleId = nps_normalize_titleid((string) basename($folderId));
                if ($normalizedTitleId !== null) {
                    $normalizedTitleId = strtoupper($normalizedTitleId);
                    $titleFolders[$normalizedTitleId] ??= [];
                    $titleFolders[$normalizedTitleId][] = $folderId;
                    continue;
                }

                if (($depth + 1) < $maxDepth) {
                    $queue[] = [$folderId, $depth + 1];
                }
            }
        }

        foreach ($titleFolders as $titleId => $paths) {
            $titleFolders[$titleId] = array_values(array_unique(array_filter($paths)));
        }

        $ttl = $titleFolders === []
            ? 300
            : max(300, (int) env('B2_IMPORT_TITLEID_CACHE_TTL_SECONDS', self::TITLEID_FOLDER_CACHE_TTL_SECONDS));
        Cache::put($cacheKey, $titleFolders, now()->addSeconds($ttl));
        $this->appendUiLog(sprintf(
            'Cache de titleids B2 atualizado (%d titleids, TTL %d min).',
            count($titleFolders),
            (int) ceil($ttl / 60)
        ));

        return $titleFolders;
    }

    private function titleIdFolderCacheKey(string $scanRoot, int $maxDepth): string
    {
        $root = $scanRoot === '' ? 'root' : str_replace(['\\', '/'], ':', trim($scanRoot, '/'));

        return "scan:b2:titleid-folders:v2:{$root}:depth:{$maxDepth}";
    }

    /**
     * @param array<mixed> $cached
     * @return array<string,array<int,string>>
     */
    private function normalizeTitleIdFolderCache(array $cached): array
    {
        $normalized = [];

        foreach ($cached as $titleId => $paths) {
            $tid = nps_normalize_titleid((string) $titleId);
            if ($tid === null || !is_array($paths)) {
                continue;
            }

            $cleanPaths = collect($paths)
                ->map(fn ($path) => trim((string) $path, '/'))
                ->filter(fn (string $path) => $path !== '')
                ->unique()
                ->values()
                ->all();

            if ($cleanPaths !== []) {
                $normalized[strtoupper($tid)] = $cleanPaths;
            }
        }

        ksort($normalized);

        return $normalized;
    }

    private function resolveTitleIdScanRoot(): string
    {
        return trim((string) env('B2_IMPORT_TITLEID_SCAN_ROOT', self::TITLEID_SCAN_ROOT), '/');
    }

    private function resolveImportUser(): ?User
    {
        $candidateIds = array_values(array_unique(array_filter([
            $this->userId,
            (int) $this->requestedByUserId,
        ], static fn ($value) => (int) $value > 0)));

        foreach ($candidateIds as $candidateId) {
            $user = User::query()->find((int) $candidateId);
            if ($user) {
                return $user;
            }
        }

        $fallbackUser = User::query()->orderBy('id')->first();
        if ($fallbackUser) {
            Log::warning('ScanB2 falling back to first available user.', [
                'job_id' => $this->jobId,
                'configured_user_id' => $this->userId,
                'requested_by_user_id' => (int) $this->requestedByUserId ?: null,
                'fallback_user_id' => (int) $fallbackUser->id,
            ]);
        }

        return $fallbackUser;
    }

    /**
     * @return array<int,string>
     */
    private function loadDbTitleIds(User $user): array
    {
        return Game::query()
            ->where('storage_provider', 'b2')
            ->where('user_id', $user->id)
            ->whereNotNull('titleid')
            ->pluck('titleid')
            ->map(fn ($titleId) => nps_normalize_titleid((string) $titleId))
            ->filter()
            ->map(fn ($titleId) => strtoupper((string) $titleId))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<string,bool>
     */
    private function loadKnownB2UrlsForUser(User $user): array
    {
        $baseUrls = Game::query()
            ->where('storage_provider', 'b2')
            ->where('user_id', $user->id)
            ->whereNotNull('url')
            ->pluck('url')
            ->map(fn ($url) => trim((string) $url))
            ->filter()
            ->all();

        $updateUrls = GameUpdate::query()
            ->where('storage_provider', 'b2')
            ->whereNotNull('url')
            ->pluck('url')
            ->map(fn ($url) => trim((string) $url))
            ->filter()
            ->all();

        $dlcUrls = GameDlc::query()
            ->where('storage_provider', 'b2')
            ->whereNotNull('url')
            ->pluck('url')
            ->map(fn ($url) => trim((string) $url))
            ->filter()
            ->all();

        return array_fill_keys(array_values(array_unique(array_merge($baseUrls, $updateUrls, $dlcUrls))), true);
    }

    private function isOnlyNewMode(): bool
    {
        return strtolower(trim($this->mode)) === 'only_new';
    }

    private function appendUiLog(string $message): void
    {
        $key = $this->getJobKey($this->jobId);
        $state = Cache::get($key, []);
        $logs = is_array($state['logs'] ?? null) ? $state['logs'] : [];
        $logs[] = $message;

        $this->updateProgress($this->jobId, [
            'logs' => array_slice($logs, -20),
        ]);
    }

    private function flush(array &$base, array &$upd, array &$dlc): void
    {
        $baseCount = count($base);
        $updCount  = count($upd);
        $dlcCount  = count($dlc);
        $baseUrls = [];
        $baseUserId = $baseCount > 0 ? (int) ($base[0]['user_id'] ?? 0) : 0;
        $touchedBaseTitleIds = collect($upd)
            ->map(fn (array $row) => strtoupper(trim((string) ($row['base_title_id'] ?? ''))))
            ->filter()
            ->unique()
            ->values()
            ->all();

        DB::transaction(function () use (&$base, &$upd, &$dlc, &$baseUrls) {
            if ($base) {
                $persistedBaseUrls = $this->upsertBaseRowsByTitleId($base);
                $baseUrls = $persistedBaseUrls;
                $this->markComplete(array_column($base, 'url'));
                $base = [];
            }

            if ($upd) {
                $this->upsertUpdateRowsByIdentity($upd);
                $this->markComplete(array_column($upd, 'url'));
                $upd = [];
            }

            if ($dlc) {
                $this->upsertDlcRowsByIdentity($dlc);
                $this->markComplete(array_column($dlc, 'url'));
                $dlc = [];
            }
        });

        Log::info('ScanB2 flush', [
            'base' => $baseCount,
            'updates' => $updCount,
            'dlc' => $dlcCount,
        ]);

        foreach ($touchedBaseTitleIds as $baseTitleId) {
            $this->touchedUpdateBaseTitleIds[$baseTitleId] = true;
        }

        gc_collect_cycles();
    }
    private function isFastMetaValid(array $m): bool
    {
        if (empty($m['self_titleid'])) {
            return false;
        }

        if (empty($m['type'])) {
            return false;
        }

        // DLC precisa de base titleid
        if ($m['type'] === 'dlc' && empty($m['base_titleid'])) {
            return false;
        }

        return true;
    }

    private function shouldEnforceHeaderCheck(array $filenameMeta, string $fileName = ''): bool
    {
        if (!$this->strictMetadata) {
            return false;
        }

        if (($filenameMeta['_hierarchy_inferred'] ?? false) === true) {
            // Em paths canônicos de catálogo B2, a hierarquia já define base/update/dlc.
            return false;
        }

        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if (in_array($extension, ['nsz', 'xcz'], true)) {
            // Conteúdo compactado não expõe header PFS0/HFS0 diretamente.
            return false;
        }

        $type = strtolower((string) ($filenameMeta['type'] ?? ''));
        if (in_array($type, ['update', 'dlc'], true)) {
            return true;
        }

        if ($type === 'base') {
            return (bool) env('B2_SCAN_STRICT_BASE_HEADER', false);
        }

        return true;
    }

    private function enrichMetaFromB2Hierarchy(array $meta, string $fileId, string $fileName): array
    {
        $path = trim($fileId, '/');
        if ($path === '') {
            return $meta;
        }
        // Some B2 listings prepend bucket/root segments (e.g. "npshop/games/...").
        // Normalize to start at "games/" so hierarchy matching remains stable.
        $gamesPos = stripos($path, 'games/');
        if ($gamesPos !== false) {
            $path = substr($path, $gamesPos);
        }

        $matches = [];
        if (preg_match('#^games/([A-F0-9]{16})/base/([^/]+)$#i', $path, $matches) === 1) {
            $baseTid = strtoupper($matches[1]);
            $filenameTid = strtoupper((string) ($meta['self_titleid'] ?? ''));
            $meta['type'] = 'base';
            $meta['self_titleid'] = $this->normalizeTitleId($filenameTid) ?? $baseTid;
            $meta['base_titleid'] = $baseTid;
            $meta['_hierarchy_inferred'] = true;
            return $meta;
        }

        if (preg_match('#^games/([A-F0-9]{16})/updates/([A-F0-9]{16})/([^/]+)$#i', $path, $matches) === 1) {
            $baseTid = strtoupper($matches[1]);
            $programTid = strtoupper($matches[2]);
            $version = $this->extractVersionFromPathOrName($path, $fileName);
            $meta['type'] = 'update';
            $meta['self_titleid'] = $programTid;
            $meta['base_titleid'] = $baseTid;
            if ($version > 0) {
                $meta['version'] = $version;
            }
            $meta['_hierarchy_inferred'] = true;
            return $meta;
        }

        if (preg_match('#^games/([A-F0-9]{16})/(dlc|dlcs)/([A-F0-9]{16})/([^/]+)$#i', $path, $matches) === 1) {
            $baseTid = strtoupper($matches[1]);
            $programTid = strtoupper($matches[3]);
            $meta['type'] = 'dlc';
            $meta['self_titleid'] = $programTid;
            $meta['base_titleid'] = $baseTid;
            $meta['_hierarchy_inferred'] = true;
            return $meta;
        }

        // Layout legado: games/{base}/base.nsp
        if (preg_match('#^games/([A-F0-9]{16})/base\\.(nsp|nsz|xci|xcz)$#i', $path, $matches) === 1) {
            $baseTid = strtoupper($matches[1]);
            $meta['type'] = 'base';
            $meta['self_titleid'] = $baseTid;
            $meta['base_titleid'] = $baseTid;
            $meta['_hierarchy_inferred'] = true;
            return $meta;
        }

        // Layout legado: games/{base}/{program}.nsp
        if (preg_match('#^games/([A-F0-9]{16})/([A-F0-9]{16})\\.(nsp|nsz|xci|xcz)$#i', $path, $matches) === 1) {
            $baseTid = strtoupper($matches[1]);
            $programTid = strtoupper($matches[2]);
            $suffix = substr($programTid, -3);
            $meta['base_titleid'] = $baseTid;
            $meta['self_titleid'] = $programTid;
            $meta['type'] = match ($suffix) {
                '800' => 'update',
                '000' => 'base',
                default => 'dlc',
            };
            if ($meta['type'] === 'update') {
                $version = $this->extractVersionFromPathOrName($path, $fileName);
                if ($version > 0) {
                    $meta['version'] = $version;
                }
            }
            $meta['_hierarchy_inferred'] = true;
            return $meta;
        }

        return $meta;
    }

    private function extractVersionFromPathOrName(string $path, string $fileName): int
    {
        if (preg_match('/(?:^|\/)v(\d{1,10})[_\/]/i', $path, $matches) === 1) {
            return (int) $matches[1];
        }

        if (preg_match('/(?:^|[^A-Z0-9])v(\d{1,10})(?=[^0-9]|$)/i', $fileName, $matches) === 1) {
            return (int) $matches[1];
        }

        return 0;
    }

    private function normalizeTitleId(string $value): ?string
    {
        $raw = strtoupper(trim($value));
        if (preg_match('/^[A-F0-9]{16}$/', $raw) === 1) {
            return $raw;
        }

        return null;
    }

    private function isAlreadyComplete(string $fileId): bool
    {
        try {
            return \Redis::sismember('scan:b2:complete', $fileId);
        } catch (\Throwable) {
            return false;
        }
    }

    private function markComplete(array $ids): void
    {
        if (!$ids) return;

        try {
            \Redis::sadd('scan:b2:complete', ...array_unique($ids));
            \Redis::expire('scan:b2:complete', 86400);
        } catch (\Throwable) {
        }
    }

    /**
     * @return array{processed:int,ok:int,skip:int,err:int}
     */
    private function importManifestCatalog(B2StorageProvider $provider, User $user): array
    {
        $root = 'npshoptitles';
        $files = $provider->listFilesRecursive($root);
        if ($files === []) {
            return ['processed' => 0, 'ok' => 0, 'skip' => 0, 'err' => 0];
        }

        $allPaths = collect($files)
            ->map(fn ($file) => trim((string) ($file['FullPath'] ?? '')))
            ->filter(fn (string $path) => $path !== '')
            ->values();

        $pathSet = array_flip($allPaths->all());
        $metaPaths = $allPaths
            ->filter(fn (string $path) => str_ends_with(strtolower($path), '/meta.json'))
            ->values();

        $processed = 0;
        $ok = 0;
        $skip = 0;
        $err = 0;

        foreach ($metaPaths as $metaPath) {
            $processed++;

            try {
                $result = $this->importSingleManifest($provider, $user, (string) $metaPath, $pathSet);
                if ($result) {
                    $ok++;
                    $this->markComplete([(string) $metaPath]);
                } else {
                    $skip++;
                }
            } catch (\Throwable $e) {
                $err++;
                Log::error('ScanB2 manifest item error', [
                    'meta_path' => (string) $metaPath,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::info('ScanB2 manifest import finished', compact('processed', 'ok', 'skip', 'err'));

        return compact('processed', 'ok', 'skip', 'err');
    }

    private function importSingleManifest(B2StorageProvider $provider, User $user, string $metaPath, array $pathSet): bool
    {
        $raw = $provider->readFile($metaPath, 2 * 1024 * 1024);
        if (!is_string($raw) || trim($raw) === '') {
            return false;
        }

        $meta = json_decode($raw, true);
        if (!is_array($meta)) {
            throw new \RuntimeException('invalid_meta_json');
        }

        $kind = $this->manifestKindFromPath($metaPath);
        $metaKind = strtolower(trim((string) ($meta['content_kind'] ?? '')));
        if ($metaKind !== '' && $metaKind !== $kind) {
            throw new \RuntimeException('content_kind_mismatch');
        }

        if (!in_array($kind, ['base', 'update', 'dlc'], true)) {
            return false;
        }

        $titleId = $this->normalizeManifestTitleId((string) ($meta['title_id'] ?? ''));
        $baseTitleId = $this->normalizeManifestTitleId((string) ($meta['base_title_id'] ?? ''));

        if ($kind === 'base') {
            $baseTitleId = $baseTitleId !== '' ? $baseTitleId : $this->extractBaseTitleIdFromPath($metaPath);
            $titleId = $titleId !== '' ? $titleId : $baseTitleId;
        } elseif ($kind === 'update') {
            $baseTitleId = $baseTitleId !== '' ? $baseTitleId : $this->extractBaseTitleIdFromPath($metaPath);
            $titleId = $titleId !== '' ? $titleId : $baseTitleId;
        } else {
            $baseTitleId = $baseTitleId !== '' ? $baseTitleId : $this->extractBaseTitleIdFromPath($metaPath);
            $titleId = $titleId !== '' ? $titleId : $this->extractDlcTitleIdFromPath($metaPath);
        }

        if ($baseTitleId === '' || $titleId === '') {
            throw new \RuntimeException('missing_title_ids');
        }

        $files = is_array($meta['files'] ?? null) ? $meta['files'] : [];
        if ($files === []) {
            throw new \RuntimeException('missing_files');
        }

        $selectedContentPath = '';
        $selectedBestSize = -1;
        $expectedSize = 0;
        $baseDir = trim(dirname($metaPath), '/');
        foreach ($files as $file) {
            if (!is_array($file)) {
                continue;
            }

            $name = trim((string) ($file['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $lowerName = strtolower($name);
            if (!str_ends_with($lowerName, '.nca') && !str_ends_with($lowerName, '.cnmt.nca')) {
                continue;
            }

            $size = max(0, (int) ($file['size'] ?? 0));
            $expectedSize += $size;
            $candidatePath = $baseDir . '/contents/' . ltrim($name, '/');
            if (!isset($pathSet[$candidatePath])) {
                continue;
            }

            $isCnmt = str_ends_with($lowerName, '.cnmt.nca') || strtolower(trim((string) ($file['kind'] ?? ''))) === 'cnmt';
            if ($isCnmt && $selectedContentPath !== '') {
                continue;
            }

            if ($size >= $selectedBestSize || $selectedContentPath === '') {
                $selectedContentPath = '/' . ltrim($candidatePath, '/');
                $selectedBestSize = $size;
            }
        }

        if ($selectedContentPath === '') {
            throw new \RuntimeException('content_missing');
        }

        $resolvedSize = $this->resolveRequiredSize($provider, $user, $expectedSize, $selectedContentPath);
        if ($resolvedSize <= 0) {
            throw new \RuntimeException('size_unresolved');
        }

        if ($kind === 'base') {
            $this->upsertBaseManifestEntry($user->id, $baseTitleId, $meta, $selectedContentPath, $resolvedSize);
            return true;
        }

        if ($kind === 'update') {
            $this->upsertUpdateManifestEntry($baseTitleId, $titleId, $meta, $selectedContentPath, $resolvedSize);
            return true;
        }

        $this->upsertDlcManifestEntry($baseTitleId, $titleId, $meta, $selectedContentPath, $resolvedSize);
        return true;
    }

    private function manifestKindFromPath(string $metaPath): string
    {
        $path = trim($metaPath, '/');
        if (preg_match('#^npshoptitles/[A-F0-9]{16}/meta\.json$#i', $path) === 1) {
            return 'base';
        }
        if (preg_match('#^npshoptitles/[A-F0-9]{16}/update/meta\.json$#i', $path) === 1) {
            return 'update';
        }
        if (preg_match('#^npshoptitles/[A-F0-9]{16}/dlc/[A-F0-9]{16}/meta\.json$#i', $path) === 1) {
            return 'dlc';
        }

        return '';
    }

    private function normalizeManifestTitleId(string $value): string
    {
        $titleId = strtoupper(trim($value));
        if (preg_match('/^[A-F0-9]{16}$/', $titleId) !== 1) {
            return '';
        }

        return $titleId;
    }

    private function extractBaseTitleIdFromPath(string $metaPath): string
    {
        if (preg_match('#^npshoptitles/([A-F0-9]{16})/#i', trim($metaPath, '/'), $matches) === 1) {
            return strtoupper($matches[1]);
        }

        return '';
    }

    private function extractDlcTitleIdFromPath(string $metaPath): string
    {
        if (preg_match('#^npshoptitles/[A-F0-9]{16}/dlc/([A-F0-9]{16})/meta\.json$#i', trim($metaPath, '/'), $matches) === 1) {
            return strtoupper($matches[1]);
        }

        return '';
    }

    private function upsertBaseManifestEntry(int $userId, string $titleId, array $meta, string $contentPath, int $expectedSize): void
    {
        $displayTitle = trim((string) ($meta['title'] ?? ''));
        if ($displayTitle === '') {
            $displayTitle = "Title {$titleId}";
        }

        // Single canonical record per titleid+provider (only one storage exists).
        // user_id is no longer part of the lookup key — kept only as bookkeeping.
        $row = Game::query()->firstOrNew([
            'titleid' => $titleId,
            'storage_provider' => 'b2',
        ]);

        $row->forceFill([
            'user_id' => $row->user_id ?: $userId,
            'title' => $displayTitle,
            'url' => $contentPath,
            'filename' => basename($contentPath),
            'image' => $row->image ?: nps_b2_cdn_url("site/images/{$titleId}.jpg"),
            'banner' => $row->banner ?: nps_b2_cdn_url("site/images/{$titleId}.jpg"),
            'console' => $row->console ?: 'Switch',
            'fileSize' => $expectedSize > 0 ? $expectedSize : (int) ($row->fileSize ?? 0),
            'storage_provider' => 'b2',
            'status' => 'active',
            'shared' => 1,
        ]);
        $row->save();

        $this->dedupeBaseByTitleId($titleId, (int) $row->id);
    }

    private function upsertUpdateManifestEntry(string $baseTitleId, string $programId, array $meta, string $contentPath, int $expectedSize): void
    {
        $versionInt = max(0, (int) ($meta['version_int'] ?? 0));
        $existing = GameUpdate::query()
            ->where('base_title_id', $baseTitleId)
            ->where('program_id', $programId)
            ->where('version_int', $versionInt)
            ->where('storage_provider', 'b2')
            ->first();
        $size = max(0, $expectedSize);
        if ($size <= 0) {
            $size = max(0, (int) ($existing->size_bytes ?? $existing->fileSize ?? 0));
        }

        $row = GameUpdate::query()->updateOrCreate(
            [
                'base_title_id' => $baseTitleId,
                'program_id' => $programId,
                'version_int' => $versionInt,
            ],
            [
                'filename' => basename($contentPath),
                'url' => $contentPath,
                'fileSize' => $size,
                'size_bytes' => $size,
                'storage_provider' => 'b2',
                'version' => 'v' . $versionInt,
            ]
        );

        $this->dedupeUpdateByIdentity($baseTitleId, $programId, $versionInt, (int) $row->id);
        $this->touchedUpdateBaseTitleIds[$baseTitleId] = true;
    }

    private function upsertDlcManifestEntry(string $baseTitleId, string $programId, array $meta, string $contentPath, int $expectedSize): void
    {
        $name = trim((string) ($meta['title'] ?? ''));
        if ($name === '') {
            $name = "DLC {$programId}";
        }

        $existing = GameDlc::query()
            ->where('base_title_id', $baseTitleId)
            ->where('program_id', $programId)
            ->where('storage_provider', 'b2')
            ->first();
        $size = max(0, $expectedSize);
        if ($size <= 0) {
            $size = max(0, (int) ($existing->size_bytes ?? $existing->fileSize ?? 0));
        }

        GameDlc::query()->updateOrCreate(
            [
                'base_title_id' => $baseTitleId,
                'program_id' => $programId,
            ],
            [
                'filename' => basename($contentPath),
                'url' => $contentPath,
                'fileSize' => $size,
                'size_bytes' => $size,
                'storage_provider' => 'b2',
                'name' => $name,
            ]
        );
        $row = GameDlc::query()
            ->where('base_title_id', $baseTitleId)
            ->where('program_id', $programId)
            ->orderByDesc('id')
            ->first();
        if ($row) {
            $this->dedupeDlcByIdentity($baseTitleId, $programId, (int) $row->id);
        }
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,string>
     */
    private function upsertBaseRowsByTitleId(array $rows): array
    {
        $persistedUrls = [];
        $rowsByIdentity = [];

        foreach ($rows as $row) {
            $userId = (int) ($row['user_id'] ?? 0);
            $titleId = strtoupper(trim((string) ($row['titleid'] ?? '')));
            if ($userId <= 0 || $titleId === '') {
                continue;
            }
            $row['fileSize'] = max(0, (int) ($row['fileSize'] ?? 0));
            if ((int) $row['fileSize'] <= 0) {
                continue;
            }

            // One canonical record per titleid (single storage); group by titleid only.
            $identityKey = $titleId;
            $current = $rowsByIdentity[$identityKey] ?? null;
            $rowsByIdentity[$identityKey] = $this->pickPreferredContentRow($current, $row);
        }

        foreach ($rowsByIdentity as $row) {
            $userId = (int) ($row['user_id'] ?? 0);
            $titleId = strtoupper(trim((string) ($row['titleid'] ?? '')));
            if ($titleId === '') {
                continue;
            }

            $game = Game::query()
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
                ->where('storage_provider', 'b2')
                ->orderByDesc('id')
                ->first();

            if (!$game) {
                $game = new Game();
                $game->titleid = $titleId;
            }

            $game->forceFill([
                'user_id' => $game->user_id ?: ($userId ?: $this->userId),
                'url' => (string) ($row['url'] ?? ''),
                'filename' => (string) ($row['filename'] ?? ''),
                'title' => (string) ($row['title'] ?? $titleId),
                'fileSize' => (int) ($row['fileSize'] ?? 0),
                'console' => (string) ($row['console'] ?? 'Switch'),
                'storage_provider' => 'b2',
                'shared' => 1,
                'status' => 'active',
            ]);
            $game->save();

            $this->dedupeBaseByTitleId($titleId, (int) $game->id);
            $persistedUrls[] = (string) ($game->url ?? '');
        }

        return array_values(array_filter(array_unique($persistedUrls)));
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     */
    private function upsertUpdateRowsByIdentity(array $rows): void
    {
        $rowsByIdentity = [];

        foreach ($rows as $row) {
            $baseTitleId = strtoupper(trim((string) ($row['base_title_id'] ?? '')));
            $programId = strtoupper(trim((string) ($row['program_id'] ?? '')));
            $versionInt = max(0, (int) ($row['version_int'] ?? 0));
            if ($baseTitleId === '' || $programId === '') {
                continue;
            }
            $row['fileSize'] = max(0, (int) ($row['fileSize'] ?? 0));
            $row['size_bytes'] = max(0, (int) ($row['size_bytes'] ?? $row['fileSize']));
            if ((int) $row['size_bytes'] <= 0) {
                continue;
            }

            $identityKey = $baseTitleId . '|' . $programId . '|' . $versionInt;
            $current = $rowsByIdentity[$identityKey] ?? null;
            $rowsByIdentity[$identityKey] = $this->pickPreferredContentRow($current, $row);
        }

        foreach ($rowsByIdentity as $row) {
            $baseTitleId = strtoupper(trim((string) ($row['base_title_id'] ?? '')));
            $programId = strtoupper(trim((string) ($row['program_id'] ?? '')));
            $versionInt = max(0, (int) ($row['version_int'] ?? 0));
            $url = (string) ($row['url'] ?? '');
            if ($baseTitleId === '' || $programId === '') {
                continue;
            }

            $update = null;
            if ($url !== '') {
                // Reaproveita linhas já existentes pelo mesmo arquivo para corrigir
                // registros antigos com version_int incorreto (ex.: v0).
                $update = GameUpdate::query()
                    ->where('storage_provider', 'b2')
                    ->where('base_title_id', $baseTitleId)
                    ->where('program_id', $programId)
                    ->where('url', $url)
                    ->orderByDesc('id')
                    ->first();
            }
            if (!$update) {
                $update = GameUpdate::query()
                    ->where('base_title_id', $baseTitleId)
                    ->where('program_id', $programId)
                    ->where('version_int', $versionInt)
                    ->orderByDesc('id')
                    ->first();
            }
            if (!$update) {
                $update = new GameUpdate();
                $update->base_title_id = $baseTitleId;
                $update->program_id = $programId;
            }
            $update->version_int = $versionInt;

            $update->forceFill([
                'filename' => (string) ($row['filename'] ?? ''),
                'url' => $url,
                'fileSize' => (int) ($row['fileSize'] ?? 0),
                'size_bytes' => (int) ($row['size_bytes'] ?? ($row['fileSize'] ?? 0)),
                'storage_provider' => 'b2',
                'version' => (string) ($row['version'] ?? ('v' . $versionInt)),
            ]);
            $update->save();

            $this->dedupeUpdateByIdentity($baseTitleId, $programId, $versionInt, (int) $update->id);
            $this->touchedUpdateBaseTitleIds[$baseTitleId] = true;
        }
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     */
    private function upsertDlcRowsByIdentity(array $rows): void
    {
        $rowsByIdentity = [];

        foreach ($rows as $row) {
            $baseTitleId = strtoupper(trim((string) ($row['base_title_id'] ?? '')));
            $programId = strtoupper(trim((string) ($row['program_id'] ?? '')));
            if ($baseTitleId === '' || $programId === '') {
                continue;
            }
            $row['fileSize'] = max(0, (int) ($row['fileSize'] ?? 0));
            $row['size_bytes'] = max(0, (int) ($row['size_bytes'] ?? $row['fileSize']));
            if ((int) $row['size_bytes'] <= 0) {
                continue;
            }

            $identityKey = $baseTitleId . '|' . $programId;
            $current = $rowsByIdentity[$identityKey] ?? null;
            $rowsByIdentity[$identityKey] = $this->pickPreferredContentRow($current, $row);
        }

        foreach ($rowsByIdentity as $row) {
            $baseTitleId = strtoupper(trim((string) ($row['base_title_id'] ?? '')));
            $programId = strtoupper(trim((string) ($row['program_id'] ?? '')));
            if ($baseTitleId === '' || $programId === '') {
                continue;
            }

            $dlc = GameDlc::query()
                ->where('base_title_id', $baseTitleId)
                ->where('program_id', $programId)
                ->orderByDesc('id')
                ->first();
            if (!$dlc) {
                $dlc = new GameDlc();
                $dlc->base_title_id = $baseTitleId;
                $dlc->program_id = $programId;
            }

            $dlc->forceFill([
                'filename' => (string) ($row['filename'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'url' => (string) ($row['url'] ?? ''),
                'fileSize' => (int) ($row['fileSize'] ?? 0),
                'size_bytes' => (int) ($row['size_bytes'] ?? ($row['fileSize'] ?? 0)),
                'storage_provider' => 'b2',
            ]);
            $dlc->save();

            $this->dedupeDlcByIdentity($baseTitleId, $programId, (int) $dlc->id);
        }
    }

    private function dedupeBaseByTitleId(string $titleId, int $keepId): void
    {
        // Collapse every duplicate of this titleid across ALL users into the kept
        // record. With a single storage there is exactly one valid row per titleid.
        $duplicateIds = Game::query()
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
            ->where('storage_provider', 'b2')
            ->where('id', '!=', $keepId)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->values()
            ->all();

        if ($duplicateIds === []) {
            return;
        }

        // Hard delete: libraries key on titleid (preserved on the survivor), shares
        // are deprecated, and FK CASCADE/SET NULL cleans up any dependents.
        Game::query()
            ->whereIn('id', $duplicateIds)
            ->forceDelete();
    }

    private function dedupeUpdateByIdentity(string $baseTitleId, string $programId, int $versionInt, int $keepId): void
    {
        GameUpdate::query()
            ->where('base_title_id', $baseTitleId)
            ->where('program_id', $programId)
            ->where('version_int', $versionInt)
            ->where('id', '!=', $keepId)
            ->delete();
    }

    private function dedupeDlcByIdentity(string $baseTitleId, string $programId, int $keepId): void
    {
        GameDlc::query()
            ->where('base_title_id', $baseTitleId)
            ->where('program_id', $programId)
            ->where('id', '!=', $keepId)
            ->delete();
    }

    private function sanitizeTouchedUpdates(): void
    {
        $titleIds = array_keys($this->touchedUpdateBaseTitleIds);
        if ($titleIds === []) {
            return;
        }

        try {
            /** @var GameUpdateSanitizerService $sanitizer */
            $sanitizer = app(GameUpdateSanitizerService::class);
            $stats = $sanitizer->sanitize($titleIds, false);
            Log::info('ScanB2 sanitize game_updates finished', $stats);
        } catch (\Throwable $e) {
            Log::warning('ScanB2 sanitize game_updates failed', [
                'error' => $e->getMessage(),
                'titles' => count($titleIds),
            ]);
        } finally {
            $this->touchedUpdateBaseTitleIds = [];
        }
    }

    private function resolveRequiredSize(B2StorageProvider $provider, User $user, int $declaredSize, string $path): int
    {
        $size = max(0, $declaredSize);
        if ($size > 0) {
            return $size;
        }

        $normalizedPath = ltrim(trim($path), '/');
        if ($normalizedPath === '') {
            return 0;
        }

        $meta = $provider->getFileMeta($user, $normalizedPath);
        return max(0, (int) ($meta?->size ?? 0));
    }

    /**
     * Choose a deterministic winner for a given identity to avoid flip-flop/duplicates
     * when both NSZ/NSP (or other containers) exist for the same content identity.
     *
     * Priority:
     * 1) better extension (nsp > nsz > xci > xcz)
     * 2) larger fileSize
     * 3) lexical URL tie-break (stable)
     *
     * @param array<string,mixed>|null $left
     * @param array<string,mixed> $right
     * @return array<string,mixed>
     */
    private function pickPreferredContentRow(?array $left, array $right): array
    {
        if (!$left) {
            return $right;
        }

        $leftRank = $this->contentExtensionRank((string) ($left['filename'] ?? ''));
        $rightRank = $this->contentExtensionRank((string) ($right['filename'] ?? ''));

        if ($rightRank > $leftRank) {
            return $right;
        }
        if ($rightRank < $leftRank) {
            return $left;
        }

        $leftSize = (int) ($left['fileSize'] ?? $left['size_bytes'] ?? 0);
        $rightSize = (int) ($right['fileSize'] ?? $right['size_bytes'] ?? 0);
        if ($rightSize > $leftSize) {
            return $right;
        }
        if ($rightSize < $leftSize) {
            return $left;
        }

        $leftUrl = (string) ($left['url'] ?? '');
        $rightUrl = (string) ($right['url'] ?? '');
        return strcmp($rightUrl, $leftUrl) >= 0 ? $right : $left;
    }

    private function contentExtensionRank(string $filename): int
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return match ($ext) {
            'nsp' => 4,
            'nsz' => 3,
            'xci' => 2,
            'xcz' => 1,
            default => 0,
        };
    }

    /**
     * @return array{name:string,console_code:string,console_display:string}|null
     */
    private function ensureForwarderMetadata(string $titleId, string $fallbackName, int $fileSize): ?array
    {
        $titleId = strtoupper(trim($titleId));
        if (preg_match('/^05[A-F0-9]{14}$/', $titleId) !== 1) {
            return null;
        }

        if (array_key_exists($titleId, $this->forwarderMetaCache)) {
            return $this->forwarderMetaCache[$titleId];
        }

        $existing = Forwarder::query()->find($titleId);
        if ($existing) {
            $name = trim((string) ($existing->name ?? ''));
            $code = $this->normalizeForwarderConsoleCode((string) ($existing->console ?? ''));
            if ($name !== '' && $code !== 'other') {
                return $this->forwarderMetaCache[$titleId] = [
                    'name' => $name,
                    'console_code' => $code,
                    'console_display' => $this->forwarderConsoleDisplayName($code),
                ];
            }
        }

        return $this->forwarderMetaCache[$titleId] = null;
    }

    private function persistForwarderIconFromPayload(string $titleId, string $iconBase64, string $iconUrl): ?string
    {
        $bytes = null;
        if ($iconBase64 !== '') {
            if (preg_match('/^data:image\/[a-z0-9.+-]+;base64,(.*)$/i', $iconBase64, $m) === 1) {
                $iconBase64 = (string) ($m[1] ?? '');
            }
            $decoded = base64_decode($iconBase64, true);
            if (is_string($decoded) && $decoded !== '') {
                $bytes = $decoded;
            }
        }

        if ($bytes === null && filter_var($iconUrl, FILTER_VALIDATE_URL) !== false) {
            try {
                $response = Http::timeout(20)->connectTimeout(8)->get($iconUrl);
                if ($response->successful()) {
                    $body = $response->body();
                    if (is_string($body) && $body !== '') {
                        $bytes = $body;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('ScanB2 forwarder icon download failed', [
                    'titleid' => $titleId,
                    'icon_url' => $iconUrl,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        if ($bytes === null || $bytes === '') {
            return null;
        }

        $jpg = @imagecreatefromstring($bytes);
        if (!$jpg) {
            return null;
        }

        $w = imagesx($jpg);
        $h = imagesy($jpg);
        $canvas = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $jpg, 0, 0, 0, 0, $w, $h);

        ob_start();
        imagejpeg($canvas, null, 88);
        $jpgBytes = ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($jpg);

        if (!is_string($jpgBytes) || $jpgBytes === '') {
            return null;
        }

        $tmpPath = storage_path('app/tmp/forwarder-icon-' . strtolower($titleId) . '.jpg');
        @mkdir(dirname($tmpPath), 0775, true);
        file_put_contents($tmpPath, $jpgBytes);

        try {
            $remotePath = 'site/images/' . $titleId . '_icon.jpg';
            $provider = app(B2StorageProvider::class);
            if (!$provider->uploadLocalFile($tmpPath, $remotePath)) {
                return null;
            }

            return $provider->generateCdnUrl($remotePath, self::FORWARDER_ICON_TTL_SECONDS);
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    private function normalizeForwarderConsoleCode(string $value): string
    {
        $raw = strtolower(trim($value));
        if ($raw === '') {
            return 'other';
        }

        $map = [
            'playstation' => 'psx',
            'playstation 1' => 'psx',
            'ps1' => 'psx',
            'psx' => 'psx',
            'playstation portable' => 'psp',
            'psp' => 'psp',
            'playstation mini' => 'pspm',
            'pspm' => 'pspm',
            'sega game gear' => 'gg',
            'gg' => 'gg',
            'sega cd' => 'scd',
            'scd' => 'scd',
            'dreamcast' => 'sdc',
            'sega dreamcast' => 'sdc',
            'sdc' => 'sdc',
            'sega 32x' => '32x',
            '32x' => '32x',
            'atari 2600' => 'a26',
            'a26' => 'a26',
            'atari 7800' => 'a78',
            'a78' => 'a78',
            'atari jaguar' => 'jag',
            'jag' => 'jag',
            'commodore 64' => 'c64',
            'c64' => 'c64',
            'neo geo' => 'ngeo',
            'ngeo' => 'ngeo',
            'turbografx-16' => 'tg16',
            'turbografx16' => 'tg16',
            'tg16' => 'tg16',
            'master system' => 'sms',
            'sms' => 'sms',
            'sg-1000' => 'sg',
            'sg1000' => 'sg',
            'sg' => 'sg',
            'nintendo 64' => 'n64',
            'n64' => 'n64',
            'nintendo ds' => 'nds',
            'nds' => 'nds',
            'nintendo 3ds' => '3ds',
            '3ds' => '3ds',
            'game boy' => 'gb',
            'gb' => 'gb',
            'game boy color' => 'gbc',
            'gbc' => 'gbc',
            'game boy advance' => 'gba',
            'gba' => 'gba',
            'nes' => 'nes',
            'snes' => 'snes',
            'saturn' => 'saturn',
            'megadrive' => 'megadrive',
            'mega drive' => 'megadrive',
            'unknown' => 'other',
            'other' => 'other',
        ];

        return $map[$raw] ?? $raw;
    }

    private function forwarderConsoleDisplayName(string $code): string
    {
        $map = [
            'nes' => 'NES',
            'snes' => 'SNES',
            'n64' => 'Nintendo 64',
            'gb' => 'Game Boy',
            'gbc' => 'Game Boy Color',
            'gba' => 'Game Boy Advance',
            'nds' => 'Nintendo DS',
            '3ds' => 'Nintendo 3DS',
            'psx' => 'PlayStation',
            'psp' => 'PlayStation Portable',
            'pspm' => 'PlayStation Mini',
            'sg' => 'SG-1000',
            'sms' => 'Master System',
            'megadrive' => 'Mega Drive',
            '32x' => 'Sega 32X',
            'scd' => 'Sega CD',
            'saturn' => 'Sega Saturn',
            'sdc' => 'Dreamcast',
            'gg' => 'Game Gear',
            'a26' => 'Atari 2600',
            'a78' => 'Atari 7800',
            'jag' => 'Atari Jaguar',
            'c64' => 'Commodore 64',
            'ngeo' => 'Neo Geo',
            'tg16' => 'TurboGrafx-16',
            'other' => 'Retro',
        ];

        return $map[$code] ?? strtoupper($code);
    }
}
