<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Pré-gera os descritores /d (ph16MiB) de cada NCA como objeto no B2, pro modelo
 * B2-DIRETO do NIM (sem proxy da VPS). O nim pede /c2/<tid>/c/c/<cid>/d e espera:
 *   {"content_size": N, "partitioning_size": 16777216, "hashes": [<sha256 por 16MiB>, ...]}
 * depois baixa cada partição de 16MiB por Range na URL crua e confere o hash.
 *
 * Custo ÚNICO de provisionamento: lê cada NCA 1x do B2 NATIVO (não CDN, que serve
 * truncado uploads frescos) em janelas de 16MiB, hasheia, sobe o .ph no B2. Sem disco.
 * Sobe em atum/<TID>/<cid>.ph16777216.json — a Transform Rule do /d aponta pra cá.
 */
class AtumGenDescriptorsCommand extends Command
{
    protected $signature = 'atum:gen-descriptors
        {titleid : Title ID (16-hex)}
        {--type=base : base|update|dlc}
        {--force : Regera mesmo se o .ph já existir}';

    protected $description = 'Pré-gera descritores ph16MiB (/d) dos NCAs como objetos no B2 (NIM B2-direto)';

    private const PART = 16777216; // 16 MiB

    private ?string $b2DownloadUrl = null;
    private ?string $b2Token = null;

    public function handle(): int
    {
        @ini_set('memory_limit', '512M');
        $tid  = strtoupper(trim((string) $this->argument('titleid')));
        $type = strtolower(trim((string) $this->option('type')));
        $force = (bool) $this->option('force');
        if (!preg_match('/^[0-9A-F]{16}$/', $tid) || !in_array($type, ['base', 'update', 'dlc'], true)) {
            $this->error('titleid (16-hex) e --type (base|update|dlc) obrigatórios.');
            return self::INVALID;
        }

        $disk = Storage::disk('b2');
        $ins = json_decode((string) $this->tryGet($disk, "games/{$tid}/{$type}/install.json"), true);
        $contents = $ins['contents'] ?? [];
        if (!is_array($contents) || $contents === []) {
            $this->error("install.json ausente/sem contents em games/{$tid}/{$type}");
            return self::FAILURE;
        }

        [$s3, $bucket] = $this->s3();
        $okCount = 0; $skip = 0; $fail = 0;

        foreach ($contents as $c) {
            $cid = strtolower((string) ($c['content_id'] ?? ''));
            $size = (int) ($c['size'] ?? 0);
            $kind = (string) ($c['ncm_type_name'] ?? '?');
            if (!preg_match('/^[0-9a-f]{32}$/', $cid) || $size <= 0) { $fail++; continue; }

            // Lê do objeto de conteúdo do modelo B2-direto (c2/<tid>/c/c/<cid>) — o que FICA na
            // opção 1 (host atum inteiro -> B2). Não depende dos atum/<TID>/<cid>.nca (redundantes).
            $ncaKey  = "c2/" . strtolower($tid) . "/c/c/{$cid}";
            // Serving B2-direto: o console pede /c2/<tid>/c/c/<cid>/d, e a Transform Rule
            // existente mapeia /c2/... -> /file/npshop/c2/... => descritor vai AQUI (sem regra nova).
            $descKey = "c2/" . strtolower($tid) . "/c/c/{$cid}/d";

            if (!$force && $this->headSize($s3, $bucket, $descKey) !== null) {
                $this->line("  = {$kind} {$cid} .ph já existe — pula");
                $skip++;
                continue;
            }
            if ($this->headSize($s3, $bucket, $ncaKey) !== $size) {
                $this->warn("  ! {$kind} {$cid}: objeto {$ncaKey} ausente/tamanho errado — rode atum:extract-ncas antes");
                $fail++;
                continue;
            }

            $parts = (int) ceil($size / self::PART);
            $this->line(sprintf('  → %s %s  %s  em %d partição(ões) de 16MiB', $kind, $cid, $this->human($size), $parts));
            $bar = $this->output->createProgressBar($parts);
            $bar->start();

            $hashes = [];
            $read = 0;
            for ($off = 0; $off < $size; $off += self::PART) {
                $len = (int) min(self::PART, $size - $off);
                $data = $this->fetchRange($bucket, $ncaKey, $off, $len);
                if ($data === null) {
                    $bar->finish(); $this->newLine();
                    $this->error("    ✖ falha lendo partição @{$off} — abortando este NCA");
                    $fail++;
                    continue 2;
                }
                $hashes[] = hash('sha256', $data);
                $read += strlen($data);
                unset($data);
                $bar->advance();
            }
            $bar->finish(); $this->newLine();

            if ($read !== $size) {
                $this->error("    ✖ lido {$read} != tamanho {$size} — não sobe");
                $fail++;
                continue;
            }

            $desc = json_encode([
                'content_size' => $size,
                'partitioning_size' => self::PART,
                'hashes' => $hashes,
            ], JSON_UNESCAPED_SLASHES);

            if (app(\App\Services\Storage\B2StorageProvider::class)->uploadString($desc, $descKey)) {
                $this->info("    ✔ {$descKey} ({$parts} hashes)");
                $okCount++;
            } else {
                $this->error("    ✖ falha ao subir {$descKey}");
                $fail++;
            }
        }

        $this->newLine();
        $this->info("Resumo {$tid}/{$type}: gerados {$okCount}, pulados {$skip}, falhas {$fail}");
        return $fail > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function b2Auth(): void
    {
        if ($this->b2Token !== null) return;
        $c = config('filesystems.disks.b2');
        $ch = curl_init('https://api.backblazeb2.com/b2api/v3/b2_authorize_account');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Authorization: Basic ' . base64_encode($c['key'] . ':' . $c['secret'])],
        ]);
        $r = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        $this->b2DownloadUrl = $r['apiInfo']['storageApi']['downloadUrl'] ?? ($r['downloadUrl'] ?? null);
        $this->b2Token = $r['authorizationToken'] ?? null;
    }

    private function fetchRange(string $bucket, string $key, int $off, int $len): ?string
    {
        $this->b2Auth();
        if (!$this->b2DownloadUrl || !$this->b2Token) return null;
        $url = rtrim($this->b2DownloadUrl, '/') . '/file/' . $bucket . '/' . ltrim($key, '/');
        $end = $off + $len - 1;
        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 300,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_HTTPHEADER => ['Authorization: ' . $this->b2Token, "Range: bytes={$off}-{$end}"],
                CURLOPT_FAILONERROR => true,
            ]);
            $data = curl_exec($ch);
            $err = curl_errno($ch);
            curl_close($ch);
            if ($err === 0 && is_string($data) && strlen($data) === $len) {
                return $data;
            }
            usleep(300000 * $attempt);
        }
        return null;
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
        return number_format($b / 1e3, 1) . 'KB';
    }
}
