<?php

namespace App\Services\CatalogIntegrity;

use App\Models\Game;
use App\Models\Torrent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Integridade do catálogo x B2. Verifica as ENTRADAS de conteúdo (torrent,
 * multipart admin e qualquer coisa que gere NSP/chunk no B2) sob 4 ângulos:
 *
 *  1. temp_leaks     — sobras de temporários (conv_*, torrent_*) que enchem o
 *                      disco quando um worker morre antes do finally. Foi o que
 *                      causou o "table is full" (ibdata1 sem autoextend).
 *  2. stuck_chunk    — torrents que subiram pro B2 mas o chunk não concluiu.
 *  3. source_health  — fontes NSP corrompidas: truncadas (PFS0 reivindica mais
 *                      bytes do que o arquivo tem — foi o bug dos 13312), header
 *                      não-PFS0, ou órfãs (sem manifest e sem NSP).
 *  4. resumo agregado + cache.
 *
 * As checagens caras (HEAD/range read por jogo) são LIMITADAS aos candidatos
 * a chunk sem manifest (o conjunto suspeito), não ao catálogo inteiro.
 */
class CatalogIntegrityService
{
    private const CACHE_KEY = 'catalog_integrity:v1';
    private const CACHE_TTL = 600; // 10 min
    private const MIN_SIZE = 64 * 1024 * 1024;

