<?php

namespace App\Jobs\Torrents;

use App\Models\Torrent;
use App\Services\Torrent\QbitClient;
use App\Services\Torrent\TorrentResourceGuard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class MonitorTorrentsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public function handle(QbitClient $qbit, ?TorrentResourceGuard $resourceGuard = null): void
    {
        try {
            try {
                $items = $qbit->listByCategory();
            } catch (\Throwable $e) {
                Log::warning('MonitorTorrentsJob skipped: qBittorrent unavailable', [
                    'error' => $e->getMessage(),
                ]);
                return;
            }

            $this->applyDownloadBackpressure($qbit, $items, $resourceGuard ?: app(TorrentResourceGuard::class));

            $byHash = [];
            $byName = [];
            $byNormalizedName = [];

            foreach ($items as $item) {
                $hash = strtolower(trim((string)($item['hash'] ?? '')));
                $name = (string)($item['name'] ?? '');
                $normalized = $this->normalizeName($name);
                if ($hash !== '') {
                    $byHash[$hash] = $item;
                }
                if ($name !== '') {
                    $byName[$name][] = $item;
                }
                if ($normalized !== '') {
                    $byNormalizedName[$normalized][] = $item;
                }
            }

            $stuckMinutes = (int) env('TORRENT_STUCK_TIMEOUT_MINUTES', 180);
            $missingMinutes = (int) env('TORRENT_MISSING_TIMEOUT_MINUTES', 3);

            Torrent::query()
                ->whereIn('status', [
                    Torrent::STATUS_QUEUED,
                    Torrent::STATUS_DOWNLOADING,
                    Torrent::STATUS_COMPLETED,
                    Torrent::STATUS_PROCESSING,
                    Torrent::STATUS_UPLOADING,
                    Torrent::STATUS_LIBRARY_SYNC,
                ])
                ->orderBy('id')
                ->chunkById(100, function ($torrents) use ($byHash, $byName, $byNormalizedName, $stuckMinutes, $missingMinutes, $items) {
                    foreach ($torrents as $torrent) {
                        /** @var Torrent $torrent */
                        $item = $torrent->hash ? ($byHash[strtolower((string) $torrent->hash)] ?? $byHash[$torrent->hash] ?? null) : null;
                        if (!$item && isset($byName[$torrent->name])) {
                            $matches = $this->liveMatchesNotOwnedByAnotherTorrent((int) $torrent->id, $byName[$torrent->name]);
                            if (count($matches) === 1) {
                                $item = $matches[0];
                            }
                        }
                        if (!$item) {
                            $normalizedTorrentName = $this->normalizeName((string) $torrent->name);
                            if ($normalizedTorrentName !== '' && isset($byNormalizedName[$normalizedTorrentName])) {
                                $matches = $this->liveMatchesNotOwnedByAnotherTorrent((int) $torrent->id, $byNormalizedName[$normalizedTorrentName]);
                                if (count($matches) === 1) {
                                    $item = $matches[0];
                                }
                            }
                        }
                        if (!$item) {
                            $item = $this->findFuzzyNameMatch((string) $torrent->name, $items, $torrent->id);
                        }

                        if (!$item) {
                            if ((float) $torrent->progress > (float) ($torrent->download_progress ?? 0)) {
                                $torrent->update([
                                    'download_progress' => (float) $torrent->progress,
                                ]);
                            }

                            if (
                                $torrent->status === Torrent::STATUS_DOWNLOADING
                                && (float) $torrent->progress > 0.0
                                && !$this->hasLocalPayload($torrent)
                                && $torrent->updated_at?->lt(now()->subMinutes($missingMinutes))
                            ) {
                                $torrent->update([
                                    'status' => Torrent::STATUS_FAILED,
                                    'library_status' => Torrent::LIBRARY_STATUS_FAILED,
                                    'error' => 'Torrent ausente no qBittorrent e sem payload local para concluir.',
                                ]);
                                Log::warning('Torrent marked failed due missing qBittorrent item and local payload', [
                                    'torrent_id' => $torrent->id,
                                    'hash' => $torrent->hash,
                                ]);
                                continue;
                            }

                            if (
                                $torrent->status === Torrent::STATUS_QUEUED
                                && !$this->hasLocalPayload($torrent)
                                && $torrent->updated_at?->lt(now()->subMinutes($missingMinutes))
                            ) {
                                $torrent->update([
                                    'status' => Torrent::STATUS_FAILED,
                                    'library_status' => Torrent::LIBRARY_STATUS_FAILED,
                                    'error' => 'Torrent ficou em fila sem vínculo no qBittorrent e sem payload local.',
                                ]);
                                Log::warning('Torrent marked failed due missing queued linkage', [
                                    'torrent_id' => $torrent->id,
                                    'hash' => $torrent->hash,
                                ]);
                                continue;
                            }

                            if ($torrent->status === Torrent::STATUS_DOWNLOADING && $torrent->updated_at?->lt(now()->subMinutes($stuckMinutes))) {
                                $torrent->update([
                                    'status' => Torrent::STATUS_FAILED,
                                    'library_status' => Torrent::LIBRARY_STATUS_FAILED,
                                    'error' => 'Torrent travado por tempo limite no monitor.',
                                ]);
                                Log::warning('Torrent marked failed due timeout', ['torrent_id' => $torrent->id]);
                            }
                            continue;
                        }

                        $previousStatus = (string) $torrent->status;
                        $progress = (float)($item['progress'] ?? 0);
                        $state = (string)($item['state'] ?? '');
                        $amountLeft = (int)($item['amount_left'] ?? -1);
                        $isCompletedOnQbit = $this->isCompletedOnQbit($progress, $state, $amountLeft);

                        $newStatus = $torrent->status;
                        if ($isCompletedOnQbit && !in_array($torrent->status, [
                            Torrent::STATUS_PROCESSING,
                            Torrent::STATUS_UPLOADING,
                            Torrent::STATUS_LIBRARY_SYNC,
                            Torrent::STATUS_UPLOADED,
                        ], true)) {
                            $newStatus = Torrent::STATUS_COMPLETED;
                        } elseif (!in_array($torrent->status, [
                            Torrent::STATUS_PROCESSING,
                            Torrent::STATUS_UPLOADING,
                            Torrent::STATUS_LIBRARY_SYNC,
                            Torrent::STATUS_UPLOADED,
                        ], true)) {
                            $newStatus = Torrent::STATUS_DOWNLOADING;
                        }

                        $detectedHash = (string)($item['hash'] ?? $torrent->hash);
                        $hashToPersist = $torrent->hash;
                        if ($detectedHash !== '' && ($torrent->hash === null || $torrent->hash === $detectedHash)) {
                            $alreadyUsed = Torrent::query()
                                ->where('hash', $detectedHash)
                                ->where('id', '!=', $torrent->id)
                                ->exists();
                            $hashToPersist = $alreadyUsed ? $torrent->hash : $detectedHash;
                        }

                        $torrent->update([
                            'hash' => $hashToPersist,
                            'name' => (string)($item['name'] ?? $torrent->name),
                            'progress' => $isCompletedOnQbit ? 1.0 : $progress,
                            'download_progress' => $isCompletedOnQbit ? 1.0 : $progress,
                            'save_path' => (string)($item['save_path'] ?? $torrent->save_path),
                            'status' => $newStatus,
                            'error' => null,
                        ]);

                        if ($isCompletedOnQbit && in_array($previousStatus, [Torrent::STATUS_QUEUED, Torrent::STATUS_DOWNLOADING], true)) {
                            Log::info('Torrent completed on qBittorrent, aguardando torrent:process-completed', [
                                'torrent_id'  => $torrent->id,
                                'hash'        => $torrent->hash,
                                'state'       => $state,
                                'amount_left' => $amountLeft,
                            ]);
                        }
                    }
                });
        } catch (\Throwable $e) {
            Log::error('MonitorTorrentsJob failed', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    private function applyDownloadBackpressure(QbitClient $qbit, array $items, TorrentResourceGuard $resourceGuard): void
    {
        $maxActive = $resourceGuard->maxActiveDownloads();
        $guard = $resourceGuard->check([(string) config('services.torrent.download_path', '')]);
        $trackedPaused = Cache::get('torrent:resource-paused-hashes', []);
        $trackedPaused = is_array($trackedPaused) ? $trackedPaused : [];

        $downloadItems = array_values(array_filter($items, fn ($item) => $this->isDownloadItem($item)));
        $active = array_values(array_filter($downloadItems, fn ($item) => $this->isActiveDownloadState((string) ($item['state'] ?? ''))));

        if (!($guard['ok'] ?? false)) {
            $hashes = $this->hashes($active);
            if ($hashes !== []) {
                $qbit->pause($hashes);
                $trackedPaused = array_values(array_unique(array_merge($trackedPaused, $hashes)));
                Cache::put('torrent:resource-paused-hashes', $trackedPaused, now()->addHours(12));
            }

            Log::info('MonitorTorrentsJob paused downloads due resource pressure', [
                'paused' => count($hashes),
                'reason' => $guard['reason'] ?? null,
            ]);
            return;
        }

        if (count($active) > $maxActive) {
            usort($active, function ($a, $b): int {
                $aProgress = (float) ($a['progress'] ?? 0);
                $bProgress = (float) ($b['progress'] ?? 0);
                if ($aProgress === $bProgress) {
                    return ((int) ($a['added_on'] ?? 0)) <=> ((int) ($b['added_on'] ?? 0));
                }

                return $bProgress <=> $aProgress;
            });

            $pause = array_slice($active, $maxActive);
            $hashes = $this->hashes($pause);
            if ($hashes !== []) {
                $qbit->pause($hashes);
                $trackedPaused = array_values(array_unique(array_merge($trackedPaused, $hashes)));
                Cache::put('torrent:resource-paused-hashes', $trackedPaused, now()->addHours(12));
                Log::info('MonitorTorrentsJob paused extra active downloads', [
                    'max_active' => $maxActive,
                    'paused' => count($hashes),
                ]);
            }

            return;
        }

        $slots = max(0, $maxActive - count($active));
        if ($slots <= 0 || $trackedPaused === []) {
            return;
        }

        $trackedSet = array_fill_keys(array_map('strtolower', $trackedPaused), true);
        $resume = [];
        foreach ($downloadItems as $item) {
            $hash = strtolower(trim((string) ($item['hash'] ?? '')));
            if ($hash === '' || !isset($trackedSet[$hash])) {
                continue;
            }
            if (!$this->isPausedDownloadState((string) ($item['state'] ?? ''))) {
                continue;
            }

            $resume[] = $hash;
            if (count($resume) >= $slots) {
                break;
            }
        }

        if ($resume === []) {
            return;
        }

        $qbit->resume($resume);
        $remaining = array_values(array_diff(array_map('strtolower', $trackedPaused), $resume));
        if ($remaining === []) {
            Cache::forget('torrent:resource-paused-hashes');
        } else {
            Cache::put('torrent:resource-paused-hashes', $remaining, now()->addHours(12));
        }

        Log::info('MonitorTorrentsJob resumed guarded downloads', [
            'resumed' => count($resume),
            'max_active' => $maxActive,
        ]);
    }

    private function isDownloadItem(array $item): bool
    {
        $hash = trim((string) ($item['hash'] ?? ''));
        $state = (string) ($item['state'] ?? '');
        $progress = (float) ($item['progress'] ?? 0);
        $amountLeft = (int) ($item['amount_left'] ?? -1);

        return $hash !== ''
            && !$this->isCompletedOnQbit($progress, $state, $amountLeft)
            && (str_contains($state, 'DL') || in_array($state, ['downloading', 'stalledDL', 'metaDL', 'forcedDL'], true));
    }

    private function isActiveDownloadState(string $state): bool
    {
        return in_array($state, ['downloading', 'stalledDL', 'metaDL', 'forcedDL', 'checkingDL'], true);
    }

    private function isPausedDownloadState(string $state): bool
    {
        return in_array($state, ['pausedDL', 'stoppedDL', 'queuedDL'], true);
    }

    private function hashes(array $items): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn ($item) => strtolower(trim((string) ($item['hash'] ?? ''))),
            $items
        ))));
    }

    private function normalizeName(string $name): string
    {
        $clean = mb_strtolower($name);
        $clean = str_replace([' iii ', ' ii ', ' iv ', ' vi ', ' vii ', ' viii ', ' ix ', ' x '], [' 3 ', ' 2 ', ' 4 ', ' 6 ', ' 7 ', ' 8 ', ' 9 ', ' 10 '], " {$clean} ");
        $clean = preg_replace('/\[[^\]]*\]/', '', $clean) ?? $clean;
        $clean = preg_replace('/\([^\)]*\)/', '', $clean) ?? $clean;
        $clean = preg_replace('/\b(plus|dlc|update|repack|multi|ns[pszx]?)\b/i', ' ', $clean) ?? $clean;
        $clean = preg_replace('/[^a-z0-9]+/i', ' ', $clean) ?? $clean;
        return trim($clean);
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

    private function isCompletedOnQbit(float $progress, string $state, int $amountLeft): bool
    {
        if ($progress >= 0.999 || $amountLeft === 0) {
            return true;
        }

        return in_array($state, [
            'uploading',
            'stalledUP',
            'queuedUP',
            'forcedUP',
            'checkingUP',
            'pausedUP',
        ], true);
    }

    private function hasLocalPayload(Torrent $torrent): bool
    {
        $name = trim((string) $torrent->name);
        if ($name === '') {
            return false;
        }

        $savePath = trim((string) $torrent->save_path);
        $downloadBase = trim((string) config('services.torrent.download_path', ''));
        $base = $savePath !== '' ? $savePath : $downloadBase;
        if ($base === '') {
            return false;
        }

        return file_exists($base . DIRECTORY_SEPARATOR . $name);
    }

    private function findFuzzyNameMatch(string $name, array $items, int $torrentId): ?array
    {
        $target = $this->normalizeName($name);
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
            $candidate = $this->normalizeName((string) ($item['name'] ?? ''));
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

            $hash = (string) ($item['hash'] ?? '');
            if ($hash !== '') {
                $alreadyLinked = Torrent::query()
                    ->where('id', '!=', $torrentId)
                    ->where('hash', $hash)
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

        if ($bestScore < 0.5) {
            return null;
        }

        if (($bestScore - $secondScore) < 0.1) {
            return null;
        }

        return $best;
    }
}
