<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * NPShop v3 chunked distribution — build tool.
 *
 * Splits a source NSP into fixed-size chunks (default 64 MiB) and emits a v3
 * manifest.json with a SHA-256 per chunk + the full-file SHA-256. Chunks are
 * raw byte slices of the NSP (the client streams them back in order into the
 * NSP/PFS0 installer — the NSP is never reconstructed on disk).
 *
 * Streaming: never loads the whole NSP into memory (reads in small sub-blocks).
 *
 * Layout produced:  games/<titleid>/<content_type>/manifest.json, 000000.bin ...
 */
class NpshopChunkGameCommand extends Command
{
    protected $signature = 'npshop:chunk-game
        {nsp : Path (local) or object key (with --source-disk) of the source NSP}
        {titleid : 16-hex Title ID}
        {--content-type=base : base|update|dlc}
        {--chunk-size=67108864 : Chunk size in bytes (default 64 MiB)}
        {--source-disk= : Read the NSP from this Storage disk (e.g. b2); omit to read a local path}
        {--source-url= : Stream the NSP from this HTTP(S) URL via curl (use the CDN; the S3 readStream hangs on huge objects)}
        {--out= : Local output dir (default storage/app/v3/games/<titleid>/<content_type>)}
        {--upload : Upload manifest + chunks to B2 under games/<titleid>/<content_type>/}
        {--keep-local : Keep local chunk files after --upload (default removes them)}
        {--max-chunks=0 : Stop after N chunks (0 = all). For smoke-testing the B2 path; manifest is then partial}';

    protected $description = 'NPShop v3: split an NSP into 64MiB chunks + SHA-256 manifest.';

