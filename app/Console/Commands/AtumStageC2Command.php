<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Extrai os NCAs de UPDATE e DLC dos chunks v3 e os grava na "pasta certa" do
 * modelo B2-DIRETO do NIM: c2/<console_tid>/c/c/<cid>. Assim o console usa o
 * ATUALIZAR NATIVO (VersionListTask/atum) baixando direto do B2 — sem passar
 * pela VPS (regra de ouro: nunca proxyar bytes de conteúdo; ver no-vps-proxy-principle).
 *
 * Diferente do atum:extract-ncas (legado), que grava em atum/<TID>/<cid>.nca
 * (layout redundante) e usa a tid do argumento. AQUI a chave c2 usa a tid que o
 * CONSOLE realmente pede:
 *   - update: base | 0x800 (tid do PATCH) — o install.json rotula title_id=base,
 *             mas o nim pede /c2/<base‖0x800>/c/c/<cid> (ver atum.js b2PathFor).
 *   - dlc:    o próprio program_id (= install.json title_id).
 *   - base:   o próprio title_id.
 * O NCA de Meta (.cnmt.nca) NÃO vai em c2/ — com --stage-meta vai em
 *   c1/a/d/<tid>/0 + c1/t/a/<tid>/0 (modelo meta-no-B2).
 *
 * Fonte da verdade dos offsets = install.json (contents[]: content_id, nsp_offset,
 * size, ncm_type_name). Layout dos chunks = manifest.json (chunk_size). Cópia 100%
 * server-side (S3 UploadPartCopy); partes curtas (< mín. do B2) atravessando fronteira
 * de chunk viram um part-body de ~6MB lido/reenviado server-side (nenhum título pulado).
 */
class AtumStageC2Command extends Command
{
    protected $signature = 'atum:stage-c2
        {titleid? : Title ID (16-hex). base p/ --type=update|base, program_id p/ --type=dlc. Omitir p/ lote.}
        {--type= : base|update|dlc (obrigatório no modo single)}
        {--updates : Lote: TODAS as bases com update chunkado (games.update_chunked_at)}
        {--dlc : Lote: TODOS os DLCs chunkados (game_dlcs.chunked_at)}
        {--stage-meta : Também grava o CNMT em c1/a/d/<tid>/0 e c1/t/a/<tid>/0 (meta no B2)}
        {--limit= : Máx. de títulos no lote (validar aos poucos)}
        {--force : Regrava mesmo se o objeto c2 já existir}
        {--dry-run : Só mostra o plano, não copia}';

    protected $description = 'Extrai NCAs de update/dlc dos chunks -> c2/<tid>/c/c/<cid> no B2 (NIM atualizar-nativo B2-direto)';

    private const MIN_PART = 5_000_000;  // mínimo do B2 p/ parte que não é a última
    private const BODY_PART = 6_000_000; // tamanho do part-body quando a parte-cópia seria curta

    private \Aws\S3\S3Client $s3;
    private string $bucket;
    private bool $dry = false;
    private bool $force = false;
    private bool $stageMeta = false;

