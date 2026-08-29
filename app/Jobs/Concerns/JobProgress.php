<?php

namespace App\Jobs\Concerns;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

trait JobProgress
{
    /**
     * Try to infer who initiated the job for visibility/scoping.
     */
    protected function resolveJobOwnerId(?int $fallback = null): ?int
    {
        // Do not infer from generic `userId`: many jobs use it as target/import user,
        // not as the authenticated operator who started the job.
        foreach (['initiatorId', 'requestedByUserId', 'ownerId', 'actorUserId'] as $prop) {
            if (property_exists($this, $prop)) {
                $value = (int) ($this->{$prop} ?? 0);
                if ($value > 0) {
                    return $value;
                }
            }
        }

        return $fallback && $fallback > 0 ? $fallback : null;
    }

    /**
     * Get the cache key for the job status.
     *
     * @param string $jobId
     * @return string
     */
    protected function getJobKey(string $jobId): string
    {
        return "npshop:job:{$jobId}";
    }

    /**
     * Initialize the progress state in the cache.
     *
     * @param string $jobId
     * @param int $total
     * @param string $initialStatus
     * @return void
     */
    protected function initProgress(string $jobId, int $total, string $initialStatus = 'running', ?int $ownerId = null): void
    {
        $key = $this->getJobKey($jobId);
        $existing = Cache::get($key, []);

        $ownerId = $this->resolveJobOwnerId($ownerId);
        if (($ownerId ?? 0) <= 0 && is_array($existing)) {
            $existingOwnerId = (int) ($existing['owner_id'] ?? ($existing['user_id'] ?? 0));
            if ($existingOwnerId > 0) {
                $ownerId = $existingOwnerId;
            }
        }

        Cache::put($key, [
            'status' => $initialStatus,
            'started_at' => now()->toIso8601String(),
            'heartbeat_at' => now()->toIso8601String(),
            'owner_id' => $ownerId,
            'total' => $total,
            'processed' => 0,
            'ok' => 0,
            'err' => 0,
            'current' => null,
            'logs' => [],
            'errors' => []
        ], now()->addHours(6));

        analytics()->track('job_created', [
            'job_id' => $jobId,
            'type' => class_basename($this),
        ]);
    }

    /**
     * Update the progress state atomically (safe against cancellation).
     *
     * @param string $jobId
     * @param array $data
     * @return bool True if we should continue, False if canceled.
     */
    protected function updateProgress(string $jobId, array $data): bool
    {
        $key = $this->getJobKey($jobId);
        $currentState = Cache::get($key, []);

        // Protection against Race Condition: Check Cancellation
        // If the cache says 'canceled', we DO NOT flip it back to 'running'.
        // We verify the CURRENT cache state, not our internal state.
        if (($currentState['status'] ?? '') === 'canceled') {
            return false;
        }

        // If we are about to write a status that isn't 'canceled', 
        // ensure we don't overwrite a possible external cancellation that happened concurrently.
        // Since Cache::put is not atomic with the check, there is still a tiny window, 
        // but checking immediately before reduces it significantly.
        // Ideally, we treat 'status' as read-only if it is 'canceled'.

        // Merge existing state (which might have logs/errors we don't want to lose if we read it freshly)
        // Note: usage pattern must be careful not to overwrite logs if passing a subset.
        // Usually $data contains just updates. `array_merge($currentState, $data)` preserves keys in $currentState not in $data.
        
        $newState = array_merge($currentState, $data);
        $newState['heartbeat_at'] = now()->toIso8601String();

        // Enforce canceled status if it was already canceled
        if (($currentState['status'] ?? '') === 'canceled') {
            $newState['status'] = 'canceled';
        }

        Cache::put($key, $newState, now()->addHours(6));

        // Return false if canceled
        return ($newState['status'] ?? '') !== 'canceled';
    }

    /**
     * Mark the job as failed, preserving logic.
     *
     * @param string $jobId
     * @param \Throwable $e
     * @return void
     */
    protected function failProgress(string $jobId, \Throwable $e): void
    {
        $key = $this->getJobKey($jobId);
        $state = Cache::get($key, []);

        // If explicitly canceled, do not overwrite with failed (optional decision, but safer for UI consistency)
        if (($state['status'] ?? '') === 'canceled') {
            return;
        }

        $state['status'] = 'failed';
        $state['error'] = $e->getMessage();
        $state['finished_at'] = now()->toIso8601String();
        
        // Ensure errors array exists
        if (!isset($state['errors']) || !is_array($state['errors'])) {
            $state['errors'] = [];
        }
        $state['errors'][] = $e->getMessage();

        Cache::put($key, $state, now()->addHours(6));

        analytics()->track('job_failed', [
            'job_id' => $jobId,
            'type' => class_basename($this),
        ]);
    }

    /**
     * Finish the job successfully.
     *
     * @param string $jobId
     * @param array $finalData Optional data to merge
     * @return void
     */
    protected function finishProgress(string $jobId, array $finalData = []): void
    {
        $key = $this->getJobKey($jobId);
        $state = Cache::get($key, []);

        if (($state['status'] ?? '') === 'canceled') {
            return;
        }

        $state['status'] = 'done';
        $state['finished_at'] = now()->toIso8601String();
        
        if (!empty($finalData)) {
            $state = array_merge($state, $finalData);
        }
        
        Cache::put($key, $state, now()->addHours(2));

        analytics()->track('job_completed', [
            'job_id' => $jobId,
            'type' => class_basename($this),
        ]);
    }
    
    /**
     * Check if job is canceled without updating.
     *
     * @param string $jobId
     * @return bool
     */
    protected function isJobCanceled(string $jobId): bool
    {
        $key = $this->getJobKey($jobId);
        $state = Cache::get($key);
        return is_array($state) && (($state['status'] ?? null) === 'canceled');
    }
}