    public function handle(): int
    {
        $nsp = (string) $this->argument('nsp');
        $titleid = strtoupper(trim((string) $this->argument('titleid')));
        $contentType = strtolower(trim((string) $this->option('content-type')));
        $chunkSize = (int) $this->option('chunk-size');
        $sourceDisk = trim((string) $this->option('source-disk'));

        if (!preg_match('/^[0-9A-F]{16}$/', $titleid)) {
            $this->error("Invalid titleid (expected 16 hex): {$titleid}");
            return self::INVALID;
        }
        if (!in_array($contentType, ['base', 'update', 'dlc'], true)) {
            $this->error("Invalid --content-type (base|update|dlc): {$contentType}");
            return self::INVALID;
        }
        if ($chunkSize < 1024 * 1024) {
            $this->error('--chunk-size too small (min 1 MiB)');
            return self::INVALID;
        }

        $sourceUrl = trim((string) $this->option('source-url'));

        // Open the source NSP as a stream.
        $isPipe = false;
        if ($sourceUrl !== '') {
            // Stream via curl (the CDN). The S3 readStream hangs on huge objects;
            // curl streams 16GB+ reliably and Cloudflare-accelerated.
            $cmd = 'curl -sfL --retry 5 --retry-delay 2 ' . escapeshellarg($sourceUrl);
            $in = popen($cmd, 'r');
            $isPipe = true;
            $sourceLabel = $sourceUrl;
        } elseif ($sourceDisk !== '') {
            $disk = Storage::disk($sourceDisk);
            if (!$disk->exists($nsp)) {
                $this->error("Source not found on disk '{$sourceDisk}': {$nsp}");
                return self::FAILURE;
            }
            $in = $disk->readStream($nsp);
            $sourceLabel = "{$sourceDisk}:{$nsp}";
        } else {
            if (!is_file($nsp)) {
                $this->error("Local NSP not found: {$nsp}");
                return self::FAILURE;
            }
            $in = fopen($nsp, 'rb');
            $sourceLabel = $nsp;
        }
        if (!$in) {
            $this->error('Failed to open source stream.');
            return self::FAILURE;
        }

        $relDir = "games/{$titleid}/{$contentType}";
        $outDir = rtrim((string) $this->option('out'), '/');
        if ($outDir === '') {
            $outDir = storage_path("app/v3/{$relDir}");
        }
        if (!is_dir($outDir) && !mkdir($outDir, 0775, true) && !is_dir($outDir)) {
            $this->error("Cannot create output dir: {$outDir}");
            return self::FAILURE;
        }

        $this->info("Chunking {$sourceLabel}");
        $this->line("  titleid={$titleid} content_type={$contentType} chunk_size={$chunkSize}");
        $this->line("  out={$outDir}");

        $subBuf = 4 * 1024 * 1024; // 4 MiB read granularity (keeps memory low)
        $fileHash = hash_init('sha256');
        $chunks = [];
        $index = 0;
        $total = 0;
        $maxChunks = max(0, (int) $this->option('max-chunks'));
        $upload = (bool) $this->option('upload');
        $keepLocal = (bool) $this->option('keep-local');
        // Stream each chunk to B2 as it is produced (keeps local disk to ~1 chunk,
        // essential for 16GB+ games). We use the AWS S3 client directly (no canned
        // ACL): B2's S3 API rejects 'private' ACL, and Laravel's Storage swallows
        // that failure silently — so writeStream/put would "succeed" without writing.
        $s3 = null;
        $bucket = null;
        if ($upload) {
            $c = config('filesystems.disks.b2');
            $bucket = $c['bucket'];
            $s3 = new \Aws\S3\S3Client([
                'version' => 'latest',
                'region' => $c['region'],
                'endpoint' => $c['endpoint'],
                'use_path_style_endpoint' => true,
                'credentials' => ['key' => $c['key'], 'secret' => $c['secret']],
            ]);
        }

        while (!feof($in)) {
            $chunkPath = sprintf('%s/%06d.bin', $outDir, $index);
            $out = fopen($chunkPath, 'wb');
            if (!$out) {
                $this->error("Cannot write chunk: {$chunkPath}");
                $isPipe ? pclose($in) : fclose($in);
                return self::FAILURE;
            }
            $chunkHash = hash_init('sha256');
            $chunkBytes = 0;
            while ($chunkBytes < $chunkSize && !feof($in)) {
                $toRead = (int) min($subBuf, $chunkSize - $chunkBytes);
                $data = fread($in, $toRead);
                if ($data === '' || $data === false) {
                    break;
                }
                fwrite($out, $data);
                hash_update($chunkHash, $data);
                hash_update($fileHash, $data);
                $chunkBytes += strlen($data);
                $total += strlen($data);
            }
            fclose($out);

            if ($chunkBytes === 0) {
                @unlink($chunkPath); // empty trailing read at EOF
                break;
            }
            $name = sprintf('%06d.bin', $index);
            $chunks[] = [
                'index' => $index,
                'name' => $name,
                'size' => $chunkBytes,
                'sha256' => hash_final($chunkHash),
            ];

            // Per-chunk upload (then drop local) so disk stays at ~1 chunk.
            if ($upload) {
                $s3->putObject([
                    'Bucket' => $bucket,
                    'Key' => "{$relDir}/{$name}",
                    'SourceFile' => $chunkPath,
                    'ContentType' => 'application/octet-stream',
                ]);
                if (!$keepLocal) {
                    @unlink($chunkPath);
                }
            }

            $this->line(sprintf('  %s  %8.2f MiB%s', $name, $chunkBytes / 1048576,
                $upload ? ' -> B2' : ''));
            $index++;

            if ($maxChunks > 0 && $index >= $maxChunks) {
                $this->warn("--max-chunks={$maxChunks} reached; PARTIAL run (manifest not representative).");
                break;
            }
        }
        $isPipe ? pclose($in) : fclose($in);

        $manifest = [
            'version' => 3,
            'titleid' => $titleid,
            'content_type' => $contentType,
            'file_size' => $total,
            'chunk_size' => $chunkSize,
            'chunk_count' => count($chunks),
            'hash_algorithm' => 'sha256',
            'file_sha256' => hash_final($fileHash),
            'chunks' => $chunks,
        ];
        $manifestJson = json_encode(
            $manifest,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        );
        file_put_contents("{$outDir}/manifest.json", $manifestJson);

        $this->info(sprintf(
            'Done: %d chunks, %.2f MiB total, file_sha256=%s',
            count($chunks),
            $total / 1048576,
            $manifest['file_sha256']
        ));

        if ($upload) {
            // Chunks were uploaded inline; just publish the manifest.
            $s3->putObject([
                'Bucket' => $bucket,
                'Key' => "{$relDir}/manifest.json",
                'Body' => $manifestJson,
                'ContentType' => 'application/json',
            ]);
            $this->info("Served at: " . env('CDN_BASE', nps_cdn_base_url())
                . "/file/{$bucket}/{$relDir}/manifest.json");
        }

        return self::SUCCESS;
    }
}
