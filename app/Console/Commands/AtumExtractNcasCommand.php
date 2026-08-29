<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Monta os NCAs RAW no B2 (atum/<TID>/<cid>.nca) a partir dos chunks v3
 * (games/<tid>/<type>/NNNNNN.bin), 100% via cópia SERVER-SIDE do B2
 * (S3 UploadPartCopy). NENHUM byte passa pela VPS — o atum serve o objeto raw
 * direto do B2/CDN (302 / CDN-direct), sem proxyar. Ver memória no-vps-proxy-principle.
 *
 * Fonte da verdade dos NCAs = install.json (contents[]: content_id, nsp_offset, size).
 * Layout dos chunks = manifest.json (chunk_size). Idempotente (pula se já existe c/ tamanho ok).
 */
class AtumExtractNcasCommand extends Command
{
    protected $signature = 'atum:extract-ncas
        {titleid : Title ID (16-hex) do conteúdo}
        {--type=base : base|update|dlc}
        {--force : Reescreve mesmo se o objeto já existir}
        {--dry-run : Só mostra o plano, não copia}';

    protected $description = 'Monta NCAs raw no B2 (atum/<tid>/<cid>.nca) via copy server-side dos chunks (sem proxy VPS)';

    private const MIN_PART = 5_000_000; // mínimo do S3/B2 p/ partes que não são a última

