<?php

namespace App\Console\Commands;

use Aws\S3\S3Client;
use Illuminate\Console\Command;

/**
 * Teste e2e por-título: replica CADA passo do install do homebrew (sysmodule v3)
 * e valida download+hash de ponta a ponta. Caro (baixa todos os chunks), mas pega
 * truncação, chunk corrompido, phantom-delta e NCA/hash errado de uma vez.
 *
 * Replica o que o homebrew checa (nps_v3_install.cpp / nps_v3_meta.cpp):
 *   [C1] cada chunk: SHA256 == manifest.chunks[].sha256  (gate 0xE2004003 do console)
 *   [C2] cada chunk: size == manifest.chunks[].size
 *   [C3] Σ chunk.size == manifest.file_size == install.json.nsp_size (0xE2004005/…4005)
 *   [C4] CNMT: bounds 0x38/0x10 ok, content_count coerente (0xE2004010)
 * E FECHA os gaps que o homebrew NÃO checa (mas deviam):
 *   [G1] file_sha256: hash do arquivo inteiro remontado == manifest.file_sha256
 *   [G2] cada NCA (roteado por nsp_offset como o DlRoute): SHA256 == install.json
 *        contents[].sha256 E == o hash do content record do CNMT
 *   [G3] phantom-delta: todo content record do CNMT tem cid presente em contents[]
 *        (senão o console dropa os bytes no gap e o título quebra no launch)
 *   [G4] ticket presente se rights_id != 0
 *
 * Uso: php artisan npshop:validate-title {--titleid=} {--type=all} {--limit=} {--json=} {--stop-on-fail}
 */
class NpshopValidateTitleCommand extends Command
{
    protected $signature = 'npshop:validate-title
        {--titleid= : Valida só este Title ID}
        {--type=all  : base | update | dlc | all}
        {--limit=0   : Para após N pastas}
        {--json=     : Escreve o relatório (JSON) neste caminho}
        {--shard=    : I/N para paralelizar (ex 0/4 = fatia 0 de 4)}
        {--resume=   : arquivo de progresso (pula processados + append de cada resultado)}
        {--stop-on-fail : Aborta no 1º título com falha}';

    protected $description = 'Teste e2e: replica o install do homebrew e valida download+hash de cada título (caro).';

    private S3Client $s3;
    private string $bucket;

