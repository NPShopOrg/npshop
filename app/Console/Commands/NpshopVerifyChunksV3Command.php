<?php

namespace App\Console\Commands;

use Aws\S3\S3Client;
use Illuminate\Console\Command;

/**
 * Re-download every chunk from the CDN and verify its SHA-256 against manifest.json.
 * Catches corruption that happened during the original upload or CDN caching.
 *
 * Usage:
 *   php artisan npshop:verify-chunks-v3 [--titleid=<16hex>] [--type=base|update|dlc] [--limit=N]
 */
class NpshopVerifyChunksV3Command extends Command
{
    protected $signature = 'npshop:verify-chunks-v3
        {--titleid=   : Verify only this title ID}
        {--type=all   : base | update | dlc | all}
        {--limit=0    : Stop after N manifests (0 = unlimited)}
        {--fail-fast  : Abort on first corrupt chunk}';

    protected $description = 'Verify SHA-256 of every chunk in B2 against its manifest.json (download-and-hash via CDN).';

    private S3Client $s3;
    private string $bucket;
    private string $cdnBase = '';

    private int $manifests = 0;
    private int $chunks    = 0;
    private int $ok        = 0;
    private int $bad       = 0;

    public function handle(): int
    {
        $type     = strtolower(trim((string) $this->option('type')));
        $limit    = (int) $this->option('limit');
        $titleid  = strtoupper(trim((string) $this->option('titleid')));
        $failFast = (bool) $this->option('fail-fast');
        $this->cdnBase = nps_cdn_base_url() . '/';

        [$this->s3, $this->bucket] = $this->s3();

        if ($titleid !== '') {
            // Single title: guess the manifest key from type option.
            $types = $type === 'all' ? ['base', 'update', 'dlc'] : [$type];
            foreach ($types as $t) {
                $key = $this->manifestKey($t, $titleid, $titleid);
                if ($this->keyExists($key)) {
                    $this->verifyManifest($key, $failFast);
                }
            }
        } else {
            foreach ($this->collectKeys($type, $limit) as $key) {
                $this->verifyManifest($key, $failFast);
                if ($failFast && $this->bad > 0) break;
                if ($limit > 0 && $this->manifests >= $limit) break;
            }
        }

        $this->info(sprintf(
            'Concluído: manifests=%d chunks=%d ok=%d corrompidos=%d',
            $this->manifests, $this->chunks, $this->ok, $this->bad
        ));
        return $this->bad > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function verifyManifest(string $key, bool $failFast): void
    {
        try {
            $body = (string) $this->s3->getObject(['Bucket' => $this->bucket, 'Key' => $key])['Body'];
        } catch (\Throwable $e) {
            $this->warn("  ✗ (manifest inacessível) {$key}: " . $e->getMessage());
            $this->manifests++;
            return;
        }

        $m = json_decode($body, true);
        if (!is_array($m) || empty($m['chunks'])) {
            $this->warn("  ✗ (manifest inválido) {$key}");
            $this->manifests++;
            return;
        }

        $dir   = rtrim(dirname($key), '/');
        $total = count($m['chunks']);
        $this->line("  [{$dir}]  {$total} chunks");
        $this->manifests++;

        foreach ($m['chunks'] as $chunk) {
            $name      = $chunk['name'] ?? '';
            $expected  = strtolower((string) ($chunk['sha256'] ?? ''));
            $chunkUrl  = $this->cdnBase . $dir . '/' . $name;
            $this->chunks++;

            if ($name === '' || $expected === '') {
                $this->warn("    ✗ chunk sem nome/sha256 em {$key}");
                $this->bad++;
                if ($failFast) return;
                continue;
            }

            $got = $this->hashFromCdn($chunkUrl);
            if ($got === null) {
                $this->warn("    ✗ download falhou: {$name}");
                $this->bad++;
                if ($failFast) return;
                continue;
            }

            if ($got !== $expected) {
                $this->warn(sprintf('    ✗ SHA MISMATCH %s exp=%s got=%s', $name, $expected, $got));
                $this->bad++;
                if ($failFast) return;
            } else {
                $this->line("    ✓ {$name}");
                $this->ok++;
            }
        }
    }

    /** Stream the chunk from CDN and compute SHA-256 without buffering the whole file. */
    private function hashFromCdn(string $url): ?string
    {
        $ctx = hash_init('sha256');
        $ch  = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT        => 300,
            CURLOPT_WRITEFUNCTION  => function ($curl, $data) use ($ctx) {
                hash_update($ctx, $data);
                return strlen($data);
            },
        ]);
        $ok = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ($ok && $http === 200) ? hash_final($ctx) : null;
    }

    /** List all manifest.json keys in B2 for the requested type(s). */
    private function collectKeys(string $type, int $limit): \Generator
    {
        $patterns = match ($type) {
            'base'   => ['games/*/base/manifest.json'],
            'update' => ['games/*/update/manifest.json'],
            'dlc'    => ['games/*/dlc/manifest.json'],
            default  => ['games/*/base/manifest.json', 'games/*/update/manifest.json', 'games/*/dlc/manifest.json'],
        };

        $found = 0;
        foreach ($patterns as $prefix) {
            // Use list-objects prefix up to the wildcard.
            $listPrefix = substr($prefix, 0, strpos($prefix, '*'));
            $paginator  = $this->s3->getPaginator('ListObjectsV2', [
                'Bucket' => $this->bucket,
                'Prefix' => $listPrefix,
            ]);
            foreach ($paginator as $page) {
                foreach ($page['Contents'] ?? [] as $obj) {
                    $key = $obj['Key'];
                    if (!str_ends_with($key, 'manifest.json')) continue;
                    yield $key;
                    $found++;
                    if ($limit > 0 && $found >= $limit) return;
                }
            }
        }
    }

    private function manifestKey(string $type, string $titleId, string $programId): string
    {
        return match ($type) {
            'update' => "games/{$titleId}/update/manifest.json",
            'dlc'    => "games/{$programId}/dlc/manifest.json",
            default  => "games/{$titleId}/base/manifest.json",
        };
    }

    private function keyExists(string $key): bool
    {
        try {
            $this->s3->headObject(['Bucket' => $this->bucket, 'Key' => $key]);
            return true;
        } catch (\Throwable) {
            return false;
        }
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
