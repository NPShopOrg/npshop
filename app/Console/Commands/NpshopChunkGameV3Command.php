<?php

namespace App\Console\Commands;

use App\Services\Nsp\V3InstallMapExtractor;
use Illuminate\Console\Command;

/**
 * NPShop v3 chunked distribution — build tool WITH an install map (streaming).
 *
 * One run produces: 64 MiB chunks + manifest.json (SHA-256 per chunk) +
 * install.json (the NSP's install map: content layout, decrypted CNMT, ticket).
 *
 * Low disk: never materialises the whole NSP. The chunk stream comes straight
 * from the source (local file OR --source-url via curl), and the install map is
 * built from a handful of cheap range reads (PFS0 header + meta NCA + .tik),
 * decrypting the CNMT in-process (server keys) — no nsz, no 16 GB temp.
 *
 * install.json lets the sysmodule stream-install into NCM (no NSP reconstruction,
 * no on-device crypto): stream each NCA from its nsp_offset -> placeholder, parse
 * cnmt_b64 -> ncmContentMetaDatabaseSet, import the ticket.
 */
class NpshopChunkGameV3Command extends Command
{
    protected $signature = 'npshop:chunk-game-v3
        {nsp : Local path to the NSP (or any label when using --source-url)}
        {--source-url= : Stream the NSP from this HTTP(S) URL (CDN) instead of a local file}
        {--titleid= : 16-hex Title ID (default: from the CNMT)}
        {--content-type= : base|update|dlc (default: from content_meta_type)}
        {--chunk-size=67108864 : Chunk size in bytes (default 64 MiB)}
        {--out= : Local output dir (default storage/app/v3/games/<titleid>/<content_type>)}
        {--upload : Upload manifest + install.json + chunks to B2}
        {--keep-local : Keep local chunk files after --upload}
        {--install-only : Emit/upload only install.json (skip chunking) — for games already chunked}';

    protected $description = 'NPShop v3: NSP -> chunks + manifest + install map (streaming, no nsz, low disk).';

