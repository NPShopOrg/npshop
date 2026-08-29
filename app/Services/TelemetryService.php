<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Redis\Connections\Connection as RedisConnection;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

class TelemetryService
{
    public const LIVE_USER_WINDOW = 150;
    public const DOWNLOAD_RATE_TTL = 70;
    public const API_RATE_TTL = 4;
    public const STREAM_TTL = 60;
    public const DOWNLOAD_TTL = 60;
    public const HEALTH_TTL = 10;
    public const PLAN_TTL = 3600;
    public const DEVICE_ERROR_REJECT_TTL = 86400;

    public function __construct(protected ?RedisConnection $connection = null)
    {
        $this->connection ??= Redis::connection();
    }

    public function touchUser(string $identity): void
    {
        $now = time();
        $this->connection->pipeline(function ($pipe) use ($now, $identity) {
            $pipe->zadd('live:users', $now, $identity);
            $pipe->zremrangebyscore('live:users', 0, $now - self::LIVE_USER_WINDOW);
            $pipe->expire('live:users', self::LIVE_USER_WINDOW);
        });
    }

    public function captureApiRequest(string $endpoint): void
    {
        $this->incrementWithExpire('rate:api:sec', self::API_RATE_TTL);
        $this->trackEndpoint($endpoint);
        $this->touchHealth();
    }

    public function trackEndpoint(string $endpoint, int $ttl = 300): void
    {
        $this->connection->pipeline(function ($pipe) use ($endpoint, $ttl) {
            $pipe->zincrby('top:endpoints', 1, $endpoint);
            $pipe->expire('top:endpoints', $ttl);
        });
    }

    public function trackDownloadStart(string $gameId, string $provider, string $type, ?string $title = null, int $bytes = 0): void
    {
        $score = max($bytes, 1);
        $this->incrementWithExpire('live:downloads', self::DOWNLOAD_TTL);
        $this->incrementWithExpire('rate:downloads:minute', self::DOWNLOAD_RATE_TTL);
        $this->connection->pipeline(function ($pipe) use ($gameId, $score, $title) {
            $label = $title ? "$title ({$gameId})" : $gameId;
            $pipe->zincrby('top:games', $score, $label);
            $pipe->expire('top:games', 300);
        });
        $this->incrementProviderUsage($provider);
        if ($bytes > 0) {
            $this->incrementWithExpire('bandwidth:bytes', self::DOWNLOAD_TTL, $bytes);
        }
    }

    public function trackStreamStart(string $provider, ?string $title = null): void
    {
        $this->incrementWithExpire('live:streams', self::STREAM_TTL);
        $this->incrementProviderUsage($provider);
        if ($title) {
            $label = "$title (stream)";
            $this->connection->pipeline(function ($pipe) use ($label) {
                $pipe->zincrby('top:games', 1, $label);
                $pipe->expire('top:games', 300);
            });
        }
    }

    public function incrementProviderUsage(string $provider): void
    {
        $key = 'provider:' . Str::lower($provider);
        $this->incrementWithExpire($key, 3600);
    }

    public function trackPlanConversion(string $planKey): void
    {
        $key = "plan:conversion:{$planKey}";
        $this->incrementWithExpire($key, self::PLAN_TTL);
    }

    public function incrementError(string $group): void
    {
        $key = "errors:$group";
        $this->incrementWithExpire($key, 900);
    }

    public function trackRejectedDeviceErrorVersion(string $version): void
    {
        $label = trim($version) !== '' ? trim($version) : '(vazia)';
        $this->connection->pipeline(function ($pipe) use ($label) {
            $pipe->incr('device-errors:rejected:total');
            $pipe->expire('device-errors:rejected:total', self::DEVICE_ERROR_REJECT_TTL);
            $pipe->zincrby('device-errors:rejected:versions', 1, $label);
            $pipe->expire('device-errors:rejected:versions', self::DEVICE_ERROR_REJECT_TTL);
        });
    }

    public function rejectedDeviceErrorVersions(int $limit = 5): array
    {
        $items = $this->connection->zrevrange('device-errors:rejected:versions', 0, max(0, $limit - 1), ['WITHSCORES' => true]);

        $versions = [];
        foreach ($items as $label => $score) {
            $versions[] = [
                'label' => (string) $label,
                'count' => (int) round($score),
            ];
        }

        return [
            'total' => (int) $this->connection->get('device-errors:rejected:total'),
            'versions' => $versions,
        ];
    }

    public function incrementJobsProcessing(): void
    {
        $this->incrementWithExpire('jobs:processing', 300);
    }

