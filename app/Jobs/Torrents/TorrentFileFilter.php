<?php

namespace App\Jobs\Torrents;

use App\Models\Game;
use App\Models\GameDlc;
use App\Models\GameUpdate;
use App\Services\Torrent\QbitClient;
use Illuminate\Support\Facades\Log;

/**
 * Inspects a torrent's file list after it's queued in qBittorrent and marks
 * redundant files as "do not download" (priority 0):
 *
 *  - BASE files whose game already exists in B2 → skip
 *  - UPDATE files where we already have a version >= the one in the torrent → skip
 *  - DLC files whose program_id already exists in B2 → skip
 */
class TorrentFileFilter
{
    // Nintendo Switch title-ID suffix rules:
    //   ends in 000 → base game
    //   ends in 800 → update
    //   anything else → DLC
    private const SUFFIX_BASE   = '000';
    private const SUFFIX_UPDATE = '800';

    // Extensions we care about filtering; others (RAR parts, etc.) are ignored.
    private const GAME_EXTENSIONS = ['nsp', 'nsz', 'xci', 'xcz'];

    public function apply(QbitClient $qbit, string $hash, bool $force = false): void
    {
        if ($force) {
            Log::info('TorrentFileFilter: force_download set — skipping smart-skip', ['hash' => $hash]);
            return;
        }

        $files = [];
        // qBit may not index file list immediately after add; retry briefly.
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $files = $qbit->getTorrentFiles($hash);
            if (!empty($files)) {
                break;
            }
            usleep(800000);
        }

        if (empty($files)) {
            Log::info('TorrentFileFilter: no files returned by qBit, skipping smart-skip', ['hash' => $hash]);
            return;
        }

        $skipIndices = [];

        foreach ($files as $file) {
            $index    = (int) ($file['index'] ?? $file['id'] ?? -1);
            $filename = (string) ($file['name'] ?? '');

            if ($index < 0 || $filename === '') {
                continue;
            }

            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            if (!in_array($ext, self::GAME_EXTENSIONS, true)) {
                continue;
            }

            $parsed = $this->parseFilename($filename);
            if ($parsed === null) {
                continue;
            }

            ['type' => $type, 'base_titleid' => $baseTitleId, 'self_titleid' => $selfTitleId, 'version_int' => $versionInt] = $parsed;

            if ($type === 'base' && $this->baseGameExistsInB2($baseTitleId)) {
                $skipIndices[] = $index;
                Log::info('TorrentFileFilter: skipping base game (already in B2)', [
                    'hash'      => $hash,
                    'file'      => basename($filename),
                    'titleid'   => $baseTitleId,
                ]);
                continue;
            }

            if ($type === 'update' && $versionInt !== null && $this->haveUpdateVersionOrBetter($baseTitleId, $versionInt)) {
                $skipIndices[] = $index;
                Log::info('TorrentFileFilter: skipping update (already have >= version)', [
                    'hash'        => $hash,
                    'file'        => basename($filename),
                    'titleid'     => $baseTitleId,
                    'version_int' => $versionInt,
                ]);
                continue;
            }

            if ($type === 'dlc' && $this->dlcExistsInB2($selfTitleId)) {
                $skipIndices[] = $index;
                Log::info('TorrentFileFilter: skipping DLC (already in B2)', [
                    'hash' => $hash,
                    'file' => basename($filename),
                    'program_id' => $selfTitleId,
                    'base_titleid' => $baseTitleId,
                ]);
                continue;
            }
        }

        if (empty($skipIndices)) {
            return;
        }

        $qbit->setFilePriorities($hash, $skipIndices, 0);
        Log::info('TorrentFileFilter: marked files as do-not-download', [
            'hash'    => $hash,
            'skipped' => count($skipIndices),
        ]);
    }

    /**
     * Parses a Nintendo Switch filename to extract titleid, type, and version.
     * Returns null if the filename cannot be parsed meaningfully.
     */
    private function parseFilename(string $filename): ?array
    {
        $basename = pathinfo($filename, PATHINFO_FILENAME);

        // Extract 16-char hex TitleID (e.g. [01007EF00011E000] or bare in name)
        $titleId = null;
        if (preg_match('/\b([0-9A-Fa-f]{16})\b/', $basename, $m)) {
            $titleId = strtoupper($m[1]);
        }

        if ($titleId === null) {
            return null;
        }

        // Extract version integer: [v131072], (v131072), v131072_...
        $versionInt = null;
        if (preg_match('/[\[\(]v?(\d{1,10})[\]\)]/i', $basename, $vm)) {
            $versionInt = (int) $vm[1];
        } elseif (preg_match('/(?:^|[^A-Za-z0-9])v(\d{1,10})(?=[^0-9]|$)/i', $basename, $vm)) {
            $versionInt = (int) $vm[1];
        }

        $suffix = substr($titleId, -3);

        if ($suffix === self::SUFFIX_UPDATE) {
            $baseTitleId = substr_replace($titleId, '000', -3);
            return ['type' => 'update', 'base_titleid' => $baseTitleId, 'self_titleid' => $titleId, 'version_int' => $versionInt];
        }

        if ($suffix === self::SUFFIX_BASE) {
            return ['type' => 'base', 'base_titleid' => $titleId, 'self_titleid' => $titleId, 'version_int' => $versionInt];
        }

        // DLC — not filtered
        return ['type' => 'dlc', 'base_titleid' => substr_replace($titleId, '000', -3), 'self_titleid' => $titleId, 'version_int' => $versionInt];
    }

    private function baseGameExistsInB2(string $titleId): bool
    {
        return Game::query()
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [strtoupper(trim($titleId))])
            ->where('storage_provider', 'b2')
            ->exists();
    }

    private function haveUpdateVersionOrBetter(string $baseTitleId, int $versionInt): bool
    {
        $latest = GameUpdate::query()
            ->where('base_title_id', strtoupper(trim($baseTitleId)))
            ->max('version_int');

        return $latest !== null && (int) $latest >= $versionInt;
    }

    private function dlcExistsInB2(string $programId): bool
    {
        $programId = strtoupper(trim($programId));
        if ($programId === '') {
            return false;
        }

        return GameDlc::query()
            ->whereRaw('UPPER(TRIM(program_id)) = ?', [$programId])
            ->where('storage_provider', 'b2')
            ->exists();
    }
}