    public function handle(V3InstallMapExtractor $extractor): int
    {
        $nsp = (string) $this->argument('nsp');
        $sourceUrl = trim((string) $this->option('source-url'));
        $chunkSize = (int) $this->option('chunk-size');
        if ($chunkSize < 1024 * 1024) {
            $this->error('--chunk-size too small (min 1 MiB)');
            return self::INVALID;
        }

        if ($sourceUrl === '' && !is_file($nsp)) {
            $this->error("NSP local não encontrado: {$nsp} (ou passe --source-url)");
            return self::FAILURE;
        }

        // 1. Source plumbing: a range reader (for the map) + the total size.
        [$read, $nspSize] = $sourceUrl !== ''
            ? [$this->urlReader($sourceUrl), $this->urlSize($sourceUrl)]
            : [$this->fileReader($nsp), (int) filesize($nsp)];
        if ($nspSize <= 0) {
            $this->error('Não consegui determinar o tamanho do NSP.');
            return self::FAILURE;
        }

        // 2. Install map via cheap range reads + in-process CNMT decryption.
        $this->info('Extraindo mapa de install (range reads + decrypt PHP, sem nsz)...');
        try {
            // Passa o --content-type (quando dado) pro extractor escolher o CNMT certo
            // em NSP multi-conteúdo (base+update no mesmo pacote).
            $map = $extractor->extract($read, $nspSize, $this->option('content-type') ?: null);
        } catch (\Throwable $e) {
            $this->error('Falha ao extrair mapa: ' . $e->getMessage());
            return self::FAILURE;
        }

        $titleId = strtoupper((string) ($this->option('titleid') ?: $map['title_id']));
        if (!preg_match('/^[0-9A-F]{16}$/', $titleId)) {
            $this->error("Title ID inválido (detectado='{$map['title_id']}'); passe --titleid");
            return self::FAILURE;
        }
        $contentType = strtolower((string) ($this->option('content-type') ?: $this->metaToContentType($map['content_meta_type'])));
        if (!in_array($contentType, ['base', 'update', 'dlc'], true)) {
            $this->error("content-type inválido: {$contentType}");
            return self::FAILURE;
        }

        // GUARDRAIL anti-"update invertido": um update DEVE ser publicado sob o
        // titleid BASE (games/<BASE>/update/), nunca sob o program id do patch
        // (…800). Se o titleid resolvido for um program id de patch (termina em
        // '800' — bases sempre terminam em '000'), deriva o BASE e corrige. Isso
        // blinda o servidor contra qualquer caller (ou exe contribuidor) que passe
        // o program id, evitando gerar dir invertido → loop "Resolvendo/erro".
        if ($contentType === 'update' && str_ends_with($titleId, '800')) {
            $baseTid = substr($titleId, 0, 13) . '000';
            $this->warn("update com titleid de patch ({$titleId}); publicando sob o BASE {$baseTid} (evita dir invertido).");
            $titleId = $baseTid;
        }

        // $titleId/$contentType (resolvidos: --titleid vence o CNMT) precisam VENCER
        // as chaves homônimas do $map, senão o array_merge deixa o CNMT sobrescrever.
        // Isso importava: em update o CNMT traz o program id do patch (…800), mas o
        // artefato é publicado em games/<BASE_TID>/update/ — e o cliente monta a URL
        // do chunk manifest a partir do title_id do install.json. Com o valor do CNMT
        // o probe caía em …800/update/ (404) e o install morria no NSP legado.
        $install = array_merge(
            ['version' => 3],
            $map,
            ['title_id' => $titleId, 'content_type' => $contentType]
        );

        $this->line("  title_id={$titleId} content_type={$contentType} meta_type={$map['content_meta_type']} v={$map['version']}");
        $this->line('  rights_id=' . $map['rights_id'] . ($map['ticket'] ? " ticket@{$map['ticket']['nsp_offset']}+{$map['ticket']['size']}" : ' (sem ticket)'));
        foreach ($map['contents'] as $c) {
            $this->line(sprintf('  NCA %s %-8s off=%d size=%d', substr($c['content_id'], 0, 16), $c['ncm_type_name'], $c['nsp_offset'], $c['size']));
        }

        // install-only: the chunks/manifest already exist; just publish the map.
        if ((bool) $this->option('install-only')) {
            return $this->emitInstallOnly($titleId, $contentType, $install);
        }

        // 3. Stream the NSP into chunks (no temp copy) + emit + upload.
        return $this->chunkAndEmit($nsp, $sourceUrl, $titleId, $contentType, $chunkSize, $install);
    }

    /** Local file range reader. */
    private function fileReader(string $path): callable
    {
        $fh = fopen($path, 'rb');
        return function (int $offset, int $length) use ($fh): string {
            if ($length <= 0) {
                return '';
            }
            fseek($fh, $offset);
            $data = '';
            while (strlen($data) < $length && !feof($fh)) {
                $chunk = fread($fh, $length - strlen($data));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $data .= $chunk;
            }
            return $data;
        };
    }

