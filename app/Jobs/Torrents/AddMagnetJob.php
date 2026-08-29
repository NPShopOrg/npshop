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

class AddMagnetJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public function __construct(public int $torrentId, public string $magnet)
    {
    }

    public function handle(QbitClient $qbit): void
    {
        $torrent = Torrent::find($this->torrentId);

        if (!$torrent) {
            return;
        }

        try {
            $beforeHashes = collect($qbit->listByCategory())->pluck('hash')->filter()->values()->all();
            $ok = $qbit->addMagnet($this->magnet);

            if (!$ok) {
                throw new \RuntimeException('qBittorrent recusou o magnet.');
            }

            $newHash = $this->resolveNewHashWithRetry($qbit, $beforeHashes);
            if ($newHash && $duplicate = $this->duplicateTorrentForHash($newHash, (int) $torrent->id)) {
                throw new \RuntimeException(sprintf(
                    'Torrent duplicado: este hash já está cadastrado no item #%d (%s). Use Reprocessar/Forçar no item existente.',
                    $duplicate->id,
                    $duplicate->name
                ));
            }

            $knownHash = strtolower(trim((string) ($torrent->hash ?? '')));
            if (!$newHash && !$this->isPresentOnQbit($qbit, $knownHash)) {
                throw new \RuntimeException('qBittorrent não confirmou a entrada do magnet após enqueue.');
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

            Log::info('Magnet queued on qBittorrent', [
                'torrent_id' => $torrent->id,
                'name' => $torrent->name,
            ]);
        } catch (\Throwable $e) {
            Log::error('AddMagnetJob failed', [
                'torrent_id' => $this->torrentId,
                'error' => $e->getMessage(),
            ]);

            $torrent->update([
                'status' => Torrent::STATUS_FAILED,
                'library_status' => Torrent::LIBRARY_STATUS_FAILED,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function resolveNewHashWithRetry(QbitClient $qbit, array $beforeHashes): ?string
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $after = collect($qbit->listByCategory());
            $newByDiff = $after->pluck('hash')->first(function ($hash) use ($beforeHashes) {
                return $hash && !in_array($hash, $beforeHashes, true);
            });

            if ($newByDiff) {
                return (string) $newByDiff;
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

    private function isPresentOnQbit(QbitClient $qbit, string $hash): bool
    {
        $targetHash = strtolower(trim($hash));
        if ($targetHash === '') {
            return false;
        }

        for ($attempt = 0; $attempt < 12; $attempt++) {
            $items = collect($qbit->listByCategory());
            $found = $items->contains(function ($item) use ($targetHash) {
                $itemHash = strtolower(trim((string) ($item['hash'] ?? '')));
                return $itemHash !== '' && $itemHash === $targetHash;
            });

            if ($found) {
                return true;
            }

            usleep(1000000);
        }

        return false;
    }
}
