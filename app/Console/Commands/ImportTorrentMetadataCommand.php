<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carrega no banco os dois JSON de metadados de torrent.
 *
 * O formato é detectado pelo conteúdo, não pelo nome do arquivo: um traz
 * `infoHash`+`titleId` (índice resolvido), o outro traz `magnet` (inventário de
 * releases). Reimportar é seguro — é upsert por infohash.
 */
class ImportTorrentMetadataCommand extends Command
{
    protected $signature = 'nps:import-torrent-metadata
        {file* : um ou mais JSON (índice de metadados e/ou lista de magnets)}
        {--chunk=500 : linhas por lote no upsert}';

    protected $description = 'Importa índice de metadados (infohash->titleId+arte) e lista de magnets';

    public function handle(): int
    {
        foreach ((array) $this->argument('file') as $path) {
            if (!is_file($path)) {
                $this->error("Arquivo nao encontrado: {$path}");

                return self::FAILURE;
            }

            $rows = json_decode((string) file_get_contents($path), true);
            if (!is_array($rows) || $rows === []) {
                $this->error("JSON invalido ou vazio: {$path}");

                return self::FAILURE;
            }

            $first = $rows[0] ?? [];
            $this->line(basename($path) . ': ' . count($rows) . ' item(ns)');

            if (isset($first['infoHash']) && isset($first['titleId'])) {
                $this->importIndex($rows);
            } elseif (array_key_exists('magnet', $first)) {
                $this->importSources($rows);
            } else {
                $this->warn('  formato desconhecido — pulando');
            }
        }

        $this->newLine();
        $this->info('metadados: ' . DB::table('torrent_metadata_index')->count());
        $this->info('magnets:   ' . DB::table('torrent_sources')->count());
        $comMeta = DB::table('torrent_sources as s')
            ->join('torrent_metadata_index as m', 'm.info_hash', '=', 's.info_hash')
            ->count();
        $this->info('magnets com metadados: ' . $comMeta);

        return self::SUCCESS;
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function importIndex(array $rows): void
    {
        $chunk = max(50, (int) $this->option('chunk'));
        $now = now();
        $batch = [];
        $ok = 0;
        $bad = 0;

        foreach ($rows as $r) {
            $hash = $this->hash($r['infoHash'] ?? null);
            $tid = $this->titleId($r['titleId'] ?? null);
            if ($hash === null || $tid === null) {
                $bad++;
                continue;
            }

            $batch[] = [
                'info_hash' => $hash,
                'title_id' => $tid,
                'name' => $this->str($r['name'] ?? null, 500),
                'description' => $this->str($r['description'] ?? null, 65000),
                'publisher' => $this->str($r['publisher'] ?? null, 255),
                'intro' => $this->str($r['intro'] ?? null, 65000),
                'icon_url' => $this->str($r['iconUrl'] ?? null, 1000),
                'banner_url' => $this->str($r['bannerUrl'] ?? null, 1000),
                'categories' => $this->jsonOrNull($r['categories'] ?? null),
                'screenshots' => $this->jsonOrNull($r['screenshots'] ?? null),
                'match_reason' => $this->str($r['match'] ?? null, 255),
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $ok++;

            if (count($batch) >= $chunk) {
                $this->flushIndex($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $this->flushIndex($batch);
        }

        $this->line("  índice: {$ok} gravado(s), {$bad} descartado(s)");
    }

    /** @param array<int,array<string,mixed>> $batch */
    private function flushIndex(array $batch): void
    {
        DB::table('torrent_metadata_index')->upsert(
            $batch,
            ['info_hash'],
            ['title_id', 'name', 'description', 'publisher', 'intro', 'icon_url',
                'banner_url', 'categories', 'screenshots', 'match_reason', 'updated_at']
        );
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function importSources(array $rows): void
    {
        $chunk = max(50, (int) $this->option('chunk'));
        $now = now();
        $batch = [];
        $ok = 0;
        $semMagnet = 0;

        foreach ($rows as $r) {
            $magnet = trim((string) ($r['magnet'] ?? ''));
            $hash = $this->hashFromMagnet($magnet);
            if ($hash === null) {
                $semMagnet++;
                continue;
            }

            $batch[] = [
                'info_hash' => $hash,
                'magnet' => $magnet,
                'title' => $this->str($r['title'] ?? null, 500),
                'size_text' => $this->str($r['size'] ?? null, 64),
                'size_bytes' => $this->sizeToBytes((string) ($r['size'] ?? '')),
                'topic_id' => $this->str($r['topic_id'] ?? null, 32),
                'topic_url' => $this->str($r['url'] ?? null, 500),
                'year' => $this->str($r['year'] ?? null, 64),
                'genre' => $this->str($r['genre'] ?? null, 255),
                'developer' => $this->str($r['developer'] ?? null, 255),
                'publisher' => $this->str($r['publisher'] ?? null, 255),
                'interface_lang' => $this->str($r['interface_lang'] ?? null, 500),
                'voice_lang' => $this->str($r['voice_lang'] ?? null, 500),
                'package_format' => $this->str($r['image_format'] ?? null, 64),
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $ok++;

            if (count($batch) >= $chunk) {
                $this->flushSources($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $this->flushSources($batch);
        }

        $this->line("  magnets: {$ok} gravado(s), {$semMagnet} sem magnet válido");
    }

    /** @param array<int,array<string,mixed>> $batch */
    private function flushSources(array $batch): void
    {
        // `imported_at` fica DE FORA do update: reimportar a lista não pode
        // apagar a marca de quem já foi para o catálogo.
        DB::table('torrent_sources')->upsert(
            $batch,
            ['info_hash'],
            ['magnet', 'title', 'size_text', 'size_bytes', 'topic_id', 'topic_url',
                'year', 'genre', 'developer', 'publisher', 'interface_lang',
                'voice_lang', 'package_format', 'updated_at']
        );
    }

    private function hashFromMagnet(string $magnet): ?string
    {
        if (preg_match('/xt=urn:btih:([A-Fa-f0-9]{40})/', $magnet, $m)) {
            return strtoupper($m[1]);
        }

        return null;
    }

    private function hash(mixed $v): ?string
    {
        $h = strtoupper(trim((string) $v));

        return preg_match('/^[A-F0-9]{40}$/', $h) ? $h : null;
    }

    private function titleId(mixed $v): ?string
    {
        $t = strtoupper(trim((string) $v));

        return preg_match('/^[A-F0-9]{16}$/', $t) ? $t : null;
    }

    private function str(mixed $v, int $max): ?string
    {
        if (!is_string($v)) {
            return null;
        }
        $v = trim($v);

        return $v === '' ? null : Str::limit($v, $max, '');
    }

    private function jsonOrNull(mixed $v): ?string
    {
        if (!is_array($v) || $v === []) {
            return null;
        }

        return json_encode(array_values($v), JSON_UNESCAPED_UNICODE);
    }

    /** "8.4 GB" / "512 MB" -> bytes. Só para ordenar e estimar, não é exato. */
    private function sizeToBytes(string $text): ?int
    {
        if (!preg_match('/([\d.,]+)\s*(TB|GB|MB|KB)/i', $text, $m)) {
            return null;
        }
        $n = (float) str_replace(',', '.', $m[1]);
        $mult = match (strtoupper($m[2])) {
            'TB' => 1024 ** 4,
            'GB' => 1024 ** 3,
            'MB' => 1024 ** 2,
            default => 1024,
        };

        return (int) round($n * $mult);
    }
}