    /** HTTP range reader (CDN). */
    private function urlReader(string $url): callable
    {
        return function (int $offset, int $length) use ($url): string {
            if ($length <= 0) {
                return '';
            }
            $end = $offset + $length - 1;
            // Retry: sob carga o CDN às vezes devolve vazio/erro num range read.
            // Sem retry, uma única leitura vazia corrompe o parse do NCA
            // ("unpack 0", "key_area_key" com byte lixo, CNMT). Backoff curto.
            for ($attempt = 0; $attempt < 4; $attempt++) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RANGE => "{$offset}-{$end}",
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FAILONERROR => true,
                    CURLOPT_CONNECTTIMEOUT => 20,
                    CURLOPT_TIMEOUT => 120,
                ]);
                $data = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                $ok = $data !== false && ($code === 206 || $code === 200);
                // Leitura completa (nº exato de bytes) → aceita já.
                if ($ok && strlen($data) === $length) {
                    return $data;
                }
                // Parcial não-vazia na última tentativa = EOF (último chunk) → aceita.
                if ($ok && $data !== '' && $attempt === 3) {
                    return $data;
                }
                usleep((int) (200000 * (2 ** $attempt))); // 0.2s, 0.4s, 0.8s, 1.6s
            }
            return '';
        };
    }

    private function urlSize(string $url): int
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_HEADER => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true]);
        $h = curl_exec($ch);
        curl_close($ch);
        if (is_string($h) && preg_match('/content-length:\s*(\d+)/i', $h, $m)) {
            return (int) $m[1];
        }
        // Fallback: alguns CDNs bloqueiam HEAD (405). Descobre o tamanho via um
        // Range GET de 1 byte e lê o total de "Content-Range: bytes 0-0/<total>".
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RANGE => '0-0',
            CURLOPT_HEADER => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        $h2 = curl_exec($ch);
        curl_close($ch);
        if (is_string($h2) && preg_match('#content-range:\s*bytes\s+\d+-\d+/(\d+)#i', $h2, $m)) {
            return (int) $m[1];
        }
        return 0;
    }

    /** Baixa o range [start,end] DIRETO pro arquivo $path com retry; valida tamanho exato (memória O(1)). */
    private function fetchRangeToFile(string $url, int $start, int $end, string $path): bool
    {
        $want = $end - $start + 1;
        for ($a = 0; $a < 6; $a++) {
            $fp = fopen($path, 'wb');
            if (!$fp) return false;
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RANGE          => "{$start}-{$end}",
                CURLOPT_FILE           => $fp,
                CURLOPT_FAILONERROR    => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 20,
                CURLOPT_TIMEOUT        => 600,
            ]);
            $ok = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            fclose($fp);
            if ($ok !== false && in_array($code, [200, 206], true) && filesize($path) === $want) {
                return true;
            }
            sleep(2);
        }
        return false;
    }

    /** @param array<string,mixed> $install */
    private function chunkAndEmit(string $nsp, string $sourceUrl, string $titleId, string $contentType, int $chunkSize, array $install): int
    {
        $relDir = "games/{$titleId}/{$contentType}";
        $outDir = rtrim((string) $this->option('out'), '/') ?: storage_path("app/v3/{$relDir}");
        if (!is_dir($outDir) && !mkdir($outDir, 0775, true) && !is_dir($outDir)) {
            $this->error("Cannot create output dir: {$outDir}");
            return self::FAILURE;
        }
        $upload = (bool) $this->option('upload');
        $keepLocal = (bool) $this->option('keep-local');
        [$s3, $bucket] = $upload ? $this->s3() : [null, null];

        // Streaming ROBUSTO: cada chunk é um Range GET independente com retry.
        // (O curl-pipe-longo truncava o arquivo inteiro quando a conexão caía no meio
        // — a fonte remota derruba downloads de 20-30min. Range-por-chunk isola a falha
        // a 1 chunk.) Fonte local = seek/read. Nunca mais de 1 chunk na memória/disco.
        $target = (int) ($install['nsp_size'] ?? 0);
        $fh = $sourceUrl !== '' ? null : fopen($nsp, 'rb');
        if ($sourceUrl === '') {
            if (!$fh) { $this->error('Falha ao abrir a fonte local do NSP.'); return self::FAILURE; }
            if ($target <= 0) $target = (int) filesize($nsp);
        }
        if ($target <= 0) {
            $this->error('nsp_size desconhecido — sem streaming robusto por range.');
            return self::FAILURE;
        }

        $fileHash = hash_init('sha256');
        $chunks = [];
        $index = 0;
        $total = 0;
        while ($total < $target) {
            $start = $index * $chunkSize;
            $want  = (int) min($chunkSize, $target - $total);
            $name = sprintf('%06d.bin', $index);
            $chunkPath = "{$outDir}/{$name}";
            // Baixa/lê o chunk DIRETO pro arquivo (memória limitada — nada de 64 MiB em string; evita OOM).
            if ($sourceUrl !== '') {
                if (!$this->fetchRangeToFile($sourceUrl, $start, $start + $want - 1, $chunkPath)) {
                    $this->error("Chunk {$index} (range {$start}+{$want}) falhou após retries — abortando (não publica truncado).");
                    return self::FAILURE;
                }
            } else {
                $wf = fopen($chunkPath, 'wb');
                $got = 0;
                while ($got < $want) {
                    $r = fread($fh, (int) min(4 * 1024 * 1024, $want - $got));
                    if ($r === '' || $r === false) break;
                    fwrite($wf, $r);
                    $got += strlen($r);
                }
                fclose($wf);
                if ($got !== $want) {
                    $this->error("Fonte local curta no chunk {$index} ({$got}/{$want}).");
                    return self::FAILURE;
                }
            }
            // Hash em blocos de 4 MiB: sha256/md5 do chunk + hash do arquivo inteiro.
            $chunkHash = hash_init('sha256');
            $chunkMd5  = hash_init('md5');
            $rf = fopen($chunkPath, 'rb');
            $chunkBytes = 0;
            while (!feof($rf)) {
                $b = fread($rf, 4 * 1024 * 1024);
                if ($b === '' || $b === false) break;
                hash_update($chunkHash, $b);
                hash_update($chunkMd5, $b);
                hash_update($fileHash, $b);
                $chunkBytes += strlen($b);
            }
            fclose($rf);
            $chunkMd5Hex = hash_final($chunkMd5);
            $chunks[] = ['index' => $index, 'name' => $name, 'size' => $chunkBytes, 'sha256' => hash_final($chunkHash), 'md5' => $chunkMd5Hex];
            if ($upload) {
                // Chunks são IMUTÁVEIS — cache longo/immutable pra ficarem quentes no edge.
                $chunkKey = "{$relDir}/{$name}";
                if ($this->b2EtagMatchesMd5($s3, $bucket, $chunkKey, $chunkMd5Hex)) {
                    $this->line("  {$name}  {$chunkBytes} bytes -> B2 já idêntico (ETag/MD5), sem upload");
                } else {
                    $s3->putObject(['Bucket' => $bucket, 'Key' => $chunkKey, 'SourceFile' => $chunkPath, 'ContentType' => 'application/octet-stream', 'CacheControl' => 'public, max-age=31536000, immutable']);
                }
                if (!$keepLocal) @unlink($chunkPath);
            }
            $this->line(sprintf('  %s  %8.2f MiB%s', $name, $chunkBytes / 1048576, $upload ? ' -> B2' : ''));
            $total += $chunkBytes;
            $index++;
        }
        if ($fh) fclose($fh);

        // FALHA DURA se não bateu o tamanho total (stream truncado) — NÃO publica manifest.
        if ($total !== $target) {
            $this->error("Incompleto: {$total} de {$target} bytes — não publicando manifest truncado.");
            return self::FAILURE;
        }

        $manifest = [
            'version' => 3, 'titleid' => $titleId, 'content_type' => $contentType,
            'file_size' => $total, 'chunk_size' => $chunkSize, 'chunk_count' => count($chunks),
            'hash_algorithm' => 'sha256', 'file_sha256' => hash_final($fileHash), 'chunks' => $chunks,
        ];
        $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $installJson = json_encode($install, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        file_put_contents("{$outDir}/manifest.json", $manifestJson);
        file_put_contents("{$outDir}/install.json", $installJson);

        if ($upload) {
            $manifestKey = "{$relDir}/manifest.json";
            $installKey = "{$relDir}/install.json";
            if (!$this->b2EtagMatchesMd5($s3, $bucket, $manifestKey, md5($manifestJson))) {
                $s3->putObject(['Bucket' => $bucket, 'Key' => $manifestKey, 'Body' => $manifestJson, 'ContentType' => 'application/json']);
            } else {
                $this->line('  manifest.json já idêntico no B2 (ETag/MD5), sem upload');
            }
            if (!$this->b2EtagMatchesMd5($s3, $bucket, $installKey, md5($installJson))) {
                $s3->putObject(['Bucket' => $bucket, 'Key' => $installKey, 'Body' => $installJson, 'ContentType' => 'application/json']);
            } else {
                $this->line('  install.json já idêntico no B2 (ETag/MD5), sem upload');
            }
            $this->forgetInstallJsonCache($titleId, $contentType);
        }

        $this->info(sprintf('Done: %d chunks, %.2f MiB, file_sha256=%s', count($chunks), $total / 1048576, $manifest['file_sha256']));
        $this->info('install.json + manifest.json ' . ($upload ? 'publicados na CDN.' : "em {$outDir}"));
        return self::SUCCESS;
    }

    /** @param array<string,mixed> $install */
    private function emitInstallOnly(string $titleId, string $contentType, array $install): int
    {
        $relDir = "games/{$titleId}/{$contentType}";
        $outDir = rtrim((string) $this->option('out'), '/') ?: storage_path("app/v3/{$relDir}");
        if (!is_dir($outDir) && !mkdir($outDir, 0775, true) && !is_dir($outDir)) {
            $this->error("Cannot create output dir: {$outDir}");
            return self::FAILURE;
        }
        $installJson = json_encode($install, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        file_put_contents("{$outDir}/install.json", $installJson);

        if ((bool) $this->option('upload')) {
            [$s3, $bucket] = $this->s3();
            $key = "{$relDir}/install.json";
            if (!$this->b2EtagMatchesMd5($s3, $bucket, $key, md5($installJson))) {
                $s3->putObject(['Bucket' => $bucket, 'Key' => $key, 'Body' => $installJson, 'ContentType' => 'application/json']);
            } else {
                $this->line('install.json já idêntico no B2 (ETag/MD5), sem upload');
            }
            $this->forgetInstallJsonCache($titleId, $contentType);
            $this->info("install.json publicado em {$relDir}/install.json");
        } else {
            $this->info("install.json em {$outDir} (use --upload pra publicar)");
        }
        return self::SUCCESS;
    }

    private function b2EtagMatchesMd5(object $s3, string $bucket, string $key, string $localMd5): bool
    {
        try {
            $head = $s3->headObject(['Bucket' => $bucket, 'Key' => $key]);
            $etag = strtolower(trim((string) ($head['ETag'] ?? ''), " \t\n\r\0\x0B\""));
            $local = strtolower(trim($localMd5));
            // ETag de multipart não é MD5 do conteúdo; nesse caso deve reenviar.
            return preg_match('/^[a-f0-9]{32}$/', $etag) === 1
                && preg_match('/^[a-f0-9]{32}$/', $local) === 1
                && hash_equals($etag, $local);
        } catch (\Throwable) {
            return false;
        }
    }

    private function metaToContentType(string $metaType): string
    {
        return match ($metaType) {
            'application' => 'base',
            'patch' => 'update',
            'addoncontent' => 'dlc',
            default => 'base',
        };
    }

    /** @return array{0:\Aws\S3\S3Client,1:string} */
    /**
     * O ticket (GameController::fetchV3InstallJson) embute o install.json inline no
     * install_manifest a partir de um cache de 12h, e o cliente PREFERE esse inline
     * ao manifest_url do CDN. Sem invalidar ao republicar, o console continua com o
     * mapa antigo por até 12h — e um install.json corrigido não surte efeito nenhum.
     */
    private function forgetInstallJsonCache(string $titleId, string $contentType): void
    {
        \Illuminate\Support\Facades\Cache::forget(
            'v3:install_json:' . strtolower($titleId) . ':' . $contentType
        );
    }

    private function s3(): array
    {
        $c = config('filesystems.disks.b2');
        return [new \Aws\S3\S3Client([
            'version' => 'latest', 'region' => $c['region'], 'endpoint' => $c['endpoint'],
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => $c['key'], 'secret' => $c['secret']],
        ]), $c['bucket']];
    }
}
