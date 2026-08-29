<?php

namespace App\Http\Controllers;

use App\Models\NandBackup;
use App\Models\User;
use App\Services\DeviceAuth;
use App\Support\PlanTiers;
use Aws\Exception\AwsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * NPGuard — coordenação de backup de NAND (BOOT0/BOOT1/rawnand) via S3 multipart no B2.
 *
 * Premissa DURA: byte de NAND NÃO passa pela VPS. O console dá PUT presigned DIRETO no B2.
 * A VPS só: autentica (DeviceAuth), aplica o gate de plano (Mario+), abre/assina/finaliza
 * o multipart, e registra metadados em nand_backups. Espelha B2MultipartUploadController.
 *
 * Fluxo: start -> (para cada parte) sign-part -> PUT direto no B2 -> complete | abort.
 */
class HbNandBackupController extends Controller
{
    private const MAX_FILE_BYTES = 36507222016; // 34 GiB (rawnand ~29.1 GiB folga)
    private const MIN_PART_BYTES = 5242880;      // 5 MiB (mínimo S3)
    private const MAX_PARTS = 10000;
    private const REQUIRED_PLAN = 'mario';
    private const COMPONENTS = ['boot0', 'boot1', 'prodinfo', 'rawnand'];

    public function __construct(private DeviceAuth $deviceAuth)
    {
    }

    // ---- start ---------------------------------------------------------------

    public function start(Request $request): JsonResponse
    {
        [$user, $err] = $this->authorizeDevice($request);
        if ($err) {
            return $err;
        }

        $data = $request->validate([
            'set_id' => ['nullable', 'uuid'],
            'serial' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9\-]{1,32}$/'],
            'component' => ['required', 'string', 'in:' . implode(',', self::COMPONENTS)],
            'size_bytes' => ['required', 'integer', 'min:1', 'max:' . self::MAX_FILE_BYTES],
            'content_type' => ['nullable', 'string', 'max:120'],
            // hint do cliente p/ alinhar partes às fronteiras dos splits do Hekate
            'part_size' => ['nullable', 'integer', 'min:' . self::MIN_PART_BYTES],
        ]);

        $setId = (string) ($data['set_id'] ?? Str::uuid());
        $serial = strtoupper(trim((string) ($data['serial'] ?? '')));
        $component = strtolower((string) $data['component']);
        $sizeBytes = (int) $data['size_bytes'];
        $contentType = trim((string) ($data['content_type'] ?? 'application/octet-stream'));

