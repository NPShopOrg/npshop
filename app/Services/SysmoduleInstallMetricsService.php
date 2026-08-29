<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;

class SysmoduleInstallMetricsService
{
    private const TTL_SECONDS = 1209600;

    public function enqueue(string $status = 'queued'): void
    {
        $this->incrementState($status, 1);
    }

    public function transition(string $fromStatus, string $toStatus): void
    {
        if ($fromStatus !== $toStatus) {
            $this->incrementState($fromStatus, -1);
            $this->incrementState($toStatus, 1);
        }

        if ($toStatus === 'failed') {
            $this->incrementKey('sysmodule:install:failed_total');
        }

        if ($toStatus === 'installed') {
            $this->incrementKey('sysmodule:install:installed_total');
        }
    }

    public function recordDurationMs(int $durationMs): void
    {
        $this->incrementKey('sysmodule:install:duration_total_ms', max(0, $durationMs));
        $this->incrementKey('sysmodule:install:duration_count', 1);
    }

    private function incrementState(string $status, int $delta): void
    {
        $state = strtolower(trim($status));
        if ($state === '') {
            return;
        }

        $key = "sysmodule:install:state:{$state}";

        if ($delta > 0) {
            $this->incrementKey($key, $delta);
            return;
        }

        $current = (int) Redis::get($key);
        if ($current <= 0) {
            return;
        }

        Redis::decrby($key, min($current, abs($delta)));
        Redis::expire($key, self::TTL_SECONDS);
    }

    private function incrementKey(string $key, int $amount = 1): void
    {
        Redis::pipeline(function ($pipe) use ($key, $amount) {
            if ($amount === 1) {
                $pipe->incr($key);
            } else {
                $pipe->incrby($key, $amount);
            }
            $pipe->expire($key, self::TTL_SECONDS);
        });
    }
}
