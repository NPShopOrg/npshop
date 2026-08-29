<?php

namespace App\Services;

use App\Models\ConsoleState;
use App\Models\SysmoduleInstallJob;
use App\Models\SysmoduleInstallJobEvent;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SysmoduleInstallService
{
    public function __construct(
        private readonly SysmoduleInstallStateMachine $stateMachine,
        private readonly SysmoduleInstallMetricsService $metrics
    ) {
    }

    /**
     * @param array<string,mixed> $data
     * @return array{job:SysmoduleInstallJob,created:bool}
     */
    public function enqueue(array $data, ?string $correlationId = null): array
    {
        $deviceId = strtoupper(trim((string) ($data['device_id'] ?? '')));
        $taskId = trim((string) ($data['task_id'] ?? ''));
        $action = trim((string) ($data['action'] ?? SysmoduleInstallJob::ACTION_INSTALL_STREAM));
        $titleId = $this->normalizeTitleId((string) ($data['title_id'] ?? ($data['game_id'] ?? '')));
        $deleteMode = $this->safeMessage($data['delete_mode'] ?? null, 32);
        $idempotencyKey = $this->safeMessage($data['idempotency_key'] ?? null, 64) ?? '';
        if ($taskId === '') {
            $taskId = 'inst_' . (string) Str::ulid();
        }

        $attempts = 0;

        $metadata = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];

        while ($attempts < 3) {
            $attempts++;

            try {
                /** @var array{job:SysmoduleInstallJob,created:bool} $result */
                $result = DB::transaction(function () use ($data, $deviceId, $taskId, $action, $titleId, $deleteMode, $idempotencyKey, $metadata) {
                    $existingByTask = SysmoduleInstallJob::query()
                        ->where('task_id', $taskId)
                        ->lockForUpdate()
                        ->first();
                    if ($existingByTask) {
                        return ['job' => $existingByTask, 'created' => false];
                    }

                    if ($idempotencyKey !== '') {
                        $existingByIdempotency = SysmoduleInstallJob::query()
                            ->forDevice($deviceId)
                            ->where('idempotency_key', $idempotencyKey)
                            ->active()
                            ->lockForUpdate()
                            ->first();
                        if ($existingByIdempotency) {
                            return ['job' => $existingByIdempotency, 'created' => false];
                        }
                    }

                    $latestVersion = (int) SysmoduleInstallJob::query()
                        ->forDevice($deviceId)
                        ->lockForUpdate()
                        ->max('version');

                    $job = SysmoduleInstallJob::query()->create([
                        'task_id' => $taskId,
                        'device_id' => $deviceId,
                        'game_id' => isset($data['game_id']) ? strtoupper(trim((string) $data['game_id'])) : null,
                        'title_id' => $titleId,
                        'delete_mode' => $deleteMode,
                        'action' => $action,
                        'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
                        'status' => SysmoduleInstallJob::STATUS_QUEUED,
                        'stage' => 'queued',
                        'version' => max(1, $latestVersion + 1),
                        'download_url' => $this->safeUrl($data['download_url'] ?? null),
                        'resolved_url' => $this->safeUrl($data['resolved_url'] ?? null),
                        'content_name' => $this->safeMessage($data['content_name'] ?? ($data['metadata']['content_name'] ?? null), 255),
                        'storage' => $this->normalizeStorage((string) ($data['storage'] ?? 'sd')),
                        'expected_size' => max(0, (int) ($data['expected_size'] ?? 0)),
                        'downloaded_bytes' => 0,
                        'percent' => 0,
                        'authorization_token' => $this->safeMessage($data['authorization_token'] ?? null, 255),
                        'message' => null,
                        'metadata' => $metadata !== [] ? $metadata : null,
                    ]);

                    return ['job' => $job, 'created' => true];
                }, 3);

                if ($result['created']) {
                    $this->metrics->enqueue($result['job']->status);
                }

                Log::info('sysmodule_install_job_enqueued', [
                    'correlation_id' => $correlationId,
                    'task_id' => $result['job']->task_id,
                    'device_id' => $result['job']->device_id,
                    'version' => (int) $result['job']->version,
                    'created' => $result['created'],
                ]);

                return $result;
            } catch (QueryException $e) {
                if (!$this->isDuplicateKeyError($e) || $attempts >= 3) {
                    throw $e;
                }
            }
        }

        throw new \RuntimeException('enqueue_failed', 500);
    }

    public function pullAssignment(string $deviceId, ?string $clientVersion = null, ?string $correlationId = null): ?array
    {
        $job = null;
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $candidate = SysmoduleInstallJob::query()
                ->forDevice($deviceId)
                ->active()
                ->orderBy('version')
                ->first();

            if (!$candidate) {
                return null;
            }

            if ($this->expireStaleActiveJobIfNeeded($candidate, $correlationId)) {
                continue;
            }

            $job = $candidate;
            break;
        }

        if (!$job) {
            return null;
        }

        $downloadUrl = trim((string) ($job->download_url ?? ''));
        $resolvedUrl = trim((string) ($job->resolved_url ?? ''));
        $effectiveUrl = $this->appendDeviceIdToDownloadUrl($resolvedUrl !== '' ? $resolvedUrl : $downloadUrl, $deviceId);
        $expectedSize = max(0, (int) ($job->expected_size ?? 0));

        if ((string) $job->action === SysmoduleInstallJob::ACTION_DELETE_TITLE) {
            return [
                'action' => SysmoduleInstallJob::ACTION_DELETE_TITLE,
                'version' => (int) $job->version,
                'task_id' => (string) $job->task_id,
                'title_id' => (string) ($job->title_id ?: $job->game_id ?: ''),
                'delete_mode' => (string) ($job->delete_mode ?: 'all'),
                'game_id' => (string) ($job->game_id ?? ''),
                'status' => (string) $job->status,
                'stage' => (string) ($job->stage ?? ''),
            ];
        }

        if ($effectiveUrl === '') {
            $this->failInstallJob($job, 'download_url_missing', $correlationId);
            return $this->pullAssignment($deviceId, $clientVersion, $correlationId);
        }

        return [
            'action' => (string) $job->action,
            'version' => (int) $job->version,
            'task_id' => (string) $job->task_id,
            'game_id' => (string) ($job->game_id ?? ''),
            'download_url' => $effectiveUrl,
            'install_url' => $effectiveUrl,
            'content_name' => (string) ($job->content_name ?: ($job->game_id ?: $job->task_id)),
            'storage' => (string) ($job->storage ?: 'sd'),
            'expected_size' => $expectedSize,
            'authorization_token' => $job->authorization_token,
            'status' => (string) $job->status,
            'stage' => (string) ($job->stage ?? ''),
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array{job:SysmoduleInstallJob,event:SysmoduleInstallJobEvent}
     */
    public function reportProgress(array $data, ?string $correlationId = null): array
    {
        $deviceId = strtoupper(trim((string) ($data['device_id'] ?? '')));
        $taskId = trim((string) ($data['task_id'] ?? ''));

        /** @var array{job:SysmoduleInstallJob,event:SysmoduleInstallJobEvent} $result */
        $result = DB::transaction(function () use ($data, $deviceId, $taskId, $correlationId) {
            $initialStatus = $this->stateMachine->normalizeStatus((string) ($data['status'] ?? $data['state'] ?? SysmoduleInstallJob::STATUS_RUNNING));
            $initialStage = $this->stateMachine->normalizeStage((string) ($data['stage'] ?? ''), $initialStatus);
            $job = SysmoduleInstallJob::query()
                ->where('task_id', $taskId)
                ->lockForUpdate()
                ->first();

            if (!$job) {
                $latestVersion = (int) SysmoduleInstallJob::query()
                    ->forDevice($deviceId)
                    ->lockForUpdate()
                    ->max('version');

                $job = SysmoduleInstallJob::query()->create([
                    'task_id' => $taskId,
                    'device_id' => $deviceId,
                    'game_id' => isset($data['game_id']) ? strtoupper(trim((string) $data['game_id'])) : null,
                    'title_id' => $this->normalizeTitleId((string) ($data['title_id'] ?? ($data['game_id'] ?? ''))),
                    'action' => trim((string) ($data['action'] ?? SysmoduleInstallJob::ACTION_INSTALL_STREAM)),
                    'status' => $initialStatus,
                    'stage' => $initialStage,
                    'version' => max(1, $latestVersion + 1),
                    'download_url' => $this->safeUrl($data['download_url'] ?? null),
                    'resolved_url' => $this->safeUrl($data['resolved_url'] ?? null),
                    'content_name' => $this->safeMessage($data['content_name'] ?? null, 255),
                    'storage' => $this->normalizeStorage((string) ($data['storage'] ?? 'sd')),
                    'expected_size' => max(0, (int) ($data['expected_size'] ?? 0)),
                    'downloaded_bytes' => max(0, (int) ($data['downloaded_bytes'] ?? 0)),
                    'percent' => max(0, min(100, (int) ($data['percent'] ?? 0))),
                    'http_code' => array_key_exists('http_code', $data) ? (int) $data['http_code'] : null,
                    'authorization_token' => $this->safeMessage($data['authorization_token'] ?? null, 255),
                    'message' => $this->safeMessage($data['message'] ?? null, 512),
                    'metadata' => is_array($data['metadata'] ?? null) ? $data['metadata'] : ['source' => 'homebrew_progress'],
                    'started_at' => $initialStatus === SysmoduleInstallJob::STATUS_RUNNING ? now() : null,
                    'finished_at' => in_array($initialStatus, SysmoduleInstallJob::TERMINAL_STATUSES, true) ? now() : null,
                ]);
            } elseif ((string) $job->device_id !== $deviceId) {
                throw new \RuntimeException('device_id_mismatch', 409);
            }

            $nextStatus = $this->stateMachine->normalizeStatus((string) ($data['status'] ?? $data['state'] ?? $job->status));
            $nextStage = $this->stateMachine->normalizeStage((string) ($data['stage'] ?? ''), $nextStatus);
            $transition = $this->stateMachine->transition((string) $job->status, $nextStatus, $nextStage);

            if (!($transition['allowed'] ?? false)) {
                throw new \RuntimeException((string) ($transition['error'] ?? 'invalid_transition'), 409);
            }

            $fromStatus = (string) $job->status;
            $fromStage = (string) ($job->stage ?? '');
            $resolvedStatus = (string) $transition['status'];
            $resolvedStage = $transition['stage'] ?? null;

            $newExpectedSize = array_key_exists('expected_size', $data)
                ? max(0, (int) $data['expected_size'])
                : (int) $job->expected_size;

            $newDownloadedBytes = array_key_exists('downloaded_bytes', $data)
                ? max(0, (int) $data['downloaded_bytes'])
                : (int) $job->downloaded_bytes;

            $newPercent = array_key_exists('percent', $data)
                ? max(0, min(100, (int) $data['percent']))
                : (int) $job->percent;

            if (!array_key_exists('percent', $data) && $newExpectedSize > 0) {
                $newPercent = max(0, min(100, (int) floor(($newDownloadedBytes / $newExpectedSize) * 100)));
            }

            $now = now();

            $job->status = $resolvedStatus;
            $job->stage = $resolvedStage;
            $job->expected_size = $newExpectedSize;
            $job->downloaded_bytes = $newDownloadedBytes;
            $job->percent = $newPercent;
            $job->http_code = array_key_exists('http_code', $data) ? (int) $data['http_code'] : $job->http_code;
            $job->message = $this->safeMessage($data['message'] ?? $job->message, 512);
            $job->resolved_url = $this->safeUrl($data['resolved_url'] ?? $job->resolved_url);
            $job->authorization_token = $this->safeMessage($data['authorization_token'] ?? $job->authorization_token, 255);

            if ($fromStatus !== SysmoduleInstallJob::STATUS_RUNNING && $resolvedStatus === SysmoduleInstallJob::STATUS_RUNNING && !$job->started_at) {
                $job->started_at = $now;
            }

            if ($resolvedStatus === SysmoduleInstallJob::STATUS_FAILED && $fromStatus !== SysmoduleInstallJob::STATUS_FAILED) {
                $job->retries = max(0, (int) $job->retries) + 1;
            }

            if (in_array($resolvedStatus, SysmoduleInstallJob::TERMINAL_STATUSES, true)) {
                $job->finished_at = $job->finished_at ?: $now;
            }

            $job->save();

            $event = SysmoduleInstallJobEvent::query()->create([
                'job_id' => (int) $job->id,
                'task_id' => $job->task_id,
                'device_id' => $job->device_id,
                'from_status' => $fromStatus,
                'to_status' => $resolvedStatus,
                'from_stage' => $fromStage !== '' ? $fromStage : null,
                'to_stage' => $resolvedStage,
                'downloaded_bytes' => $newDownloadedBytes,
                'percent' => $newPercent,
                'http_code' => $job->http_code,
                'message' => $job->message,
                'correlation_id' => $correlationId,
                'payload' => $this->sanitizePayload($data),
            ]);

            if ($fromStatus !== $resolvedStatus) {
                $this->metrics->transition($fromStatus, $resolvedStatus);
            }

            if (in_array($resolvedStatus, SysmoduleInstallJob::TERMINAL_STATUSES, true) && $job->started_at && $job->finished_at) {
                $this->metrics->recordDurationMs((int) $job->started_at->diffInMilliseconds($job->finished_at));
            }

            return ['job' => $job, 'event' => $event];
        }, 3);

        Log::info('sysmodule_install_progress_received', [
            'correlation_id' => $correlationId,
            'task_id' => $result['job']->task_id,
            'device_id' => $result['job']->device_id,
            'status' => $result['job']->status,
            'stage' => $result['job']->stage,
            'percent' => (int) $result['job']->percent,
        ]);

        return $result;
    }

    public function cancelByTaskForDevice(string $taskId, string $deviceId, ?string $correlationId = null): SysmoduleInstallJob
    {
        $normalizedTaskId = trim($taskId);
        $normalizedDeviceId = strtoupper(trim($deviceId));

        if ($normalizedTaskId === '' || $normalizedDeviceId === '') {
            throw new \RuntimeException('invalid_cancel_payload', 422);
        }

        /** @var SysmoduleInstallJob $job */
        $job = DB::transaction(function () use ($normalizedTaskId, $normalizedDeviceId, $correlationId) {
            $job = SysmoduleInstallJob::query()
                ->where('task_id', $normalizedTaskId)
                ->where('device_id', $normalizedDeviceId)
                ->lockForUpdate()
                ->first();

            if (!$job) {
                throw new \RuntimeException('job_not_found', 404);
            }

            $fromStatus = (string) $job->status;
            $fromStage = (string) ($job->stage ?? '');

            if ($fromStatus === SysmoduleInstallJob::STATUS_CANCELED) {
                return $job;
            }

            if (in_array($fromStatus, [SysmoduleInstallJob::STATUS_INSTALLED, SysmoduleInstallJob::STATUS_FAILED], true)) {
                throw new \RuntimeException('job_not_cancellable', 409);
            }

            $job->status = SysmoduleInstallJob::STATUS_CANCELED;
            $job->stage = 'canceled';
            $job->message = $this->safeMessage('Cancelado pelo usuário.', 512);
            $job->finished_at = $job->finished_at ?: now();
            $job->save();

            SysmoduleInstallJobEvent::query()->create([
                'job_id' => (int) $job->id,
                'task_id' => (string) $job->task_id,
                'device_id' => (string) $job->device_id,
                'from_status' => $fromStatus,
                'to_status' => SysmoduleInstallJob::STATUS_CANCELED,
                'from_stage' => $fromStage !== '' ? $fromStage : null,
                'to_stage' => 'canceled',
                'downloaded_bytes' => (int) $job->downloaded_bytes,
                'percent' => (int) $job->percent,
                'http_code' => $job->http_code,
                'message' => $job->message,
                'correlation_id' => $correlationId,
                'payload' => ['source' => 'web_cancel'],
            ]);

            if ($fromStatus !== SysmoduleInstallJob::STATUS_CANCELED) {
                $this->metrics->transition($fromStatus, SysmoduleInstallJob::STATUS_CANCELED);
            }

            return $job;
        }, 3);

        Log::info('sysmodule_install_job_canceled', [
            'correlation_id' => $correlationId,
            'task_id' => $job->task_id,
            'device_id' => $job->device_id,
            'status' => $job->status,
        ]);

        return $job;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function sanitizePayload(array $payload): array
    {
        unset($payload['authorization_token']);

        if (isset($payload['message'])) {
            $payload['message'] = $this->safeMessage($payload['message'], 512);
        }

        return $payload;
    }

    private function safeMessage(mixed $value, int $maxLen): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, $maxLen);
    }

    private function safeUrl(mixed $value): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, 4096);
    }

    private function normalizeStorage(string $storage): string
    {
        $value = strtolower(trim($storage));

        return in_array($value, ['sd', 'nand'], true) ? $value : 'sd';
    }

    private function normalizeTitleId(string $value): ?string
    {
        $titleId = strtoupper(trim($value));
        if ($titleId === '' || preg_match('/^[A-F0-9]{16}$/', $titleId) !== 1) {
            return null;
        }

        return $titleId;
    }

    private function isDuplicateKeyError(QueryException $e): bool
    {
        $errorInfo = $e->errorInfo;
        $sqlState = (string) ($errorInfo[0] ?? '');
        $driverCode = (int) ($errorInfo[1] ?? 0);

        return $sqlState === '23000' && in_array($driverCode, [1062, 1557], true);
    }

    private function supportsInstallManifestForDevice(string $deviceId, ?string $clientVersion = null): bool
    {
        $provided = $this->normalizeSemanticVersion((string) $clientVersion);
        if ($provided !== null) {
            return version_compare($provided, '2.3.0', '>=');
        }

        $versionRaw = $this->resolveDeviceAppVersion($deviceId);
        if ($versionRaw === null || $versionRaw === '') {
            return false;
        }

        $normalized = $this->normalizeSemanticVersion($versionRaw);
        if ($normalized === null) {
            return false;
        }

        return version_compare($normalized, '2.3.0', '>=');
    }

    private function resolveManifestUrlForDelivery(SysmoduleInstallJob $job, string $deviceId, ?string $correlationId = null): ?string
    {
        $metadata = is_array($job->metadata) ? $job->metadata : [];
        $rawManifestUrl = trim((string) ($metadata['manifest_url'] ?? ''));
        if ($rawManifestUrl === '') {
            return null;
        }

        if ($this->isAbsoluteUrl($rawManifestUrl)) {
            return $rawManifestUrl;
        }

        $b2Path = ltrim($rawManifestUrl, '/');
        if ($b2Path === '') {
            return null;
        }

        try {
            /** @var B2StorageProvider $b2 */
            $b2 = app(B2StorageProvider::class);
            $ttl = max(60, (int) config('sysmodule.install_link_ttl_seconds', 3600));
            return $b2->temporaryOriginUrl($b2Path, $ttl);
        } catch (\Throwable $e) {
            Log::warning('sysmodule_install_manifest_url_resolution_failed', [
                'device_id' => $deviceId,
                'task_id' => (string) $job->task_id,
                'title_id' => (string) ($job->title_id ?: $job->game_id ?: ''),
                'correlation_id' => $correlationId,
                'manifest_url' => $rawManifestUrl,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @return array<string,mixed>|null
     */
    private function resolveInstallManifestForDelivery(SysmoduleInstallJob $job, string $deviceId, ?string $correlationId = null): ?array
    {
        $manifest = $this->extractInstallManifest($job);
        if (!is_array($manifest)) {
            return null;
        }

        $files = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
        if ($files === []) {
            return null;
        }

        $resolvedFiles = [];
        foreach ($files as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $name = $this->safeMessage($entry['name'] ?? null, 255);
            if ($name === null) {
                continue;
            }

            $resolvedUrl = $this->resolveManifestFileUrl($entry, $job, $deviceId, $correlationId);
            if ($resolvedUrl === null) {
                continue;
            }

            $resolvedFiles[] = [
                'name' => $name,
                'kind' => $this->safeMessage($entry['kind'] ?? 'nca', 16) ?? 'nca',
                'url' => $resolvedUrl,
                'size' => max(0, (int) ($entry['size'] ?? 0)),
                'sha256' => $this->safeMessage($entry['sha256'] ?? null, 128),
                'order' => max(0, (int) ($entry['order'] ?? 0)),
            ];
        }

        if ($resolvedFiles === []) {
            Log::warning('sysmodule_install_manifest_files_missing', [
                'device_id' => $deviceId,
                'task_id' => (string) $job->task_id,
                'title_id' => (string) ($job->title_id ?: $job->game_id ?: ''),
                'correlation_id' => $correlationId,
            ]);
            return null;
        }

        $expectedSize = array_reduce(
            $resolvedFiles,
            static fn (int $carry, array $item): int => $carry + max(0, (int) ($item['size'] ?? 0)),
            0
        );

        $manifest['files'] = $resolvedFiles;
        $manifest['expected_size'] = $expectedSize;

        return $manifest;
    }

    private function resolveManifestFileUrl(array $entry, SysmoduleInstallJob $job, string $deviceId, ?string $correlationId = null): ?string
    {
        $url = trim((string) ($entry['url'] ?? ''));
        if ($url === '') {
            return null;
        }

        if ($this->isAbsoluteUrl($url)) {
            return $url;
        }

        $b2Path = ltrim($url, '/');
        if ($b2Path === '') {
            return null;
        }

        try {
            /** @var B2StorageProvider $b2 */
            $b2 = app(B2StorageProvider::class);
            $ttl = max(60, (int) config('sysmodule.install_link_ttl_seconds', 3600));
            return $b2->temporaryOriginUrl($b2Path, $ttl);
        } catch (\Throwable $e) {
            Log::warning('sysmodule_install_manifest_file_resolution_failed', [
                'device_id' => $deviceId,
                'task_id' => (string) $job->task_id,
                'title_id' => (string) ($job->title_id ?: $job->game_id ?: ''),
                'correlation_id' => $correlationId,
                'file_name' => (string) ($entry['name'] ?? ''),
                'file_url' => $url,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function isAbsoluteUrl(string $value): bool
    {
        return preg_match('#^https?://#i', trim($value)) === 1;
    }

    private function expireStaleActiveJobIfNeeded(SysmoduleInstallJob $job, ?string $correlationId = null): bool
    {
        if ((string) $job->status === SysmoduleInstallJob::STATUS_QUEUED) {
            return false;
        }

        $staleMinutes = max(30, (int) config('sysmodule.install_stale_active_minutes', 360));
        $updatedAt = $job->updated_at;
        if (!$updatedAt || $updatedAt->gt(now()->subMinutes($staleMinutes))) {
            return false;
        }

        $this->failInstallJob($job, 'stale_active_job_expired', $correlationId);
        return true;
    }

    private function failInstallJob(SysmoduleInstallJob $job, string $message, ?string $correlationId = null): void
    {
        $fromStatus = (string) $job->status;
        $fromStage = (string) ($job->stage ?? '');

        $job->status = SysmoduleInstallJob::STATUS_FAILED;
        $job->stage = 'failed';
        $job->message = $this->safeMessage($message, 512);
        $job->finished_at = $job->finished_at ?: now();
        $job->save();

        SysmoduleInstallJobEvent::query()->create([
            'job_id' => (int) $job->id,
            'task_id' => (string) $job->task_id,
            'device_id' => (string) $job->device_id,
            'from_status' => $fromStatus,
            'to_status' => SysmoduleInstallJob::STATUS_FAILED,
            'from_stage' => $fromStage !== '' ? $fromStage : null,
            'to_stage' => 'failed',
            'downloaded_bytes' => (int) $job->downloaded_bytes,
            'percent' => (int) $job->percent,
            'http_code' => $job->http_code,
            'message' => (string) $job->message,
            'correlation_id' => $correlationId,
            'payload' => ['source' => 'assignment_pull_guard'],
        ]);
    }

    private function appendDeviceIdToDownloadUrl(string $url, string $deviceId): string
    {
        $trimmed = trim($url);
        if ($trimmed === '' || str_contains($trimmed, 'device_id=')) {
            return $trimmed;
        }

        $host = strtolower((string) parse_url($trimmed, PHP_URL_HOST));
        if ($host === '' || !nps_host_matches_public_base($trimmed)) {
            return $trimmed;
        }

        return $trimmed . (str_contains($trimmed, '?') ? '&' : '?') . 'device_id=' . strtoupper(trim($deviceId));
    }

    private function resolveDeviceAppVersion(string $deviceId): ?string
    {
        $state = ConsoleState::query()
            ->where('device_id', strtoupper(trim($deviceId)))
            ->latest('id')
            ->first(['software_versions', 'system_metadata']);
        if (!$state) {
            return null;
        }

        $softwareVersions = is_array($state->software_versions) ? $state->software_versions : [];
        $systemMetadata = is_array($state->system_metadata) ? $state->system_metadata : [];
        $systemVersions = is_array($systemMetadata['versions'] ?? null) ? $systemMetadata['versions'] : [];

        foreach ([
            $softwareVersions['app'] ?? null,
            $systemVersions['app'] ?? null,
            $systemMetadata['app_version'] ?? null,
        ] as $candidate) {
            $value = trim((string) $candidate);
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function normalizeSemanticVersion(string $raw): ?string
    {
        $value = trim($raw);
        if ($value === '') {
            return null;
        }

        if (preg_match('/(\d+)\.(\d+)\.(\d+)/', $value, $m) === 1) {
            return "{$m[1]}.{$m[2]}.{$m[3]}";
        }

        if (preg_match('/(\d+)\.(\d+)/', $value, $m) === 1) {
            return "{$m[1]}.{$m[2]}.0";
        }

        return null;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function extractInstallManifest(SysmoduleInstallJob $job): ?array
    {
        $metadata = is_array($job->metadata) ? $job->metadata : [];
        $manifest = $metadata['install_manifest'] ?? null;
        if (!is_array($manifest)) {
            return null;
        }

        $filesRaw = $manifest['files'] ?? null;
        if (!is_array($filesRaw) || $filesRaw === []) {
            return null;
        }

        $files = [];
        foreach ($filesRaw as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $url = $this->safeUrl($entry['url'] ?? null);
            $name = $this->safeMessage($entry['name'] ?? null, 255);
            if ($url === null || $name === null) {
                continue;
            }

            $files[] = [
                'name' => $name,
                'kind' => $this->safeMessage($entry['kind'] ?? 'nca', 16) ?? 'nca',
                'url' => $url,
                'size' => max(0, (int) ($entry['size'] ?? 0)),
                'sha256' => $this->safeMessage($entry['sha256'] ?? null, 128),
                'order' => max(0, (int) ($entry['order'] ?? 0)),
            ];
        }

        if ($files === []) {
            return null;
        }

        usort($files, static function (array $a, array $b): int {
            return ((int) $a['order'] <=> (int) $b['order']) ?: strcmp((string) $a['name'], (string) $b['name']);
        });

        $expectedSize = array_reduce($files, static fn (int $carry, array $item): int => $carry + max(0, (int) ($item['size'] ?? 0)), 0);

        return [
            'schema_version' => max(1, (int) ($manifest['schema_version'] ?? 1)),
            'title_id' => $this->safeMessage($manifest['title_id'] ?? ($job->title_id ?: $job->game_id), 16),
            'base_title_id' => $this->safeMessage($manifest['base_title_id'] ?? null, 16),
            'content_kind' => $this->safeMessage($manifest['content_kind'] ?? null, 16),
            'expected_size' => $expectedSize,
            'files' => $files,
        ];
    }
}