    public function handle(): int
    {
        @ini_set('memory_limit', '256M');
        $this->dry = (bool) $this->option('dry-run');
        $this->force = (bool) $this->option('force');
        $this->stageMeta = (bool) $this->option('stage-meta');
        [$this->s3, $this->bucket] = $this->s3();

        // --- monta a lista de alvos [ [id, type], ... ] ---
        $targets = [];
        $limit = (int) ($this->option('limit') ?: 0);

        if ($this->option('updates')) {
            $ids = DB::table('games')->whereNotNull('update_chunked_at')
                ->where('storage_provider', 'b2')->orderBy('titleid')->pluck('titleid');
            foreach ($ids as $id) $targets[] = [strtoupper((string) $id), 'update'];
        }
        if ($this->option('dlc')) {
            $ids = DB::table('game_dlcs')->whereNotNull('chunked_at')
                ->where('storage_provider', 'b2')->orderBy('program_id')->pluck('program_id');
            foreach ($ids as $id) $targets[] = [strtoupper((string) $id), 'dlc'];
        }
        if ($tid = $this->argument('titleid')) {
            $type = strtolower((string) $this->option('type'));
            if (!in_array($type, ['base', 'update', 'dlc'], true)) {
                $this->error('No modo single, --type=base|update|dlc é obrigatório.');
                return self::INVALID;
            }
            $targets[] = [strtoupper((string) $tid), $type];
        }

        if ($targets === []) {
            $this->error('Nada a fazer. Passe um {titleid} + --type, ou use --updates / --dlc.');
            return self::INVALID;
        }
        if ($limit > 0) $targets = array_slice($targets, 0, $limit);

        $this->info(sprintf(
            '%d título(s) → c2/<tid>/c/c/<cid>%s%s',
            count($targets),
            $this->stageMeta ? ' (+ meta c1/a/d,c1/t/a)' : '',
            $this->dry ? ' [dry-run]' : ''
        ));

        $tOk = 0; $tSkip = 0; $tFail = 0; $failed = [];
        foreach ($targets as [$id, $type]) {
            try {
                $r = $this->stageTitle($id, $type);
                if ($r === null) { $tFail++; $failed[] = "{$id}/{$type}"; continue; }
                [$ok, $skip, $fail] = $r;
                $tOk += $ok; $tSkip += $skip; $tFail += $fail;
                if ($fail > 0) $failed[] = "{$id}/{$type}";
            } catch (\Throwable $e) {
                $this->error("  ✖ {$id}/{$type}: {$e->getMessage()}");
                $tFail++; $failed[] = "{$id}/{$type}";
            }
        }

        $this->newLine();
        $this->info("Resumo: NCAs montados {$tOk}, pulados {$tSkip}, falhas {$tFail}" . ($this->dry ? ' [dry-run]' : ''));
        if ($failed !== []) $this->warn('Títulos com falha: ' . implode(', ', array_slice($failed, 0, 40)) . (count($failed) > 40 ? ' …' : ''));
        return $tFail > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return array{0:int,1:int,2:int}|null [ok, skip, fail] ou null se o título nem carregou */
    private function stageTitle(string $id, string $type): ?array
    {
        $srcType = $type === 'update' ? 'update' : ($type === 'dlc' ? 'dlc' : 'base');
        $srcDir = "games/{$id}/{$srcType}"; // id = base (update/base) ou program_id (dlc)

        $disk = Storage::disk('b2');
        $manRaw = $this->tryGet($disk, "{$srcDir}/manifest.json");
        $insRaw = $this->tryGet($disk, "{$srcDir}/install.json");
        if ($manRaw === null || $insRaw === null) {
            $this->warn("  ! {$id}/{$type}: manifest/install ausente em {$srcDir} — não chunkado, pulando");
            return null;
        }
        $manifest = json_decode($manRaw, true);
        $install = json_decode($insRaw, true);
        $chunkSize = (int) ($manifest['chunk_size'] ?? 0);
        $contents = $install['contents'] ?? [];
        if ($chunkSize <= 0 || !is_array($contents) || $contents === []) {
            $this->warn("  ! {$id}/{$type}: chunk_size/contents inválido");
            return null;
        }

        // tid que o CONSOLE pede (chave c2)
        $consoleTid = $this->consoleTid($id, $type, (string) ($install['title_id'] ?? $id));
        if ($consoleTid === null) {
            $this->warn("  ! {$id}/{$type}: não consegui derivar a tid do console");
            return null;
        }
        $ctLower = strtolower($consoleTid);

        $ok = 0; $skip = 0; $fail = 0;
        $this->line(sprintf('  • %s/%s → c2/%s (%d NCA(s), %dB/chunk)', $id, $type, $ctLower, count($contents), $chunkSize));

        foreach ($contents as $c) {
            $cid = strtolower((string) ($c['content_id'] ?? ''));
            $off = (int) ($c['nsp_offset'] ?? -1);
            $size = (int) ($c['size'] ?? 0);
            $kind = (string) ($c['ncm_type_name'] ?? '?');
            if (!preg_match('/^[0-9a-f]{32}$/', $cid) || $off < 0 || $size <= 0) {
                $this->warn("      ! NCA inválido (cid={$cid} off={$off} size={$size})");
                $fail++;
                continue;
            }

            $isMeta = strcasecmp($kind, 'Meta') === 0;
            if ($isMeta) {
                // Meta (CNMT) só é gravado com --stage-meta, e vai em c1/a/d + c1/t/a (não em c2/).
                if (!$this->stageMeta) { continue; }
                $adKey = "c1/a/d/{$ctLower}/0";
                $taKey = "c1/t/a/{$ctLower}/0";
                $r = $this->stageNca($srcDir, $off, $size, $chunkSize, $adKey, "{$kind}(cnmt) {$cid}");
                if ($r === 'ok' && !$this->dry) { // espelha a/d -> t/a (cópia server-side)
                    try { $this->s3->copyObject(['Bucket' => $this->bucket, 'Key' => $taKey, 'CopySource' => $this->bucket . '/' . $adKey]); }
                    catch (\Throwable $e) { $this->warn("      ! falha espelhando c1/t/a: {$e->getMessage()}"); }
                }
                $r === 'fail' ? $fail++ : ($r === 'skip' ? $skip++ : $ok++);
                continue;
            }

            $targetKey = "c2/{$ctLower}/c/c/{$cid}";
            $r = $this->stageNca($srcDir, $off, $size, $chunkSize, $targetKey, "{$kind} {$cid}");
            $r === 'fail' ? $fail++ : ($r === 'skip' ? $skip++ : $ok++);
        }

        return [$ok, $skip, $fail];
    }

    /** Monta UM NCA em $targetKey a partir das faixas dos chunks. Retorna 'ok'|'skip'|'fail'. */
    private function stageNca(string $srcDir, int $off, int $size, int $chunkSize, string $targetKey, string $label): string
    {
        if (!$this->force) {
            $existing = $this->headSize($targetKey);
            if ($existing === $size) { $this->line("      = {$label} já existe ({$this->human($size)}) — pula"); return 'skip'; }
        }

        $plan = $this->planParts($srcDir, $off, $size, $chunkSize);
        $copies = count(array_filter($plan, fn ($p) => $p['mode'] === 'copy'));
        $bodies = count($plan) - $copies;
        $this->line(sprintf('      → %s  %s  %s (%d cópia%s)', $label, $this->human($size), $targetKey, count($plan), $bodies ? " + {$bodies} body" : ''));
        if ($this->dry) {
            foreach ($plan as $p) {
                $this->line($p['mode'] === 'copy'
                    ? sprintf('          #%d copy %s bytes=%d-%d (%s)', $p['n'], $p['src'], $p['from'], $p['to'], $this->human($p['bytes']))
                    : sprintf('          #%d body abs=%d-%d (%s)', $p['n'], $p['abs_from'], $p['abs_to'], $this->human($p['bytes'])));
            }
            return 'ok';
        }

        if ($this->assemble($targetKey, $plan, $srcDir, $chunkSize, $size)) { $this->info("        ✔ {$targetKey}"); return 'ok'; }
        return 'fail';
    }

    /**
     * Plano de partes. Cada parte-cópia = faixa de UM chunk. Parte que ficaria < mín. do B2
     * e NÃO é a última vira um part-body de BODY_PART bytes (lido/reenviado server-side),
     * atravessando a fronteira de chunk — assim nenhuma parte não-final viola o mínimo.
     * @return array<int,array{n:int,mode:string,src?:string,from?:int,to?:int,abs_from?:int,abs_to?:int,bytes:int}>
     */
    private function planParts(string $srcDir, int $off, int $size, int $chunkSize): array
    {
        $end = $off + $size - 1;
        $parts = [];
        $n = 1;
        $cursor = $off;
        while ($cursor <= $end) {
            $chunkIdx = intdiv($cursor, $chunkSize);
            $chunkEnd = ($chunkIdx + 1) * $chunkSize - 1;
            $partEnd = min($end, $chunkEnd);
            $len = $partEnd - $cursor + 1;
            $isLast = ($partEnd === $end);
            if ($len < self::MIN_PART && !$isLast) {
                $bodyEnd = min($end, $cursor + self::BODY_PART - 1);
                $parts[] = ['n' => $n++, 'mode' => 'body', 'abs_from' => $cursor, 'abs_to' => $bodyEnd, 'bytes' => $bodyEnd - $cursor + 1];
                $cursor = $bodyEnd + 1;
            } else {
                $parts[] = [
                    'n' => $n++, 'mode' => 'copy',
                    'src' => sprintf('%s/%06d.bin', $srcDir, $chunkIdx),
                    'from' => $cursor - $chunkIdx * $chunkSize,
                    'to' => $partEnd - $chunkIdx * $chunkSize,
                    'bytes' => $len,
                ];
                $cursor = $partEnd + 1;
            }
        }
        return $parts;
    }

    private function assemble(string $key, array $plan, string $srcDir, int $chunkSize, int $expectedSize): bool
    {
        $uploadId = null;
        try {
            $uploadId = $this->s3->createMultipartUpload([
                'Bucket' => $this->bucket, 'Key' => $key, 'ContentType' => 'application/octet-stream',
            ])['UploadId'];

            $completed = [];
            foreach ($plan as $p) {
                if ($p['mode'] === 'copy') {
                    $r = $this->s3->uploadPartCopy([
                        'Bucket' => $this->bucket, 'Key' => $key, 'UploadId' => $uploadId, 'PartNumber' => $p['n'],
                        'CopySource' => $this->bucket . '/' . $p['src'],
                        'CopySourceRange' => "bytes={$p['from']}-{$p['to']}",
                    ]);
                    $completed[] = ['PartNumber' => $p['n'], 'ETag' => $r['CopyPartResult']['ETag']];
                } else {
                    $body = $this->getBody($srcDir, $p['abs_from'], $p['abs_to'], $chunkSize);
                    $r = $this->s3->uploadPart([
                        'Bucket' => $this->bucket, 'Key' => $key, 'UploadId' => $uploadId, 'PartNumber' => $p['n'], 'Body' => $body,
                    ]);
                    $completed[] = ['PartNumber' => $p['n'], 'ETag' => $r['ETag']];
                }
            }

            $this->s3->completeMultipartUpload([
                'Bucket' => $this->bucket, 'Key' => $key, 'UploadId' => $uploadId,
                'MultipartUpload' => ['Parts' => $completed],
            ]);
        } catch (\Throwable $e) {
            $this->error('        ✖ copy server-side: ' . $e->getMessage());
            if ($uploadId) {
                try { $this->s3->abortMultipartUpload(['Bucket' => $this->bucket, 'Key' => $key, 'UploadId' => $uploadId]); } catch (\Throwable) {}
            }
            return false;
        }

        $got = $this->headSize($key);
        if ($got !== $expectedSize) { $this->error("        ✖ tamanho final {$got} != {$expectedSize}"); return false; }
        return true;
    }

    /** Lê a faixa absoluta [from,to] do NSP atravessando 1..2 chunks (server-side). */
    private function getBody(string $srcDir, int $from, int $to, int $chunkSize): string
    {
        $out = '';
        $pos = $from;
        while ($pos <= $to) {
            $ci = intdiv($pos, $chunkSize);
            $chunkEnd = ($ci + 1) * $chunkSize - 1;
            $sliceTo = min($to, $chunkEnd);
            $r = $this->s3->getObject([
                'Bucket' => $this->bucket, 'Key' => sprintf('%s/%06d.bin', $srcDir, $ci),
                'Range' => 'bytes=' . ($pos - $ci * $chunkSize) . '-' . ($sliceTo - $ci * $chunkSize),
            ]);
            $out .= (string) $r['Body'];
            $pos = $sliceTo + 1;
        }
        return $out;
    }

    /** tid que o console pede (chave c2): patch p/ update; program_id/base tal qual. */
    private function consoleTid(string $id, string $type, string $installTitleId): ?string
    {
        if ($type === 'update') {
            // install.json rotula o update com a tid da BASE; o nim pede o PATCH = base | 0x800.
            $base = strtoupper($installTitleId);
            if (!preg_match('/^[0-9A-F]{16}$/', $base)) $base = strtoupper($id);
            if (!preg_match('/^[0-9A-F]{16}$/', $base) || substr($base, -3) !== '000') return null;
            return substr($base, 0, 13) . '800';
        }
        // dlc / base: a própria tid (install.json title_id, com fallback no id).
        $t = strtoupper($installTitleId);
        return preg_match('/^[0-9A-F]{16}$/', $t) ? $t : (preg_match('/^[0-9A-F]{16}$/', strtoupper($id)) ? strtoupper($id) : null);
    }

    private function tryGet($disk, string $key): ?string
    {
        try { return $disk->exists($key) ? $disk->get($key) : null; }
        catch (\Throwable) { return null; }
    }

    private function headSize(string $key): ?int
    {
        try { return (int) $this->s3->headObject(['Bucket' => $this->bucket, 'Key' => $key])['ContentLength']; }
        catch (\Throwable) { return null; }
    }

    private function s3(): array
    {
        $c = (array) config('filesystems.disks.b2');
        $endpoint = (string) ($c['endpoint'] ?? '');
        if ($endpoint !== '' && !str_starts_with($endpoint, 'http')) $endpoint = 'https://' . $endpoint;
        $client = new \Aws\S3\S3Client([
            'version' => 'latest',
            'region' => $c['region'] ?? 'us-east-005',
            'endpoint' => $endpoint ?: null,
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
