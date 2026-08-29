<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\AdminConvertAndPersistB2UploadJob;
use App\Models\AdminActionLog;
use App\Models\User;
use App\Services\GameFileHandler;
use App\Services\Storage\B2StorageProvider;
use App\Services\Storage\Dto\StorageFile;
use Aws\Exception\AwsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class B2MultipartUploadController extends Controller
{
    private const MAX_FILE_BYTES = 32212254720; // 30 GiB
    private const MIN_PART_BYTES = 5242880; // 5 MiB
    private const MAX_PARTS = 10000;

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
            'size_bytes' => ['required', 'integer', 'min:1', 'max:' . self::MAX_FILE_BYTES],
            'content_type' => ['nullable', 'string', 'max:120'],
            'title_id' => ['nullable', 'string', 'regex:/^[A-Fa-f0-9]{16}$/'],
            'content_kind' => ['required', 'string', 'in:auto,base,update,dlc'],
            'strict_header_check' => ['nullable', 'boolean'],
        ]);

        $filename = $this->sanitizeFilename((string) $data['filename']);
        if (!$this->isAllowedGameFile($filename)) {
            return response()->json([
                'ok' => false,
                'message' => 'Extensão inválida. Permitidos: .nsp, .nsz, .xci, .xcz, .zip.',
            ], 422);
        }

        $titleId = strtoupper(trim((string) ($data['title_id'] ?? '')));
        if ($titleId === '') {
            $titleId = $this->extractTitleIdFromFilename($filename);
        }
        $contentKind = strtolower(trim((string) $data['content_kind']));
        $sizeBytes = (int) $data['size_bytes'];
        $contentType = trim((string) ($data['content_type'] ?? 'application/octet-stream'));
        $strictHeaderCheck = (bool) ($data['strict_header_check'] ?? true);

        $objectKey = $this->buildObjectKey($request->user(), $filename, $titleId, $contentKind);
        $partSize = $this->resolvePartSize($sizeBytes);
        $totalParts = (int) ceil($sizeBytes / $partSize);

        $disk = Storage::disk('b2');
        $bucket = (string) config('filesystems.disks.b2.bucket');

        try {
            $client = $disk->getClient();
            $created = $client->createMultipartUpload([
                'Bucket' => $bucket,
                'Key' => $objectKey,
                'ContentType' => $contentType,
                'Metadata' => [
                    'uploaded-by-user-id' => (string) (int) $request->user()->id,
                    'uploaded-by-admin' => '1',
                    'strict-header-check' => $strictHeaderCheck ? '1' : '0',
                ],
            ]);

            $this->logAudit($request, 'b2.multipart.start', 'started', [
                'key' => $objectKey,
                'upload_id' => (string) $created['UploadId'],
                'size_bytes' => $sizeBytes,
                'content_kind' => $contentKind,
                'title_id' => $titleId !== '' ? $titleId : null,
                'strict_header_check' => $strictHeaderCheck,
            ]);

            return response()->json([
                'ok' => true,
                'upload_id' => (string) $created['UploadId'],
                'key' => $objectKey,
                'bucket' => $bucket,
                'part_size' => $partSize,
                'total_parts' => $totalParts,
                'size_bytes' => $sizeBytes,
                'strict_header_check' => $strictHeaderCheck,
            ]);
        } catch (AwsException $e) {
            $this->logAudit($request, 'b2.multipart.start', 'failed', [
                'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
                'key' => $objectKey,
                'size_bytes' => $sizeBytes,
            ]);
            Log::error('B2 multipart start failed', [
                'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
                'key' => $objectKey,
                'user_id' => (int) $request->user()->id,
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'Falha ao iniciar upload multipart no B2.',
            ], 500);
        }
    }

    public function signPart(Request $request): JsonResponse
    {
        $data = $request->validate([
            'upload_id' => ['required', 'string', 'max:512'],
            'key' => ['required', 'string', 'max:1024'],
            'part_number' => ['required', 'integer', 'min:1', 'max:' . self::MAX_PARTS],
        ]);

        $disk = Storage::disk('b2');
        $bucket = (string) config('filesystems.disks.b2.bucket');

        try {
            $client = $disk->getClient();
            $command = $client->getCommand('UploadPart', [
                'Bucket' => $bucket,
                'Key' => (string) $data['key'],
                'UploadId' => (string) $data['upload_id'],
                'PartNumber' => (int) $data['part_number'],
            ]);

            $requestPsr = $client->createPresignedRequest($command, '+30 minutes');

            return response()->json([
                'ok' => true,
                'url' => (string) $requestPsr->getUri(),
                'method' => 'PUT',
                'part_number' => (int) $data['part_number'],
            ]);
        } catch (AwsException $e) {
            Log::warning('B2 multipart sign part failed', [
                'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
                'key' => (string) $data['key'],
                'part_number' => (int) $data['part_number'],
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'Falha ao assinar parte do upload.',
            ], 500);
        }
    }

    public function complete(Request $request, GameFileHandler $handler, B2StorageProvider $provider): JsonResponse
    {
        $data = $request->validate([
            'upload_id' => ['required', 'string', 'max:512'],
            'key' => ['required', 'string', 'max:1024'],
            'filename' => ['required', 'string', 'max:255'],
            'size_bytes' => ['required', 'integer', 'min:1', 'max:' . self::MAX_FILE_BYTES],
            'content_type' => ['nullable', 'string', 'max:120'],
            'strict_header_check' => ['nullable', 'boolean'],
            'total_parts' => ['required', 'integer', 'min:1', 'max:' . self::MAX_PARTS],
        ]);

        $disk = Storage::disk('b2');
        $bucket = (string) config('filesystems.disks.b2.bucket');

        try {
            $client = $disk->getClient();
            $parts = $this->collectMultipartParts($client, $bucket, (string) $data['key'], (string) $data['upload_id']);

            if (count($parts) !== (int) $data['total_parts']) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Quantidade de partes enviada não confere com o esperado.',
                    'parts_uploaded' => count($parts),
                    'parts_expected' => (int) $data['total_parts'],
                ], 422);
            }

            $client->completeMultipartUpload([
                'Bucket' => $bucket,
                'Key' => (string) $data['key'],
                'UploadId' => (string) $data['upload_id'],
                'MultipartUpload' => [
                    'Parts' => $parts,
                ],
            ]);

            $filename = basename((string) $data['filename']);
            $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
            $needsConversion = in_array($extension, ['zip', 'nsz', 'xcz', 'xci'], true);

            if ($needsConversion) {
                AdminConvertAndPersistB2UploadJob::dispatch(
                    adminUserId: (int) $request->user()->id,
                    sourceKey: (string) $data['key'],
                    sourceFilename: $filename,
                    sourceSizeBytes: (int) $data['size_bytes'],
                    strictHeaderCheck: (bool) ($data['strict_header_check'] ?? true)
                );

                $this->logAudit($request, 'b2.multipart.complete', 'queued_conversion', [
                    'key' => (string) $data['key'],
                    'upload_id' => (string) $data['upload_id'],
                    'size_bytes' => (int) $data['size_bytes'],
                    'parts' => count($parts),
                    'extension' => $extension,
                ]);

                return response()->json([
                    'ok' => true,
                    'persisted' => false,
                    'queued_conversion' => true,
                    'message' => 'Upload concluído. Conversão para NSP e persistência foram enfileiradas.',
                    'key' => (string) $data['key'],
                ]);
            }

            $storageFile = new StorageFile(
                id: (string) $data['key'],
                name: $filename,
                size: (int) $data['size_bytes'],
                mimeType: trim((string) ($data['content_type'] ?? 'application/octet-stream')),
                parentId: trim(dirname((string) $data['key']), '/.')
            );

            /** @var User $user */
            $user = $request->user();
            $persisted = $handler->processFile(
                provider: $provider,
                user: $user,
                file: $storageFile,
                providerName: 'b2',
                folderId: $storageFile->parentId,
                fastScan: false,
                enforceHeaderCheck: (bool) ($data['strict_header_check'] ?? true)
            );

            $this->logAudit($request, 'b2.multipart.complete', 'completed', [
                'key' => (string) $data['key'],
                'upload_id' => (string) $data['upload_id'],
                'size_bytes' => (int) $data['size_bytes'],
                'parts' => count($parts),
                'persisted' => $persisted,
                'strict_header_check' => (bool) ($data['strict_header_check'] ?? true),
            ]);

            return response()->json([
                'ok' => true,
                'persisted' => $persisted,
                'message' => $persisted
                    ? 'Upload concluído e catálogo atualizado.'
                    : 'Upload concluído, mas metadados inválidos para persistência automática.',
                'key' => (string) $data['key'],
            ]);
        } catch (AwsException $e) {
            $this->logAudit($request, 'b2.multipart.complete', 'failed', [
                'key' => (string) $data['key'],
                'upload_id' => (string) $data['upload_id'],
                'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
            ]);
            Log::error('B2 multipart complete failed', [
                'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
                'key' => (string) $data['key'],
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'Falha ao finalizar upload multipart.',
            ], 500);
        }
    }

    public function abort(Request $request): JsonResponse
    {
        $data = $request->validate([
            'upload_id' => ['required', 'string', 'max:512'],
            'key' => ['required', 'string', 'max:1024'],
        ]);

        $disk = Storage::disk('b2');
        $bucket = (string) config('filesystems.disks.b2.bucket');

        try {
            $client = $disk->getClient();
            $client->abortMultipartUpload([
                'Bucket' => $bucket,
                'Key' => (string) $data['key'],
                'UploadId' => (string) $data['upload_id'],
            ]);

            $this->logAudit($request, 'b2.multipart.abort', 'aborted', [
                'key' => (string) $data['key'],
                'upload_id' => (string) $data['upload_id'],
            ]);

            return response()->json(['ok' => true]);
        } catch (AwsException $e) {
            $this->logAudit($request, 'b2.multipart.abort', 'failed', [
                'key' => (string) $data['key'],
                'upload_id' => (string) $data['upload_id'],
                'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
            ]);
            Log::warning('B2 multipart abort failed', [
                'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
                'key' => (string) $data['key'],
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'Falha ao abortar upload multipart.',
            ], 500);
        }
    }

    public function reprocess(Request $request, GameFileHandler $handler, B2StorageProvider $provider): JsonResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:1024'],
            'strict_header_check' => ['nullable', 'boolean'],
        ]);

        $key = ltrim(trim((string) $data['key']), '/');
        $disk = Storage::disk('b2');

        if ($key === '' || !$disk->exists($key)) {
            return response()->json([
                'ok' => false,
                'message' => 'Arquivo não encontrado no B2 para reprocessamento.',
            ], 404);
        }

        try {
            $size = (int) $disk->size($key);
            $mime = (string) ($disk->mimeType($key) ?: 'application/octet-stream');
            $filename = basename($key);
            $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
            $needsConversion = in_array($extension, ['zip', 'nsz', 'xcz', 'xci'], true);

            if ($needsConversion) {
                AdminConvertAndPersistB2UploadJob::dispatch(
                    adminUserId: (int) $request->user()->id,
                    sourceKey: $key,
                    sourceFilename: $filename,
                    sourceSizeBytes: $size,
                    strictHeaderCheck: (bool) ($data['strict_header_check'] ?? true)
                );

                $this->logAudit($request, 'b2.multipart.reprocess', 'queued_conversion', [
                    'key' => $key,
                    'size_bytes' => $size,
                    'extension' => $extension,
                    'strict_header_check' => (bool) ($data['strict_header_check'] ?? true),
                ]);

                return response()->json([
                    'ok' => true,
                    'persisted' => false,
                    'queued_conversion' => true,
                    'message' => 'Reprocessamento enfileirado: conversão para NSP e persistência automática.',
                    'key' => $key,
                ]);
            }

            $storageFile = new StorageFile(
                id: $key,
                name: $filename,
                size: $size,
                mimeType: $mime,
                parentId: trim(dirname($key), '/.')
            );

            /** @var User $user */
            $user = $request->user();
            $persisted = $handler->processFile(
                provider: $provider,
                user: $user,
                file: $storageFile,
                providerName: 'b2',
                folderId: $storageFile->parentId,
                fastScan: false,
                enforceHeaderCheck: (bool) ($data['strict_header_check'] ?? true)
            );

            $this->logAudit($request, 'b2.multipart.reprocess', 'completed', [
                'key' => $key,
                'size_bytes' => $size,
                'persisted' => $persisted,
                'strict_header_check' => (bool) ($data['strict_header_check'] ?? true),
            ]);

            return response()->json([
                'ok' => true,
                'persisted' => $persisted,
                'message' => $persisted
                    ? 'Reprocessamento concluído e catálogo atualizado.'
                    : 'Reprocessamento concluído, mas metadados inválidos para persistência automática.',
                'key' => $key,
            ]);
        } catch (\Throwable $e) {
            $this->logAudit($request, 'b2.multipart.reprocess', 'failed', [
                'key' => $key,
                'error' => $e->getMessage(),
            ]);

            Log::error('B2 reprocess failed', [
                'key' => $key,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'Falha ao reprocessar arquivo do B2.',
            ], 500);
        }
    }

    private function sanitizeFilename(string $filename): string
    {
        $base = trim(basename(str_replace('\\', '/', $filename)));
        $base = preg_replace('/[^A-Za-z0-9\-_.()\[\] ]+/', '_', $base) ?: $base;
        $base = trim(preg_replace('/\s+/', ' ', $base) ?: $base);

        if ($base === '' || $base === '.' || $base === '..') {
            $base = 'upload-' . Str::random(8) . '.nsp';
        }

        return mb_substr($base, 0, 200);
    }

    private function isAllowedGameFile(string $filename): bool
    {
        $ext = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
        return in_array($ext, ['nsp', 'nsz', 'xci', 'xcz', 'zip'], true);
    }

    private function buildObjectKey(User $user, string $filename, string $titleId, string $contentKind): string
    {
        if ($titleId !== '') {
            $folder = match ($contentKind) {
                'base' => 'base',
                'update' => 'updates',
                'dlc' => 'dlcs',
                default => 'incoming',
            };

            return "games/{$titleId}/{$folder}/{$filename}";
        }

        $datePath = now()->format('Y/m/d');
        $prefix = Str::lower(Str::random(8));

        return "uploads/admin/{$datePath}/user-{$user->id}/{$prefix}-{$filename}";
    }

    private function extractTitleIdFromFilename(string $filename): string
    {
        if (preg_match('/(?:^|[^A-Fa-f0-9])([A-Fa-f0-9]{16})(?:[^A-Fa-f0-9]|$)/', $filename, $match) === 1) {
            return strtoupper((string) $match[1]);
        }

        return '';
    }

    private function resolvePartSize(int $sizeBytes): int
    {
        $configured = (int) env('B2_MULTIPART_PART_SIZE_MB', 32);
        $partSize = max(self::MIN_PART_BYTES, $configured * 1024 * 1024);

        while ((int) ceil($sizeBytes / $partSize) > self::MAX_PARTS) {
            $partSize += 16 * 1024 * 1024;
        }

        return $partSize;
    }

    private function collectMultipartParts($client, string $bucket, string $key, string $uploadId): array
    {
        $parts = [];
        $partNumberMarker = 0;

        do {
            $result = $client->listParts([
                'Bucket' => $bucket,
                'Key' => $key,
                'UploadId' => $uploadId,
                'PartNumberMarker' => $partNumberMarker,
                'MaxParts' => 1000,
            ]);

            foreach ((array) ($result['Parts'] ?? []) as $part) {
                $number = (int) ($part['PartNumber'] ?? 0);
                $etag = trim((string) ($part['ETag'] ?? ''), '"');
                if ($number > 0 && $etag !== '') {
                    $parts[] = [
                        'PartNumber' => $number,
                        'ETag' => $etag,
                    ];
                }
            }

            $partNumberMarker = (int) ($result['NextPartNumberMarker'] ?? 0);
            $isTruncated = (bool) ($result['IsTruncated'] ?? false);
        } while ($isTruncated);

        usort($parts, fn (array $a, array $b) => $a['PartNumber'] <=> $b['PartNumber']);

        return $parts;
    }

    private function logAudit(Request $request, string $action, string $summary, array $context = []): void
    {
        try {
            AdminActionLog::query()->create([
                'user_id' => (int) ($request->user()?->id ?? 0),
                'action' => $action,
                'domain' => 'infra',
                'target' => (string) ($context['key'] ?? ''),
                'summary' => $summary,
                'context' => $context,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to write admin upload audit log', [
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