    public function summary(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::CACHE_KEY);
        }

        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            $temp = $this->tempLeaks();
            $stuck = $this->stuckChunkTorrents();
            $source = $this->sourceHealth();
            $images = $this->imageHealth();
            $chunk  = $this->chunkCoverage();

            // Só temporários STALE (>6h) contam como problema — os recentes são
            // torrents/uploads em processamento (working set normal).
            $issues = $temp['stale_count'] + count($stuck) + $source['truncated_count']
                + $source['not_pfs0_count'] + $source['orphan_count'] + $images['broken_count'];

            return [
                'ok'          => $issues === 0,
                'issue_count' => $issues,
                'temp_leaks'  => $temp,
                'stuck_chunk' => $stuck,
                'source'      => $source,
                'images'      => $images,
                'chunk'       => $chunk,
                'generated_at' => now()->toIso8601String(),
            ];
        });
    }

    /**
     * Temporários stale que deveriam ter sido limpos pós chunk+envio.
     * @return array{dirs:array<int,array{path:string,mb:float,age_h:float}>,total_mb:float}
     */
    public function tempLeaks(): array
    {
        $roots = [
            storage_path('app/tmp_admin_uploads') => 'conv_*',
            storage_path('app/tmp_torrents')      => 'torrent_*',
            storage_path('app/xci_convert')       => '*',
        ];
        $dirs = [];
        $totalBytes = 0;
        $staleBytes = 0;
        $staleCount = 0;
        foreach ($roots as $root => $pattern) {
            foreach (glob(rtrim($root, '/') . '/' . $pattern) ?: [] as $dir) {
                if (!is_dir($dir)) {
                    continue;
                }
                $bytes = $this->dirSize($dir);
                $ageH = (time() - (int) @filemtime($dir)) / 3600;
                $stale = $ageH > 6; // >6h sem tocar = worker morto deixou órfão
                $totalBytes += $bytes;
                if ($stale) {
                    $staleBytes += $bytes;
                    $staleCount++;
                }
                $dirs[] = [
                    'path'  => str_replace(storage_path(), 'storage', $dir),
                    'mb'    => round($bytes / 1048576, 1),
                    'age_h' => round($ageH, 1),
                    'stale' => $stale,
                ];
            }
        }
        usort($dirs, fn ($a, $b) => $b['mb'] <=> $a['mb']);
        return [
            'dirs'        => $dirs,
            'total_mb'    => round($totalBytes / 1048576, 1),
            'stale_mb'    => round($staleBytes / 1048576, 1),
            'stale_count' => $staleCount,
        ];
    }

    /**
     * Torrents já enviados ao B2 cujo chunk não terminou (state != done/skipped).
     * @return array<int,array{id:int,name:string,state:string}>
     */
    public function stuckChunkTorrents(): array
    {
        $out = [];
        $rows = Torrent::query()
            ->whereIn('status', ['uploaded', 'completed'])
            ->whereNotNull('chunk_status')
            ->orderByDesc('id')->limit(200)->get(['id', 'name', 'chunk_status']);
        foreach ($rows as $t) {
            $state = (string) (($t->chunk_status['state'] ?? '') ?: 'sem_status');
            if (!in_array($state, ['done', 'skipped'], true)) {
                $out[] = ['id' => $t->id, 'name' => (string) $t->name, 'state' => $state];
            }
        }
        return $out;
    }

    /**
     * Saúde das fontes: candidatos a chunk (Switch, b2, >64MiB, .nsp) SEM
     * manifest — verifica truncamento (PFS0 reivindicado > tamanho real),
     * header não-PFS0, e órfãos (nem NSP nem manifest).
     *
     * @return array{checked:int,truncated:array,not_pfs0:array,orphan:array,ok_pending:array,truncated_count:int,not_pfs0_count:int,orphan_count:int}
     */
    public function sourceHealth(int $limit = 300): array
    {
        $local = collect(glob(storage_path('app/v3/games/*/base/manifest.json'), GLOB_NOSORT))
            ->map(fn ($p) => strtoupper(basename(dirname(dirname($p)))))->flip();

        $rows = Game::query()->where('console', 'Switch')->where('is_active', 1)->whereNull('deleted_at')
            ->where('storage_provider', 'b2')->whereNotNull('url')->where('url', '!=', '')
            ->whereRaw('LOWER(url) LIKE ?', ['%.nsp'])
            ->whereRaw('CAST(fileSize AS UNSIGNED) > ?', [self::MIN_SIZE])
            ->limit($limit)->get(['titleid', 'url', 'title']);

        $truncated = $notPfs0 = $orphan = $okPending = [];
        $checked = 0;

        foreach ($rows as $g) {
            $tid = strtoupper(trim((string) $g->titleid));
            if ($local->has($tid)) {
                continue; // já chunkado
            }
            $checked++;
            $url = $this->cdnBase() . ltrim((string) $g->url, '/');
            $size = $this->contentLength($url);
            if ($size <= 0) {
                $orphan[] = ['titleid' => $tid, 'title' => (string) $g->title];
                continue;
            }
            $magic = $this->readRange($url, 0, 4);
            if ($magic !== 'PFS0') {
                $notPfs0[] = ['titleid' => $tid, 'title' => (string) $g->title];
                continue;
            }
            $claimed = $this->pfs0ClaimedSize($url);
            if ($claimed !== null && $claimed > $size) {
                $truncated[] = [
                    'titleid' => $tid, 'title' => (string) $g->title,
                    'missing' => $claimed - $size, 'size' => $size,
                ];
            } else {
                $okPending[] = ['titleid' => $tid, 'title' => (string) $g->title];
            }
        }

        return [
            'checked'         => $checked,
            'truncated'       => $truncated,
            'not_pfs0'        => $notPfs0,
            'orphan'          => $orphan,
            'ok_pending'      => $okPending,
            'truncated_count' => count($truncated),
            'not_pfs0_count'  => count($notPfs0),
            'orphan_count'    => count($orphan),
        ];
    }

    /**
     * Cobertura de chunk (base/update/dlc): quantos já têm manifest v3 vs total.
     * Fonte = flags chunked_at/update_chunked_at, sincronizadas dos manifests do
     * B2 pelo nps:sync-chunked-flag (a cada 15min) — reflete a varredura ao vivo.
     *
     * @return array<string,array{done:int,total:int,percent:int}>
     */
    public function chunkCoverage(): array
    {
        $baseQ = fn () => DB::table('games')->where('console', 'Switch')->where('is_active', 1)
            ->whereNull('deleted_at')->whereNotNull('url')->where('url', 'like', 'games/%');
        $baseTotal = $baseQ()->count();
        $baseDone  = $baseQ()->whereNotNull('chunked_at')->count();

        $updJoin = fn () => DB::table('game_updates')->join('games', function ($j) {
            $j->on('game_updates.base_title_id', '=', 'games.titleid')
              ->where('games.console', 'Switch')->where('games.is_active', 1)->whereNull('games.deleted_at');
        })->whereNotNull('game_updates.url')->where('game_updates.url', 'like', 'games/%');
        $updTotal = $updJoin()->distinct('game_updates.base_title_id')->count('game_updates.base_title_id');
        $updDone  = $updJoin()->whereNotNull('games.update_chunked_at')
            ->distinct('game_updates.base_title_id')->count('game_updates.base_title_id');

        $dlcQ = fn () => DB::table('game_dlcs')->whereNotNull('url')->where('url', 'like', 'games/%');
        $dlcTotal = $dlcQ()->count();
        $dlcDone  = $dlcQ()->whereNotNull('chunked_at')->count();

        $mk = static fn (int $done, int $total): array => [
            'done' => $done, 'total' => $total,
            'percent' => $total > 0 ? (int) floor(min($done, $total) / $total * 100) : 100,
        ];

        return [
            'base'    => $mk($baseDone, $baseTotal),
            'update'  => $mk($updDone, $updTotal),
            'dlc'     => $mk($dlcDone, $dlcTotal),
            'overall' => $mk($baseDone + $updDone + $dlcDone, $baseTotal + $updTotal + $dlcTotal),
        ];
    }

    /**
     * Verifica se o image_url dos games Switch ativos mais RECENTES resolve (200).
     * Recentes concentram os problemas de upload novo (imagem ficou só local e
     * não subiu pro B2, ou campo image quebrado). HEAD concorrente.
     *
     * @return array{checked:int,broken:array,broken_count:int}
     */
    public function imageHealth(int $limit = 120): array
    {
        $rows = Game::query()->where('console', 'Switch')->where('is_active', 1)->whereNull('deleted_at')
            ->whereNotNull('image')->where('image', '!=', '')
            ->orderByDesc('id')->limit($limit)->get(['titleid', 'title', 'image']);

        $checks = [];
        foreach ($rows as $g) {
            $url = $g->image_url;
            if ($url) {
                $checks[] = ['tid' => strtoupper(trim((string) $g->titleid)), 'title' => (string) $g->title, 'url' => $url];
            }
        }
        $codes = $this->headBatch(array_column($checks, 'url'), 30);

        $broken = [];
        foreach ($checks as $c) {
            $code = $codes[$c['url']] ?? 0;
            if ($code !== 200) {
                $broken[] = ['titleid' => $c['tid'], 'title' => $c['title'], 'code' => $code];
            }
        }
        return ['checked' => count($checks), 'broken' => $broken, 'broken_count' => count($broken)];
    }

    /**
     * HEAD concorrente. @param array<int,string> $urls
     * @return array<string,int> url => http_code
     */
    private function headBatch(array $urls, int $concurrency = 30): array
    {
        $result = [];
        foreach (array_chunk(array_values(array_unique($urls)), $concurrency) as $batch) {
            $mh = curl_multi_init();
            $handles = [];
            foreach ($batch as $u) {
                $ch = curl_init($u);
                curl_setopt_array($ch, [
                    CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 8,
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[$u] = $ch;
            }
            $running = null;
            do {
                curl_multi_exec($mh, $running);
                if ($running) {
                    curl_multi_select($mh, 1.0);
                }
            } while ($running > 0);
            foreach ($handles as $u => $ch) {
                $result[$u] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }
            curl_multi_close($mh);
        }
        return $result;
    }

    /** Reivindicado pelo PFS0 = dataOffset + max(entry.offset + entry.size). */
    private function pfs0ClaimedSize(string $url): ?int
    {
        $hdr = $this->readRange($url, 0, 0x10);
        if (strlen($hdr) < 0x10 || substr($hdr, 0, 4) !== 'PFS0') {
            return null;
        }
        $numFiles = unpack('V', substr($hdr, 4, 4))[1];
        $strTab = unpack('V', substr($hdr, 8, 4))[1];
        if ($numFiles <= 0 || $numFiles > 4096) {
            return null;
        }
        $entriesLen = $numFiles * 0x18;
        $ent = $this->readRange($url, 0x10, $entriesLen);
        if (strlen($ent) < $entriesLen) {
            return null;
        }
        $dataOff = 0x10 + $entriesLen + $strTab;
        $max = 0;
        for ($i = 0; $i < $numFiles; $i++) {
            $e = unpack('Poff/Psize', substr($ent, $i * 0x18, 16));
            $max = max($max, $e['off'] + $e['size']);
        }
        return $dataOff + $max;
    }

    private function readRange(string $url, int $offset, int $length): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RANGE => $offset . '-' . ($offset + $length - 1),
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $d = curl_exec($ch);
        curl_close($ch);
        return is_string($d) ? $d : '';
    }

    private function contentLength(string $url): int
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 15,
        ]);
        curl_exec($ch);
        $len = (float) curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($code >= 200 && $code < 300) ? (int) $len : 0;
    }

    private function dirSize(string $dir): int
    {
        $total = 0;
        try {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $total += (int) $f->getSize();
                }
            }
        } catch (\Throwable) {
            // ignora
        }
        return $total;
    }

    private function cdnBase(): string
    {
        return nps_cdn_base_url() . '/';
    }
}
