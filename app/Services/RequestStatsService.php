<?php

namespace App\Services;

use App\Http\Controllers\DeviceCodeController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\SaveController;
use App\Http\Controllers\SaveUploadController;
use Illuminate\Redis\Connections\Connection as RedisConnection;
use Illuminate\Support\Facades\Redis;

class RequestStatsService
{
    private const TOTAL_COUNTER_KEY = 'controller:usage:total';
    private const METHODS_KEY_PREFIX = 'controller:usage:methods:';
    private const DAILY_KEY_PREFIX = 'controller:usage:daily:';
    private const DAILY_TTL_SECONDS = 30 * 86400;
    private const MAX_TREND_DAYS = 30;

    public const TRACKED_CONTROLLERS = [
        GameController::class => 'Game',
        DeviceCodeController::class => 'DeviceCode',
        SaveController::class => 'Save',
        SaveUploadController::class => 'SaveUpload',
    ];

    private RedisConnection $connection;

    public function __construct(?RedisConnection $connection = null)
    {
        $this->connection = $connection ?? Redis::connection();
    }

    public function track(string $controllerClass, string $method): void
    {
        $friendlyName = self::TRACKED_CONTROLLERS[$controllerClass] ?? null;
        if (!$friendlyName) {
            return;
        }

        $field = $this->methodField($friendlyName, $method);
        $todayKey = self::DAILY_KEY_PREFIX . now()->format('Y-m-d');
        $methodsKey = self::METHODS_KEY_PREFIX . $friendlyName;

        $this->connection->pipeline(function ($pipe) use ($field, $todayKey, $methodsKey, $method) {
            $pipe->hincrby(self::TOTAL_COUNTER_KEY, $field, 1);
            $pipe->hincrby($todayKey, $field, 1);
            $pipe->sadd($methodsKey, $method);
            $pipe->expire($todayKey, self::DAILY_TTL_SECONDS);
        });
    }

    public function summary(int $days = 7): array
    {
        $days = max(1, min($days, self::MAX_TREND_DAYS));
        $startDate = now()->subDays($days - 1);
        $dates = [];
        for ($i = 0; $i < $days; $i++) {
            $dates[] = $startDate->copy()->addDays($i)->format('Y-m-d');
        }

        $results = [];
        foreach (self::TRACKED_CONTROLLERS as $class => $friendlyName) {
            $methods = $this->trackedMethods($friendlyName);
            $methodSummaries = [];
            $methodWeeklyTotals = array_fill_keys($methods, 0);

            foreach ($methods as $method) {
                $field = $this->methodField($friendlyName, $method);
                $methodSummaries[$method] = [
                    'total' => (int) $this->connection->hget(self::TOTAL_COUNTER_KEY, $field),
                    'last_days' => 0,
                ];
            }

            $trend = [];
            foreach ($dates as $date) {
                $dailyKey = self::DAILY_KEY_PREFIX . $date;
                $dayCount = 0;
                foreach ($methods as $method) {
                    $field = $this->methodField($friendlyName, $method);
                    $value = (int) $this->connection->hget($dailyKey, $field);
                    $dayCount += $value;
                    $methodWeeklyTotals[$method] += $value;
                }
                $trend[] = [
                    'date' => $date,
                    'count' => $dayCount,
                ];
            }

            foreach ($methodSummaries as $method => &$summary) {
                $summary['last_days'] = $methodWeeklyTotals[$method] ?? 0;
            }
            unset($summary);

            $results[$friendlyName] = [
                'methods' => $methodSummaries,
                'trend' => $trend,
                'date_range' => [$dates[0], end($dates)],
            ];
        }

        return $results;
    }

    protected function trackedMethods(string $friendlyName): array
    {
        $methodsKey = self::METHODS_KEY_PREFIX . $friendlyName;
        return $this->connection->smembers($methodsKey) ?: [];
    }

    protected function methodField(string $friendlyName, string $method): string
    {
        return "{$friendlyName}::{$method}";
    }
}
