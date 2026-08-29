<?php

namespace App\Services;

use App\Models\SysmoduleInstallJob;

class SysmoduleInstallStateMachine
{
    /**
     * @return array{allowed:bool,status:string,stage:?string,error?:string}
     */
    public function transition(string $fromStatus, ?string $toStatus, ?string $toStage = null): array
    {
        $from = $this->normalizeStatus($fromStatus);
        $to = $this->normalizeStatus($toStatus ?: $from);
        $stage = $this->normalizeStage($toStage, $to);

        if ($from === $to) {
            return ['allowed' => true, 'status' => $to, 'stage' => $stage];
        }

        $allowed = [
            SysmoduleInstallJob::STATUS_QUEUED => [
                SysmoduleInstallJob::STATUS_RUNNING,
                SysmoduleInstallJob::STATUS_DOWNLOADED,
                SysmoduleInstallJob::STATUS_INSTALLED,
                SysmoduleInstallJob::STATUS_FAILED,
                SysmoduleInstallJob::STATUS_CANCELED,
            ],
            SysmoduleInstallJob::STATUS_RUNNING => [
                SysmoduleInstallJob::STATUS_DOWNLOADED,
                SysmoduleInstallJob::STATUS_INSTALLED,
                SysmoduleInstallJob::STATUS_FAILED,
                SysmoduleInstallJob::STATUS_CANCELED,
            ],
            SysmoduleInstallJob::STATUS_DOWNLOADED => [
                SysmoduleInstallJob::STATUS_INSTALLED,
                SysmoduleInstallJob::STATUS_FAILED,
                SysmoduleInstallJob::STATUS_CANCELED,
            ],
            SysmoduleInstallJob::STATUS_INSTALLED => [],
            SysmoduleInstallJob::STATUS_FAILED => [],
            SysmoduleInstallJob::STATUS_CANCELED => [],
        ];

        if (in_array($to, $allowed[$from] ?? [], true)) {
            return ['allowed' => true, 'status' => $to, 'stage' => $stage];
        }

        return [
            'allowed' => false,
            'status' => $to,
            'stage' => $stage,
            'error' => 'invalid_transition',
        ];
    }

    public function normalizeStatus(?string $status): string
    {
        $value = strtolower(trim((string) $status));

        return match ($value) {
            'queued' => SysmoduleInstallJob::STATUS_QUEUED,
            'running', 'download', 'downloading' => SysmoduleInstallJob::STATUS_RUNNING,
            'downloaded', 'stage_ready' => SysmoduleInstallJob::STATUS_DOWNLOADED,
            'installed', 'done', 'completed', 'deleted', 'removed', 'uninstalled', 'already_removed' => SysmoduleInstallJob::STATUS_INSTALLED,
            'failed', 'error' => SysmoduleInstallJob::STATUS_FAILED,
            'canceled', 'cancelled' => SysmoduleInstallJob::STATUS_CANCELED,
            default => SysmoduleInstallJob::STATUS_QUEUED,
        };
    }

    public function normalizeStage(?string $stage, string $status): ?string
    {
        $value = strtolower(trim((string) $stage));
        if ($value !== '') {
            return substr($value, 0, 32);
        }

        return match ($status) {
            SysmoduleInstallJob::STATUS_QUEUED => 'queued',
            SysmoduleInstallJob::STATUS_RUNNING => 'download',
            SysmoduleInstallJob::STATUS_DOWNLOADED => 'stage_ready',
            SysmoduleInstallJob::STATUS_INSTALLED => 'installed',
            SysmoduleInstallJob::STATUS_FAILED => 'failed',
            SysmoduleInstallJob::STATUS_CANCELED => 'canceled',
            default => null,
        };
    }
}