    public function incrementJobsCompleted(): void
    {
        $this->incrementWithExpire('jobs:completed', 300);
        $this->decrementIfPositive('jobs:processing');
    }

    public function incrementJobsFailed(): void
    {
        $this->incrementWithExpire('jobs:failed', 3600);
        $this->decrementIfPositive('jobs:processing');
    }

    public function snapshot(): array
    {
        $redis = $this->connection;
        return [
            'users_online' => (int) $redis->zcard('live:users'),
            'downloads_active' => max(0, (int) $redis->get('live:downloads')),
            'downloads_per_min' => (int) $redis->get('rate:downloads:minute'),
            'api_rps' => (int) $redis->get('rate:api:sec'),
            'streams_active' => max(0, (int) $redis->get('live:streams')),
            'top_games' => $this->fetchTop('top:games'),
            'top_endpoints' => $this->fetchTop('top:endpoints'),
            'provider_usage' => [
                'gdrive' => (int) $redis->get('provider:gdrive'),
                'onedrive' => (int) $redis->get('provider:onedrive'),
            ],
            'errors' => [
                'all' => (int) $redis->get('errors:all'),
                '4xx' => (int) $redis->get('errors:4xx'),
                '5xx' => (int) $redis->get('errors:5xx'),
                'provider' => (int) $redis->get('errors:provider'),
                'timeout' => (int) $redis->get('errors:timeout'),
            ],
            'device_errors' => [
                'rejected_versions' => $this->rejectedDeviceErrorVersions(),
            ],
            'jobs' => [
                'processing' => (int) $redis->get('jobs:processing'),
                'completed' => (int) $redis->get('jobs:completed'),
                'failed' => (int) $redis->get('jobs:failed'),
            ],
            'sysmodule_install' => [
                'states' => [
                    'queued' => (int) $redis->get('sysmodule:install:state:queued'),
                    'running' => (int) $redis->get('sysmodule:install:state:running'),
                    'downloaded' => (int) $redis->get('sysmodule:install:state:downloaded'),
                    'installed' => (int) $redis->get('sysmodule:install:state:installed'),
                    'failed' => (int) $redis->get('sysmodule:install:state:failed'),
                ],
                'avg_duration_ms' => $this->average(
                    (int) $redis->get('sysmodule:install:duration_total_ms'),
                    (int) $redis->get('sysmodule:install:duration_count')
                ),
                'failure_rate' => $this->average(
                    (int) $redis->get('sysmodule:install:failed_total'),
                    max(1, (int) $redis->get('sysmodule:install:failed_total') + (int) $redis->get('sysmodule:install:installed_total'))
                ),
                'totals' => [
                    'failed' => (int) $redis->get('sysmodule:install:failed_total'),
                    'installed' => (int) $redis->get('sysmodule:install:installed_total'),
                ],
            ],
            'bandwidth_estimated' => (int) $redis->get('bandwidth:bytes'),
            'plan_conversions' => [
                'annual_49_90' => (int) $redis->get('plan:conversion:annual_49_90'),
            ],
            'system_health' => [
                'last_pulse' => Carbon::now()->toIso8601String(),
                'redis_ping' => $this->pingRedis(),
            ],
        ];
    }

    protected function fetchTop(string $key): array
    {
        $items = $this->connection->zrevrange($key, 0, 9, ['WITHSCORES' => true]);
        $result = [];
        foreach ($items as $entry => $score) {
            $result[] = ['label' => $entry, 'score' => (int) round($score)];
        }
        return $result;
    }

    protected function incrementWithExpire(string $key, int $ttl, int $amount = 1): void
    {
        $this->connection->pipeline(function ($pipe) use ($key, $ttl, $amount) {
            if ($amount === 1) {
                $pipe->incr($key);
            } else {
                $pipe->incrby($key, $amount);
            }
            if ($ttl > 0) {
                $pipe->expire($key, $ttl);
            }
        });
    }

    protected function decrementIfPositive(string $key): void
    {
        $value = (int) $this->connection->get($key);
        if ($value > 0) {
            $this->connection->decr($key);
        }
    }

    protected function touchHealth(): void
    {
        $this->connection->setex('system:health:last_pulse', self::HEALTH_TTL, time());
    }

    protected function pingRedis(): string
    {
        try {
            return $this->connection->ping() === 'PONG' ? 'ok' : 'error';
        } catch (\Throwable) {
            return 'error';
        }
    }

    private function average(int $total, int $count): float
    {
        if ($count <= 0) {
            return 0.0;
        }

        return round($total / $count, 2);
    }
}
