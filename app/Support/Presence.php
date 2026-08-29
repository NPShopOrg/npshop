<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Presença online leve via cache (sem coluna/migration). Cada request renova
 * uma chave com TTL curto; "online" = chave presente.
 */
class Presence
{
    private const TTL_SECONDS = 150;

    public static function key(int $userId): string
    {
        return 'presence:user:' . $userId;
    }

    public static function touch(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }
        try {
            Cache::put(self::key($userId), time(), self::TTL_SECONDS);
        } catch (Throwable $e) {
            // presença é best-effort
        }
    }

    public static function isOnline(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            return Cache::has(self::key($userId));
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * @param array<int,int|string> $userIds
     * @return array<int,bool> mapa id => online
     */
    public static function onlineMap(array $userIds): array
    {
        $out = [];
        foreach (array_unique($userIds) as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $out[$id] = self::isOnline($id);
            }
        }

        return $out;
    }
}