    public function handle(): int
    {
        [$this->s3, $this->bucket] = $this->s3();
        $type    = (string) $this->option('type');
        $titleId = strtoupper(trim((string) $this->option('titleid')));
        $limit   = (int) $this->option('limit');
        $prefix  = $titleId !== '' ? "games/{$titleId}/" : 'games/';

        $this->info("Coletando pastas ({$prefix}) ...");
        $folders = [];
        $pag = $this->s3->getPaginator('ListObjectsV2', ['Bucket' => $this->bucket, 'Prefix' => $prefix]);
        foreach ($pag as $page) {
            foreach ($page['Contents'] ?? [] as $o) {
                if (!str_ends_with($o['Key'], '/manifest.json')) continue;
                $p = explode('/', $o['Key']);
                if (count($p) < 4) continue;
                if ($type !== 'all' && $p[2] !== $type) continue;
                $folders[] = "{$p[0]}/{$p[1]}/{$p[2]}/";
            }
        }
        sort($folders);
        // shard: mantém só os índices desta fatia (paralelização determinística).
        $shard = trim((string) $this->option('shard'));
        if ($shard !== '' && preg_match('#^(\d+)/(\d+)$#', $shard, $sm)) {
            [$si, $sn] = [(int) $sm[1], (int) $sm[2]];
            $folders = array_values(array_filter($folders, fn ($f, $idx) => $idx % $sn === $si, ARRAY_FILTER_USE_BOTH));
        }
        // resume: pula folders já processados; append de cada resultado.
        $resumeFile = trim((string) $this->option('resume'));
        $done = [];
        if ($resumeFile !== '' && is_file($resumeFile)) {
            foreach (file($resumeFile, FILE_IGNORE_NEW_LINES) ?: [] as $l) {
                $k = explode("\t", $l)[0];
                if ($k !== '') $done[$k] = true;
            }
        }
        $this->line('  ' . count($folders) . ' pastas' . ($shard !== '' ? " (shard {$shard})" : '') . ($done ? ', ' . count($done) . ' já feitos' : ''));

        $results = [];
        $pass = 0; $fail = 0; $i = 0;
        foreach ($folders as $folder) {
            if (isset($done[$folder])) continue;
            if ($limit > 0 && $i >= $limit) break;
            $i++;
            $r = $this->validateFolder($folder);
            $results[$folder] = $r;
            if ($resumeFile !== '') @file_put_contents($resumeFile, $folder . "\t" . ($r['ok'] ? 'PASS' : 'FAIL') . "\n", FILE_APPEND | LOCK_EX);
            $tag = $r['ok'] ? '<info>PASS</info>' : '<error>FALHA</error>';
            $this->line(sprintf('  [%d/%d] %s %s %s', $i, min($limit ?: count($folders), count($folders)), $tag, $folder, $r['ok'] ? '' : '-> ' . implode('; ', $r['errors'])));
            $r['ok'] ? $pass++ : $fail++;
            if (!$r['ok'] && $this->option('stop-on-fail')) break;
        }

        $this->newLine();
        $this->info("===== RESUMO: {$pass} PASS / {$fail} FALHA =====");
        $json = trim((string) $this->option('json'));
        if ($json !== '') {
            file_put_contents($json, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->line("relatório -> {$json}");
        }
        return $fail > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** Valida uma pasta games/<tid>/<type>/ ponta a ponta. */
    private function validateFolder(string $folder): array
    {
        $errors = [];
        $get = function (string $key) use ($folder) {
            try { return (string) $this->s3->getObject(['Bucket' => $this->bucket, 'Key' => $folder . $key])['Body']; }
            catch (\Throwable $e) { return null; }
        };
        $manRaw = $get('manifest.json');
        $insRaw = $get('install.json');
        if ($manRaw === null) return ['ok' => false, 'errors' => ['sem manifest.json']];
        $man = json_decode($manRaw, true);
        $ins = $insRaw !== null ? json_decode($insRaw, true) : null;
        $chunks = $man['chunks'] ?? [];
        if (!$chunks) return ['ok' => false, 'errors' => ['manifest sem chunks']];

        // Contextos: arquivo inteiro + por-NCA (roteado por nsp_offset, igual DlRoute do console).
        $fileCtx = hash_init('sha256');
        $ncas = []; // cid => [off,size,ctx,written]
        if ($ins) {
            foreach ($ins['contents'] ?? [] as $c) {
                $ncas[strtolower($c['content_id'])] = [
                    'off' => (int) $c['nsp_offset'], 'size' => (int) $c['size'],
                    'sha' => isset($c['sha256']) ? strtolower((string) $c['sha256']) : null,
                    'ctx' => hash_init('sha256'), 'written' => 0, 'type' => $c['ncm_type_name'] ?? '?',
                ];
            }
        }

        // [C1/C2] stream cada chunk: baixa -> valida SHA/size -> alimenta file + NCAs.
        $chunkSize = (int) ($man['chunk_size'] ?? 67108864);
        $pos = 0; $total = 0;
        $tmp = tempnam(sys_get_temp_dir(), 'vt_');
        foreach ($chunks as $k => $ch) {
            $name = $ch['name'] ?? sprintf('%06d.bin', $ch['index'] ?? $k);
            if (!$this->dl($folder . $name, $tmp)) { $errors[] = "chunk {$name}: download falhou"; break; }
            $sz = filesize($tmp);
            if (isset($ch['size']) && $sz !== (int) $ch['size']) $errors[] = "chunk {$name}: size {$sz}!={$ch['size']} [C2]";
            if (isset($ch['sha256']) && strtolower(hash_file('sha256', $tmp)) !== strtolower($ch['sha256'])) {
                $errors[] = "chunk {$name}: SHA256 != manifest [C1] (0xE2004003)";
            }
            // alimenta hashes em blocos (mem O(1))
            $rf = fopen($tmp, 'rb');
            while (!feof($rf)) {
                $b = fread($rf, 4 * 1024 * 1024);
                if ($b === '' || $b === false) break;
                hash_update($fileCtx, $b);
                $this->routeToNcas($ncas, $pos, $b);
                $pos += strlen($b); $total += strlen($b);
            }
            fclose($rf);
            if (count($errors) > 8) break; // não floodar
        }
        @unlink($tmp);

        // [C3] tamanhos
        $fileSize = (int) ($man['file_size'] ?? 0);
        if ($fileSize && $total !== $fileSize) $errors[] = "Σ chunks {$total} != file_size {$fileSize} [C3]";
        if ($ins && isset($ins['nsp_size']) && (int) $ins['nsp_size'] !== $total) $errors[] = "total {$total} != nsp_size {$ins['nsp_size']} [C3]";

        // [G1] file_sha256 (o homebrew NÃO checa — nós checamos)
        $fileSha = hash_final($fileCtx);
        if (!empty($man['file_sha256']) && strtolower($man['file_sha256']) !== $fileSha) {
            $errors[] = "file_sha256 != remontado [G1]";
        }

        // [G2] hash por-NCA vs contents[].sha256
        foreach ($ncas as $cid => $n) {
            if ($n['written'] !== $n['size']) { $errors[] = "NCA {$cid} ({$n['type']}): bytes {$n['written']}!={$n['size']} [G2/0xE2004005]"; continue; }
            $sha = hash_final($n['ctx']);
            if ($n['sha'] !== null && $n['sha'] !== $sha) $errors[] = "NCA {$cid} ({$n['type']}): SHA256 != contents[] [G2]";
            $ncas[$cid]['final'] = $sha;
        }

        // [C4/G2/G3] CNMT: bounds + cada content record presente em contents[] + hash bate
        if ($ins && !empty($ins['cnmt_b64'])) {
            $cnmt = base64_decode($ins['cnmt_b64']);
            $this->validateCnmt($cnmt, $ncas, $errors);
        }

        // [G4] ticket se rights_id != 0
        if ($ins) {
            $rid = strtolower((string) ($ins['rights_id'] ?? str_repeat('0', 32)));
            $isTk = $rid !== '' && ltrim($rid, '0') !== '';
            if ($isTk && empty($ins['ticket'])) $errors[] = "rights_id != 0 mas sem ticket [G4]";
        }

        return ['ok' => count($errors) === 0, 'errors' => $errors,
                'chunks' => count($chunks), 'ncas' => count($ncas), 'total_gb' => round($total / 1e9, 2)];
    }

    /** Roteia um bloco de bytes na posição absoluta $pos pros NCAs cujo janela [off,off+size) o cobre. */
    private function routeToNcas(array &$ncas, int $pos, string $b): void
    {
        $end = $pos + strlen($b);
        foreach ($ncas as $cid => $n) {
            $a = max($pos, $n['off']); $z = min($end, $n['off'] + $n['size']);
            if ($a < $z) {
                hash_update($ncas[$cid]['ctx'], substr($b, $a - $pos, $z - $a));
                $ncas[$cid]['written'] += $z - $a;
            }
        }
    }

    /** CNMT: valida bounds e que todo content record referencia um NCA presente (anti-phantom). */
    private function validateCnmt(string $cnmt, array $ncas, array &$errors): void
    {
        if (strlen($cnmt) < 0x20) { $errors[] = 'CNMT < 0x20 [C4]'; return; }
        $extHdr = ord($cnmt[0x0E]);
        $cc = ord($cnmt[0x10]) | (ord($cnmt[0x11]) << 8);
        $mc = ord($cnmt[0x12]) | (ord($cnmt[0x13]) << 8);
        $pkg = 0x20 + $extHdr;
        $metaOff = $pkg + $cc * 0x38;
        if ($metaOff + $mc * 0x10 > strlen($cnmt)) { $errors[] = "CNMT truncado (cc={$cc}) [C4/0xE2004010]"; return; }
        $tn = [0 => 'Meta', 1 => 'Program', 2 => 'Data', 3 => 'Control', 4 => 'HtmlDoc', 5 => 'LegalInfo', 6 => 'DeltaFrag'];
        for ($j = 0; $j < $cc; $j++) {
            $rec = substr($cnmt, $pkg + $j * 0x38, 0x38);
            $recSha = strtolower(bin2hex(substr($rec, 0, 0x20)));
            $cid = strtolower(bin2hex(substr($rec, 0x20, 0x10)));
            $typ = ord($rec[0x36]);
            if (!isset($ncas[$cid])) {
                $errors[] = "CNMT rec #{$j} ({$tn[$typ]}) cid={$cid} NÃO está em contents[] = PHANTOM [G3]";
                continue;
            }
            if (isset($ncas[$cid]['final']) && $ncas[$cid]['final'] !== $recSha) {
                $errors[] = "CNMT rec #{$j} cid={$cid}: hash record != NCA real [G2]";
            }
        }
    }

    /** Baixa uma key do B2 pro arquivo $path (streaming, mem O(1)). false se falhar. */
    private function dl(string $key, string $path): bool
    {
        try {
            $this->s3->getObject(['Bucket' => $this->bucket, 'Key' => $key, 'SaveAs' => $path]);
            return is_file($path) && filesize($path) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array{0:S3Client,1:string} */
    private function s3(): array
    {
        $c = config('filesystems.disks.b2');
        return [new S3Client([
            'version' => 'latest', 'region' => $c['region'], 'endpoint' => $c['endpoint'],
            'use_path_style_endpoint' => true, 'credentials' => ['key' => $c['key'], 'secret' => $c['secret']],
        ]), $c['bucket']];
    }
}