        $objectKey = $this->buildObjectKey($user, $setId, $serial, $component);
        $partSize = $this->resolvePartSize($sizeBytes, isset($data['part_size']) ? (int) $data['part_size'] : null);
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
                    'npguard' => '1',
                    'user-id' => (string) (int) $user->id,
                    'set-id' => $setId,
                    'component' => $component,
                ],
            ]);
            $uploadId = (string) $created['UploadId'];

            NandBackup::query()->create([
                'user_id' => (int) $user->id,
                'device_id' => (string) $request->header('X-Device-ID', ''),
                'set_id' => $setId,
                'serial' => $serial !== '' ? $serial : null,
                'component' => $component,
                'storage_provider' => 'b2',
                'bucket' => $bucket,
                'object_key' => $objectKey,
                'upload_id' => $uploadId,
                'status' => 'pending',
                'size_bytes' => $sizeBytes,
            ]);

            return response()->json([
                'ok' => true,
                'set_id' => $setId,
                'upload_id' => $uploadId,
                'key' => $objectKey,
                'bucket' => $bucket,
                'part_size' => $partSize,
                'total_parts' => $totalParts,
                'size_bytes' => $sizeBytes,
            ]);
        } catch (AwsException $e) {
            Log::error('NPGuard start failed', [
                'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
                'user_id' => (int) $user->id,
                'component' => $component,
            ]);
            return response()->json(['ok' => false, 'message' => 'Falha ao iniciar backup no B2.'], 500);
        }
    }

    // ---- sign-part -----------------------------------------------------------

    public function signPart(Request $request): JsonResponse
    {
        [$user, $err] = $this->authorizeDevice($request);
        if ($err) {
            return $err;
        }

        $data = $request->validate([
            'upload_id' => ['required', 'string', 'max:512'],
            'key' => ['required', 'string', 'max:1024'],
            'part_number' => ['required', 'integer', 'min:1', 'max:' . self::MAX_PARTS],
        ]);

        // POSSE: a key/upload_id tem que ser desta conta e estar pending.
        $row = $this->ownRow($user, (string) $data['key'], (string) $data['upload_id']);
        if (!$row) {
            return response()->json(['ok' => false, 'message' => 'Upload não encontrado para esta conta.'], 404);
        }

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
            $psr = $client->createPresignedRequest($command, '+30 minutes');

            return response()->json([
                'ok' => true,
                'url' => (string) $psr->getUri(),
                'method' => 'PUT',
                'part_number' => (int) $data['part_number'],
            ]);
        } catch (AwsException $e) {
            Log::warning('NPGuard sign-part failed', [
                'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
                'key' => (string) $data['key'],
                'part_number' => (int) $data['part_number'],
            ]);
            return response()->json(['ok' => false, 'message' => 'Falha ao assinar parte.'], 500);
        }
    }

    // ---- sign-parts (batch) --------------------------------------------------

    /**
     * Pré-assina TODAS as partes de uma vez (1..total_parts). O client sobe as N
     * partes em paralelo sem precisar bater aqui durante o upload — evita que os
     * uploads concorrentes esgotem os sockets e derrubem os sign-part avulsos.
     * Validade longa (6h) porque um rawnand de ~29GB pode demorar.
     */
    public function signParts(Request $request): JsonResponse
    {
        [$user, $err] = $this->authorizeDevice($request);
        if ($err) {
            return $err;
        }

        $data = $request->validate([
            'upload_id' => ['required', 'string', 'max:512'],
            'key' => ['required', 'string', 'max:1024'],
            'total_parts' => ['required', 'integer', 'min:1', 'max:' . self::MAX_PARTS],
        ]);

        $row = $this->ownRow($user, (string) $data['key'], (string) $data['upload_id']);
        if (!$row) {
            return response()->json(['ok' => false, 'message' => 'Upload não encontrado para esta conta.'], 404);
        }

        $disk = Storage::disk('b2');
        $bucket = (string) config('filesystems.disks.b2.bucket');
        $totalParts = (int) $data['total_parts'];

        try {
            $client = $disk->getClient();
            $urls = [];
            for ($pn = 1; $pn <= $totalParts; $pn++) {
                $command = $client->getCommand('UploadPart', [
                    'Bucket' => $bucket,
                    'Key' => (string) $data['key'],
                    'UploadId' => (string) $data['upload_id'],
                    'PartNumber' => $pn,
                ]);
                $urls[(string) $pn] = (string) $client->createPresignedRequest($command, '+6 hours')->getUri();
            }

            return response()->json([
                'ok' => true,
                'method' => 'PUT',
                'total_parts' => $totalParts,
                'urls' => $urls,
            ]);
        } catch (AwsException $e) {
            Log::warning('NPGuard sign-parts failed', [
                'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
                'key' => (string) $data['key'],
            ]);
            return response()->json(['ok' => false, 'message' => 'Falha ao assinar as partes.'], 500);
        }
    }

    // ---- complete ------------------------------------------------------------

    public function complete(Request $request): JsonResponse
    {
        [$user, $err] = $this->authorizeDevice($request);
        if ($err) {
            return $err;
        }

        $data = $request->validate([
            'upload_id' => ['required', 'string', 'max:512'],
            'key' => ['required', 'string', 'max:1024'],
            'total_parts' => ['required', 'integer', 'min:1', 'max:' . self::MAX_PARTS],
            'size_bytes' => ['nullable', 'integer', 'min:1', 'max:' . self::MAX_FILE_BYTES],
            'checksum_sha256' => ['nullable', 'string', 'regex:/^[A-Fa-f0-9]{64}$/'],
        ]);

        $row = $this->ownRow($user, (string) $data['key'], (string) $data['upload_id']);
        if (!$row) {
            return response()->json(['ok' => false, 'message' => 'Upload não encontrado para esta conta.'], 404);
        }

        $disk = Storage::disk('b2');
        $bucket = (string) config('filesystems.disks.b2.bucket');

        try {
            $client = $disk->getClient();
            $parts = $this->collectMultipartParts($client, $bucket, (string) $data['key'], (string) $data['upload_id']);

            if (count($parts) !== (int) $data['total_parts']) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Quantidade de partes não confere.',
                    'parts_uploaded' => count($parts),
                    'parts_expected' => (int) $data['total_parts'],
                ], 422);
            }

            $client->completeMultipartUpload([
                'Bucket' => $bucket,
                'Key' => (string) $data['key'],
                'UploadId' => (string) $data['upload_id'],
                'MultipartUpload' => ['Parts' => $parts],
            ]);

            $row->update([
                'status' => 'completed',
                'upload_id' => null,
                'size_bytes' => (int) ($data['size_bytes'] ?? $row->size_bytes),
                'checksum_sha256' => isset($data['checksum_sha256']) ? strtolower((string) $data['checksum_sha256']) : $row->checksum_sha256,
            ]);

            return response()->json([
                'ok' => true,
                'component' => $row->component,
                'set_id' => $row->set_id,
                'key' => (string) $data['key'],
                'message' => 'Backup do componente concluído.',
            ]);
        } catch (AwsException $e) {
            Log::error('NPGuard complete failed', [
                'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
                'key' => (string) $data['key'],
            ]);
            return response()->json(['ok' => false, 'message' => 'Falha ao finalizar backup.'], 500);
        }
    }

    // ---- abort ---------------------------------------------------------------

    public function abort(Request $request): JsonResponse
    {
        [$user, $err] = $this->authorizeDevice($request);
        if ($err) {
            return $err;
        }

        $data = $request->validate([
            'upload_id' => ['required', 'string', 'max:512'],
            'key' => ['required', 'string', 'max:1024'],
        ]);

        $row = $this->ownRow($user, (string) $data['key'], (string) $data['upload_id']);
        if (!$row) {
            return response()->json(['ok' => false, 'message' => 'Upload não encontrado para esta conta.'], 404);
        }

        $disk = Storage::disk('b2');
        $bucket = (string) config('filesystems.disks.b2.bucket');

        try {
            $client = $disk->getClient();
            $client->abortMultipartUpload([
                'Bucket' => $bucket,
                'Key' => (string) $data['key'],
                'UploadId' => (string) $data['upload_id'],
            ]);
            $row->update(['status' => 'aborted', 'upload_id' => null]);

            return response()->json(['ok' => true]);
        } catch (AwsException $e) {
            Log::warning('NPGuard abort failed', [
                'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
                'key' => (string) $data['key'],
            ]);
            return response()->json(['ok' => false, 'message' => 'Falha ao abortar backup.'], 500);
        }
    }

    // ---- list ----------------------------------------------------------------

    /**
     * Backups concluídos desta conta, agrupados por set_id (um set = boot0+boot1+rawnand
     * de um mesmo dump). O console usa isto pra listar restores disponíveis.
     */
    public function list(Request $request): JsonResponse
    {
        [$user, $err] = $this->authorizeDevice($request);
        if ($err) {
            return $err;
        }

        $rows = NandBackup::query()
            ->where('user_id', (int) $user->id)
            ->where('status', 'completed')
            ->orderByDesc('created_at')
            ->get(['id', 'set_id', 'serial', 'component', 'size_bytes', 'checksum_sha256', 'created_at']);

        $sets = $rows->groupBy('set_id')->map(function ($comps) {
            $first = $comps->first();
            return [
                'set_id' => $first->set_id,
                'serial' => $first->serial,
                'created_at' => optional($comps->max('created_at'))->toIso8601String(),
                'total_bytes' => (int) $comps->sum('size_bytes'),
                'components' => $comps->sortBy('component')->map(fn (NandBackup $c) => [
                    'id' => (int) $c->id,
                    'component' => $c->component,
                    'size_bytes' => (int) $c->size_bytes,
                    'checksum_sha256' => $c->checksum_sha256,
                ])->values(),
            ];
        })->values();

        return response()->json(['ok' => true, 'count' => $sets->count(), 'sets' => $sets]);
    }

    // ---- restore -------------------------------------------------------------

    /**
     * Presigned GET de UM componente. O console baixa DIRETO do B2 (regra dura: byte de NAND
     * não passa pela VPS). A VPS só valida posse e assina o link.
     */
    public function restore(Request $request): JsonResponse
    {
        [$user, $err] = $this->authorizeDevice($request);
        if ($err) {
            return $err;
        }

        $data = $request->validate([
            'id' => ['required', 'integer', 'min:1'],
        ]);

        $row = NandBackup::query()
            ->where('user_id', (int) $user->id)
            ->where('id', (int) $data['id'])
            ->where('status', 'completed')
            ->first();
        if (!$row) {
            return response()->json(['ok' => false, 'message' => 'Backup não encontrado para esta conta.'], 404);
        }

        $disk = Storage::disk('b2');
        $bucket = (string) config('filesystems.disks.b2.bucket');

        try {
            $client = $disk->getClient();
            $command = $client->getCommand('GetObject', [
                'Bucket' => $bucket,
                'Key' => $row->object_key,
            ]);
            $psr = $client->createPresignedRequest($command, '+60 minutes');

            return response()->json([
                'ok' => true,
                'component' => $row->component,
                'set_id' => $row->set_id,
                'url' => (string) $psr->getUri(),
                'method' => 'GET',
                'size_bytes' => (int) $row->size_bytes,
                'checksum_sha256' => $row->checksum_sha256,
            ]);
        } catch (AwsException $e) {
            Log::warning('NPGuard restore failed', [
                'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
                'id' => (int) $row->id,
            ]);
            return response()->json(['ok' => false, 'message' => 'Falha ao gerar link de restore.'], 500);
        }
    }

    // ---- destroy -------------------------------------------------------------

    /** Apaga um set inteiro (todos os componentes) do B2 e do banco. */
    public function destroy(Request $request): JsonResponse
    {
        [$user, $err] = $this->authorizeDevice($request);
        if ($err) {
            return $err;
        }

        $data = $request->validate([
            'set_id' => ['required', 'uuid'],
        ]);

        $rows = NandBackup::query()
            ->where('user_id', (int) $user->id)
            ->where('set_id', (string) $data['set_id'])
            ->get();
        if ($rows->isEmpty()) {
            return response()->json(['ok' => false, 'message' => 'Backup não encontrado para esta conta.'], 404);
        }

        $disk = Storage::disk('b2');
        $bucket = (string) config('filesystems.disks.b2.bucket');
        $client = $disk->getClient();
        $deleted = 0;

        foreach ($rows as $row) {
            try {
                // multipart ainda aberto (upload interrompido) -> aborta; senão apaga o objeto
                if ($row->status === 'pending' && $row->upload_id) {
                    $client->abortMultipartUpload([
                        'Bucket' => $bucket,
                        'Key' => $row->object_key,
                        'UploadId' => $row->upload_id,
                    ]);
                } else {
                    $client->deleteObject(['Bucket' => $bucket, 'Key' => $row->object_key]);
                }
            } catch (AwsException $e) {
                Log::warning('NPGuard destroy blob failed', [
                    'error' => $e->getAwsErrorMessage() ?: $e->getMessage(),
                    'key' => $row->object_key,
                ]);
            }
            $row->delete();
            $deleted++;
        }

        return response()->json(['ok' => true, 'deleted' => $deleted]);
    }

    // ---- helpers -------------------------------------------------------------

    /** DeviceAuth + gate de plano Mario+. Retorna [User, null] ou [null, JsonResponse]. */
    private function authorizeDevice(Request $request): array
    {
        $deviceId = strtoupper((string) $request->header('X-Device-ID', ''));
        if ($deviceId === '') {
            return [null, response()->json(['ok' => false, 'error' => 'missing_device_id'], 400)];
        }

        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return [null, response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 403)];
        }
        /** @var User|null $user */
        $user = $auth['user'] ?? null;
        if (!$user) {
            return [null, response()->json(['ok' => false, 'error' => 'device_user_not_found'], 403)];
        }

        if (!$user->hasReachedAnnualSupport()) {
            return [null, response()->json([
                'ok' => false,
                'error' => 'premium_required',
                'message' => 'NPGuard é exclusivo de assinantes.',
            ], 403)];
        }
        if (PlanTiers::bestRankFor($user) < PlanTiers::rank(self::REQUIRED_PLAN)) {
            return [null, response()->json([
                'ok' => false,
                'error' => 'plan_too_low',
                'required_plan' => self::REQUIRED_PLAN,
                'message' => 'NPGuard exige plano Mario ou superior.',
            ], 403)];
        }

        return [$user, null];
    }

    /** Linha nand_backups desta conta para (key, upload_id) ainda pending. */
    private function ownRow(User $user, string $key, string $uploadId): ?NandBackup
    {
        return NandBackup::query()
            ->where('user_id', (int) $user->id)
            ->where('object_key', $key)
            ->where('upload_id', $uploadId)
            ->where('status', 'pending')
            ->first();
    }

    private function buildObjectKey(User $user, string $setId, string $serial, string $component): string
    {
        $serialPart = $serial !== '' ? $serial : 'unknown';
        return "nand/user-{$user->id}/{$serialPart}/{$setId}/{$component}.bin";
    }

    private function resolvePartSize(int $sizeBytes, ?int $hint = null): int
    {
        if ($hint !== null && $hint >= self::MIN_PART_BYTES) {
            // honra o hint do cliente (alinhamento aos splits), mas garante <= MAX_PARTS
            $partSize = $hint;
        } else {
            $configured = (int) env('B2_MULTIPART_PART_SIZE_MB', 64);
            $partSize = max(self::MIN_PART_BYTES, $configured * 1024 * 1024);
        }
        while ((int) ceil($sizeBytes / $partSize) > self::MAX_PARTS) {
            $partSize += 16 * 1024 * 1024;
        }
        return $partSize;
    }

    private function collectMultipartParts($client, string $bucket, string $key, string $uploadId): array
    {
        $parts = [];
        $marker = 0;
        do {
            $result = $client->listParts([
                'Bucket' => $bucket,
                'Key' => $key,
                'UploadId' => $uploadId,
                'PartNumberMarker' => $marker,
                'MaxParts' => 1000,
            ]);
            foreach ((array) ($result['Parts'] ?? []) as $part) {
                $number = (int) ($part['PartNumber'] ?? 0);
                $etag = trim((string) ($part['ETag'] ?? ''), '"');
                if ($number > 0 && $etag !== '') {
                    $parts[] = ['PartNumber' => $number, 'ETag' => $etag];
                }
            }
            $marker = (int) ($result['NextPartNumberMarker'] ?? 0);
            $truncated = (bool) ($result['IsTruncated'] ?? false);
        } while ($truncated);

        usort($parts, fn (array $a, array $b) => $a['PartNumber'] <=> $b['PartNumber']);
        return $parts;
    }
}
