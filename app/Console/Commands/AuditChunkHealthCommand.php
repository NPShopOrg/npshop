<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Audita a saúde dos artefatos de chunk v3 (base + updates + DLCs), case-CORRETO
 * (a convenção de path no B2 é MAIÚSCULA, ver NpshopChunkGameV3Command:73 strtoupper).
 *
 * Path canônico que o servidor/NRO resolve:
 *   base   -> games/<UPPER TITLEID>/base/install.json     (+ manifest.json)
 *   update -> games/<UPPER BASE_TID>/update/install.json  (+ manifest.json)
 *   dlc    -> games/<UPPER PROGRAM_ID>/dlc/install.json    (+ manifest.json)
 *
 * Classifica cada linha:
 *   ok        -> install.json existe no path canônico (baixa chunkado)
 *   manifest  -> (subcaso de ok) install.json presente mas manifest.json AUSENTE
 *                (só afeta idempotência do re-chunk, não o serve; reportado à parte)
 *   inverted  -> (update) canônico ausente, mas program/update presente (dir errado)
 *   degraded  -> chunk ausente + NSP cru (url) presente -> NRO cai no legado (lento, funciona)
 *   broken    -> chunk ausente + NSP cru ausente -> loop "Resolvendo/erro"
 *
 * Paralelize com --shards=N --shard=i (sharding por CRC32 do titleid canônico).
 */
class AuditChunkHealthCommand extends Command
{
    protected $signature = 'nps:audit-chunk-health
        {type=both : base|update|dlc|both|all  (both=update+dlc; all=base+update+dlc)}
        {--limit=0 : limita nº de linhas por tipo (0 = todas)}
        {--shards=1 : total de workers paralelos (sharding por CRC32 do titleid canônico)}
        {--shard=0 : índice deste worker, 0-based}
        {--manifest : também checa manifest.json (reporta os que têm install mas não manifest)}
        {--dump= : diretório para escrever CSVs degraded/broken/manifest_<type>_<shard>.csv}
        {--json= : arquivo JSON de resumo (agregável); default <dump>/audit_<type>_<shard>.json}';

    protected $description = 'Audita artefatos de chunk v3 (base/update/dlc): install.json + manifest.json, case-correto; classifica ok/inverted/degraded/broken';

    private \Aws\S3\S3Client $s3;
    private string $bucket;

    public function handle(): int
    {
        $c = (array) config('filesystems.disks.b2');
        $this->s3 = new \Aws\S3\S3Client([
            'version' => 'latest',
            'region' => $c['region'] ?? 'us-east-005',
            'endpoint' => $c['endpoint'] ?? null,
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => $c['key'] ?? '', 'secret' => $c['secret'] ?? ''],
        ]);
        $this->bucket = (string) ($c['bucket'] ?? 'npshop');

        $type = strtolower((string) $this->argument('type'));
        $types = match ($type) {
            'both' => ['update', 'dlc'],
            'all' => ['base', 'update', 'dlc'],
            default => [$type],
        };

        foreach ($types as $t) {
            $this->auditType($t);
        }

