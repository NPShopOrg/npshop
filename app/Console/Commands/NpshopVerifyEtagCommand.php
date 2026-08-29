<?php

namespace App\Console\Commands;

use Aws\S3\S3Client;
use Illuminate\Console\Command;

/**
 * Verificação BARATA de integridade dos chunks — SEM baixar nada.
 *
 * O ETag que o B2 devolve no list_objects É o MD5 do objeto (upload single-part),
 * de graça. O manifest passou a guardar `md5` por chunk (chunk-game-v3). Então dá
 * pra conferir bit-a-bit comparando ETag(list) == manifest.md5, com ZERO download
 * (vs o npshop:verify-chunks-v3 que re-baixa os 20TB).
 *
 * Chunks antigos (manifest sem `md5`) saem como SEM-MD5: use npshop:verify-truncated
 * (tamanho, grátis) ou re-chunke p/ ganhar o md5.
 *
 * Uso: php artisan npshop:verify-etag [--titleid=] [--type=base|update|dlc|all] [--limit=N] [--json=]
 */
class NpshopVerifyEtagCommand extends Command
{
    protected $signature = 'npshop:verify-etag
        {--titleid= : Verifica só este Title ID}
        {--type=all  : base | update | dlc | all}
        {--limit=0   : Para após N pastas}
        {--json=     : Escreve as pastas com problema (JSON)}';

    protected $description = 'Verifica hashes dos chunks via ETag(B2)==manifest.md5, sem download (barato).';

    private S3Client $s3;
    private string $bucket;

    public function handle(): int
    {
        [$this->s3, $this->bucket] = $this->s3();
        $type    = (string) $this->option('type');
        $titleId = strtoupper(trim((string) $this->option('titleid')));
        $limit   = (int) $this->option('limit');
        $prefix  = $titleId !== '' ? "games/{$titleId}/" : 'games/';

        // 1. Lista tudo uma vez: por pasta guarda etag de cada chunk (.bin) + tem manifest.
        $this->info("Listando {$prefix} (ETags grátis) ...");
        $folders = [];
        $paginator = $this->s3->getPaginator('ListObjectsV2', ['Bucket' => $this->bucket, 'Prefix' => $prefix]);
        foreach ($paginator as $page) {
            foreach ($page['Contents'] ?? [] as $obj) {
                $key = $obj['Key'];
                $parts = explode('/', $key);
                if (count($parts) < 4) continue;
                $folder = "{$parts[0]}/{$parts[1]}/{$parts[2]}/";
                if ($type !== 'all' && $parts[2] !== $type) continue;
                if (preg_match('/(\d{6}\.bin)$/', $key, $m)) {
                    $folders[$folder]['etags'][$m[1]] = strtolower(trim($obj['ETag'], '"'));
                } elseif (str_ends_with($key, '/manifest.json')) {
                    $folders[$folder]['manifest'] = true;
                }
            }
        }
        $targets = array_filter($folders, fn ($d) => !empty($d['etags']) && !empty($d['manifest']));
        $this->line('  ' . count($targets) . ' pastas com chunks+manifest');

        // 2. Por pasta: carrega manifest (barato) e compara md5<->etag.
        $stats = ['OK' => 0, 'MISMATCH' => 0, 'SEM_MD5' => 0, 'FALTA_CHUNK' => 0, 'ERRO' => 0];
        $bad = [];
        $i = 0;
        foreach ($targets as $folder => $d) {
            if ($limit > 0 && $i >= $limit) break;
            $i++;
            try {
                $man = json_decode((string) $this->s3->getObject(['Bucket' => $this->bucket, 'Key' => $folder . 'manifest.json'])['Body'], true);
            } catch (\Throwable) {
                $stats['ERRO']++;
                continue;
            }
            $chunks = $man['chunks'] ?? [];
            if (!$chunks || !isset($chunks[0]['md5'])) {
                $stats['SEM_MD5']++;
                continue;
            }
            $mismatch = 0; $missing = 0;
            foreach ($chunks as $c) {
                $name = $c['name'] ?? sprintf('%06d.bin', $c['index']);
                $etag = $d['etags'][$name] ?? null;
                if ($etag === null) { $missing++; continue; }
                if ($etag !== strtolower($c['md5'])) $mismatch++;
            }
            if ($missing > 0 && $mismatch === 0) {
                $stats['FALTA_CHUNK']++;
                $bad[] = ['folder' => $folder, 'status' => 'FALTA_CHUNK', 'missing' => $missing];
            } elseif ($mismatch > 0) {
                $stats['MISMATCH']++;
                $bad[] = ['folder' => $folder, 'status' => 'MISMATCH', 'mismatch' => $mismatch, 'chunks' => count($chunks)];
            } else {
                $stats['OK']++;
            }
        }

        // 3. Relatório.
        $this->newLine();
        $this->info('===== RESUMO (zero download) =====');
        foreach ($stats as $s => $c) $this->line("  {$s}: {$c}");
        if ($bad) {
            $this->newLine();
            $this->warn('===== PROBLEMAS (' . count($bad) . ') =====');
            foreach ($bad as $b) {
                $p = explode('/', $b['folder']);
                $this->line("  {$p[1]} {$p[2]} [{$b['status']}] " . json_encode(array_diff_key($b, ['folder' => 1, 'status' => 1])));
            }
        }
        if ($stats['SEM_MD5'] > 0) {
            $this->comment("  ({$stats['SEM_MD5']} pastas sem md5 no manifest — chunks antigos; use npshop:verify-truncated ou re-chunke)");
        }
        $json = trim((string) $this->option('json'));
        if ($json !== '') file_put_contents($json, json_encode($bad, JSON_PRETTY_PRINT));
        return ($stats['MISMATCH'] > 0 || $stats['FALTA_CHUNK'] > 0) ? self::FAILURE : self::SUCCESS;
    }

    /** @return array{0:S3Client,1:string} */
    private function s3(): array
    {
        $c = config('filesystems.disks.b2');
        return [
            new S3Client([
                'version'                 => 'latest',
                'region'                  => $c['region'],
                'endpoint'                => $c['endpoint'],
                'use_path_style_endpoint' => true,
                'credentials'             => ['key' => $c['key'], 'secret' => $c['secret']],
            ]),
            $c['bucket'],
        ];
    }
}
