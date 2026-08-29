<?php

namespace App\Jobs\Torrents;

use App\Models\Torrent;
use App\Services\Torrent\QbitClient;
use App\Jobs\Torrents\TorrentFileFilter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class AddTorrentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public function __construct(public int $torrentId, public string $torrentPath)
    {
    }

    public function handle(QbitClient $qbit): void
    {
        $torrent = Torrent::find($this->torrentId);

        if (!$torrent) {
            return;
        }

        try {
            // Idempotency guard: if this torrent is already linked/advancing,
            // a duplicated or retried AddTorrentJob must not overwrite state.
            if ($this->alreadyQueuedOnQbit($torrent)) {
                Log::warning('AddTorrentJob skipped because torrent is already linked to qBittorrent', [
                    'torrent_id' => $torrent->id,
                    'status' => $torrent->status,
                    'progress' => $torrent->progress,
                    'hash' => $torrent->hash,
                ]);
                return;
            }

            if (!is_file($this->torrentPath)) {
                throw new \RuntimeException('Arquivo .torrent não encontrado no caminho esperado: ' . $this->torrentPath);
            }

            $beforeHashes = collect($qbit->listByCategory())->pluck('hash')->filter()->values()->all();
            $ok = $qbit->addTorrentFile($this->torrentPath);

            if (!$ok) {
                throw new \RuntimeException('qBittorrent recusou o arquivo .torrent.');
            }

            $newHash = $this->resolveNewHashWithRetry($qbit, $beforeHashes, (string) $torrent->name);
            if ($newHash && $duplicate = $this->duplicateTorrentForHash($newHash, (int) $torrent->id)) {
                throw new \RuntimeException(sprintf(
                    'Torrent duplicado: este hash já está cadastrado no item #%d (%s). Use Reprocessar/Forçar no item existente.',
                    $duplicate->id,
                    $duplicate->name
                ));
            }

            if (!$newHash && !$this->isPresentOnQbit($qbit, (string) $torrent->name, (string) ($torrent->hash ?? ''))) {
                throw new \RuntimeException('qBittorrent não confirmou a entrada do torrent após enqueue.');
            }

            $resolvedHash = $torrent->hash ?: ($newHash ?: null);

            $torrent->update([
                'status' => Torrent::STATUS_DOWNLOADING,
                'download_progress' => max(0.0, (float) $torrent->download_progress),
                'upload_progress' => 0.0,
                'library_status' => Torrent::LIBRARY_STATUS_PENDING,
                'hash' => $resolvedHash,
                'error' => null,
            ]);

            if ($resolvedHash) {
                (new TorrentFileFilter())->apply($qbit, $resolvedHash, (bool) $torrent->force_download);
            }

            Log::info('Torrent file queued on qBittorrent', [
                'torrent_id' => $torrent->id,
                'name' => $torrent->name,
            ]);
        } catch (\Throwable $e) {
            if ($this->isMissingTorrentFileError($e) && $this->alreadyQueuedOnQbit($torrent)) {
                Log::warning('AddTorrentJob ignoring missing .torrent file for already-linked torrent', [
                    'torrent_id' => $torrent->id,
                    'status' => $torrent->status,
                    'progress' => $torrent->progress,
                    'hash' => $torrent->hash,
                    'path' => $this->torrentPath,
                ]);
                return;
            }

            Log::error('AddTorrentJob failed', [
                'torrent_id' => $this->torrentId,
                'error' => $e->getMessage(),
            ]);

            $torrent->update([
                'status' => Torrent::STATUS_FAILED,
                'library_status' => Torrent::LIBRARY_STATUS_FAILED,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        } finally {
            // Always remove staged .torrent files after processing to prevent local storage growth.
            if (is_file($this->torrentPath)) {
                @unlink($this->torrentPath);
            }
        }
    }

    private function alreadyQueuedOnQbit(Torrent $torrent): bool
    {
        if (!empty($torrent->hash)) {
            return true;
        }

        if ((float) $torrent->progress > 0.0) {
            return true;
        }

        return in_array((string) $torrent->status, [
            Torrent::STATUS_DOWNLOADING,
            Torrent::STATUS_COMPLETED,
            Torrent::STATUS_PROCESSING,
            Torrent::STATUS_UPLOADED,
        ], true);
    }

    private function isMissingTorrentFileError(\Throwable $e): bool
    {
        return str_contains($e->getMessage(), 'Arquivo .torrent não encontrado no caminho esperado:');
    }

    private function normalizeName(string $name): string
    {
        $clean = mb_strtolower($name);
        $clean = preg_replace('/\[[^\]]*\]/', '', $clean) ?? $clean;
        $clean = preg_replace('/\([^\)]*\)/', '', $clean) ?? $clean;
        $clean = preg_replace('/[^a-z0-9]+/i', ' ', $clean) ?? $clean;
        return trim($clean);
    }

    private function resolveNewHashWithRetry(QbitClient $qbit, array $beforeHashes, string $torrentName): ?string
    {
        $nameNorm = $this->normalizeName($torrentName);

        // qBittorrent may take a few seconds to index the newly added torrent.
        // Retry briefly before giving up to avoid orphan records without hash.
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $after = collect($qbit->listByCategory());

            $newByDiff = $after->pluck('hash')->first(function ($hash) use ($beforeHashes) {
                return $hash && !in_array($hash, $beforeHashes, true);
            });
            if ($newByDiff) {
                return (string) $newByDiff;
            }

            if ($nameNorm !== '') {
                $candidates = $after
                    ->filter(function ($item) use ($nameNorm) {
                        $itemNorm = $this->normalizeName((string) ($item['name'] ?? ''));
                        return $itemNorm !== '' && str_contains($itemNorm, $nameNorm);
                    })
                    ->sortByDesc('added_on')
                    ->values();

                $newByName = (string) ($candidates->first()['hash'] ?? '');
                if ($newByName !== '') {
                    return $newByName;
                }
            }

            usleep(500000);
        }

        return null;
    }

    private function duplicateTorrentForHash(string $hash, int $torrentId): ?Torrent
    {
        $hash = strtolower(trim($hash));
        if ($hash === '') {
            return null;
        }

        return Torrent::query()
            ->where('id', '!=', $torrentId)
            ->whereRaw('LOWER(hash) = ?', [$hash])
            ->first(['id', 'name']);
    }

    private function isPresentOnQbit(QbitClient $qbit, string $name, string $hash): bool
    {
        $targetName = $this->normalizeName($name);
        $targetHash = strtolower(trim($hash));

        for ($attempt = 0; $attempt < 12; $attempt++) {
            $items = collect($qbit->listByCategory());

            $found = $items->contains(function ($item) use ($targetName, $targetHash) {
                $itemHash = strtolower(trim((string) ($item['hash'] ?? '')));
                if ($targetHash !== '' && $itemHash !== '' && $itemHash === $targetHash) {
                    return true;
                }

                $itemName = $this->normalizeName((string) ($item['name'] ?? ''));
                return $targetName !== '' && $itemName !== '' && str_contains($itemName, $targetName);
            });

            if ($found) {
                return true;
            }

            usleep(1000000);
        }

        return false;
    }
}