        return self::SUCCESS;
    }

    private function auditType(string $type): int
    {
        // Fonte por tipo. Para base, o titleid canônico é o próprio titleid do game.
        if ($type === 'base') {
            $q = DB::table('games')->whereNotNull('chunked_at')->where('storage_provider', 'b2');
            $cols = ['id', DB::raw('titleid as base_title_id'), DB::raw('titleid as program_id'), 'url'];
        } else {
            $table = $type === 'update' ? 'game_updates' : 'game_dlcs';
            $q = DB::table($table)->where('storage_provider', 'b2');
            if ($type === 'update') {
                $q->where('version_int', '>', 0);
            }
            $cols = ['id', 'base_title_id', 'program_id', 'url'];
        }

        $limit = (int) $this->option('limit');
        if ($limit > 0) {
            $q->limit($limit);
        }
        $rows = $q->get($cols);

        // Sharding por CRC32 do titleid canônico (mesma convenção do audit-install-map).
        $shards = max(1, (int) $this->option('shards'));
        $shard = max(0, (int) $this->option('shard'));
        if ($shards > 1) {
            $rows = $rows->filter(function ($r) use ($type, $shards, $shard) {
                $canonTid = strtolower((string) ($type === 'dlc' ? $r->program_id : $r->base_title_id));
                return (crc32($canonTid) % $shards) === $shard;
            })->values();
        }

        $checkManifest = (bool) $this->option('manifest');

        $this->newLine();
        $this->info("=== {$type} : {$rows->count()} linhas (shard {$shard}/{$shards}) ===");
        $bar = $this->output->createProgressBar($rows->count());
        $bar->start();

        $ok = 0;
        $manifestMissing = [];
        $inverted = [];
        $degradedRows = [];
        $broken = [];

        foreach ($rows as $r) {
            $canonTid = strtoupper((string) ($type === 'dlc' ? $r->program_id : $r->base_title_id));
            $dir = "games/{$canonTid}/{$type}";
            $canon = "{$dir}/install.json";

            if ($this->exists($canon)) {
                $ok++;
                if ($checkManifest && !$this->exists("{$dir}/manifest.json")) {
                    $manifestMissing[] = [(int) $r->id, strtoupper((string) $r->base_title_id), strtoupper((string) $r->program_id)];
                }
                $bar->advance();
                continue;
            }

            // update: checa dir errado (program id) = invertido.
            if ($type === 'update') {
                $progDir = 'games/' . strtoupper((string) $r->program_id) . '/update/install.json';
                if ($this->exists($progDir)) {
                    $inverted[] = [strtoupper((string) $r->base_title_id), strtoupper((string) $r->program_id)];
                    $bar->advance();
                    continue;
                }
            }

            // chunk ausente: NSP cru ainda existe? (fallback legado)
            $url = trim((string) $r->url);
            $row = [(int) $r->id, strtoupper((string) $r->base_title_id), strtoupper((string) $r->program_id), $url];
            if ($url !== '' && $this->exists(ltrim($url, '/'))) {
                $degradedRows[] = $row;
            } else {
                $broken[] = $row;
            }
            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $summary = [
            'type' => $type,
            'shard' => $shard,
            'shards' => $shards,
            'total' => $rows->count(),
            'ok' => $ok,
            'manifest_missing' => $manifestMissing,
            'inverted' => $inverted,
            'degraded' => $degradedRows,
            'broken' => $broken,
        ];

        // Dump CSVs (opcional) e JSON de resumo (agregável).
        $dumpDir = trim((string) $this->option('dump'));
        if ($dumpDir !== '') {
            if (!is_dir($dumpDir)) {
                @mkdir($dumpDir, 0775, true);
            }
            $this->writeCsv("{$dumpDir}/degraded_{$type}_{$shard}.csv", $degradedRows);
            $this->writeCsv("{$dumpDir}/broken_{$type}_{$shard}.csv", $broken);
            if ($checkManifest) {
                $this->writeCsv("{$dumpDir}/manifest_missing_{$type}_{$shard}.csv", $manifestMissing, ['id', 'base_title_id', 'program_id']);
            }
        }
        $jsonPath = trim((string) $this->option('json'));
        if ($jsonPath === '' && $dumpDir !== '') {
            $jsonPath = "{$dumpDir}/audit_{$type}_{$shard}.json";
        }
        if ($jsonPath !== '') {
            @mkdir(dirname($jsonPath), 0775, true);
            file_put_contents($jsonPath, json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        $this->line("  ok (chunkado): {$ok}");
        if ($checkManifest) {
            $this->line('  sem manifest.json (install ok): ' . count($manifestMissing));
        }
        if ($type === 'update') {
            $this->line('  invertido (dir errado): ' . count($inverted));
        }
        $this->line('  degradado (sem chunk, NSP cru presente): ' . count($degradedRows));
        $this->line('  QUEBRADO (chunk + NSP ausentes = loop): ' . count($broken));

        return self::SUCCESS;
    }

    private function writeCsv(string $path, array $rows, array $header = ['id', 'base_title_id', 'program_id', 'url']): void
    {
        $fh = fopen($path, 'w');
        fputcsv($fh, $header);
        foreach ($rows as $row) {
            fputcsv($fh, $row);
        }
        fclose($fh);
    }

    /**
     * headObject com retry/backoff. Só 404 REAL = ausente; throttling/5xx/rede
     * retentam — senão o audit classifica errado (falso "degraded/broken") sob
     * carga (milhares de heads rápidos disparam SlowDown do B2).
     */
    private function exists(string $key): bool
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            try {
                $this->s3->headObject(['Bucket' => $this->bucket, 'Key' => $key]);
                return true;
            } catch (\Aws\S3\Exception\S3Exception $e) {
                if ((int) $e->getStatusCode() === 404) {
                    return false;
                }
                usleep((int) ((2 ** $attempt) * 120000));
            } catch (\Throwable) {
                usleep((int) ((2 ** $attempt) * 120000));
            }
        }
        return true; // esgotou sem 404: assume presente (conservador)
    }
}
