<?php

namespace App\Services\Storage;

use App\Contracts\FileProviderInterface;
use App\Models\User;
use App\Services\Storage\Dto\StorageFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class B2StorageProvider implements FileProviderInterface
{
    protected string $disk = 'b2';

    public function __construct()
    {
        // opcional validar config aqui
    }

    public function authUrl(Request $request): string
    {
        return '';
    }

    public function handleOAuthCallback(Request $request, User $user): void
    {
    }

    public function ensureBearer(User $user): ?string
    {
        return 'b2_global';
    }

    public function disconnect(User $user): void
    {
    }

    public function getFolderMeta(User $user, ?string $id): ?array
    {
        return ['id' => $id ?: 'root', 'name' => basename((string)$id) ?: 'Root'];
    }

    public function generateCdnUrl(string $path, ?int $expiresInSeconds = null): string
    {
        // Serve through the community-configured CDN in front of B2.
        // The previous implementation returned an S3 presigned *origin* URL
        // (s3.us-east-005.backblazeb2.com), which hits B2 directly and is
        // aggressively rate-limited / drops long connections — the cause of the
        // download speed collapsing (54 → 10 Mbps) with repeated
        // network_retry_exhausted interrupts. The Cloudflare path is stable,
        // has free egress (bandwidth alliance) and serves range requests.
        // $expiresInSeconds is unused: the CDN path is unsigned (the bucket is
        // public via the CDN), so there is no TTL to apply.
        return $this->generateDirectStorageUrl($path);
    }

    public function temporaryDownloadUrl(string $path, int $expiresInSeconds = 3600): string
    {
        return $this->generateCdnUrl($path, max(60, $expiresInSeconds));
    }

    public function temporaryOriginUrl(string $path, int $expiresInSeconds = 3600): string
    {
        $normalizedPath = ltrim($this->normalizeCdnPath($path), '/');
        if ($normalizedPath === '') {
            throw new \RuntimeException('Invalid B2 path for origin signed URL');
        }

        try {
            return (string) Storage::disk($this->disk)->temporaryUrl(
                $normalizedPath,
                now()->addSeconds(max(60, $expiresInSeconds))
            );
        } catch (\Throwable $e) {
            throw new \RuntimeException('Unable to create B2 origin signed URL: ' . $e->getMessage(), 0, $e);
        }
    }

    /* ========================= LIST ========================= */
    public function downloadRange(User $user, string $fileId, int $start, int $length): string
    {
        if ($length <= 0 || $start < 0) {
            throw new \InvalidArgumentException('Invalid range requested');
        }

        $url = $this->generateCdnUrl($fileId, 300);
        $end = $start + $length - 1;

        $ch = curl_init($url);
        if ($ch === false) {
            throw new \RuntimeException('Unable to initialize cURL');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_RANGE => "{$start}-{$end}",
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => [
                'Accept: */*',
                'Accept-Encoding: identity',
            ],
        ]);

        $data = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($data === false || ($status !== 200 && $status !== 206)) {
            throw new \RuntimeException('CDN range download failed: ' . ($error !== '' ? $error : "http {$status}"));
        }

        return (string) $data;
    }
    /**
     * S3Client direto (mesma config do filesystems.disks.b2). O adapter Flysystem
     * do Storage::disk('b2') retorna false silenciosamente no PUT com o B2
     * S3-compat — por isso os writes de imagem (uploadString/uploadLocalFile)
     * falhavam e os ícones nunca chegavam ao CDN. O putObject direto funciona
     * (é o que o chunker usa). Cacheia a instância.
     *
     * @return array{0:\Aws\S3\S3Client,1:string} [client, bucket]
     */
    private function s3Client(): array
    {
        static $client = null;
        $c = (array) config('filesystems.disks.b2');
        if ($client === null) {
            $client = new \Aws\S3\S3Client([
                'version' => 'latest',
                'region'  => $c['region'] ?? 'us-east-005',
                'endpoint' => $c['endpoint'] ?? null,
                'use_path_style_endpoint' => true,
                'credentials' => ['key' => $c['key'] ?? '', 'secret' => $c['secret'] ?? ''],
            ]);
        }
        return [$client, (string) ($c['bucket'] ?? 'npshop')];
    }

    public function uploadString(string $contents, string $remotePath): bool
    {
        $safeRemote = $this->safeLogValue($remotePath);
        try {
            [$s3, $bucket] = $this->s3Client();
            $s3->putObject([
                'Bucket' => $bucket,
                'Key'    => ltrim($remotePath, '/'),
                'Body'   => $contents,
            ]);
            return true;
        } catch (\Throwable $e) {
            Log::error('B2 uploadString exception (putObject)', [
                'file' => $safeRemote,
                'err'  => $e->getMessage(),
            ]);
            return false;
        }
    }
    public function downloadRangeDirect(User $user, string $fileId, int $start, int $length): string
    {
        return $this->downloadRange($user, $fileId, $start, $length);
    }
    public function generateLocalUrl(string $path, int $expiresInSeconds = 86400): ?string
    {
        $normalized = ltrim($path, '/');
        $localPath  = storage_path('nim_local/' . $normalized);

        if (!file_exists($localPath)) {
            return null;
        }

        $base = rtrim((string) config('app.url'), '/');
        return $base . '/nim-local/' . $normalized;
    }

    public function generateDirectStorageUrl(string $path): string
    {
        $path = ltrim($this->normalizeCdnPath($path), '/');

        return nps_cdn_base_url() . '/' . $path;
    }
    public function listFolders(User $user, string $parentId = 'root'): array
    {
        $path = $parentId === 'root' ? '' : $parentId;

        $dirs = Storage::disk($this->disk)->directories($path);

        return array_map(fn($dir) => [
            'id' => $dir,
            'name' => basename($dir),
        ], $dirs);
    }

    public function listFiles(string $path = ''): array
    {
        $files = Storage::disk($this->disk)->files($path);

        return array_map(fn($file) => [
            'ObjectName' => basename($file),
            'Path' => dirname($file),
            'Size' => Storage::disk($this->disk)->size($file),
        ], $files);
    }

    public function listFilesRecursive(string $path = ''): array
    {
        $files = Storage::disk($this->disk)->allFiles($path);

        return array_map(fn($file) => [
            'ObjectName' => basename($file),
            'FullPath' => $file,
            // Avoid expensive/fragile HEAD calls per object during large recursive scans.
            // Consumers that really need exact size should fetch metadata on-demand.
            'Size' => 0,
        ], $files);
    }

    public function listFolderFiles(User $user, string $folderId): array
    {
        $path = $folderId === 'root' ? '' : $folderId;

        $files = Storage::disk($this->disk)->files($path);

        return array_map(fn($file) => new StorageFile(
            id: $file,
            name: basename($file),
            size: Storage::disk($this->disk)->size($file),
            mimeType: Storage::disk($this->disk)->mimeType($file) ?? 'application/octet-stream',
            parentId: $folderId
        ), $files);
    }

    public function getFileMeta(User $user, string $fileId): ?StorageFile
    {
        if (!Storage::disk($this->disk)->exists($fileId)) {
            return null;
        }

        return new StorageFile(
            id: $fileId,
            name: basename($fileId),
            size: Storage::disk($this->disk)->size($fileId),
            mimeType: Storage::disk($this->disk)->mimeType($fileId) ?? 'application/octet-stream',
            parentId: dirname($fileId)
        );
    }

    /* ========================= DOWNLOAD ========================= */

    public function streamFile(User $user, Request $req, string $fileId, ?string $filename = null): Response
    {
        $url = $this->generateCdnUrl($fileId);
        Log::debug('FINAL_DOWNLOAD_URL', [
            'provider' => 'b2',
            'flow' => 'streamFile',
            'file_id' => $fileId,
            'url' => $url,
        ]);
        return redirect()->away($url);
    }

    public function createPublicLink(User $user, string $fileId): ?string
    {
        $url = $this->generateCdnUrl($fileId);
        Log::debug('FINAL_DOWNLOAD_URL', [
            'provider' => 'b2',
            'flow' => 'createPublicLink',
            'file_id' => $fileId,
            'url' => $url,
        ]);
        return $url;
    }

    /* ========================= FILE OPS ========================= */

    public function fileExists(User $user, string $fileId): bool
    {
        return Storage::disk($this->disk)->exists($fileId);
    }

    public function uploadLocalFile(string $localPath, string $remotePath, ?callable $progressCallback = null): bool
    {
        $safeLocal = $this->safeLogValue($localPath);
        $safeRemote = $this->safeLogValue($remotePath);

        if (!is_file($localPath) || !is_readable($localPath)) {
            Log::error('B2 upload failed: local file missing/unreadable', [
                'local' => $safeLocal,
                'file' => $safeRemote,
            ]);
            return false;
        }

        $localSize = (int)(@filesize($localPath) ?: 0);
        $multipartThreshold = max(5 * 1024 * 1024, (int) env('B2_MULTIPART_THRESHOLD_BYTES', 64 * 1024 * 1024));

        if ($localSize >= $multipartThreshold) {
            $multipartOk = $this->uploadLocalFileMultipart($localPath, $remotePath, $progressCallback);
            if ($multipartOk) {
                return true;
            }

            Log::warning('B2 multipart upload failed; falling back to stream put with retries.', [
                'local' => $safeLocal,
                'file' => $safeRemote,
                'local_size' => $localSize,
                'multipart_threshold' => $multipartThreshold,
            ]);
        }

        $attempts = max(1, (int)env('MM_TO_B2_UPLOAD_RETRIES', 3));
        $sleepMs = max(100, (int)env('MM_TO_B2_UPLOAD_RETRY_SLEEP_MS', 1200));

        // Caminho principal: putObject direto. O Storage::disk('b2')->put (usado
        // no stream-put abaixo) retorna false silenciosamente com o B2 S3-compat.
        try {
            [$s3, $bucket] = $this->s3Client();
            $s3->putObject([
                'Bucket'     => $bucket,
                'Key'        => ltrim($remotePath, '/'),
                'SourceFile' => $localPath,
            ]);
            return true;
        } catch (\Throwable $e) {
            Log::warning('B2 uploadLocalFile putObject falhou; fallback stream-put', [
                'file' => $safeRemote,
                'err'  => $e->getMessage(),
            ]);
        }

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $stream = @fopen($localPath, 'rb');
            if (!is_resource($stream)) {
                Log::error('B2 upload failed: unable to open stream', [
                    'local' => $safeLocal,
                    'file' => $safeRemote,
                    'attempt' => $attempt,
                ]);
                return false;
            }

            try {
                if (function_exists('stream_set_chunk_size')) {
                    @stream_set_chunk_size($stream, max(262144, (int)env('MM_TO_B2_UPLOAD_STREAM_CHUNK_BYTES', 1048576)));
                }

                if ($progressCallback) {
                    $progressCallback(0, $localSize, [
                        'mode' => 'stream',
                        'attempt' => $attempt,
                    ]);
                }

                $ok = Storage::disk($this->disk)->put($remotePath, $stream);
                if ($ok) {
                    if ($progressCallback) {
                        $progressCallback($localSize, $localSize, [
                            'mode' => 'stream',
                            'attempt' => $attempt,
                            'complete' => true,
                        ]);
                    }
                    return true;
                }

                // Alguns drivers retornam false mesmo com escrita concluída; valida existência como fallback.
                if (Storage::disk($this->disk)->exists($remotePath)) {
                    $remoteSize = (int)(Storage::disk($this->disk)->size($remotePath) ?: 0);
                    if ($localSize <= 0 || $remoteSize === $localSize) {
                        if ($progressCallback) {
                            $progressCallback($localSize, $localSize, [
                                'mode' => 'stream',
                                'attempt' => $attempt,
                                'complete' => true,
                            ]);
                        }
                        Log::warning('B2 upload returned false but object exists; accepting upload.', [
                            'file' => $safeRemote,
                            'attempt' => $attempt,
                            'local_size' => $localSize,
                            'remote_size' => $remoteSize,
                        ]);
                        return true;
                    }
                }

                Log::warning('B2 upload put returned false; retrying.', [
                    'local' => $safeLocal,
                    'file' => $safeRemote,
                    'attempt' => $attempt,
                    'attempts' => $attempts,
                    'local_size' => $localSize,
                ]);
            } catch (\Throwable $e) {
                Log::warning('B2 upload attempt exception.', [
                    'file' => $safeRemote,
                    'attempt' => $attempt,
                    'attempts' => $attempts,
                    'err' => $e->getMessage(),
                ]);
            } finally {
                if (is_resource($stream)) {
                    @fclose($stream);
                }
            }

            if ($attempt < $attempts) {
                usleep($sleepMs * 1000);
            }
        }

        Log::error('B2 upload failed after retries.', [
            'local' => $safeLocal,
            'file' => $safeRemote,
            'attempts' => $attempts,
            'local_size' => $localSize,
        ]);
        return false;
    }

    public function uploadLocalFileMultipart(string $localPath, string $remotePath, ?callable $progressCallback = null): bool
    {
        if (!is_file($localPath) || !is_readable($localPath)) {
            return false;
        }

        $disk = Storage::disk($this->disk);
        if (!method_exists($disk, 'getClient')) {
            return false;
        }

        $size = (int) (@filesize($localPath) ?: 0);
        if ($size <= 0) {
            return false;
        }

        $safeRemote = $this->safeLogValue($remotePath);
        $bucket = trim((string) config('filesystems.disks.b2.bucket', env('B2_BUCKET', '')));
        if ($bucket === '') {
            Log::error('B2 multipart upload failed: missing bucket config.', ['file' => $safeRemote]);
            return false;
        }

        $basePartSize = max(5 * 1024 * 1024, (int) env('B2_MULTIPART_PART_SIZE_BYTES', 16 * 1024 * 1024));
        $minByMaxParts = (int) ceil($size / 10000);
        $partSize = max($basePartSize, $minByMaxParts);

        $stream = @fopen($localPath, 'rb');
        if (!is_resource($stream)) {
            return false;
        }

        $uploadId = null;

        try {
            $client = $disk->getClient();
            $contentType = @mime_content_type($localPath) ?: 'application/octet-stream';
            $created = $client->createMultipartUpload([
                'Bucket' => $bucket,
                'Key' => $remotePath,
                'ContentType' => (string) $contentType,
            ]);
            $uploadId = (string) ($created['UploadId'] ?? '');
            if ($uploadId === '') {
                throw new \RuntimeException('Missing upload id from createMultipartUpload.');
            }

            $parts = [];
            $partNumber = 1;
            $uploadedBytes = 0;

            while (!feof($stream)) {
                $chunk = fread($stream, $partSize);
                if ($chunk === false) {
                    throw new \RuntimeException('Failed reading local file chunk for multipart upload.');
                }
                if ($chunk === '') {
                    continue;
                }

                $uploaded = $client->uploadPart([
                    'Bucket' => $bucket,
                    'Key' => $remotePath,
                    'UploadId' => $uploadId,
                    'PartNumber' => $partNumber,
                    'Body' => $chunk,
                ]);

                $etag = (string) ($uploaded['ETag'] ?? '');
                if ($etag === '') {
                    throw new \RuntimeException("Missing ETag for uploaded part {$partNumber}.");
                }

                $parts[] = [
                    'ETag' => $etag,
                    'PartNumber' => $partNumber,
                ];
                $uploadedBytes += strlen($chunk);
                if ($progressCallback) {
                    $progressCallback(min($uploadedBytes, $size), $size, [
                        'mode' => 'multipart',
                        'part_number' => $partNumber,
                        'part_size' => strlen($chunk),
                        'part_count_estimate' => (int) ceil($size / $partSize),
                    ]);
                }
                // Libera o buffer antes da próxima parte para evitar crescimento
                // acumulado em uploads longos dentro do mesmo processo.
                unset($uploaded, $chunk);
                if (($partNumber % 8) === 0) {
                    gc_collect_cycles();
                }
                $partNumber++;
            }

            if ($parts === []) {
                throw new \RuntimeException('No multipart parts were uploaded.');
            }

            $client->completeMultipartUpload([
                'Bucket' => $bucket,
                'Key' => $remotePath,
                'UploadId' => $uploadId,
                'MultipartUpload' => ['Parts' => $parts],
            ]);

            if ($progressCallback) {
                $progressCallback($size, $size, [
                    'mode' => 'multipart',
                    'complete' => true,
                    'part_count' => count($parts),
                ]);
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('B2 multipart upload exception.', [
                'file' => $safeRemote,
                'error' => $e->getMessage(),
            ]);

            if ($uploadId !== null && $uploadId !== '') {
                try {
                    $disk->getClient()->abortMultipartUpload([
                        'Bucket' => $bucket,
                        'Key' => $remotePath,
                        'UploadId' => $uploadId,
                    ]);
                } catch (\Throwable) {
                    // noop
                }
            }

            return false;
        } finally {
            if (is_resource($stream)) {
                @fclose($stream);
            }
        }
    }

    public function deleteFile(string $fileId): bool
    {
        return Storage::disk($this->disk)->delete($fileId);
    }

    public function readFile(string $fileId, int $maxBytes = 2097152): ?string
    {
        try {
            $content = Storage::disk($this->disk)->get($fileId);

            if (strlen($content) > $maxBytes) {
                return null;
            }

            return $content;
        } catch (\Throwable $e) {
            Log::warning('B2 readFile failed', ['file' => $fileId]);
            return null;
        }
    }

    public function openStream(string $fileId): string
    {
        $tmp = storage_path('app/tmp/' . md5($fileId));

        $stream = Storage::disk($this->disk)->readStream($fileId);

        file_put_contents($tmp, stream_get_contents($stream));

        fclose($stream);

        return $tmp;
    }

    public function downloadFrommmAndUploadTob2(string $mmUrl, string $remotePath): bool
    {
        $mmUrl = trim($mmUrl);
        if ($mmUrl === '') {
            return false;
        }

        $scheme = strtolower((string)parse_url($mmUrl, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            Log::warning('B2 premium ingest blocked: invalid URL scheme.', [
                'url' => $mmUrl,
                'scheme' => $scheme,
            ]);
            return false;
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'mm2b2_');
        if ($tmpFile === false || $tmpFile === '') {
            return false;
        }

        try {
            $connectTimeout = max(5, (int)env('MM_TO_B2_CONNECT_TIMEOUT_SECONDS', 15));
            $downloadTimeout = max(60, (int)env('MM_TO_B2_DOWNLOAD_TIMEOUT_SECONDS', 3600));
            $maxRedirects = max(0, (int)env('MM_TO_B2_MAX_REDIRECTS', 5));
            $retryTimes = max(0, (int)env('MM_TO_B2_DOWNLOAD_RETRIES', 2));
            $retrySleepMs = max(50, (int)env('MM_TO_B2_RETRY_SLEEP_MS', 700));

            $response = Http::retry($retryTimes, $retrySleepMs, function ($e) {
                if ($e instanceof \Illuminate\Http\Client\ConnectionException) {
                    return true;
                }

                $status = $e instanceof \Illuminate\Http\Client\RequestException && $e->response
                    ? $e->response->status()
                    : null;
                return is_int($status) && in_array($status, [408, 425, 429, 500, 502, 503, 504], true);
            })->withOptions([
                'allow_redirects' => ['max' => $maxRedirects, 'strict' => false],
                'connect_timeout' => $connectTimeout,
                'timeout' => $downloadTimeout,
                'sink' => $tmpFile,
                'verify' => false,
                'read_timeout' => max(10, (int)env('MM_TO_B2_READ_TIMEOUT_SECONDS', 60)),
            ])->withHeaders([
                'User-Agent' => (string)env('MM_TO_B2_USER_AGENT', 'NPShop-Premium-B2-Transfer/1.1'),
                'Accept' => '*/*',
            ])->get($mmUrl);

            if (!$response->successful()) {
                Log::warning('B2 premium ingest failed while downloading source.', [
                    'url' => $mmUrl,
                    'status' => $response->status(),
                ]);
                return false;
            }

            clearstatcache(true, $tmpFile);
            if (!is_file($tmpFile) || filesize($tmpFile) <= 0) {
                Log::warning('B2 premium ingest downloaded empty file.', [
                    'url' => $mmUrl,
                    'remote_path' => $remotePath,
                ]);
                return false;
            }

            return $this->uploadLocalFile($tmpFile, $remotePath);
        } catch (\Throwable $e) {
            Log::error('B2 premium ingest exception.', [
                'url' => $mmUrl,
                'remote_path' => $remotePath,
                'error' => $e->getMessage(),
            ]);
            return false;
        } finally {
            @unlink($tmpFile);
        }
    }

    private function safeLogValue(string $value, int $max = 512): string
    {
        if ($value === '') {
            return '';
        }

        $len = strlen($value);
        if ($len <= $max) {
            return $value;
        }

        return substr($value, 0, $max) . '... [truncated, len=' . $len . ']';
    }

    private function normalizeCdnPath(string $path): string
    {
        $raw = trim($path);
        if ($raw === '') {
            throw new \InvalidArgumentException('Empty B2 path');
        }

        if (filter_var($raw, FILTER_VALIDATE_URL) !== false) {
            $parsedPath = (string) parse_url($raw, PHP_URL_PATH);
            $raw = $parsedPath !== '' ? $parsedPath : $raw;
        }

        $normalized = trim(str_replace('\\', '/', $raw), '/');
        // Avoid double-encoding when DB stores URL-encoded object keys.
        $normalized = rawurldecode($normalized);
        $normalized = preg_replace('#/+#', '/', $normalized) ?? $normalized;

        $bucket = trim((string) config('filesystems.disks.b2.bucket', env('B2_BUCKET', '')), '/');
        $includeBucketInPath = (bool) config('services.b2.cdn_include_bucket_in_path', false);
        if (!$includeBucketInPath && $bucket !== '' && str_starts_with($normalized . '/', $bucket . '/')) {
            $normalized = ltrim(substr($normalized, strlen($bucket)), '/');
        }
        if (!$includeBucketInPath && str_starts_with($normalized, 'npshop/')) {
            $normalized = ltrim(substr($normalized, strlen('npshop/')), '/');
        }
        if ($includeBucketInPath && $bucket !== '' && !str_starts_with($normalized . '/', $bucket . '/')) {
            $normalized = $bucket . '/' . ltrim($normalized, '/');
        }

        // Prefixos residuais que às vezes vêm gravados no campo image/banner:
        //  - "file/npshop/" quando o campo guardou a URL completa do CDN (o path
        //    extraído da URL inclui /file/npshop/ e o caller re-prependa → duplo).
        //  - "storage/" quando gravaram o caminho público local (/storage/...).
        // Nenhuma key legítima do B2 começa com esses, então é seguro remover.
        foreach (['file/npshop/', 'storage/'] as $junk) {
            if (str_starts_with($normalized, $junk)) {
                $normalized = ltrim(substr($normalized, strlen($junk)), '/');
            }
        }

        return '/' . ltrim($normalized, '/');
    }
}