    public function handle(): int
    {
        $tid  = strtoupper(trim((string) $this->argument('titleid')));
        $type = strtolower(trim((string) $this->option('type')));
        $dry  = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        if (!preg_match('/^[0-9A-F]{16}$/', $tid) || !in_array($type, ['base', 'update', 'dlc'], true)) {
            $this->error('titleid (16-hex) e --type (base|update|dlc) obrigatórios.');
            return self::INVALID;
        }

        $disk = Storage::disk('b2');
        $dir = "games/{$tid}/{$type}";

        $manRaw = $this->tryGet($disk, "{$dir}/manifest.json");
        $insRaw = $this->tryGet($disk, "{$dir}/install.json");
        if ($manRaw === null || $insRaw === null) {
            $this->error("manifest.json / install.json ausentes em {$dir} — título não chunkado.");
            return self::FAILURE;
        }
        $manifest = json_decode($manRaw, true);
        $install  = json_decode($insRaw, true);
        $chunkSize = (int) ($manifest['chunk_size'] ?? 0);
        $contents = $install['contents'] ?? [];
        if ($chunkSize <= 0 || !is_array($contents) || $contents === []) {
            $this->error('chunk_size inválido ou contents[] vazio.');
            return self::FAILURE;
        }

        [$s3, $bucket] = $this->s3();

        $this->info("Título {$tid}/{$type} — {$chunkSize}B/chunk — " . count($contents) . " NCA(s) → atum/{$tid}/<cid>.nca");
        $okCount = 0; $skipCount = 0; $failCount = 0;

        foreach ($contents as $c) {
            $cid = strtolower((string) ($c['content_id'] ?? ''));
            $off = (int) ($c['nsp_offset'] ?? -1);
            $size = (int) ($c['size'] ?? 0);
            $kind = (string) ($c['ncm_type_name'] ?? '?');
            if (!preg_match('/^[0-9a-f]{32}$/', $cid) || $off < 0 || $size <= 0) {
                $this->warn("  ! NCA inválido no install.json (cid={$cid} off={$off} size={$size}) — pulando");
                $failCount++;
                continue;
            }
            $targetKey = "atum/{$tid}/{$cid}.nca";

            // Idempotência: já existe com o tamanho certo?
            if (!$force) {
                $existing = $this->headSize($s3, $bucket, $targetKey);
                if ($existing === $size) {
                    $this->line("  = {$kind} {$cid} já existe ({$this->human($size)}) — pula");
                    $skipCount++;
                    continue;
                }
            }

            // Plano de partes (cada parte = faixa de UM chunk de origem).
            $plan = $this->planParts($tid, $type, $off, $size, $chunkSize);
            $badPart = $this->firstUndersizedNonLast($plan);
            if ($badPart !== null) {
                $this->warn(sprintf(
                    "  ! %s %s: parte %d teria %s (<5MB, não-última) — precisa tratamento especial, pulando",
                    $kind, $cid, $badPart['n'], $this->human($badPart['bytes'])
                ));
                $failCount++;
                continue;
            }

            $this->line(sprintf('  → %s %s  %s  em %d parte(s)', $kind, $cid, $this->human($size), count($plan)));
            if ($dry) {
                foreach ($plan as $p) {
                    $this->line(sprintf('      parte %d: %s bytes=%d-%d (%s)', $p['n'], $p['src'], $p['from'], $p['to'], $this->human($p['bytes'])));
                }
                continue;
            }

            if ($this->assemble($s3, $bucket, $targetKey, $plan, $size)) {
                $this->info("    ✔ {$targetKey} ({$this->human($size)})");
                $okCount++;
            } else {
                $failCount++;
            }
        }

        $this->newLine();
        $this->info("Resumo {$tid}/{$type}: montados {$okCount}, pulados {$skipCount}, falhas {$failCount}" . ($dry ? ' [dry-run]' : ''));
        return $failCount > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<int,array{n:int,src:string,from:int,to:int,bytes:int}> */
    private function planParts(string $tid, string $type, int $off, int $size, int $chunkSize): array
    {
        $end = $off + $size - 1;
        $first = intdiv($off, $chunkSize);
        $last  = intdiv($end, $chunkSize);
        $parts = [];
        $n = 1;
        for ($i = $first; $i <= $last; $i++) {
            $chunkStart = $i * $chunkSize;
            $from = max($off, $chunkStart) - $chunkStart;
            $to   = min($end, $chunkStart + $chunkSize - 1) - $chunkStart;
            $parts[] = [
                'n' => $n++,
                'src' => sprintf('games/%s/%s/%06d.bin', $tid, $type, $i),
                'from' => $from,
                'to' => $to,
                'bytes' => $to - $from + 1,
            ];
        }
        return $parts;
    }

    /** Retorna a 1ª parte <5MB que NÃO é a última (viola o mínimo do S3), ou null. */
    private function firstUndersizedNonLast(array $plan): ?array
    {
        $n = count($plan);
        foreach ($plan as $idx => $p) {
            if ($idx < $n - 1 && $p['bytes'] < self::MIN_PART) {
                return $p;
            }
        }
        return null;
    }

    private function assemble(\Aws\S3\S3Client $s3, string $bucket, string $key, array $plan, int $expectedSize): bool
    {
        $uploadId = null;
        try {
            $create = $s3->createMultipartUpload([
                'Bucket' => $bucket, 'Key' => $key, 'ContentType' => 'application/octet-stream',
            ]);
            $uploadId = $create['UploadId'];

            $completed = [];
            foreach ($plan as $p) {
                $r = $s3->uploadPartCopy([
                    'Bucket' => $bucket,
                    'Key' => $key,
                    'UploadId' => $uploadId,
                    'PartNumber' => $p['n'],
                    'CopySource' => $bucket . '/' . $p['src'],
                    'CopySourceRange' => "bytes={$p['from']}-{$p['to']}",
                ]);
                $completed[] = ['PartNumber' => $p['n'], 'ETag' => $r['CopyPartResult']['ETag']];
            }

            $s3->completeMultipartUpload([
                'Bucket' => $bucket, 'Key' => $key, 'UploadId' => $uploadId,
                'MultipartUpload' => ['Parts' => $completed],
            ]);
        } catch (\Throwable $e) {
            $this->error('    ✖ falha no copy server-side: ' . $e->getMessage());
            if ($uploadId) {
                try { $s3->abortMultipartUpload(['Bucket' => $bucket, 'Key' => $key, 'UploadId' => $uploadId]); } catch (\Throwable) {}
            }
            return false;
        }

        // Verifica o tamanho final.
        $got = $this->headSize($s3, $bucket, $key);
        if ($got !== $expectedSize) {
            $this->error("    ✖ tamanho final {$got} != esperado {$expectedSize}");
            return false;
        }
        return true;
    }

    private function tryGet($disk, string $key): ?string
    {
        try { return $disk->exists($key) ? $disk->get($key) : null; }
        catch (\Throwable) { return null; }
    }

    private function headSize(\Aws\S3\S3Client $s3, string $bucket, string $key): ?int
    {
        try { return (int) $s3->headObject(['Bucket' => $bucket, 'Key' => $key])['ContentLength']; }
        catch (\Throwable) { return null; }
    }

    private function s3(): array
    {
        $c = (array) config('filesystems.disks.b2');
        $client = new \Aws\S3\S3Client([
            'version' => 'latest',
            'region' => $c['region'] ?? 'us-east-005',
            'endpoint' => $c['endpoint'] ?? null,
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => $c['key'] ?? '', 'secret' => $c['secret'] ?? ''],
        ]);
        return [$client, (string) ($c['bucket'] ?? 'npshop')];
    }

    private function human(int $b): string
    {
        if ($b >= 1e9) return number_format($b / 1e9, 2) . 'GB';
        if ($b >= 1e6) return number_format($b / 1e6, 1) . 'MB';
        if ($b >= 1e3) return number_format($b / 1e3, 1) . 'KB';
        return $b . 'B';
    }
}
