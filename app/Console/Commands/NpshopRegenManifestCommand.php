<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Regenera o manifest.json v3 a partir dos CHUNKS reais no B2, recomputando o
 * sha256 de cada chunk + o file_sha256. Conserta o modo de falha "manifest stale":
 * quando os chunks foram re-subidos (ex.: re-chunk noutra máquina) SEM re-subir o
 * manifest, os sha256 por-chunk ficam apontando pra chunkagem antiga → o NRO
 * recusa em installNcaChunked ("SHA divergente chunk N") → loop "resolvendo → erro".
 *
 * Lê os chunks via CDN (Cloudflare, chunks imutáveis = HIT rápido). É uma LEITURA
 * ÚNICA de reparo (não é serving) — não confundir com proxyar download pela VPS.
 * De brinde, valida o content_id de cada NCA (sha256[:16]) contra o install.json.
 */
class NpshopRegenManifestCommand extends Command
{
    protected $signature = 'nps:regen-manifest
        {titleid : Title ID (16-hex)}
        {--type=base : base|update|dlc}
        {--dry-run : Recomputa e compara, mas NÃO sobe o manifest}';

    protected $description = 'Regenera manifest.json v3 dos chunks reais do B2 (conserta manifest stale)';

    private ?string $b2ApiUrl = null;
    private ?string $b2DownloadUrl = null;
    private ?string $b2Token = null;

