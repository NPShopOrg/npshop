<?php

namespace App\Jobs\Torrents;

use App\Jobs\ReconcileB2CatalogMirrorJob;
use App\Models\Game;
use App\Models\GameDlc;
use App\Models\GameShare;
use App\Models\GameUpdate;
use App\Models\Setting;
use App\Models\Torrent;
use App\Models\User;
use App\Services\GameFileHandler;
use App\Services\LibnxEshopLookupService;
use App\Services\Storage\B2StorageProvider;
use App\Services\Torrent\QbitClient;
use App\Services\Torrent\TorrentResourceGuard;
use App\Nintendo\Services\NstoolMetaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

class TorrentCompletedJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 7200;
    public int $tries = 3;
    public int $maxExceptions = 3;

    private const ALLOWED_FINAL_EXTENSIONS = ['nsp', 'xci', 'nsz', 'xcz'];
    private const ARCHIVE_EXTENSIONS = ['zip', 'rar', '7z'];
    private const MAX_ARCHIVE_DEPTH = 3;

    public function __construct(public int $torrentId)
    {
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('torrent-completed-global'))
                ->releaseAfter((int) env('TORRENT_RESOURCE_RETRY_SECONDS', 300))
                ->expireAfter($this->timeout + 300),
        ];
    }

    public function handle(QbitClient $qbit): void
    {
        $torrent = Torrent::find($this->torrentId);
        if (!$torrent || $torrent->status === Torrent::STATUS_UPLOADED) {
            Cache::forget('torrent:complete:queued:' . $this->torrentId);
            return;
        }

        $tmpDir = null;
        $fullPath = null;
        $deferredForResources = false;
        $handedOffToChunkJob = false;

        try {
            $this->cleanupStaleTempDirs();

            $downloadBase = (string)config('services.torrent.download_path');
            if ($downloadBase === '') {
                throw new \RuntimeException('TORRENT_DOWNLOAD_PATH não configurado.');
            }

            $fullPath = $this->resolveTorrentPath($torrent, $downloadBase);
            /** @var TorrentResourceGuard $resourceGuard */
            $resourceGuard = app(TorrentResourceGuard::class);
            if (!$this->resourceGuardAllowsWork($resourceGuard, $torrent, [$downloadBase, $fullPath])) {
                $deferredForResources = true;
                Cache::forget('torrent:complete:queued:' . $this->torrentId);
                return;
            }

            $torrent->update([
                'status' => Torrent::STATUS_PROCESSING,
                'download_progress' => 1.0,
                'upload_progress' => 0.0,
                'library_status' => Torrent::LIBRARY_STATUS_PENDING,
                'uploaded_files' => [],
                'error' => null,
            ]);

            // Fases: download concluído; as demais começam pendentes.
            $torrent->initPhases();
            $torrent->setPhase(Torrent::PHASE_DOWNLOAD, Torrent::PHASE_OK, 100.0);
            // acumuladores de resultado da conversão (sucesso parcial)
            $convertOk = 0;
            $convertFailed = 0;
            $lastConvertError = null;

            $tmpDir = storage_path('app/tmp_torrents/' . uniqid('torrent_', true));
            if (!is_dir($tmpDir) && !mkdir($tmpDir, 0755, true)) {
                throw new \RuntimeException('Falha ao criar diretório temporário.');
            }

            $archiveWorkingBytes = $this->estimateArchiveWorkingBytes($fullPath, $resourceGuard);
            if ($archiveWorkingBytes > 0 && !$this->resourceGuardAllowsWork(
                $resourceGuard,
                $torrent,
                [$downloadBase, $fullPath, $tmpDir],
                $archiveWorkingBytes
            )) {
                $deferredForResources = true;
                return;
            }

            $this->extractRarsIfNeeded($fullPath, $tmpDir);
            $finalFiles = $this->collectFinalFiles($fullPath, $tmpDir);

            if (empty($finalFiles)) {
                throw new \RuntimeException('Nenhum arquivo válido encontrado.');
            }

            /** @var B2StorageProvider $provider */
            $provider = app(B2StorageProvider::class);
            /** @var GameFileHandler $handler */
            $handler = app(GameFileHandler::class);

            $user = nps_resolve_backend_owner_user([], false);

            if (!$user) {
                throw new \RuntimeException('Nenhum usuário disponível para processar o torrent.');
            }

            $uploadedPaths = [];
            /** @var list<array{type:string,base_titleid:string,program_id:string,version_int:int,b2_path:string,filename:string,size_bytes:int}> $fileManifest */
            $fileManifest = [];
            $totalFilesFound = count($finalFiles);
            $duplicatePolicy = (bool) $torrent->force_download
                ? 'overwrite'
                : $this->resolveDuplicatePolicy();
            $packageBaseTitleId = $this->resolvePackageBaseTitleId($finalFiles, $handler);
            $torrent->update(['status' => Torrent::STATUS_UPLOADING]);
            $torrent->setPhase(Torrent::PHASE_UPLOAD, Torrent::PHASE_RUNNING, 0.0);
            $lastProgressPersistAt = 0.0;
            $lastPersistedProgress = -1.0;
            $progressDbInterval = max(1, (int) env('TORRENT_B2_PROGRESS_DB_INTERVAL_SECONDS', 5));
            $progressDbStep = max(0.001, ((float) env('TORRENT_B2_PROGRESS_DB_STEP_PERCENT', 0.5)) / 100);

            $publishB2Progress = function (array $payload, bool $forcePersist = false) use (
                $torrent,
                &$lastProgressPersistAt,
                &$lastPersistedProgress,
                $progressDbInterval,
                $progressDbStep
            ): void {
                $progress = max(0.0, min(1.0, (float) ($payload['progress'] ?? 0.0)));
                $payload['progress'] = $progress;
                $payload['updated_at'] = now()->toIso8601String();
                $this->rememberB2Progress($torrent, $payload);

                $nowFloat = microtime(true);
                $shouldPersist = $forcePersist
                    || ($nowFloat - $lastProgressPersistAt) >= $progressDbInterval
                    || abs($progress - $lastPersistedProgress) >= $progressDbStep;

                if ($shouldPersist) {
                    $torrent->update([
                        'status' => Torrent::STATUS_UPLOADING,
                        'upload_progress' => $progress,
                    ]);
                    $lastProgressPersistAt = $nowFloat;
                    $lastPersistedProgress = $progress;
                }
            };

            /** @var list<array{original_path:string,prepared_path:string,type:string,base_titleid:string,program_id:string,version_int:int,remote_path:string,size_bytes:int}> $uploadPlan */
            $uploadPlan = [];
            $totalUploadBytes = 0;

            foreach ($finalFiles as $fileIndex => $filePath) {
                $publishB2Progress([
                    'phase' => 'preparing',
                    'label' => 'Preparando arquivo',
                    'current_file' => basename($filePath),
                    'current_remote_path' => null,
                    'file_index' => $fileIndex + 1,
                    'file_count' => $totalFilesFound,
                    'uploaded_files_count' => count($uploadedPaths),
                    'uploaded_bytes' => $totalUploadBytes,
                    'total_bytes' => $totalUploadBytes,
                    'file_uploaded_bytes' => 0,
                    'file_size_bytes' => (int) (@filesize($filePath) ?: 0),
                    'speed_bytes_per_second' => 0,
                    'eta_seconds' => null,
                    'progress' => (float) $torrent->upload_progress,
                ], true);

                // Tenta parser rápido por filename; quando o dump vem sem TitleID no nome,
                // usa fallback técnico via nstool para não perder o arquivo.
                $meta = $handler->resolveFromFilename(basename($filePath));
                // Preserva versão detectada pelo filename antes de possível sobrescrita pelo nstool.
                $filenameVersion = isset($meta['version']) ? (int) $meta['version'] : null;

                if (empty($meta) || empty($meta['self_titleid'])) {
                    try {
                        $nstoolMeta = app(NstoolMetaService::class)->readFromLocalFile($filePath);
                        if (is_array($nstoolMeta) && !empty($nstoolMeta['self_titleid'])) {
                            $meta = $nstoolMeta;
                            // Se nstool não trouxe versão mas o filename trouxe, preserva a do filename.
                            if (($meta['version'] ?? null) === null || (int) ($meta['version'] ?? 0) === 0) {
                                if ($filenameVersion !== null && $filenameVersion > 0) {
                                    $meta['version'] = $filenameVersion;
                                }
                            }
                        }
                    } catch (\Throwable $metaError) {
                        Log::warning('Fallback nstool metadata detection failed', [
                            'file' => $filePath,
                            'error' => $metaError->getMessage(),
                        ]);
                    }
                }

                if (empty($meta) || empty($meta['self_titleid'])) {
                    Log::warning('Metadata não detectada, pulando arquivo', [
                        'file' => $filePath
                    ]);
                    continue;
                }

                $kind = (string)($meta['type'] ?? 'base'); // base|update|dlc
                $baseTitleId = strtoupper(trim((string)($meta['base_titleid'] ?? '')));
                $programId = strtoupper(trim((string)($meta['self_titleid'] ?? $baseTitleId)));
                $versionInt = (int)($meta['version'] ?? 0);
                $baseTitleId = $this->canonicalizeBaseTitleId(
                    $kind,
                    $baseTitleId,
                    $programId,
                    $packageBaseTitleId
                );

                // Fallback de versão por heurística de filename: updates nunca devem ficar em v0
                // se o nome do arquivo indica versão maior (e.g. _v131072_ ou [v131072]).
                if ($kind === 'update' && $versionInt === 0) {
                    $versionInt = $this->extractVersionFromFilename(basename($filePath)) ?: 0;
                    if ($versionInt > 0) {
                        Log::info('TorrentCompletedJob: versão corrigida via heurística de filename', [
                            'file' => basename($filePath),
                            'version_int' => $versionInt,
                        ]);
                    }
                }

                if ($baseTitleId === '') {
                    Log::warning('BaseTitleId vazio, pulando arquivo', [
                        'file' => $filePath
                    ]);
                    continue;
                }

                // Converte payload compactado (NSZ/XCZ) antes de validar duplicidade/upload,
                // para comparar no B2 com o arquivo final real (NSP/XCI).
                $conversionWorkingBytes = $this->estimateConversionWorkingBytes($filePath, $resourceGuard);
                if ($conversionWorkingBytes > 0 && !$this->resourceGuardAllowsWork(
                    $resourceGuard,
                    $torrent,
                    [$downloadBase, $filePath, $tmpDir],
                    $conversionWorkingBytes
                )) {
                    $deferredForResources = true;
                    return;
                }

                // Conversão tolerante: se o NSZ/XCZ/XCI falhar, marca a fase e
                // PULA só este arquivo — não derruba o torrent inteiro.
                $srcExt = strtolower((string) pathinfo($filePath, PATHINFO_EXTENSION));
                $needsConvert = in_array($srcExt, ['nsz', 'xcz', 'xci'], true);
                if ($needsConvert) {
                    $torrent->setPhase(Torrent::PHASE_CONVERT, Torrent::PHASE_RUNNING, null, 'Convertendo ' . basename($filePath));
                }
                try {
                    $preparedFilePath = $this->prepareUploadableFile($filePath, $tmpDir);
                } catch (\Throwable $convErr) {
                    $convertFailed++;
                    $lastConvertError = $convErr->getMessage();
                    Log::warning('TorrentCompletedJob: conversão falhou, pulando arquivo', [
                        'torrent_id' => $torrent->id,
                        'file' => basename($filePath),
                        'error' => $convErr->getMessage(),
                    ]);
                    continue;
                }
                if ($needsConvert) {
                    $convertOk++;
                }
                $ext = '.' . strtolower(pathinfo($preparedFilePath, PATHINFO_EXTENSION));
                $remotePath = $this->buildRemotePath(
                    $kind,
                    $baseTitleId,
                    $programId,
                    $versionInt,
                    $ext
                );

                if ($kind === 'update' && $this->hasNewerB2Update($baseTitleId, $programId, $versionInt)) {
                    Log::info('TorrentCompletedJob: skipping older update because newer B2 version already exists', [
                        'file' => basename($filePath),
                        'base_titleid' => $baseTitleId,
                        'program_id' => $programId,
                        'version_int' => $versionInt,
                    ]);
                    continue;
                }

                $shouldUpload = !(bool) env('TORRENT_UPLOAD_NSP', false)
                    || $this->shouldUploadToB2(
                        $provider,
                        $user,
                        $remotePath,
                        $preparedFilePath,
                        $duplicatePolicy
                    );
                if (!$shouldUpload) {
                    continue;
                }

                $sizeBytes = (int) (@filesize($preparedFilePath) ?: 0);
                $uploadPlan[] = [
                    'original_path' => $filePath,
                    'prepared_path' => $preparedFilePath,
                    'type' => $kind,
                    'base_titleid' => $baseTitleId,
                    'program_id' => $programId,
                    'version_int' => $versionInt,
                    'remote_path' => $remotePath,
                    'size_bytes' => $sizeBytes,
                ];
                $totalUploadBytes += max(0, $sizeBytes);
            }

            // Fecha a fase de conversão com base no resultado por-arquivo.
            if ($convertOk > 0 && $convertFailed === 0) {
                $torrent->setPhase(Torrent::PHASE_CONVERT, Torrent::PHASE_OK, 100.0);
            } elseif ($convertOk > 0 && $convertFailed > 0) {
                $torrent->setPhase(Torrent::PHASE_CONVERT, Torrent::PHASE_PARTIAL, null, "{$convertFailed} arquivo(s) falharam na conversão: {$lastConvertError}");
            } elseif ($convertFailed > 0) {
                $torrent->setPhase(Torrent::PHASE_CONVERT, Torrent::PHASE_ERROR, null, $lastConvertError);
            } else {
                $torrent->setPhase(Torrent::PHASE_CONVERT, Torrent::PHASE_SKIPPED, null, 'Nada a converter (já era NSP)');
            }

            if ($uploadPlan === []) {
                throw new \RuntimeException('Nenhum arquivo válido foi enviado para o catálogo (metadata não detectada ou arquivos ignorados).');
            }

            // Publicação v3 definitiva: não envia o NSP inteiro. O job dedicado
            // gera chunks, manifest.json e install.json diretamente do arquivo
            // preparado localmente.
            if (!(bool) env('TORRENT_UPLOAD_NSP', false)) {
                $chunkFiles = array_map(function (array $plan): array {
                    $kind = (string) $plan['type'];
                    $titleId = $kind === 'dlc' ? (string) $plan['program_id'] : (string) $plan['base_titleid'];
                    return [
                        'type' => $kind,
                        'base_titleid' => (string) $plan['base_titleid'],
                        'program_id' => (string) $plan['program_id'],
                        'version_int' => (int) $plan['version_int'],
                        'source_path' => (string) $plan['prepared_path'],
                        'manifest_key' => "games/{$titleId}/{$kind}/manifest.json",
                        'size_bytes' => (int) $plan['size_bytes'],
                    ];
                }, $uploadPlan);
                $torrent->setPhase(Torrent::PHASE_UPLOAD, Torrent::PHASE_RUNNING, 0.0, 'Publicando chunks no B2 (NSP inteiro desativado)');
                $torrent->forceFill(['chunk_status' => [
                    'state' => 'queued', 'total' => count($chunkFiles), 'done' => 0, 'failed' => 0,
                    'current' => null, 'updated_at' => now()->toIso8601String(),
                ]])->save();
                $torrent->setPhase(Torrent::PHASE_CHUNK, Torrent::PHASE_RUNNING, 0.0, 'Aguardando fila de publicação');
                ChunkTorrentFilesJob::dispatch($torrent->id, $chunkFiles, (string) $tmpDir)
                    ->onQueue((string) config('services.torrent.chunk_queue', env('TORRENT_CHUNK_QUEUE', 'default')));
                $handedOffToChunkJob = true;
                return;
            }

            $uploadFileCount = count($uploadPlan);
            $uploadedBytesBeforeFile = 0;

            foreach ($uploadPlan as $planIndex => $plan) {
                $preparedFilePath = $plan['prepared_path'];
                $remotePath = $plan['remote_path'];
                $fileSizeBytes = max(0, (int) $plan['size_bytes']);
                $fileStartedAt = microtime(true);

                $publishB2Progress([
                    'phase' => 'uploading',
                    'label' => 'Enviando para B2',
                    'current_file' => basename($preparedFilePath),
                    'current_remote_path' => $remotePath,
                    'file_index' => $planIndex + 1,
                    'file_count' => $uploadFileCount,
                    'uploaded_files_count' => count($uploadedPaths),
                    'uploaded_bytes' => $uploadedBytesBeforeFile,
                    'total_bytes' => $totalUploadBytes,
                    'file_uploaded_bytes' => 0,
                    'file_size_bytes' => $fileSizeBytes,
                    'speed_bytes_per_second' => 0,
                    'eta_seconds' => null,
                    'progress' => $totalUploadBytes > 0 ? $uploadedBytesBeforeFile / $totalUploadBytes : 0.0,
                ], true);

                $uploadOk = $provider->uploadLocalFile(
                    $preparedFilePath,
                    $remotePath,
                    function (int $fileUploadedBytes, int $reportedFileSize, array $providerProgress = []) use (
                        $publishB2Progress,
                        $planIndex,
                        $uploadFileCount,
                        $preparedFilePath,
                        $remotePath,
                        $uploadedPaths,
                        $uploadedBytesBeforeFile,
                        $totalUploadBytes,
                        $fileSizeBytes,
                        $fileStartedAt
                    ): void {
                        $fileTotal = max($fileSizeBytes, $reportedFileSize, 0);
                        $fileUploaded = max(0, min($fileUploadedBytes, $fileTotal > 0 ? $fileTotal : $fileUploadedBytes));
                        $uploadedBytes = max(0, min($totalUploadBytes, $uploadedBytesBeforeFile + $fileUploaded));
                        $elapsed = max(0.001, microtime(true) - $fileStartedAt);
                        $speed = $fileUploaded > 0 ? (int) floor($fileUploaded / $elapsed) : 0;
                        $remainingBytes = max(0, $totalUploadBytes - $uploadedBytes);
                        $etaSeconds = $speed > 0 ? (int) ceil($remainingBytes / $speed) : null;

                        $publishB2Progress([
                            'phase' => 'uploading',
                            'label' => 'Enviando para B2',
                            'current_file' => basename($preparedFilePath),
                            'current_remote_path' => $remotePath,
                            'file_index' => $planIndex + 1,
                            'file_count' => $uploadFileCount,
                            'uploaded_files_count' => count($uploadedPaths),
                            'uploaded_bytes' => $uploadedBytes,
                            'total_bytes' => $totalUploadBytes,
                            'file_uploaded_bytes' => $fileUploaded,
                            'file_size_bytes' => $fileTotal,
                            'speed_bytes_per_second' => $speed,
                            'eta_seconds' => $etaSeconds,
                            'provider' => $providerProgress,
                            'progress' => $totalUploadBytes > 0 ? $uploadedBytes / $totalUploadBytes : 0.0,
                        ]);
                    }
                );

                if (!$uploadOk) {
                    throw new \RuntimeException("Falha upload B2: {$remotePath}");
                }

                $fileMeta = $provider->getFileMeta($user, $remotePath);
                $sizeBytes = $fileMeta ? $fileMeta->size : (int) @filesize($preparedFilePath);

                $uploadedPaths[] = $remotePath;
                $fileManifest[] = [
                    'type'         => $kind,
                    'base_titleid' => $baseTitleId,
                    'program_id'   => $programId,
                    'version_int'  => $versionInt,
                    'b2_path'      => $remotePath,
                    'filename'     => basename($remotePath),
                    'size_bytes'   => $sizeBytes,
                ];

                $uploadedBytesBeforeFile += max(0, $fileSizeBytes);
                $progressAfterFile = $totalUploadBytes > 0 ? min(1.0, $uploadedBytesBeforeFile / $totalUploadBytes) : 1.0;
                $torrent->update([
                    'status' => Torrent::STATUS_UPLOADING,
                    'upload_progress' => $progressAfterFile,
                    'uploaded_files' => array_values($uploadedPaths),
                ]);
                $publishB2Progress([
                    'phase' => 'uploading',
                    'label' => 'Arquivo enviado',
                    'current_file' => basename($preparedFilePath),
                    'current_remote_path' => $remotePath,
                    'file_index' => $planIndex + 1,
                    'file_count' => $uploadFileCount,
                    'uploaded_files_count' => count($uploadedPaths),
                    'uploaded_bytes' => $uploadedBytesBeforeFile,
                    'total_bytes' => $totalUploadBytes,
                    'file_uploaded_bytes' => $fileSizeBytes,
                    'file_size_bytes' => $fileSizeBytes,
                    'speed_bytes_per_second' => 0,
                    'eta_seconds' => null,
                    'progress' => $progressAfterFile,
                ], true);

                if ($fileMeta) {
                    $handler->persistKnownMetadata(
                        [
                            'type' => $plan['type'],
                            'self_titleid' => $plan['program_id'],
                            'base_titleid' => $plan['base_titleid'],
                            'version' => $plan['version_int'],
                            'source' => 'torrent',
                            'console' => 'Switch',
                        ],
                        $fileMeta,
                        $user,
                        'b2',
                        $fileMeta->parentId,
                        autoChunk: false // torrent chunka via ChunkTorrentFilesJob (com progresso)
                    );
                }
            }

            if (empty($fileManifest)) {
                throw new \RuntimeException('Nenhum arquivo válido foi enviado para o catálogo (metadata não detectada ou arquivos ignorados).');
            }

            $publishB2Progress([
                'phase' => 'library_sync',
                'label' => 'Sincronizando biblioteca',
                'current_file' => null,
                'current_remote_path' => null,
                'file_index' => $uploadFileCount,
                'file_count' => $uploadFileCount,
                'uploaded_files_count' => count($uploadedPaths),
                'uploaded_bytes' => $totalUploadBytes,
                'total_bytes' => $totalUploadBytes,
                'file_uploaded_bytes' => 0,
                'file_size_bytes' => 0,
                'speed_bytes_per_second' => 0,
                'eta_seconds' => null,
                'progress' => 1.0,
            ], true);
            $torrent->setPhase(Torrent::PHASE_UPLOAD, Torrent::PHASE_OK, 100.0);
            $torrent->update(['status' => Torrent::STATUS_LIBRARY_SYNC, 'library_status' => Torrent::LIBRARY_STATUS_SYNCING]);
            $torrent->setPhase(Torrent::PHASE_LIBRARY, Torrent::PHASE_RUNNING, 0.0);
            $this->syncUploadedFilesToCommunityPremiumLibrary($fileManifest, $torrent);

            $torrent->update([
                'status' => Torrent::STATUS_UPLOADED,
                'progress' => 1.0,
                'download_progress' => 1.0,
                'upload_progress' => 1.0,
                'library_status' => Torrent::LIBRARY_STATUS_SYNCED,
                'uploaded_files' => array_values($uploadedPaths),
            ]);
            $torrent->setPhase(Torrent::PHASE_LIBRARY, Torrent::PHASE_OK, 100.0);
            $this->forgetB2Progress($torrent);

            // Auto-chunk v3: gera chunks + manifest + install.json para os NSPs
            // enviados (mantendo o NSP inteiro como fallback legado). Streaming do
            // CDN, sem re-download. Roda em job próprio para não segurar este worker.
            if ((bool) config('services.torrent.auto_chunk_v3', env('TORRENT_AUTO_CHUNK_V3', true))) {
                $chunkFiles = array_map(static fn (array $f) => [
                    'type'         => $f['type'],
                    'base_titleid' => $f['base_titleid'],
                    'program_id'   => $f['program_id'],
                    'b2_path'      => $f['b2_path'],
                    'size_bytes'   => $f['size_bytes'],
                ], $fileManifest);

                $torrent->forceFill(['chunk_status' => [
                    'state' => 'queued', 'total' => 0, 'done' => 0, 'failed' => 0,
                    'current' => null, 'updated_at' => now()->toIso8601String(),
                ]])->save();
                $torrent->setPhase(Torrent::PHASE_CHUNK, Torrent::PHASE_RUNNING, 0.0);

                ChunkTorrentFilesJob::dispatch($torrent->id, $chunkFiles)
                    ->onQueue((string) config('services.torrent.chunk_queue', env('TORRENT_CHUNK_QUEUE', 'default')));
            } else {
                $torrent->setPhase(Torrent::PHASE_CHUNK, Torrent::PHASE_SKIPPED, null, 'Auto-chunk desativado');
            }

            // Limpeza do qbit: quando o auto-chunk está LIGADO, a remoção acontece
            // no FIM do ChunkTorrentFilesJob (pós chunk+envio) — o chunk streama do
            // B2 e não precisa dos arquivos locais. Aqui só limpamos de imediato
            // quando NÃO há chunk job (auto-chunk desligado), senão os arquivos
            // ficariam órfãos em /home/qbittorrent.
            $autoChunk = (bool) config('services.torrent.auto_chunk_v3', env('TORRENT_AUTO_CHUNK_V3', true));
            $keepSeeding = (bool) config('services.torrent.keep_seeding', false);
            $removeFromQbit = (bool) env('TORRENT_REMOVE_FROM_QBIT_AFTER_UPLOAD', !$keepSeeding);
            if (!$autoChunk && !empty($torrent->hash) && $removeFromQbit) {
                $deleteFiles = (bool) env('TORRENT_DELETE_FILES_ON_QBIT_REMOVE', !$keepSeeding);
                $qbit->delete($torrent->hash, $deleteFiles);
            }

            Cache::forget('torrent:complete:queued:' . $this->torrentId);

        } catch (\Throwable $e) {
            $this->forgetB2Progress($torrent);
            $torrent->update([
                'status' => Torrent::STATUS_FAILED,
                'library_status' => Torrent::LIBRARY_STATUS_FAILED,
                'error' => $e->getMessage(),
            ]);
            // Aponta em qual fase o pipeline parou.
            $torrent->failRunningPhase($e->getMessage());

            Log::error('TorrentCompletedJob failed', [
                'torrent_id' => $torrent->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        } finally {
            ReconcileB2CatalogMirrorJob::dispatch('incremental')->onQueue('high');
            if (!$handedOffToChunkJob) {
                $this->safeDeletePath($tmpDir);
            }
            if (!$deferredForResources && !$handedOffToChunkJob) {
                $this->safeDeletePath($fullPath);
            }
        }
    }

    /** Finaliza um torrent publicado somente em v3, sem NSP inteiro no B2. */
    public function finalizeChunkedPublication(Torrent $torrent, array $fileManifest): void
    {
        $this->syncUploadedFilesToCommunityPremiumLibrary($fileManifest, $torrent);
        $paths = array_values(array_filter(array_map(
            static fn (array $entry): string => (string) ($entry['b2_path'] ?? ''),
            $fileManifest
        )));
        $torrent->update([
            'status' => Torrent::STATUS_UPLOADED,
            'progress' => 1.0,
            'download_progress' => 1.0,
            'upload_progress' => 1.0,
            'library_status' => Torrent::LIBRARY_STATUS_SYNCED,
            'uploaded_files' => $paths,
        ]);
        $torrent->setPhase(Torrent::PHASE_UPLOAD, Torrent::PHASE_OK, 100.0, 'Chunks publicados no B2');
        $torrent->setPhase(Torrent::PHASE_LIBRARY, Torrent::PHASE_OK, 100.0);
        $this->forgetB2Progress($torrent);
        Cache::forget('torrent:complete:queued:' . $torrent->id);
    }

    public function backoff(): int
    {
        return (int) env('TORRENT_RESOURCE_RETRY_SECONDS', 300);
    }

    public function failed(Throwable $e): void
    {
        Cache::forget('torrent:complete:queued:' . $this->torrentId);
    }

    // =========================
    // 🔥 PADRÃO IGUAL AO MM
    // =========================
    private function buildRemotePath(
        string $kind,
        string $baseTitleId,
        string $programId,
        int $versionInt,
        string $extension
    ): string {
        $ext = $extension ?: '.bin';

        if ($kind === 'base') {
            return "games/{$baseTitleId}/base/{$baseTitleId}{$ext}";
        }

        if ($kind === 'update') {
            return "games/{$baseTitleId}/updates/{$programId}/v{$versionInt}_{$programId}{$ext}";
        }

        return "games/{$baseTitleId}/dlcs/{$programId}/{$programId}{$ext}";
    }

    /**
     * Filename-only DLC inference is not reliable for every Switch title family.
     * Prefer existing catalog relationships, then the base/update found in the same bundle.
     */
    private function canonicalizeBaseTitleId(string $kind, string $baseTitleId, string $programId, ?string $packageBaseTitleId): string
    {
        $kind = strtolower(trim($kind));
        $baseTitleId = strtoupper(trim($baseTitleId));
        $programId = strtoupper(trim($programId));

        if ($kind === 'base') {
            return $this->isValidTitleId($programId) ? $programId : $baseTitleId;
        }

        if ($this->isValidTitleId($programId)) {
            $catalogBase = null;
            if ($kind === 'update') {
                $catalogBase = GameUpdate::query()
                    ->whereRaw('UPPER(TRIM(program_id)) = ?', [$programId])
                    ->value('base_title_id');
            } elseif ($kind === 'dlc') {
                $catalogBase = GameDlc::query()
                    ->whereRaw('UPPER(TRIM(program_id)) = ?', [$programId])
                    ->value('base_title_id');
            }

            $catalogBase = strtoupper(trim((string) $catalogBase));
            if ($this->isValidTitleId($catalogBase)) {
                return $catalogBase;
            }
        }

        $packageBaseTitleId = strtoupper(trim((string) $packageBaseTitleId));
        if ($this->isValidTitleId($packageBaseTitleId) && $this->looksRelatedTitleId($packageBaseTitleId, $programId)) {
            return $packageBaseTitleId;
        }

        return $baseTitleId;
    }

    /**
     * @param list<string> $finalFiles
     */
    private function resolvePackageBaseTitleId(array $finalFiles, GameFileHandler $handler): ?string
    {
        $scores = [];

        foreach ($finalFiles as $filePath) {
            $meta = $handler->resolveFromFilename(basename($filePath));
            $kind = strtolower((string) ($meta['type'] ?? ''));
            $selfTitleId = strtoupper(trim((string) ($meta['self_titleid'] ?? '')));
            $baseTitleId = strtoupper(trim((string) ($meta['base_titleid'] ?? '')));

            if ($kind === 'base' && $this->isValidTitleId($selfTitleId)) {
                $scores[$selfTitleId] = ($scores[$selfTitleId] ?? 0) + 4;
                continue;
            }

            if ($kind === 'update' && $this->isValidTitleId($baseTitleId)) {
                $scores[$baseTitleId] = ($scores[$baseTitleId] ?? 0) + 3;
                continue;
            }

            if ($kind === 'dlc' && $this->isValidTitleId($selfTitleId)) {
                $catalogBase = strtoupper(trim((string) GameDlc::query()
                    ->whereRaw('UPPER(TRIM(program_id)) = ?', [$selfTitleId])
                    ->value('base_title_id')));
                if ($this->isValidTitleId($catalogBase)) {
                    $scores[$catalogBase] = ($scores[$catalogBase] ?? 0) + 2;
                }
            }
        }

        if (empty($scores)) {
            return null;
        }

        arsort($scores);
        $best = (string) array_key_first($scores);

        return $this->isValidTitleId($best) ? $best : null;
    }

    private function looksRelatedTitleId(string $baseTitleId, string $programId): bool
    {
        return $this->isValidTitleId($baseTitleId)
            && $this->isValidTitleId($programId)
            && substr($baseTitleId, 0, 12) === substr($programId, 0, 12);
    }

    private function isValidTitleId(string $titleId): bool
    {
        return preg_match('/^[A-F0-9]{16}$/', strtoupper(trim($titleId))) === 1;
    }

    private function resolveTorrentPath(Torrent $torrent, string $downloadBase): string
    {
        $name = $torrent->name ?: $torrent->hash;
        $path = $downloadBase . DIRECTORY_SEPARATOR . $name;

        if (!file_exists($path)) {
            throw new \RuntimeException('Caminho do torrent não encontrado.');
        }

        return realpath($path);
    }

    private function extractRarsIfNeeded(string $fullPath, string $destination): void
    {
        if (is_file($fullPath) && pathinfo($fullPath, PATHINFO_EXTENSION) === 'rar') {
            (new Process(['unrar', 'x', '-o+', $fullPath, $destination]))->run();
        }
    }

    private function collectFinalFiles(string $fullPath, string $tmpDir): array
    {
        $files = [];
        $archiveRoot = $tmpDir . '/_archives';
        @mkdir($archiveRoot, 0755, true);

        if (is_file($fullPath)) {
            $this->collectGamePayloadFromPath($fullPath, $archiveRoot, $files, 0);
            return array_values(array_unique($files));
        }

        if (!is_dir($fullPath)) {
            return [];
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($fullPath, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $this->collectGamePayloadFromPath($file->getPathname(), $archiveRoot, $files, 0);
        }

        return array_values(array_unique($files));
    }

    private function collectGamePayloadFromPath(
        string $sourcePath,
        string $archiveRoot,
        array &$files,
        int $depth
    ): void {
        if (!is_file($sourcePath)) {
            return;
        }

        $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));

        if (in_array($ext, self::ALLOWED_FINAL_EXTENSIONS, true)) {
            // Usa o caminho original diretamente — sem copiar para tmp.
            // Arquivos do torrent ficam disponíveis até o qBit deletar (após upload).
            // Arquivos extraídos de arquivos já estão em $archiveRoot (dentro de $tmpDir).
            $files[] = $sourcePath;
            return;
        }

        if (!in_array($ext, self::ARCHIVE_EXTENSIONS, true) || $depth >= self::MAX_ARCHIVE_DEPTH) {
            return;
        }

        $dest = $archiveRoot . '/lvl' . $depth . '-' . substr(md5($sourcePath . '|' . (string) (@filesize($sourcePath) ?: 0)), 0, 14);
        @mkdir($dest, 0755, true);

        if (!$this->extractArchive($sourcePath, $dest, $ext)) {
            return;
        }

        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dest, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $nested) {
            if (!$nested->isFile()) {
                continue;
            }
            $this->collectGamePayloadFromPath($nested->getPathname(), $archiveRoot, $files, $depth + 1);
        }
    }

    private function extractArchive(string $archivePath, string $destination, string $ext): bool
    {
        try {
            if ($ext === 'zip') {
                if (!class_exists(\ZipArchive::class)) {
                    return false;
                }
                $zip = new \ZipArchive();
                if ($zip->open($archivePath) !== true) {
                    return false;
                }
                $ok = $zip->extractTo($destination);
                $zip->close();
                return (bool) $ok;
            }

            if ($ext === 'rar') {
                $p = new Process(['unrar', 'x', '-y', '-o+', $archivePath, $destination]);
                $p->setTimeout(0);
                $p->run();
                return $p->isSuccessful();
            }

            if ($ext === '7z') {
                $p = new Process(['7z', 'x', '-y', '-o' . $destination, $archivePath]);
                $p->setTimeout(0);
                $p->run();
                return $p->isSuccessful();
            }
        } catch (\Throwable $e) {
            return false;
        }

        return false;
    }

    private function resolveDuplicatePolicy(): string
    {
        $raw = strtolower(trim((string) Setting::get('torrent_duplicate_action', 'skip')));
        return in_array($raw, ['ask', 'skip', 'overwrite'], true) ? $raw : 'skip';
    }

    private function shouldUploadToB2(
        B2StorageProvider $provider,
        User $user,
        string $remotePath,
        string $localPath,
        string $duplicatePolicy
    ): bool {
        if (!$provider->fileExists($user, $remotePath)) {
            if ($this->hasEquivalentVariantOnB2($provider, $user, $remotePath)) {
                if ($duplicatePolicy === 'overwrite') {
                    return true;
                }

                if ($duplicatePolicy === 'skip') {
                    Log::info('Torrent equivalent variant already exists on B2; skipping upload', [
                        'remote_path' => $remotePath,
                    ]);
                    return false;
                }

                throw new \RuntimeException(
                    "Arquivo equivalente já existe no B2 para: {$remotePath}. Defina setting 'torrent_duplicate_action' para 'skip' ou 'overwrite'."
                );
            }

            return true;
        }

        $localSize = (int) (@filesize($localPath) ?: 0);
        $remoteSize = 0;
        try {
            $remoteMeta = $provider->getFileMeta($user, $remotePath);
            $remoteSize = (int) ($remoteMeta?->size ?? 0);
        } catch (\Throwable $e) {
            $remoteSize = 0;
        }

        $isSamePayload = $localSize > 0 && $remoteSize > 0 && $localSize === $remoteSize;
        if (!$isSamePayload) {
            return true;
        }

        if ($duplicatePolicy === 'overwrite') {
            Log::info('Torrent duplicate detected; overwriting on B2', [
                'remote_path' => $remotePath,
                'size' => $localSize,
            ]);
            return true;
        }

        if ($duplicatePolicy === 'skip') {
            Log::info('Torrent duplicate detected; skipping upload on B2', [
                'remote_path' => $remotePath,
                'size' => $localSize,
            ]);
            return false;
        }

        throw new \RuntimeException(
            "Arquivo já existe no B2: {$remotePath}. Defina setting 'torrent_duplicate_action' para 'skip' ou 'overwrite'."
        );
    }

    private function hasEquivalentVariantOnB2(B2StorageProvider $provider, User $user, string $remotePath): bool
    {
        $path = trim($remotePath);
        if ($path === '') {
            return false;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, ['nsp', 'nsz', 'xci', 'xcz'], true)) {
            return false;
        }

        $withoutExt = preg_replace('/\.[^.]+$/', '', $path) ?? $path;
        $variants = match ($ext) {
            'nsp', 'nsz' => [$withoutExt . '.nsp', $withoutExt . '.nsz'],
            'xci', 'xcz' => [$withoutExt . '.xci', $withoutExt . '.xcz'],
            default => [$path],
        };

        foreach (array_unique($variants) as $candidate) {
            if ($candidate === $path) {
                continue;
            }
            if ($provider->fileExists($user, $candidate)) {
                return true;
            }
        }

        return false;
    }

    private function prepareUploadableFile(string $sourcePath, string $tmpDir): string
    {
        $this->ensureNszKeysAvailable();

        $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
        if ($ext === 'xci') {
            return $this->convertXciToNsp($sourcePath, $tmpDir);
        }

        if (!in_array($ext, ['nsz', 'xcz'], true)) {
            return $sourcePath;
        }

        $outputDir = $tmpDir . '/decompressed';
        if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true) && !is_dir($outputDir)) {
            throw new \RuntimeException('Falha ao preparar diretório para descompactação NSZ/XCZ.');
        }

        $process = new Process(['nsz', '-D', '-o', $outputDir, $sourcePath]);
        $process->setTimeout(0);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new \RuntimeException(
                'Falha ao descompactar NSZ/XCZ com nsz: ' . trim($process->getErrorOutput() . ' ' . $process->getOutput())
            );
        }

        $candidates = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($outputDir));
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            $outExt = strtolower($f->getExtension());
            if (in_array($outExt, ['nsp', 'xci'], true)) {
                $candidates[] = $f->getPathname();
            }
        }

        if ($candidates === []) {
            throw new \RuntimeException('NSZ/XCZ descompactado sem gerar arquivo NSP/XCI.');
        }

        usort($candidates, static fn (string $a, string $b): int => ((int) @filesize($b)) <=> ((int) @filesize($a)));
        $best = $candidates[0];
        $bestExt = strtolower((string) pathinfo($best, PATHINFO_EXTENSION));

        if ($bestExt === 'xci') {
            return $this->convertXciToNsp($best, $tmpDir);
        }

        return $best;
    }

    private function convertXciToNsp(string $xciPath, string $tmpDir): string
    {
        $this->ensureNszKeysAvailable();

        $workRoot = $tmpDir . '/xci_to_nsp';
        $extractDir = $workRoot . '/extract';
        $outputDir = $workRoot . '/out';
        $targetNsp = $outputDir . '/' . pathinfo($xciPath, PATHINFO_FILENAME) . '.nsp';

        foreach ([$extractDir, $outputDir] as $dir) {
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new \RuntimeException('Falha ao preparar diretório para conversão XCI -> NSP.');
            }
        }

        // 1) Extrai conteúdo do XCI para pasta intermediária.
        $extract = new Process(['nsz', '--extract', '-o', $extractDir, $xciPath]);
        $extract->setTimeout(0);
        $extract->run();
        if (!$extract->isSuccessful()) {
            throw new \RuntimeException(
                'Falha na extração XCI com nsz: ' . trim($extract->getErrorOutput() . ' ' . $extract->getOutput())
            );
        }

        // 2) Reempacota como NSP.
        $create = new Process(['nsz', '--create', $targetNsp, $extractDir]);
        $create->setTimeout(0);
        $create->run();
        if (!$create->isSuccessful()) {
            throw new \RuntimeException(
                'Falha ao criar NSP com nsz: ' . trim($create->getErrorOutput() . ' ' . $create->getOutput())
            );
        }

        if (!is_file($targetNsp) || (int) @filesize($targetNsp) <= 0) {
            throw new \RuntimeException('Conversão XCI -> NSP concluída sem gerar arquivo .nsp válido.');
        }

        Log::info('XCI converted to NSP with nsz pipeline', [
            'source' => $xciPath,
            'target' => $targetNsp,
        ]);

        return $targetNsp;
    }

    private function ensureNszKeysAvailable(): void
    {
        // Fonte real das chaves: repo root (base_path('prod.keys')); fallback
        // pro caminho legado app/Nintendo/prod.keys por compatibilidade.
        $source = null;
        foreach ([base_path('prod.keys'), app_path('Nintendo/prod.keys')] as $cand) {
            if (is_file($cand) && filesize($cand) > 0) {
                $source = $cand;
                break;
            }
        }
        if ($source === null) {
            Log::warning('ensureNszKeysAvailable: prod.keys não encontrado (nsz vai falhar em NSZ/XCZ)');
            return;
        }

        // O nsz procura em ~/.switch/prod.keys. Cobre o HOME atual + os homes
        // prováveis do worker (root / www-data / qbittorrent) + base_path('../').
        $homes = array_values(array_unique(array_filter([
            getenv('HOME') ?: null,
            base_path('..'),
            '/root',
            '/var/www',
            '/home/qbittorrent',
        ])));
        foreach ($homes as $home) {
            $dir = rtrim((string) $home, '/') . '/.switch';
            $target = $dir . '/prod.keys';
            if (is_file($target) && filesize($target) > 0) {
                continue;
            }
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                continue;
            }
            @copy($source, $target);
        }
    }

    private function resolveGameTitle(string $baseTitleId, string $fallback): string
    {
        if (filled($fallback) && !$this->isTitleIdPlaceholder($fallback)) {
            return $fallback;
        }

        try {
            $results = app(LibnxEshopLookupService::class)->search($baseTitleId);
            $eshopTitle = $results[0]['title'] ?? null;
            if (filled($eshopTitle) && !$this->isTitleIdPlaceholder($eshopTitle)) {
                return (string) $eshopTitle;
            }
        } catch (\Throwable $e) {
            Log::warning('eShop lookup failed for TitleID', ['titleid' => $baseTitleId, 'error' => $e->getMessage()]);
        }

        return filled($fallback) ? $fallback : $baseTitleId;
    }

    private function resourceGuardAllowsWork(
        TorrentResourceGuard $resourceGuard,
        Torrent $torrent,
        array $paths,
        int $additionalBytes = 0
    ): bool {
        $guard = $resourceGuard->check($paths, $additionalBytes);
        if (($guard['ok'] ?? false) === true) {
            return true;
        }

        $reason = (string) ($guard['reason'] ?? 'Aguardando recursos para processar torrent.');
        $this->forgetB2Progress($torrent);
        // Adiado (não é erro): volta pra fila sem gravar `error`, e a fase em
        // andamento fica 'deferred' — o painel mostra "aguardando recursos".
        $torrent->update([
            'status' => Torrent::STATUS_COMPLETED,
            'download_progress' => 1.0,
            'library_status' => Torrent::LIBRARY_STATUS_PENDING,
            'error' => null,
        ]);
        $torrent->setPhase(Torrent::PHASE_DOWNLOAD, Torrent::PHASE_OK, 100.0);
        $torrent->deferRunningPhase($reason);

        Log::info('TorrentCompletedJob deferred by resource guard', [
            'torrent_id' => $torrent->id,
            'reason' => $reason,
            'additional_bytes' => $additionalBytes,
        ]);

        return false;
    }

    private function estimateArchiveWorkingBytes(string $path, TorrentResourceGuard $resourceGuard): int
    {
        $archiveBytes = 0;
        foreach ($this->archiveCandidates($path) as $candidate) {
            $archiveBytes += max(0, (int) (@filesize($candidate) ?: 0));
        }

        return (int) ceil($archiveBytes * $resourceGuard->workingDiskMultiplier());
    }

    /**
     * @return list<string>
     */
    private function archiveCandidates(string $path): array
    {
        if (is_file($path)) {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            return in_array($ext, self::ARCHIVE_EXTENSIONS, true) ? [$path] : [];
        }

        if (!is_dir($path)) {
            return [];
        }

        $candidates = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }

            $ext = strtolower($file->getExtension());
            if (in_array($ext, self::ARCHIVE_EXTENSIONS, true)) {
                $candidates[] = $file->getPathname();
            }
        }

        return $candidates;
    }

    private function estimateConversionWorkingBytes(string $path, TorrentResourceGuard $resourceGuard): int
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, ['nsz', 'xcz', 'xci'], true)) {
            return 0;
        }

        $size = max(0, (int) (@filesize($path) ?: 0));

        return (int) ceil($size * $resourceGuard->workingDiskMultiplier());
    }

    private function hasNewerB2Update(string $baseTitleId, string $programId, int $versionInt): bool
    {
        $baseTitleId = strtoupper(trim($baseTitleId));
        $programId = strtoupper(trim($programId));
        if ($baseTitleId === '' || $programId === '') {
            return false;
        }

        return GameUpdate::query()
            ->whereRaw('UPPER(TRIM(base_title_id)) = ?', [$baseTitleId])
            ->whereRaw('UPPER(TRIM(program_id)) = ?', [$programId])
            ->where('storage_provider', 'b2')
            ->where('version_int', '>', max(0, $versionInt))
            ->exists();
    }

    /**
     * @param list<array{type:string,base_titleid:string,program_id:string,version_int:int,b2_path:string,filename:string,size_bytes:int}> $fileManifest
     */
    private function syncUploadedFilesToCommunityPremiumLibrary(array $fileManifest, Torrent $torrent): void
    {
        $ownerUser = nps_resolve_backend_owner_user([], false);
        if (!$ownerUser) {
            throw new \RuntimeException('Nenhum usuário disponível para persistir a biblioteca do torrent.');
        }
        $communityUserId = (int) $ownerUser->id;
        $fallbackTitle = $this->normalizeTorrentDisplayTitle((string) $torrent->name);

        foreach ($fileManifest as $entry) {
            $kind        = (string) ($entry['type'] ?? 'base');
            $baseTitleId = strtoupper((string) ($entry['base_titleid'] ?? ''));
            $programId   = strtoupper((string) ($entry['program_id'] ?? $baseTitleId));
            $versionInt  = (int) ($entry['version_int'] ?? 0);
            $b2Path      = (string) ($entry['b2_path'] ?? '');
            $filename    = (string) ($entry['filename'] ?? basename($b2Path));
            $sizeBytes   = (int) ($entry['size_bytes'] ?? 0);

            if ($baseTitleId === '' || $b2Path === '') {
                continue;
            }

            $gameTitle = $this->resolveGameTitle($baseTitleId, $fallbackTitle);

            // Upsert do registro base do jogo (sempre necessário, independente do tipo de arquivo)
            $game = Game::query()->firstOrNew(['titleid' => $baseTitleId]);
            if (!filled($game->title) || $this->isTitleIdPlaceholder($game->title)) {
                $game->title = $gameTitle;
            }
            $game->status           = 'active';
            $game->storage_provider = 'b2';
            $game->shared           = 1;
            $game->console          = $game->console ?: 'Switch';
            $game->console_slug     = $game->console_slug ?: 'switch';
            $game->user_id          = $game->user_id ?: $communityUserId;

            if ($kind === 'base') {
                // Preenche campos de arquivo no registro base somente para o arquivo base
                if (empty($game->url)) {
                    $game->url      = $b2Path;
                    $game->filename = $filename;
                }
                if (empty($game->drive_file_id)) {
                    $game->drive_file_id = $b2Path;
                }
                if (empty($game->fileSize) && $sizeBytes > 0) {
                    $game->fileSize = (string) $sizeBytes;
                }
            }

            $game->save();

            if ($kind === 'update') {
                GameUpdate::query()->updateOrCreate(
                    [
                        'base_title_id' => $baseTitleId,
                        'program_id'    => $programId,
                        'version_int'   => $versionInt,
                    ],
                    [
                        'version'          => 'v' . $versionInt,
                        'filename'         => $filename,
                        'url'              => $b2Path,
                        'storage_provider' => 'b2',
                        'size_bytes'       => $sizeBytes,
                    ]
                );
                $this->pruneNonLatestB2Updates(
                    app(B2StorageProvider::class),
                    $ownerUser,
                    $baseTitleId,
                    $programId,
                    $versionInt,
                    $b2Path
                );
            }

            if ($kind === 'dlc') {
                GameDlc::query()->updateOrCreate(
                    [
                        'base_title_id' => $baseTitleId,
                        'program_id'    => $programId,
                    ],
                    [
                        'name'             => $gameTitle ?: $programId,
                        'filename'         => $filename,
                        'url'              => $b2Path,
                        'storage_provider' => 'b2',
                        'size_bytes'       => $sizeBytes,
                    ]
                );
            }

            Log::info('TorrentCompletedJob: arquivo publicado no catálogo', [
                'type'         => $kind,
                'base_titleid' => $baseTitleId,
                'program_id'   => $programId,
                'version_int'  => $versionInt,
                'b2_path'      => $b2Path,
                'filename'     => $filename,
                'size_bytes'   => $sizeBytes,
            ]);
        }
    }

    private function pruneNonLatestB2Updates(
        B2StorageProvider $provider,
        User $user,
        string $baseTitleId,
        string $programId,
        int $currentVersionInt,
        string $currentB2Path
    ): void {
        $baseTitleId = strtoupper(trim($baseTitleId));
        $programId = strtoupper(trim($programId));
        $currentB2Path = $this->normalizeB2ObjectPath($currentB2Path);

        if ($baseTitleId === '' || $programId === '' || $currentB2Path === '') {
            return;
        }

        $updates = GameUpdate::query()
            ->whereRaw('UPPER(TRIM(base_title_id)) = ?', [$baseTitleId])
            ->whereRaw('UPPER(TRIM(program_id)) = ?', [$programId])
            ->where('storage_provider', 'b2')
            ->orderByDesc('version_int')
            ->orderByDesc('id')
            ->get();

        if ($updates->count() <= 1) {
            return;
        }

        $latestVersionInt = (int) $updates->max('version_int');
        $keeper = $updates->first(function (GameUpdate $update) use ($latestVersionInt, $currentVersionInt, $currentB2Path): bool {
            return (int) $update->version_int === $latestVersionInt
                && (int) $update->version_int === $currentVersionInt
                && $this->normalizeB2ObjectPath((string) ($update->url ?? '')) === $currentB2Path;
        });

        if (!$keeper) {
            $keeper = $updates->first(fn (GameUpdate $update): bool => (int) $update->version_int === $latestVersionInt);
        }

        if (!$keeper) {
            return;
        }

        $keeperId = (int) $keeper->id;
        $keeperPath = $this->normalizeB2ObjectPath((string) ($keeper->url ?? ''));

        foreach ($updates as $update) {
            /** @var GameUpdate $update */
            if ((int) $update->id === $keeperId) {
                continue;
            }

            $oldPath = $this->normalizeB2ObjectPath((string) ($update->url ?? ''));
            $deletedObject = false;

            if ($oldPath !== '' && $oldPath !== $keeperPath) {
                if (!$this->isSafeB2UpdateObjectPath($oldPath, $baseTitleId, $programId)) {
                    Log::warning('TorrentCompletedJob: non-latest B2 update has unexpected path; keeping row', [
                        'update_id' => $update->id,
                        'base_titleid' => $baseTitleId,
                        'program_id' => $programId,
                        'version_int' => (int) $update->version_int,
                        'path' => $oldPath,
                    ]);
                    continue;
                }

                try {
                    if ($provider->fileExists($user, $oldPath)) {
                        $deletedObject = $provider->deleteFile($oldPath);
                    } else {
                        $deletedObject = true;
                    }
                } catch (\Throwable $e) {
                    Log::warning('TorrentCompletedJob: failed pruning non-latest B2 update object', [
                        'update_id' => $update->id,
                        'base_titleid' => $baseTitleId,
                        'program_id' => $programId,
                        'version_int' => (int) $update->version_int,
                        'path' => $oldPath,
                        'error' => $e->getMessage(),
                    ]);
                    continue;
                }
            } else {
                $deletedObject = true;
            }

            if (!$deletedObject) {
                Log::warning('TorrentCompletedJob: B2 delete returned false for non-latest update', [
                    'update_id' => $update->id,
                    'base_titleid' => $baseTitleId,
                    'program_id' => $programId,
                    'version_int' => (int) $update->version_int,
                    'path' => $oldPath,
                ]);
                continue;
            }

            $oldVersionInt = (int) $update->version_int;
            $update->delete();

            Log::info('TorrentCompletedJob: pruned non-latest B2 update', [
                'base_titleid' => $baseTitleId,
                'program_id' => $programId,
                'old_version_int' => $oldVersionInt,
                'kept_version_int' => (int) $keeper->version_int,
                'old_path' => $oldPath,
                'kept_path' => $keeperPath,
            ]);
        }
    }

    private function normalizeB2ObjectPath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '';
        }

        if (filter_var($path, FILTER_VALIDATE_URL) !== false) {
            $path = (string) parse_url($path, PHP_URL_PATH);
        }

        $path = rawurldecode(trim(str_replace('\\', '/', $path), '/'));
        $path = preg_replace('#/+#', '/', $path) ?? $path;

        foreach (['file/npshop/', 'npshop/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $path = substr($path, strlen($prefix));
            }
        }

        return ltrim($path, '/');
    }

    private function isSafeB2UpdateObjectPath(string $path, string $baseTitleId, string $programId): bool
    {
        return (bool) preg_match(
            '#^games/' . preg_quote($baseTitleId, '#') . '/updates/' . preg_quote($programId, '#') . '/[^/]+$#i',
            $path
        );
    }

    private function extractVersionFromFilename(string $filename): int
    {
        // Tenta [v131072] ou (v131072)
        if (preg_match('/[\[\(]v?(\d{1,10})[\]\)]/i', $filename, $m)) {
            return (int) $m[1];
        }
        // Tenta _v131072_ ou v131072_ (sem colchetes, após separador)
        if (preg_match('/(?:^|[^A-Za-z0-9])v(\d{1,10})(?=[^0-9]|$)/i', $filename, $m)) {
            return (int) $m[1];
        }
        return 0;
    }

    private function isTitleIdPlaceholder(string $title): bool
    {
        return (bool) preg_match('/^[0-9A-F]{16}$/i', trim($title));
    }

    private function normalizeTorrentDisplayTitle(string $raw): string
    {
        $title = trim($raw);
        if ($title === '') {
            return '';
        }

        $title = preg_replace('/\[[^\]]*\]/', '', $title) ?? $title;
        $title = preg_replace('/\([^\)]*\)/', '', $title) ?? $title;
        $title = preg_replace('/\s+/', ' ', $title) ?? $title;

        return trim($title);
    }

    private function b2ProgressCacheKey(int $torrentId): string
    {
        return "torrent:b2-progress:{$torrentId}";
    }

    private function rememberB2Progress(Torrent $torrent, array $payload): void
    {
        Cache::put(
            $this->b2ProgressCacheKey((int) $torrent->id),
            $payload,
            now()->addHours(6)
        );
    }

    private function forgetB2Progress(Torrent $torrent): void
    {
        Cache::forget($this->b2ProgressCacheKey((int) $torrent->id));
    }

    private function safeDeletePath(?string $path): void
    {
        if (!$path) return;

        if (is_file($path)) {
            @unlink($path);
            return;
        }

        if (is_dir($path)) {
            if (!File::deleteDirectory($path)) {
                Log::warning('Failed to delete temporary torrent directory', ['path' => $path]);
            }
        }
    }

    private function cleanupStaleTempDirs(): void
    {
        $root = storage_path('app/tmp_torrents');
        if (!is_dir($root)) {
            return;
        }

        $threshold = now()->subHours(6)->getTimestamp();
        foreach (glob($root . '/torrent_*') ?: [] as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $mtime = @filemtime($dir);
            if ($mtime === false || $mtime >= $threshold) {
                continue;
            }
            File::deleteDirectory($dir);
        }
    }
}
