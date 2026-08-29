<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\Torrents\AddMagnetJob;
use App\Jobs\Torrents\AddTorrentJob;
use App\Jobs\Torrents\MonitorTorrentsJob;
use App\Jobs\Torrents\TorrentCompletedJob;
use App\Models\Game;
use App\Models\GameRequest;
use App\Models\Torrent;
use App\Services\Torrent\QbitClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TorrentController extends Controller
{
    public function index(Request $request)
    {
        $showArchived = $request->boolean('archived');
        $torrents = Torrent::query()
            ->when($showArchived, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->latest()
            ->paginate(30)
            ->withQueryString();
        $completedCount = Torrent::query()
            ->whereNull('archived_at')
            ->where('status', Torrent::STATUS_UPLOADED)
            ->count();
        $archivedCount = Torrent::query()
            ->whereNotNull('archived_at')
            ->count();
        $openGameRequests = GameRequest::query()
            ->with(['user:id,name,email'])
            ->where('status', '!=', 'completed')
            ->latest('id')
            ->limit(8)
            ->get();

        return view('admin.torrents.index', compact(
            'torrents',
            'openGameRequests',
            'showArchived',
            'completedCount',
            'archivedCount'
        ));
    }

    public function feed(Request $request)
    {
        $showArchived = $request->boolean('archived');
        $liveByHash = [];
        $liveByName = [];
        $liveByNormalized = [];
        $qbitItems = [];
        $qbit = null;

        try {
            $qbit = app(QbitClient::class);
            $qbitItems = $qbit->listByCategory();
            foreach ($qbitItems as $item) {
                $hash = strtolower(trim((string) ($item['hash'] ?? '')));
                $name = trim((string) ($item['name'] ?? ''));
                $normalized = $this->normalizeTorrentName($name);

                if ($hash !== '') {
                    $liveByHash[$hash] = $item;
                }
                if ($name !== '') {
                    $liveByName[$name][] = $item;
                }
                if ($normalized !== '') {
                    $liveByNormalized[$normalized][] = $item;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Torrent feed could not fetch qBittorrent live info', [
                'error' => $e->getMessage(),
            ]);
        }

        $torrents = Torrent::query()
            ->when($showArchived, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
            ->latest()
            ->limit(50)
            ->get([
                'id',
                'name',
                'hash',
                'source_type',
                'status',
                'progress',
                'download_progress',
                'upload_progress',
                'library_status',
                'uploaded_files',
                'chunk_status',
                'phases',
                'error',
                'updated_at',
                'archived_at',
            ]);

        return response()->json([
            'items' => $torrents->map(function (Torrent $torrent) use ($liveByHash, $liveByName, $liveByNormalized, $qbitItems, $qbit) {
                $live = $this->resolveLiveItem($torrent, $liveByHash, $liveByName, $liveByNormalized, $qbitItems);
                $downloadProgressRaw = $live['progress'] ?? $torrent->download_progress ?? $torrent->progress;
                $downloadProgress = (float) $downloadProgressRaw;
                if ($downloadProgress > 1.0 && $downloadProgress <= 100.0) {
                    $downloadProgress /= 100.0;
                }
                $downloadProgress = max(0.0, min($downloadProgress, 1.0));

                $uploadProgress = max(0.0, min((float) ($torrent->upload_progress ?? 0), 1.0));
                $b2Progress = $this->resolveB2Progress($torrent);
                if ($b2Progress !== null) {
                    $uploadProgress = max($uploadProgress, max(0.0, min((float) ($b2Progress['progress'] ?? 0), 1.0)));
                }
                // Progresso geral deve ser intuitivo para o operador:
                // durante download segue o download real; durante upload segue upload;
                // sincronização de biblioteca e concluído ficam em 100%.
                $overallProgress = match ($torrent->status) {
                    Torrent::STATUS_QUEUED => 0.0,
                    Torrent::STATUS_DOWNLOADING => $downloadProgress,
                    Torrent::STATUS_COMPLETED, Torrent::STATUS_PROCESSING => max($downloadProgress, 1.0),
                    Torrent::STATUS_UPLOADING => max($downloadProgress, $uploadProgress),
                    Torrent::STATUS_LIBRARY_SYNC, Torrent::STATUS_UPLOADED => 1.0,
                    default => max($downloadProgress, $uploadProgress),
                };
                $overallProgress = max(0.0, min($overallProgress, 1.0));

                $hasError = $torrent->status === Torrent::STATUS_FAILED || filled($torrent->error);
                $state = (string) ($live['state'] ?? '');
                $dlspeed = (int) ($live['dlspeed'] ?? 0);
                $upspeed = (int) ($live['upspeed'] ?? 0);
                $eta = (int) ($live['eta'] ?? -1);
                $downloaded = (int) ($live['downloaded'] ?? 0);
                $totalSize = (int) ($live['size'] ?? 0);
                $numSeeds = (int) ($live['num_seeds'] ?? 0);
                $numLeechs = (int) ($live['num_leechs'] ?? 0);
                $linkedGame = $this->resolveLinkedGame($torrent);
                $inLibrary = $linkedGame !== null && in_array($torrent->status, [
                    Torrent::STATUS_LIBRARY_SYNC,
                    Torrent::STATUS_UPLOADED,
                ], true);
                $isUploadingToB2 = in_array($torrent->status, [
                    Torrent::STATUS_UPLOADING,
                    Torrent::STATUS_LIBRARY_SYNC,
                ], true);
                $uiStaleMinutes = max(1, (int) env('TORRENT_UI_STALE_MINUTES', 10));
                $minutesSinceUpdate = $torrent->updated_at
                    ? (int) $torrent->updated_at->diffInMinutes(now())
                    : null;
                $isTrackedActive = in_array($torrent->status, [
                    Torrent::STATUS_QUEUED,
                    Torrent::STATUS_DOWNLOADING,
                    Torrent::STATUS_COMPLETED,
                    Torrent::STATUS_PROCESSING,
                    Torrent::STATUS_UPLOADING,
                    Torrent::STATUS_LIBRARY_SYNC,
                ], true);
                $isStale = $isTrackedActive
                    && $minutesSinceUpdate !== null
                    && $minutesSinceUpdate >= $uiStaleMinutes;
                $isQbitIdle = $torrent->status === Torrent::STATUS_DOWNLOADING
                    && $live !== null
                    && $downloadProgress < 1.0
                    && $dlspeed <= 0;
                $b2Waiting = $this->resolveB2WaitingState($torrent, $live, $isStale, $minutesSinceUpdate);
                $health = $this->resolveHealthState(
                    $torrent,
                    $live !== null,
                    $isStale,
                    $isQbitIdle,
                    $minutesSinceUpdate,
                    $b2Waiting
                );
                $downloadStage = $this->resolveDownloadStage($torrent, $live, $downloadProgress, $dlspeed, $eta);
                $b2Stage = $this->resolveB2Stage($torrent, $uploadProgress, $isStale, $b2Progress, $b2Waiting);
                $libraryStage = $this->resolveLibraryStage($torrent, $linkedGame);
                $chunkStage = $this->resolveChunkStage($torrent);
                $b2FileUploadedBytes = (int) ($b2Progress['file_uploaded_bytes'] ?? 0);
                $b2FileSizeBytes = (int) ($b2Progress['file_size_bytes'] ?? 0);
                $b2UploadedBytes = (int) ($b2Progress['uploaded_bytes'] ?? 0);
                $b2TotalBytes = (int) ($b2Progress['total_bytes'] ?? 0);
                $b2Speed = (int) ($b2Progress['speed_bytes_per_second'] ?? 0);
                $b2Eta = $b2Progress['eta_seconds'] ?? null;
                $b2FileProgress = $b2FileSizeBytes > 0 ? max(0.0, min(1.0, $b2FileUploadedBytes / $b2FileSizeBytes)) : null;
                $qbitSelection = $this->resolveQbitFileSelectionStats($qbit, $live);

                return [
                    'id' => $torrent->id,
                    'name' => $torrent->name,
                    'source_type' => $torrent->source_type,
                    'status' => $torrent->status,
                    'progress_percent' => number_format($overallProgress * 100, 2),
                    'download_progress_percent' => number_format($downloadProgress * 100, 2),
                    'upload_progress_percent' => number_format($uploadProgress * 100, 2),
                    'library_status' => $torrent->library_status ?? Torrent::LIBRARY_STATUS_PENDING,
                    'library_status_label' => $this->resolveLibraryStatusLabel((string) ($torrent->library_status ?? Torrent::LIBRARY_STATUS_PENDING)),
                    'phase_label' => $this->resolvePhaseLabel($torrent, $live),
                    'health_key' => $health['key'],
                    'health_label' => $health['label'],
                    'health_tone' => $health['tone'],
                    'health_detail' => $health['detail'],
                    'download_stage_label' => $downloadStage['label'],
                    'download_stage_tone' => $downloadStage['tone'],
                    'download_stage_detail' => $downloadStage['detail'],
                    'b2_stage_label' => $b2Stage['label'],
                    'b2_stage_tone' => $b2Stage['tone'],
                    'b2_stage_detail' => $b2Stage['detail'],
                    'b2_phase' => $b2Progress['phase'] ?? null,
                    'b2_current_file' => isset($b2Progress['current_file']) ? Str::limit((string) $b2Progress['current_file'], 96) : null,
                    'b2_current_remote_path' => isset($b2Progress['current_remote_path']) ? Str::limit((string) $b2Progress['current_remote_path'], 160) : null,
                    'b2_file_index' => (int) ($b2Progress['file_index'] ?? 0),
                    'b2_file_count' => (int) ($b2Progress['file_count'] ?? 0),
                    'b2_uploaded_bytes' => $b2UploadedBytes,
                    'b2_total_bytes' => $b2TotalBytes,
                    'b2_uploaded_human' => $b2Progress !== null ? $this->formatBytes($b2UploadedBytes) : null,
                    'b2_total_human' => $b2Progress !== null ? $this->formatBytes($b2TotalBytes) : null,
                    'b2_file_uploaded_human' => $b2Progress !== null ? $this->formatBytes($b2FileUploadedBytes) : null,
                    'b2_file_size_human' => $b2Progress !== null ? $this->formatBytes($b2FileSizeBytes) : null,
                    'b2_file_progress_percent' => $b2FileProgress !== null ? number_format($b2FileProgress * 100, 2) : null,
                    'b2_speed_human' => $b2Speed > 0 ? $this->formatSpeed($b2Speed) : null,
                    'b2_eta_human' => is_numeric($b2Eta) ? $this->formatEta((int) $b2Eta) : null,
                    'b2_progress_updated_at' => $b2Progress['updated_at'] ?? null,
                    'b2_progress_stale' => (bool) ($b2Progress['stale'] ?? false),
                    'b2_waiting' => $b2Waiting !== null,
                    'b2_waiting_label' => $b2Waiting['label'] ?? null,
                    'b2_waiting_tone' => $b2Waiting['tone'] ?? null,
                    'b2_waiting_detail' => $b2Waiting['detail'] ?? null,
                    'b2_waiting_payload_label' => $b2Waiting['payload_label'] ?? null,
                    'b2_waiting_qbit_label' => $b2Waiting['qbit_label'] ?? null,
                    'b2_waiting_next_step' => $b2Waiting['next_step'] ?? null,
                    'b2_waiting_save_path' => $b2Waiting['save_path'] ?? null,
                    'library_stage_label' => $libraryStage['label'],
                    'library_stage_tone' => $libraryStage['tone'],
                    'library_stage_detail' => $libraryStage['detail'],
                    'chunk_stage_label' => $chunkStage['label'],
                    'chunk_stage_tone' => $chunkStage['tone'],
                    'chunk_stage_detail' => $chunkStage['detail'],
                    'chunk_stage_percent' => $chunkStage['percent'],
                    'chunk_state' => $chunkStage['state'],
                    'phases' => $torrent->phases ?: null,
                    'stale_minutes' => $minutesSinceUpdate,
                    'is_uploading_to_b2' => $isUploadingToB2,
                    'b2_status_label' => $b2Stage['label'],
                    'in_library' => $inLibrary,
                    'library_game_title' => $linkedGame?->title,
                    'library_game_id' => $linkedGame?->id,
                    'library_game_details_url' => $linkedGame ? route('game.show', $linkedGame->id) : null,
                    'uploaded_files' => array_values(array_slice((array) ($torrent->uploaded_files ?? []), 0, 20)),
                    'uploaded_files_count' => count((array) ($torrent->uploaded_files ?? [])),
                    'error' => $torrent->error ? \Illuminate\Support\Str::limit($torrent->error, 180) : null,
                    'has_error' => $hasError,
                    'is_archived' => $torrent->archived_at !== null,
                    'can_archive' => $torrent->archived_at === null && $torrent->status === Torrent::STATUS_UPLOADED,
                    'can_restore' => $torrent->archived_at !== null,
                    'archived_at_human' => optional($torrent->archived_at)?->diffForHumans(),
                    'updated_at_human' => optional($torrent->updated_at)?->diffForHumans(),
                    'updated_at_iso' => optional($torrent->updated_at)?->toIso8601String(),
                    'live_found' => $live !== null,
                    'qbit_state' => $state !== '' ? $state : null,
                    'dlspeed' => $live !== null ? $dlspeed : 0,
                    'upspeed' => $live !== null ? $upspeed : 0,
                    'dlspeed_human' => $live !== null ? $this->formatSpeed($dlspeed) : null,
                    'upspeed_human' => $live !== null ? $this->formatSpeed($upspeed) : null,
                    'eta_human' => $live !== null ? $this->formatEta($eta) : null,
                    'downloaded_human' => $live !== null ? $this->formatBytes($downloaded) : null,
                    'total_size_human' => $live !== null ? $this->formatBytes($totalSize) : null,
                    'qbit_selected_downloaded_human' => $qbitSelection !== null ? $this->formatBytes((int) $qbitSelection['selected_downloaded_bytes']) : null,
                    'qbit_selected_total_human' => $qbitSelection !== null ? $this->formatBytes((int) $qbitSelection['selected_bytes']) : null,
                    'qbit_total_human' => $qbitSelection !== null ? $this->formatBytes((int) $qbitSelection['total_bytes']) : null,
                    'qbit_skipped_human' => $qbitSelection !== null ? $this->formatBytes((int) $qbitSelection['skipped_bytes']) : null,
                    'qbit_selected_files_count' => $qbitSelection['selected_count'] ?? null,
                    'qbit_skipped_files_count' => $qbitSelection['skipped_count'] ?? null,
                    'peers_summary' => $live !== null && ($numSeeds > 0 || $numLeechs > 0) ? "S:{$numSeeds} / L:{$numLeechs}" : null,
                    'failed_before_qbit' => $hasError
                        && $torrent->source_type === Torrent::SOURCE_FILE
                        && empty($torrent->hash)
                        && $downloadProgress <= 0,
                ];
            })->values(),
        ]);
    }

    private function resolvePhaseLabel(Torrent $torrent, ?array $live): string
    {
        if ($torrent->status === Torrent::STATUS_FAILED) {
            return 'Falhou';
        }

        if ($torrent->status === Torrent::STATUS_QUEUED) {
            return 'Na fila';
        }

        if ($torrent->status === Torrent::STATUS_DOWNLOADING) {
            $state = (string) ($live['state'] ?? '');
            return $state !== '' ? "Baixando ({$state})" : 'Baixando';
        }

        if ($torrent->status === Torrent::STATUS_COMPLETED) {
            return 'Download concluído';
        }

        if ($torrent->status === Torrent::STATUS_PROCESSING) {
            return 'Processando arquivo';
        }

        if ($torrent->status === Torrent::STATUS_UPLOADING) {
            return 'Enviando para B2';
        }

        if ($torrent->status === Torrent::STATUS_LIBRARY_SYNC) {
            return 'Sincronizando biblioteca';
        }

        if ($torrent->status === Torrent::STATUS_UPLOADED) {
            return 'Concluído na biblioteca';
        }

        return ucfirst(str_replace('_', ' ', (string) $torrent->status));
    }

    private function resolveLibraryStatusLabel(string $status): string
    {
        return match ($status) {
            Torrent::LIBRARY_STATUS_PENDING => 'Pendente',
            Torrent::LIBRARY_STATUS_SYNCING => 'Sincronizando',
            Torrent::LIBRARY_STATUS_SYNCED => 'Sincronizado',
            Torrent::LIBRARY_STATUS_FAILED => 'Falhou',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    private function resolveHealthState(
        Torrent $torrent,
        bool $liveFound,
        bool $isStale,
        bool $isQbitIdle,
        ?int $minutesSinceUpdate,
        ?array $b2Waiting = null
    ): array
    {
        if ($torrent->archived_at !== null) {
            return [
                'key' => 'archived',
                'label' => 'Arquivado',
                'tone' => 'muted',
                'detail' => 'fora do fluxo ativo',
            ];
        }

        if ($torrent->status === Torrent::STATUS_FAILED || filled($torrent->error)) {
            return [
                'key' => 'failed',
                'label' => 'Falhou',
                'tone' => 'danger',
                'detail' => $torrent->error ? Str::limit((string) $torrent->error, 80) : 'ver erro',
            ];
        }

        if ($torrent->status === Torrent::STATUS_UPLOADED) {
            return [
                'key' => 'done',
                'label' => 'Pronto',
                'tone' => 'success',
                'detail' => 'B2 e biblioteca ok',
            ];
        }

        // Pausado por recursos: alguma fase 'deferred' (ex.: disco baixo /
        // conversão pesada em andamento). Não é falha — retoma sozinho.
        if (in_array($torrent->status, [Torrent::STATUS_COMPLETED, Torrent::STATUS_PROCESSING], true)) {
            foreach ((array) ($torrent->phases ?? []) as $ph) {
                if (($ph['state'] ?? '') === 'deferred') {
                    return [
                        'key' => 'paused',
                        'label' => 'Pausado',
                        'tone' => 'warning',
                        'detail' => Str::limit((string) ($ph['message'] ?? 'aguardando recursos'), 70) . ' — retoma sozinho',
                    ];
                }
            }
        }

        if (!$liveFound && in_array($torrent->status, [Torrent::STATUS_QUEUED, Torrent::STATUS_DOWNLOADING], true)) {
            return [
                'key' => 'missing_qbit',
                'label' => 'Sem qBit',
                'tone' => 'warning',
                'detail' => 'não apareceu no qBittorrent',
            ];
        }

        if (in_array($torrent->status, [Torrent::STATUS_UPLOADING, Torrent::STATUS_LIBRARY_SYNC], true)) {
            return [
                'key' => $isStale ? 'b2_stale' : 'b2_active',
                'label' => $isStale ? 'B2 sem atualização' : 'B2 ativo',
                'tone' => $isStale ? 'warning' : 'info',
                'detail' => $isStale
                    ? 'sem progresso há ' . $this->formatMinutes($minutesSinceUpdate)
                    : 'publicação em andamento',
            ];
        }

        if ($isStale) {
            return [
                'key' => 'stalled',
                'label' => 'Parado',
                'tone' => 'warning',
                'detail' => 'sem atualização há ' . $this->formatMinutes($minutesSinceUpdate),
            ];
        }

        if ($isQbitIdle) {
            return [
                'key' => 'idle',
                'label' => 'Sem taxa',
                'tone' => 'warning',
                'detail' => 'conectado, mas sem download agora',
            ];
        }

        if (in_array($torrent->status, [Torrent::STATUS_COMPLETED, Torrent::STATUS_PROCESSING], true)) {
            return [
                'key' => 'waiting_b2',
                'label' => $b2Waiting['label'] ?? 'Aguardando B2',
                'tone' => $b2Waiting['tone'] ?? 'info',
                'detail' => $b2Waiting['detail'] ?? 'download já terminou',
            ];
        }

        return [
            'key' => 'active',
            'label' => 'Ativo',
            'tone' => 'primary',
            'detail' => $liveFound ? 'qBittorrent online' : 'em fila',
        ];
    }

    private function resolveDownloadStage(Torrent $torrent, ?array $live, float $downloadProgress, int $dlspeed, int $eta): array
    {
        if ($torrent->status === Torrent::STATUS_FAILED) {
            return ['label' => 'Falhou', 'tone' => 'danger', 'detail' => 'interrompido'];
        }

        if (in_array($torrent->status, [
            Torrent::STATUS_COMPLETED,
            Torrent::STATUS_PROCESSING,
            Torrent::STATUS_UPLOADING,
            Torrent::STATUS_LIBRARY_SYNC,
            Torrent::STATUS_UPLOADED,
        ], true)) {
            return ['label' => 'Concluído', 'tone' => 'success', 'detail' => '100% baixado'];
        }

        if ($torrent->status === Torrent::STATUS_QUEUED) {
            return [
                'label' => 'Na fila',
                'tone' => $live ? 'primary' : 'muted',
                'detail' => $live ? ($this->qbitStateLabel((string) ($live['state'] ?? '')) ?? 'qBit vinculado') : 'aguardando qBit',
            ];
        }

        if ($live === null) {
            return ['label' => 'Sem qBit', 'tone' => 'warning', 'detail' => number_format($downloadProgress * 100, 1) . '% salvo'];
        }

        if ($dlspeed > 0) {
            $detail = $this->formatSpeed($dlspeed);
            $etaHuman = $this->formatEta($eta);
            if ($etaHuman) {
                $detail .= ' · ETA ' . $etaHuman;
            }

            return ['label' => 'Baixando', 'tone' => 'primary', 'detail' => $detail];
        }

        return [
            'label' => 'Sem taxa',
            'tone' => 'warning',
            'detail' => $this->qbitStateLabel((string) ($live['state'] ?? '')) ?? (number_format($downloadProgress * 100, 1) . '%'),
        ];
    }

    private function resolveB2Stage(
        Torrent $torrent,
        float $uploadProgress,
        bool $isStale,
        ?array $b2Progress = null,
        ?array $b2Waiting = null
    ): array
    {
        if ($torrent->status === Torrent::STATUS_FAILED) {
            return ['label' => 'Falhou', 'tone' => 'danger', 'detail' => 'upload não concluído'];
        }

        if (in_array($torrent->status, [Torrent::STATUS_LIBRARY_SYNC, Torrent::STATUS_UPLOADED], true)) {
            $count = count((array) ($torrent->uploaded_files ?? []));
            return [
                'label' => 'Concluído',
                'tone' => 'success',
                'detail' => $count > 0 ? "{$count} arquivo(s) publicado(s)" : 'publicado no B2',
            ];
        }

        if ($torrent->status === Torrent::STATUS_UPLOADING) {
            if ($b2Progress !== null) {
                $phase = (string) ($b2Progress['phase'] ?? 'uploading');
                $fileIndex = (int) ($b2Progress['file_index'] ?? 0);
                $fileCount = (int) ($b2Progress['file_count'] ?? 0);
                $uploadedBytes = (int) ($b2Progress['uploaded_bytes'] ?? 0);
                $totalBytes = (int) ($b2Progress['total_bytes'] ?? 0);
                $fileUploadedBytes = (int) ($b2Progress['file_uploaded_bytes'] ?? 0);
                $fileSizeBytes = (int) ($b2Progress['file_size_bytes'] ?? 0);
                $speed = (int) ($b2Progress['speed_bytes_per_second'] ?? 0);
                $eta = $b2Progress['eta_seconds'] ?? null;

                if ($phase === 'preparing') {
                    return [
                        'label' => 'Preparando',
                        'tone' => $isStale ? 'warning' : 'info',
                        'detail' => isset($b2Progress['current_file'])
                            ? Str::limit((string) $b2Progress['current_file'], 54)
                            : 'montando arquivo para B2',
                    ];
                }

                $parts = [];
                if ($fileIndex > 0 && $fileCount > 0) {
                    $parts[] = "arquivo {$fileIndex}/{$fileCount}";
                }
                if ($totalBytes > 0) {
                    $parts[] = $this->formatBytes($uploadedBytes) . ' / ' . $this->formatBytes($totalBytes);
                }
                if ($fileSizeBytes > 0) {
                    $filePercent = max(0.0, min(100.0, ($fileUploadedBytes / $fileSizeBytes) * 100));
                    $parts[] = 'atual ' . number_format($filePercent, 1) . '%';
                }
                if ($speed > 0) {
                    $parts[] = $this->formatSpeed($speed);
                }
                if (is_numeric($eta)) {
                    $etaHuman = $this->formatEta((int) $eta);
                    if ($etaHuman !== null) {
                        $parts[] = 'ETA ' . $etaHuman;
                    }
                }

                return [
                    'label' => $isStale ? 'Sem atualização' : 'Enviando',
                    'tone' => $isStale ? 'warning' : 'info',
                    'detail' => $parts !== [] ? implode(' · ', $parts) : number_format($uploadProgress * 100, 1) . '%',
                ];
            }

            return [
                'label' => $isStale ? 'Sem atualização' : 'Enviando',
                'tone' => $isStale ? 'warning' : 'info',
                'detail' => count((array) ($torrent->uploaded_files ?? [])) > 0
                    ? count((array) ($torrent->uploaded_files ?? [])) . ' arquivo(s) já aceito(s) · aguardando telemetria'
                    : number_format($uploadProgress * 100, 1) . '%',
            ];
        }

        if (in_array($torrent->status, [Torrent::STATUS_COMPLETED, Torrent::STATUS_PROCESSING], true)) {
            return [
                'label' => $b2Waiting['label'] ?? 'Aguardando',
                'tone' => $b2Waiting['tone'] ?? 'warning',
                'detail' => $b2Waiting['detail'] ?? 'download pronto para publicar',
            ];
        }

        return ['label' => 'Pendente', 'tone' => 'muted', 'detail' => 'aguardando download'];
    }

    private function resolveB2WaitingState(Torrent $torrent, ?array $live, bool $isStale, ?int $minutesSinceUpdate): ?array
    {
        if (!in_array($torrent->status, [Torrent::STATUS_COMPLETED, Torrent::STATUS_PROCESSING], true)) {
            return null;
        }

        $payloadAvailable = $this->hasLocalPayload($torrent);
        if (!$payloadAvailable && $live !== null) {
            $payloadAvailable = $this->hasLocalPayload(
                $torrent,
                (string) ($live['name'] ?? $torrent->name),
                (string) ($live['save_path'] ?? $torrent->save_path)
            );
        }

        $age = $this->formatMinutes($minutesSinceUpdate);
        $savePath = trim((string) ($live['save_path'] ?? $torrent->save_path ?? ''));
        $liveFound = $live !== null;

        if (!$payloadAvailable) {
            return [
                'label' => 'Sem payload local',
                'tone' => 'danger',
                'detail' => 'download concluído, mas o arquivo local não foi localizado',
                'payload_label' => 'Payload local não encontrado',
                'qbit_label' => $liveFound ? 'qBit retornou o torrent' : 'qBit não retornou o torrent',
                'next_step' => 'Sincronize o qBittorrent ou use Forçar/Reprocessar para recriar o payload antes do B2.',
                'save_path' => $savePath !== '' ? Str::limit($savePath, 140) : null,
            ];
        }

        if ($torrent->status === Torrent::STATUS_PROCESSING) {
            return [
                'label' => $isStale ? 'Processamento parado' : 'Preparando B2',
                'tone' => $isStale ? 'warning' : 'info',
                'detail' => $isStale
                    ? 'sem atualização há ' . $age
                    : 'processador preparando arquivos para publicação',
                'payload_label' => 'Payload local encontrado',
                'qbit_label' => $liveFound ? 'qBit online' : 'qBit não retornou esse torrent',
                'next_step' => $isStale
                    ? 'Verifique se o comando torrent:process-completed ainda está rodando e consulte os logs.'
                    : 'Aguarde a primeira telemetria de upload B2.',
                'save_path' => $savePath !== '' ? Str::limit($savePath, 140) : null,
            ];
        }

        return [
            'label' => $isStale ? 'Aguardando processador' : 'Na fila do B2',
            'tone' => $isStale ? 'warning' : 'info',
            'detail' => $isStale
                ? 'download pronto há ' . $age . '; upload ainda não iniciou'
                : 'download pronto; aguardando próximo ciclo B2',
            'payload_label' => 'Payload local encontrado',
            'qbit_label' => $liveFound ? 'qBit online' : 'qBit não retornou esse torrent',
            'next_step' => 'O agendador executa torrent:process-completed a cada minuto.',
            'save_path' => $savePath !== '' ? Str::limit($savePath, 140) : null,
        ];
    }

    private function b2ProgressCacheKey(int $torrentId): string
    {
        return "torrent:b2-progress:{$torrentId}";
    }

    private function resolveB2Progress(Torrent $torrent): ?array
    {
        if (!in_array($torrent->status, [Torrent::STATUS_UPLOADING, Torrent::STATUS_LIBRARY_SYNC], true)) {
            return null;
        }

        $payload = Cache::get($this->b2ProgressCacheKey((int) $torrent->id));
        if (!is_array($payload)) {
            return null;
        }

        $updatedAt = strtotime((string) ($payload['updated_at'] ?? ''));
        if ($updatedAt > 0 && (time() - $updatedAt) > max(60, (int) env('TORRENT_B2_PROGRESS_STALE_SECONDS', 900))) {
            $payload['stale'] = true;
        }

        return $payload;
    }

    private function resolveQbitFileSelectionStats(?QbitClient $qbit, ?array $live): ?array
    {
        if ($qbit === null || $live === null) {
            return null;
        }

        $hash = strtolower(trim((string) ($live['hash'] ?? '')));
        if ($hash === '') {
            return null;
        }

        $cacheKey = "torrent:qbit-file-selection:{$hash}";
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $files = $qbit->getTorrentFiles($hash);
        } catch (\Throwable $e) {
            Log::warning('Torrent feed could not fetch qBittorrent file selection', [
                'hash' => $hash,
                'error' => $e->getMessage(),
            ]);
            return null;
        }

        if ($files === []) {
            return null;
        }

        $selectedBytes = 0;
        $selectedDownloadedBytes = 0;
        $skippedBytes = 0;
        $selectedCount = 0;
        $skippedCount = 0;

        foreach ($files as $file) {
            $size = max(0, (int) ($file['size'] ?? 0));
            $priority = (int) ($file['priority'] ?? 1);
            $progress = max(0.0, min(1.0, (float) ($file['progress'] ?? 0)));

            if ($priority <= 0) {
                $skippedBytes += $size;
                $skippedCount++;
                continue;
            }

            $selectedBytes += $size;
            $selectedDownloadedBytes += (int) floor($size * $progress);
            $selectedCount++;
        }

        $payload = [
            'selected_bytes' => $selectedBytes,
            'selected_downloaded_bytes' => $selectedDownloadedBytes,
            'skipped_bytes' => $skippedBytes,
            'total_bytes' => $selectedBytes + $skippedBytes,
            'selected_count' => $selectedCount,
            'skipped_count' => $skippedCount,
        ];

        Cache::put($cacheKey, $payload, now()->addSeconds(max(5, (int) env('TORRENT_QBIT_FILE_SELECTION_CACHE_SECONDS', 20))));

        return $payload;
    }

    private function resolveChunkStage(Torrent $torrent): array
    {
        $cs = (array) ($torrent->chunk_status ?? []);
        $state = (string) ($cs['state'] ?? '');
        $total = (int) ($cs['total'] ?? 0);
        $done = (int) ($cs['done'] ?? 0);
        $failed = (int) ($cs['failed'] ?? 0);
        $pct = $total > 0 ? (int) floor($done / max(1, $total) * 100) : null;

        return match ($state) {
            'queued' => ['label' => 'Na fila', 'tone' => 'muted', 'detail' => 'aguardando chunk', 'percent' => 0, 'state' => $state],
            'running' => ['label' => 'Chunkando', 'tone' => 'info', 'detail' => $total > 0 ? "{$done}/{$total} arquivos" : 'gerando chunks', 'percent' => $pct, 'state' => $state],
            'done' => ['label' => 'Chunkado', 'tone' => 'success', 'detail' => $total > 0 ? "{$total} arquivo(s) · manifest+install" : 'manifest + install.json', 'percent' => 100, 'state' => $state],
            'partial' => ['label' => 'Parcial', 'tone' => 'warning', 'detail' => "{$done} ok · {$failed} falha(s)", 'percent' => $pct, 'state' => $state],
            'failed' => ['label' => 'Falhou', 'tone' => 'danger', 'detail' => 'chunk não gerado', 'percent' => 0, 'state' => $state],
            'skipped' => ['label' => 'N/A', 'tone' => 'muted', 'detail' => 'chunk v3 desativado', 'percent' => null, 'state' => $state],
            default => ['label' => 'Pendente', 'tone' => 'muted', 'detail' => 'aguardando publicação v3', 'percent' => null, 'state' => null],
        };
    }

    private function resolveLibraryStage(Torrent $torrent, ?Game $linkedGame): array
    {
        if ($torrent->status === Torrent::STATUS_FAILED || $torrent->library_status === Torrent::LIBRARY_STATUS_FAILED) {
            return ['label' => 'Falhou', 'tone' => 'danger', 'detail' => 'não sincronizada'];
        }

        if ($torrent->status === Torrent::STATUS_LIBRARY_SYNC || $torrent->library_status === Torrent::LIBRARY_STATUS_SYNCING) {
            return ['label' => 'Sincronizando', 'tone' => 'info', 'detail' => 'atualizando catálogo'];
        }

        if ($torrent->status === Torrent::STATUS_UPLOADED || $torrent->library_status === Torrent::LIBRARY_STATUS_SYNCED) {
            return [
                'label' => 'Sincronizada',
                'tone' => 'success',
                'detail' => $linkedGame ? Str::limit((string) $linkedGame->title, 42) : 'catálogo atualizado',
            ];
        }

        return ['label' => 'Pendente', 'tone' => 'muted', 'detail' => 'aguardando B2'];
    }

    private function qbitStateLabel(string $state): ?string
    {
        return match ($state) {
            'allocating' => 'alocando espaço',
            'checkingDL', 'checkingUP', 'checkingResumeData' => 'verificando arquivos',
            'downloading', 'forcedDL' => 'baixando',
            'metaDL', 'forcedMetaDL' => 'lendo metadados',
            'pausedDL', 'pausedUP' => 'pausado no qBit',
            'queuedDL', 'queuedUP' => 'fila do qBit',
            'stalledDL' => 'sem seeds/taxa',
            'stalledUP', 'uploading', 'forcedUP' => 'semeando',
            'error', 'missingFiles' => 'erro no qBit',
            default => $state !== '' ? $state : null,
        };
    }

    private function resolveLinkedGame(Torrent $torrent): ?Game
    {
        if (!in_array($torrent->status, [Torrent::STATUS_LIBRARY_SYNC, Torrent::STATUS_UPLOADED], true)) {
            return null;
        }

        $name = trim((string) $torrent->name);
        if ($name === '') {
            return null;
        }

        $normalized = $this->normalizeTorrentName($name);
        if ($normalized === '') {
            return null;
        }

        $tokens = array_values(array_filter(explode(' ', $normalized), fn ($t) => strlen($t) >= 3));
        if (empty($tokens)) {
            return null;
        }

        $query = Game::query()
            ->where('status', 'active')
            ->where(function ($q) use ($tokens) {
                foreach (array_slice($tokens, 0, 4) as $token) {
                    $q->where('title', 'like', '%' . $token . '%');
                }
            })
            ->orderByDesc('updated_at');

        return $query->first();
    }

    public function upload(Request $request)
    {
        $request->validate([
            'magnet' => ['nullable', 'string', 'max:8000', 'regex:/^magnet:\?xt=urn:btih:[a-zA-Z0-9]{32,40}.+/i'],
            'torrent_file' => ['nullable', 'file', 'max:102400'],
            'torrent_files' => ['nullable', 'array', 'max:100'],
            'torrent_files.*' => ['file', 'max:102400'],
            'torrent_force' => ['nullable', 'array'],
            'torrent_force.*' => ['nullable', 'boolean'],
            'force_download' => ['nullable', 'boolean'],
        ], [
            'magnet.regex' => 'Magnet inválido.',
            'torrent_file.max' => 'O arquivo enviado é grande demais.',
            'torrent_files.*.max' => 'Um dos arquivos enviados é grande demais.',
        ]);

        $magnet = trim((string) $request->input('magnet', ''));
        $torrentFiles = $this->torrentUploadFilesFromRequest($request);
        $forceDownload = (bool) $request->boolean('force_download', false);

        if ($magnet !== '' && $torrentFiles !== []) {
            return back()->withErrors([
                'magnet' => 'Envie magnet ou arquivos, não os dois no mesmo envio.',
            ])->withInput();
        }

        if ($magnet === '' && $torrentFiles === []) {
            return back()->withErrors([
                'magnet' => 'Informe um magnet, envie .torrent ou envie um .zip com torrents.',
            ])->withInput();
        }

        try {
            if ($magnet !== '') {
                $name = $this->extractMagnetName($magnet) ?: 'magnet-' . Str::random(8);
                $hash = $this->extractMagnetHash($magnet);

                if ($hash && Torrent::where('hash', $hash)->exists()) {
                    return back()->withErrors([
                        'magnet' => 'Este magnet já está cadastrado no sistema.',
                    ])->withInput();
                }

                $torrent = Torrent::create([
                    'name' => $name,
                    'hash' => $hash,
                    'source_type' => Torrent::SOURCE_MAGNET,
                    'status' => Torrent::STATUS_QUEUED,
                    'progress' => 0,
                    'download_progress' => 0,
                    'upload_progress' => 0,
                    'library_status' => Torrent::LIBRARY_STATUS_PENDING,
                    'force_download' => $forceDownload,
                ]);

                AddMagnetJob::dispatchSync($torrent->id, $magnet);

                return back()->with('success', 'Magnet enviado e adicionado ao qBittorrent.');
            }

            Storage::disk('local')->makeDirectory('torrents');
            $queued = 0;
            $failed = [];
            $maxBatch = max(1, (int) env('TORRENT_UPLOAD_BATCH_MAX_FILES', 100));

            foreach ($torrentFiles as $index => $entry) {
                if ($queued >= $maxBatch) {
                    $failed[] = 'Limite do lote atingido; alguns arquivos não foram enfileirados.';
                    break;
                }

                $file = $entry['file'];
                $force = (bool) ($entry['force'] ?? $forceDownload);
                $originalName = $file->getClientOriginalName();
                // Detecta por conteúdo (magic bytes), não por extensão: o iOS Safari
                // costuma enviar .torrent sem extensão/MIME confiável.
                $kind = $this->detectUploadKind($file);

                try {
                    if ($kind === 'torrent') {
                        $this->queueUploadedTorrentFile($file, $force);
                        $queued++;
                        continue;
                    }

                    if ($kind === 'zip') {
                        $result = $this->queueTorrentZipUpload($file, $force, $maxBatch - $queued);
                        $queued += $result['queued'];
                        $failed = array_merge($failed, $result['failed']);
                        continue;
                    }

                    $failed[] = "{$originalName}: não parece ser um .torrent nem um .zip.";
                } catch (\Throwable $e) {
                    $failed[] = "{$originalName}: " . $e->getMessage();
                    Log::error('Torrent batch item failed', [
                        'index' => $index,
                        'file' => $originalName,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            if ($queued <= 0) {
                return back()->withErrors([
                    'torrent_files' => 'Nenhum torrent foi enfileirado. ' . implode(' ', array_slice($failed, 0, 5)),
                ])->withInput();
            }

            $message = $queued . ' torrent(s) enviado(s) e adicionados ao qBittorrent.';
            if ($failed !== []) {
                $message .= ' Falhas: ' . implode(' | ', array_slice($failed, 0, 4));
                if (count($failed) > 4) {
                    $message .= ' | +' . (count($failed) - 4) . ' outra(s).';
                }
            }

            return back()->with('success', $message);
        } catch (\Throwable $e) {
            Log::error('Torrent upload failed', ['error' => $e->getMessage()]);
            return back()->withErrors(['magnet' => 'Falha ao enviar torrent: ' . $e->getMessage()])->withInput();
        }
    }

    /**
     * Lista os arquivos de um torrent no qBittorrent (para o seletor por jogo).
     */
    public function files(int $id, QbitClient $qbit)
    {
        $torrent = Torrent::findOrFail($id);
        $hash = strtolower(trim((string) $torrent->hash));

        if ($hash === '') {
            return response()->json([
                'ok' => false,
                'error' => 'Torrent ainda sem hash no qBittorrent (aguardando metadados). Tente de novo em instantes.',
            ], 422);
        }

        $files = $qbit->getTorrentFiles($hash);
        if (empty($files)) {
            return response()->json([
                'ok' => false,
                'error' => 'qBittorrent ainda não indexou os arquivos deste torrent.',
            ], 422);
        }

        $mapped = [];
        foreach ($files as $file) {
            $index = (int) ($file['index'] ?? $file['id'] ?? -1);
            $name = (string) ($file['name'] ?? '');
            if ($index < 0 || $name === '') {
                continue;
            }
            $size = (int) ($file['size'] ?? 0);
            $priority = (int) ($file['priority'] ?? 1);
            $mapped[] = [
                'index' => $index,
                'name' => $name,
                'size' => $size,
                'size_human' => $this->formatBytes($size),
                'progress_percent' => number_format(max(0.0, min(1.0, (float) ($file['progress'] ?? 0))) * 100, 1),
                'selected' => $priority > 0,
            ];
        }

        usort($mapped, fn ($a, $b) => $a['index'] <=> $b['index']);

        return response()->json([
            'ok' => true,
            'torrent' => ['id' => $torrent->id, 'name' => $torrent->name],
            'files' => $mapped,
        ]);
    }

    /**
     * Aplica a seleção de arquivos: baixa os escolhidos (prioridade normal),
     * pula o resto (prioridade 0 = "não baixar") no qBittorrent.
     */
    public function setFiles(Request $request, int $id, QbitClient $qbit)
    {
        $data = $request->validate([
            'selected' => ['present', 'array'],
            'selected.*' => ['integer', 'min:0'],
        ]);

        $torrent = Torrent::findOrFail($id);
        $hash = strtolower(trim((string) $torrent->hash));
        if ($hash === '') {
            return response()->json(['ok' => false, 'error' => 'Torrent sem hash no qBittorrent.'], 422);
        }

        $files = $qbit->getTorrentFiles($hash);
        if (empty($files)) {
            return response()->json(['ok' => false, 'error' => 'qBittorrent não retornou os arquivos do torrent.'], 422);
        }

        $allIndices = [];
        foreach ($files as $file) {
            $index = (int) ($file['index'] ?? $file['id'] ?? -1);
            if ($index >= 0) {
                $allIndices[] = $index;
            }
        }

        $selected = array_values(array_intersect(
            array_values(array_unique(array_map('intval', $data['selected']))),
            $allIndices
        ));
        $skipped = array_values(array_diff($allIndices, $selected));

        if ($selected === []) {
            return response()->json(['ok' => false, 'error' => 'Selecione ao menos um arquivo para baixar.'], 422);
        }

        // Baixar selecionados (prioridade 1 = normal); pular os demais (0).
        $okSel = $qbit->setFilePriorities($hash, $selected, 1);
        $okSkip = $qbit->setFilePriorities($hash, $skipped, 0);

        if (!$okSel || !$okSkip) {
            return response()->json(['ok' => false, 'error' => 'Falha ao aplicar a seleção no qBittorrent.'], 502);
        }

        Log::info('Torrent file selection applied', [
            'torrent_id' => $torrent->id,
            'hash' => $hash,
            'selected' => count($selected),
            'skipped' => count($skipped),
        ]);

        return response()->json([
            'ok' => true,
            'selected_count' => count($selected),
            'skipped_count' => count($skipped),
        ]);
    }

    /**
     * Detecta se o upload é um .torrent (bencode) ou um .zip pelo conteúdo,
     * caindo na extensão só como desempate. Robusto a uploads do iOS, que
     * frequentemente perdem a extensão/MIME do arquivo.
     */
    private function detectUploadKind($file): ?string
    {
        $path = $file->getRealPath();
        $head = $path ? (string) @file_get_contents($path, false, null, 0, 512) : '';

        if (str_starts_with($head, "PK\x03\x04") || str_starts_with($head, "PK\x05\x06") || str_starts_with($head, "PK\x07\x08")) {
            return 'zip';
        }

        // .torrent = dict bencode começando em 'd' e contendo a chave info/announce.
        if (str_starts_with($head, 'd') && (str_contains($head, '4:info') || str_contains($head, '8:announce'))) {
            return 'torrent';
        }

        $ext = strtolower((string) $file->getClientOriginalExtension());
        if ($ext === 'torrent' || $ext === 'zip') {
            return $ext;
        }

        return null;
    }

    private function torrentUploadFilesFromRequest(Request $request): array
    {
        $items = [];
        $forceMap = (array) $request->input('torrent_force', []);
        $globalForce = (bool) $request->boolean('force_download', false);

        if ($request->hasFile('torrent_file')) {
            $items[] = [
                'file' => $request->file('torrent_file'),
                'force' => $globalForce,
            ];
        }

        foreach ((array) $request->file('torrent_files', []) as $index => $file) {
            if (!$file) {
                continue;
            }

            $items[] = [
                'file' => $file,
                'force' => filter_var($forceMap[$index] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        return $items;
    }

    private function queueUploadedTorrentFile($file, bool $force): void
    {
        $stored = $file->storeAs('torrents', Str::uuid()->toString() . '.torrent', 'local');
        if (!$stored || !Storage::disk('local')->exists($stored)) {
            throw new \RuntimeException('Falha ao persistir arquivo .torrent no disco local.');
        }

        $this->queueStoredTorrentFile(
            $stored,
            pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
            $force
        );
    }

    private function queueTorrentZipUpload($file, bool $force, int $remainingSlots): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Extensão ZipArchive indisponível no PHP.');
        }

        $zip = new \ZipArchive();
        $open = $zip->open($file->getRealPath());
        if ($open !== true) {
            throw new \RuntimeException('Não foi possível abrir o ZIP.');
        }

        $queued = 0;
        $failed = [];
        $found = 0;

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if ($queued >= $remainingSlots) {
                    $failed[] = basename($file->getClientOriginalName()) . ': limite do lote atingido.';
                    break;
                }

                $stat = $zip->statIndex($i);
                $entryName = (string) ($stat['name'] ?? '');
                if ($entryName === '' || str_ends_with($entryName, '/')) {
                    continue;
                }

                if (strtolower(pathinfo($entryName, PATHINFO_EXTENSION)) !== 'torrent') {
                    continue;
                }

                $found++;
                $bytes = $zip->getFromIndex($i);
                if ($bytes === false || $bytes === '') {
                    $failed[] = basename($entryName) . ': entrada vazia ou inválida.';
                    continue;
                }

                $stored = 'torrents/' . Str::uuid()->toString() . '.torrent';
                Storage::disk('local')->put($stored, $bytes);
                $this->queueStoredTorrentFile(
                    $stored,
                    pathinfo(basename($entryName), PATHINFO_FILENAME),
                    $force
                );
                $queued++;
            }
        } finally {
            $zip->close();
        }

        if ($found === 0) {
            $failed[] = basename($file->getClientOriginalName()) . ': ZIP sem arquivos .torrent.';
        }

        return ['queued' => $queued, 'failed' => $failed];
    }

    private function queueStoredTorrentFile(string $stored, string $displayName, bool $force): void
    {
        if (!Storage::disk('local')->exists($stored)) {
            throw new \RuntimeException('Arquivo .torrent temporário não encontrado.');
        }

        $absolutePath = Storage::disk('local')->path($stored);
        $torrent = Torrent::create([
            'name' => $displayName !== '' ? $displayName : 'torrent-' . Str::random(8),
            'source_type' => Torrent::SOURCE_FILE,
            'status' => Torrent::STATUS_QUEUED,
            'progress' => 0,
            'download_progress' => 0,
            'upload_progress' => 0,
            'library_status' => Torrent::LIBRARY_STATUS_PENDING,
            'force_download' => $force,
        ]);

        Log::info('Torrent file persisted, submitting to qBittorrent', [
            'torrent_id' => $torrent->id,
            'relative_path' => $stored,
            'absolute_path' => $absolutePath,
            'force_download' => $force,
        ]);

        AddTorrentJob::dispatchSync($torrent->id, $absolutePath);
    }

    public function retry(Request $request, int $id, QbitClient $qbit)
    {
        $torrent = Torrent::findOrFail($id);
        $force = $request->has('force_download')
            ? $request->boolean('force_download', false)
            : (bool) $torrent->force_download;

        try {
            if ($torrent->status === Torrent::STATUS_UPLOADED) {
                return back()->with('success', 'Torrent já está com status uploaded.');
            }

            $previousStatus = $torrent->status;
            $previousProgress = (float) $torrent->progress;

            // Falha antes de entrar no qBittorrent (ex.: .torrent local não encontrado)
            // não é reprocessável automaticamente.
            if (
                $torrent->source_type === Torrent::SOURCE_FILE
                && empty($torrent->hash)
                && $previousProgress <= 0
                && filled($torrent->error)
            ) {
                return back()->withErrors([
                    'retry' => 'Este item falhou antes de chegar no qBittorrent. Reenvie o arquivo .torrent no formulário acima.',
                ]);
            }

            $torrent->update([
                'status' => Torrent::STATUS_QUEUED,
                'upload_progress' => 0.0,
                'library_status' => Torrent::LIBRARY_STATUS_PENDING,
                'force_download' => $force,
                'error' => null,
            ]);

            $liveOnQbit = $this->isLiveOnQbit($qbit, $torrent);
            if (!$liveOnQbit && filled($torrent->hash) && !$this->hasLocalPayload($torrent)) {
                $magnet = $this->buildHashMagnet((string) $torrent->hash, (string) $torrent->name);
                $torrent->update(['progress' => 0.0, 'download_progress' => 0.0]);
                AddMagnetJob::dispatchSync($torrent->id, $magnet);

                return back()->with('success', 'Torrent re-adicionado via magnet (rehydrate por hash).');
            }

            if ($previousProgress >= 1.0 || in_array($previousStatus, [Torrent::STATUS_COMPLETED, Torrent::STATUS_PROCESSING], true)) {
                TorrentCompletedJob::dispatch($torrent->id)->onQueue('high');
                return back()->with('success', 'Reprocessamento enfileirado com sucesso.');
            }

            return back()->with('success', 'Torrent marcado para novo monitoramento.');
        } catch (\Throwable $e) {
            Log::error('Torrent retry failed', ['torrent_id' => $torrent->id, 'error' => $e->getMessage()]);
            return back()->withErrors(['retry' => 'Falha ao reprocessar: ' . $e->getMessage()]);
        }
    }

    public function syncNow()
    {
        try {
            MonitorTorrentsJob::dispatchSync();
            return back()->with('success', 'Sincronização dos torrents executada com sucesso.');
        } catch (\Throwable $e) {
            Log::error('Torrent syncNow failed', ['error' => $e->getMessage()]);
            return back()->withErrors(['sync' => 'Falha ao sincronizar torrents: ' . $e->getMessage()]);
        }
    }

    public function archiveCompleted()
    {
        try {
            $archivedAt = now();
            $count = Torrent::query()
                ->whereNull('archived_at')
                ->where('status', Torrent::STATUS_UPLOADED)
                ->update(['archived_at' => $archivedAt]);

            if ($count === 0) {
                return back()->with('success', 'Nenhum torrent concluído para arquivar.');
            }

            return back()->with('success', "{$count} torrent(s) concluído(s) arquivado(s).");
        } catch (\Throwable $e) {
            Log::error('Torrent archiveCompleted failed', ['error' => $e->getMessage()]);
            return back()->withErrors(['archive' => 'Falha ao arquivar concluídos: ' . $e->getMessage()]);
        }
    }

    public function archive(int $id)
    {
        $torrent = Torrent::findOrFail($id);

        try {
            if ($torrent->archived_at !== null) {
                return back()->with('success', 'Torrent já está arquivado.');
            }

            if ($torrent->status !== Torrent::STATUS_UPLOADED) {
                return back()->withErrors([
                    'archive' => 'Apenas torrents concluídos na biblioteca podem ser arquivados.',
                ]);
            }

            $torrent->update(['archived_at' => now()]);

            return back()->with('success', 'Torrent arquivado do fluxo ativo.');
        } catch (\Throwable $e) {
            Log::error('Torrent archive failed', ['torrent_id' => $torrent->id, 'error' => $e->getMessage()]);
            return back()->withErrors(['archive' => 'Falha ao arquivar: ' . $e->getMessage()]);
        }
    }

    public function restoreArchive(int $id)
    {
        $torrent = Torrent::findOrFail($id);

        try {
            if ($torrent->archived_at === null) {
                return back()->with('success', 'Torrent já está no fluxo ativo.');
            }

            $torrent->update(['archived_at' => null]);

            return back()->with('success', 'Torrent restaurado para o fluxo ativo.');
        } catch (\Throwable $e) {
            Log::error('Torrent restoreArchive failed', ['torrent_id' => $torrent->id, 'error' => $e->getMessage()]);
            return back()->withErrors(['archive' => 'Falha ao restaurar: ' . $e->getMessage()]);
        }
    }

    public function destroy(int $id, QbitClient $qbit)
    {
        $torrent = Torrent::findOrFail($id);

        try {
            if (!empty($torrent->hash)) {
                try {
                    $qbit->delete($torrent->hash);
                } catch (\Throwable $e) {
                    Log::warning('Torrent delete on qBittorrent failed', [
                        'torrent_id' => $torrent->id,
                        'hash' => $torrent->hash,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $this->deleteLocalPayload($torrent);

            $torrent->delete();

            return back()->with('success', 'Torrent excluído com sucesso.');
        } catch (\Throwable $e) {
            Log::error('Torrent destroy failed', ['torrent_id' => $torrent->id, 'error' => $e->getMessage()]);
            return back()->withErrors(['delete' => 'Falha ao excluir: ' . $e->getMessage()]);
        }
    }

    /**
     * Ações em massa sobre vários torrents (pausar/retomar/arquivar/restaurar/excluir).
     */
    public function bulk(Request $request, QbitClient $qbit)
    {
        $data = $request->validate([
            'action' => ['required', 'string', 'in:pause,resume,archive,restore,delete'],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
        ]);

        $action = $data['action'];
        $torrents = Torrent::whereIn('id', $data['ids'])->get();
        $done = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($torrents as $torrent) {
            try {
                switch ($action) {
                    case 'pause':
                        if (!empty($torrent->hash)) {
                            $qbit->pause($torrent->hash);
                            $done++;
                        } else {
                            $skipped++;
                        }
                        break;

                    case 'resume':
                        if (!empty($torrent->hash)) {
                            $qbit->resume($torrent->hash);
                            $done++;
                        } else {
                            $skipped++;
                        }
                        break;

                    case 'archive':
                        if ($torrent->archived_at === null && $torrent->status === Torrent::STATUS_UPLOADED) {
                            $torrent->update(['archived_at' => now()]);
                            $done++;
                        } else {
                            $skipped++;
                        }
                        break;

                    case 'restore':
                        if ($torrent->archived_at !== null) {
                            $torrent->update(['archived_at' => null]);
                            $done++;
                        } else {
                            $skipped++;
                        }
                        break;

                    case 'delete':
                        if (!empty($torrent->hash)) {
                            try {
                                $qbit->delete($torrent->hash);
                            } catch (\Throwable $e) {
                                Log::warning('Bulk delete: qBit delete falhou', ['id' => $torrent->id, 'error' => $e->getMessage()]);
                            }
                        }
                        $this->deleteLocalPayload($torrent);
                        $torrent->delete();
                        $done++;
                        break;
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::warning('Torrent bulk action item failed', [
                    'action' => $action,
                    'id' => $torrent->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return response()->json([
            'ok' => true,
            'action' => $action,
            'done' => $done,
            'skipped' => $skipped,
            'failed' => $failed,
        ]);
    }

    private function extractMagnetName(string $magnet): ?string
    {
        $parts = parse_url($magnet);
        if (!is_array($parts) || !isset($parts['query'])) {
            return null;
        }

        parse_str($parts['query'], $query);
        $dn = trim((string)($query['dn'] ?? ''));

        return $dn !== '' ? $dn : null;
    }

    private function resolveLiveItem(Torrent $torrent, array $byHash, array $byName, array $byNormalized, array $qbitItems): ?array
    {
        $hash = strtolower(trim((string) ($torrent->hash ?? '')));
        if ($hash !== '' && isset($byHash[$hash])) {
            return $byHash[$hash];
        }

        $name = trim((string) ($torrent->name ?? ''));
        if ($name !== '' && isset($byName[$name])) {
            $matches = $this->liveMatchesNotOwnedByAnotherTorrent((int) $torrent->id, $byName[$name]);
            if (count($matches) === 1) {
                return $matches[0];
            }
        }

        $normalized = $this->normalizeTorrentName($name);
        if ($normalized !== '' && isset($byNormalized[$normalized])) {
            $matches = $this->liveMatchesNotOwnedByAnotherTorrent((int) $torrent->id, $byNormalized[$normalized]);
            if (count($matches) === 1) {
                return $matches[0];
            }
        }

        return $this->findFuzzyNameMatch($torrent, $qbitItems);
    }

    private function liveMatchesNotOwnedByAnotherTorrent(int $torrentId, array $items): array
    {
        return array_values(array_filter(
            $items,
            fn ($item) => is_array($item) && !$this->liveItemBelongsToAnotherTorrent($item, $torrentId)
        ));
    }

    private function liveItemBelongsToAnotherTorrent(array $item, int $torrentId): bool
    {
        static $ownerCache = [];

        $hash = strtolower(trim((string) ($item['hash'] ?? '')));
        if ($hash === '') {
            return false;
        }

        if (!array_key_exists($hash, $ownerCache)) {
            $ownerCache[$hash] = Torrent::query()
                ->whereRaw('LOWER(hash) = ?', [$hash])
                ->value('id');
        }

        return $ownerCache[$hash] !== null && (int) $ownerCache[$hash] !== $torrentId;
    }

    private function findFuzzyNameMatch(Torrent $torrent, array $items): ?array
    {
        $target = $this->normalizeTorrentName((string) ($torrent->name ?? ''));
        if ($target === '') {
            return null;
        }

        $targetTokens = array_values(array_filter(explode(' ', $target), fn($t) => strlen($t) >= 2));
        if (count($targetTokens) < 2) {
            return null;
        }

        $best = null;
        $bestScore = 0.0;
        $secondScore = 0.0;

        foreach ($items as $item) {
            $candidate = $this->normalizeTorrentName((string) ($item['name'] ?? ''));
            if ($candidate === '') {
                continue;
            }

            $candidateTokens = array_values(array_filter(explode(' ', $candidate), fn($t) => strlen($t) >= 2));
            if (empty($candidateTokens)) {
                continue;
            }

            $shared = count(array_intersect($targetTokens, $candidateTokens));
            if ($shared === 0) {
                continue;
            }

            $score = $shared / max(count($targetTokens), count($candidateTokens));
            if (str_contains($candidate, $target) || str_contains($target, $candidate)) {
                $score += 0.2;
            }

            $hash = strtolower(trim((string) ($item['hash'] ?? '')));
            if ($hash !== '') {
                $alreadyLinked = Torrent::query()
                    ->where('id', '!=', $torrent->id)
                    ->whereRaw('LOWER(hash) = ?', [$hash])
                    ->exists();
                if ($alreadyLinked) {
                    continue;
                }
            }

            if ($score > $bestScore) {
                $secondScore = $bestScore;
                $bestScore = $score;
                $best = $item;
            } elseif ($score > $secondScore) {
                $secondScore = $score;
            }
        }

        if ($bestScore < 0.5 || ($bestScore - $secondScore) < 0.1) {
            return null;
        }

        return $best;
    }

    private function normalizeTorrentName(string $name): string
    {
        $clean = mb_strtolower($name);
        $clean = str_replace([' iii ', ' ii ', ' iv ', ' vi ', ' vii ', ' viii ', ' ix ', ' x '], [' 3 ', ' 2 ', ' 4 ', ' 6 ', ' 7 ', ' 8 ', ' 9 ', ' 10 '], " {$clean} ");
        $clean = preg_replace('/\[[^\]]*\]/', '', $clean) ?? $clean;
        $clean = preg_replace('/\([^\)]*\)/', '', $clean) ?? $clean;
        $clean = preg_replace('/\b(plus|dlc|update|repack|multi|ns[pszx]?)\b/i', ' ', $clean) ?? $clean;
        $clean = preg_replace('/[^a-z0-9]+/i', ' ', $clean) ?? $clean;
        return trim($clean);
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
        $value = $bytes / (1024 ** $power);
        $precision = $value >= 100 ? 0 : 1;

        return number_format($value, $precision) . ' ' . $units[$power];
    }

    private function formatSpeed(int $bytesPerSecond): string
    {
        return $this->formatBytes($bytesPerSecond) . '/s';
    }

    private function formatEta(int $seconds): ?string
    {
        if ($seconds < 0 || $seconds >= 8640000) {
            return null;
        }

        if ($seconds === 0) {
            return '00:00:00';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $secs = $seconds % 60;

        return sprintf('%02d:%02d:%02d', $hours, $minutes, $secs);
    }

    private function formatMinutes(?int $minutes): string
    {
        if ($minutes === null || $minutes <= 0) {
            return 'menos de 1 min';
        }

        if ($minutes < 60) {
            return $minutes . ' min';
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;
        if ($hours < 24) {
            return $remainingMinutes > 0 ? "{$hours}h {$remainingMinutes}m" : "{$hours}h";
        }

        $days = intdiv($hours, 24);
        $remainingHours = $hours % 24;

        return $remainingHours > 0 ? "{$days}d {$remainingHours}h" : "{$days}d";
    }

    private function extractMagnetHash(string $magnet): ?string
    {
        if (!preg_match('/xt=urn:btih:([a-zA-Z0-9]{32,40})/i', $magnet, $matches)) {
            return null;
        }

        return strtolower($matches[1]);
    }

    private function deleteLocalPayload(Torrent $torrent): void
    {
        $downloadBase = (string) config('services.torrent.download_path', '');
        $savePath = trim((string) $torrent->save_path);
        $name = trim((string) $torrent->name);

        if ($downloadBase === '' || $savePath === '') {
            return;
        }

        $realBase = realpath($downloadBase);
        $realSave = realpath($savePath);

        if (!$realBase || !$realSave || !str_starts_with($realSave, $realBase)) {
            return;
        }

        $candidate = $realSave . DIRECTORY_SEPARATOR . $name;
        $target = file_exists($candidate) ? realpath($candidate) : $realSave;

        if (!$target || !str_starts_with($target, $realBase)) {
            return;
        }

        if (is_file($target)) {
            @unlink($target);
            return;
        }

        if (is_dir($target)) {
            File::deleteDirectory($target);
        }
    }

    private function isLiveOnQbit(QbitClient $qbit, Torrent $torrent): bool
    {
        $hash = strtolower(trim((string) $torrent->hash));
        if ($hash === '') {
            return false;
        }

        try {
            $items = $qbit->listByCategory();
        } catch (\Throwable $e) {
            Log::warning('Torrent retry could not query qBittorrent live items', [
                'torrent_id' => $torrent->id,
                'error' => $e->getMessage(),
            ]);
            return false;
        }

        foreach ($items as $item) {
            $itemHash = strtolower(trim((string) ($item['hash'] ?? '')));
            if ($itemHash !== '' && $itemHash === $hash) {
                return true;
            }
        }

        return false;
    }

    private function hasLocalPayload(Torrent $torrent, ?string $nameOverride = null, ?string $savePathOverride = null): bool
    {
        $name = trim((string) ($nameOverride ?? $torrent->name));
        if ($name === '') {
            return false;
        }

        $savePath = trim((string) ($savePathOverride ?? $torrent->save_path));
        $downloadBase = trim((string) config('services.torrent.download_path', ''));
        $realSave = $savePath !== '' ? (realpath($savePath) ?: null) : null;
        $realBase = $downloadBase !== '' ? (realpath($downloadBase) ?: null) : null;

        $candidates = [];
        if ($realSave) {
            $candidates[] = $realSave . DIRECTORY_SEPARATOR . $name;
        }
        if ($realBase) {
            $candidates[] = $realBase . DIRECTORY_SEPARATOR . $name;
        }

        $savePathBase = basename(trim($savePath, DIRECTORY_SEPARATOR));
        if ($realBase && $savePathBase !== '' && $savePathBase !== '.' && $savePathBase !== basename($realBase)) {
            $candidates[] = $realBase . DIRECTORY_SEPARATOR . $savePathBase . DIRECTORY_SEPARATOR . $name;
        }

        foreach (array_unique($candidates) as $candidate) {
            if (file_exists($candidate)) {
                return true;
            }
        }

        return false;
    }

    private function buildHashMagnet(string $hash, string $name): string
    {
        $hash = strtolower(trim($hash));
        $name = trim($name);
        $magnet = 'magnet:?xt=urn:btih:' . $hash;
        if ($name !== '') {
            $magnet .= '&dn=' . rawurlencode($name);
        }

        return $magnet;
    }
}