    public function handle(): int
    {
        @ini_set('memory_limit', '512M');
        $tid  = strtoupper(trim((string) $this->argument('titleid')));
        $type = strtolower(trim((string) $this->option('type')));
        $dry  = (bool) $this->option('dry-run');
        if (!preg_match('/^[0-9A-F]{16}$/', $tid) || !in_array($type, ['base', 'update', 'dlc'], true)) {
            $this->error('titleid (16-hex) e --type (base|update|dlc) obrigatórios.');
            return self::INVALID;
        }

        $disk = Storage::disk('b2');
        $dir = "games/{$tid}/{$type}";
        $man = json_decode((string) $this->safeGet($disk, "{$dir}/manifest.json"), true);
        $ins = json_decode((string) $this->safeGet($disk, "{$dir}/install.json"), true);
        if (!is_array($man) || empty($man['chunks'])) {
            $this->error("manifest.json ausente/inválido em {$dir}");
            return self::FAILURE;
        }
        $chunks = $man['chunks'];
        $chunkCount = count($chunks);
        $this->info("Regenerando {$tid}/{$type} — {$chunkCount} chunks (leitura única do CDN)...");

        // Hashers por NCA (valida content_id de brinde).
        $ncas = [];
        foreach (($ins['contents'] ?? []) as $c) {
            $ncas[] = [
                'cid' => strtolower((string) ($c['content_id'] ?? '')),
                'name' => (string) ($c['ncm_type_name'] ?? '?'),
                'start' => (int) ($c['nsp_offset'] ?? 0),
                'end' => (int) ($c['nsp_offset'] ?? 0) + (int) ($c['size'] ?? 0) - 1,
                'ctx' => hash_init('sha256'),
            ];
        }

        $fileCtx = hash_init('sha256');
        $globalOff = 0;
        $newChunks = [];
        $changed = 0;
        $bar = $this->output->createProgressBar($chunkCount);
        $bar->start();

        foreach ($chunks as $i => $ch) {
            $name = (string) $ch['name'];
            $expected = (int) ($ch['size'] ?? 0);
            $data = $this->fetchChunk("{$dir}/{$name}", $expected);
            if ($data === null) {
                $this->newLine();
                $this->error("Falha ao baixar chunk {$name} (tamanho esperado {$expected}) — abortando.");
                return self::FAILURE;
            }
            $len = strlen($data);
            $sha = hash('sha256', $data);
            hash_update($fileCtx, $data);

            // alimenta os hashers de NCA com a fatia sobreposta
            $cStart = $globalOff; $cEnd = $globalOff + $len - 1;
            foreach ($ncas as &$n) {
                $a = max($n['start'], $cStart);
                $b = min($n['end'], $cEnd);
                if ($a <= $b) {
                    hash_update($n['ctx'], substr($data, $a - $cStart, $b - $a + 1));
                }
            }
            unset($n);

            if (($ch['sha256'] ?? null) !== $sha) $changed++;
            $newChunks[] = ['index' => (int) ($ch['index'] ?? $i), 'name' => $name, 'size' => $len, 'sha256' => $sha];
            $globalOff += $len;
            unset($data);
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();

        $fileSha = hash_final($fileCtx);

        // valida NCAs
        $this->line('NCAs (content_id):');
        $ncaBad = 0;
        foreach ($ncas as $n) {
            $got = substr(hash_final($n['ctx']), 0, 32);
            $ok = $got === $n['cid'];
            if (!$ok) $ncaBad++;
            $this->line(sprintf('  %s %-16s %s', $ok ? '✔' : '✖', $n['name'], $ok ? 'OK' : "MISMATCH got={$got} cid={$n['cid']}"));
        }

        $this->line("chunks com sha diferente do manifest antigo: {$changed}");
        $this->line("file_sha256 antigo={$man['file_sha256']} novo={$fileSha}");
        $this->line('soma tamanhos=' . $globalOff . ' file_size(manifest)=' . ($man['file_size'] ?? '?'));

        if ($ncaBad > 0) {
            $this->error("{$ncaBad} NCA(s) com content_id divergente — os CHUNKS estão corrompidos, NÃO é só o manifest. Precisa re-chunkar. NÃO subindo manifest.");
            return self::FAILURE;
        }

        // monta manifest novo preservando metadados
        $newMan = $man;
        $newMan['file_size'] = $globalOff;
        $newMan['chunk_count'] = count($newChunks);
        $newMan['file_sha256'] = $fileSha;
        $newMan['chunks'] = $newChunks;
        $json = json_encode($newMan, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($dry) {
            $this->warn('[dry-run] manifest NÃO enviado.');
            return self::SUCCESS;
        }

        $ok = app(\App\Services\Storage\B2StorageProvider::class)->uploadString($json, "{$dir}/manifest.json");
        if (!$ok) { $this->error('Falha ao subir manifest.json'); return self::FAILURE; }
        $this->info("✔ manifest.json regenerado e enviado ({$dir}/manifest.json). content_id de todos os NCAs confere.");
        return self::SUCCESS;
    }

    /** Autoriza no B2 nativo (uma vez). Lê direto do B2 (não do CDN, que serve truncado os uploads frescos). */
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
        $this->b2ApiUrl = $r['apiInfo']['storageApi']['apiUrl'] ?? ($r['apiUrl'] ?? null);
        $this->b2DownloadUrl = $r['apiInfo']['storageApi']['downloadUrl'] ?? ($r['downloadUrl'] ?? null);
        $this->b2Token = $r['authorizationToken'] ?? null;
    }

    private function fetchChunk(string $key, int $expected = 0): ?string
    {
        $this->b2Auth();
        if (!$this->b2DownloadUrl || !$this->b2Token) return null;
        $c = config('filesystems.disks.b2');
        $url = rtrim($this->b2DownloadUrl, '/') . '/file/' . $c['bucket'] . '/' . ltrim($key, '/');
        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 300,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_HTTPHEADER => ['Authorization: ' . $this->b2Token],
                CURLOPT_FAILONERROR => true,
                CURLOPT_RANGE => $expected > 0 ? '0-' . ($expected - 1) : null,
            ]);
            $data = curl_exec($ch);
            $err = curl_errno($ch);
            curl_close($ch);
            if ($err === 0 && is_string($data) && ($expected === 0 || strlen($data) === $expected)) {
                return $data;
            }
            usleep(300000 * $attempt);
        }
        return null;
    }

    private function safeGet($disk, string $key): ?string
    {
        try { return $disk->exists($key) ? $disk->get($key) : null; }
        catch (\Throwable) { return null; }
    }
}
