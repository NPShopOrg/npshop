<?php

namespace App\Services\Torrent;

class TorrentResourceGuard
{
    public function check(array $paths = [], int $additionalBytes = 0): array
    {
        if (!(bool) env('TORRENT_RESOURCE_GUARD_ENABLED', true)) {
            return ['ok' => true, 'reason' => null, 'checks' => []];
        }

        $checks = [];

        $disk = $this->checkDisk($paths, $additionalBytes);
        if (!$disk['ok']) {
            return $disk;
        }
        $checks['disk'] = $disk['checks']['disk'] ?? [];

        $memory = $this->checkMemory();
        if (!$memory['ok']) {
            return $memory;
        }
        $checks['memory'] = $memory['checks']['memory'] ?? [];

        $load = $this->checkLoad();
        if (!$load['ok']) {
            return $load;
        }
        $checks['load'] = $load['checks']['load'] ?? [];

        return ['ok' => true, 'reason' => null, 'checks' => $checks];
    }

    public function retrySeconds(): int
    {
        return max(60, (int) env('TORRENT_RESOURCE_RETRY_SECONDS', 300));
    }

    public function maxActiveDownloads(): int
    {
        return max(1, (int) env('TORRENT_MAX_ACTIVE_DOWNLOADS', 1));
    }

    public function processingMemoryLimit(): string
    {
        $limit = trim((string) env('TORRENT_PROCESS_MEMORY_LIMIT', '1024M'));

        return $limit !== '' ? $limit : '1024M';
    }

    public function workingDiskMultiplier(): float
    {
        return max(1.0, (float) env('TORRENT_WORKING_DISK_MULTIPLIER', 2.5));
    }

    private function checkDisk(array $paths, int $additionalBytes): array
    {
        $paths[] = (string) config('services.torrent.download_path', '');
        $paths[] = storage_path('app/tmp_torrents');

        $paths = array_values(array_unique(array_filter(array_map(
            fn ($path) => $this->nearestExistingPath((string) $path),
            $paths
        ))));

        $minFreeBytes = (int) round(max(0.0, (float) env('TORRENT_MIN_FREE_DISK_GB', 30)) * 1024 * 1024 * 1024);
        $minFreePercent = max(0.0, (float) env('TORRENT_MIN_FREE_DISK_PERCENT', 8));
        $additionalBytes = max(0, $additionalBytes);

        foreach ($paths as $path) {
            $free = @disk_free_space($path);
            $total = @disk_total_space($path);
            if ($free === false || $total === false || (float) $total <= 0) {
                continue;
            }

            $effectiveFree = max(0, (int) $free - $additionalBytes);
            $freePercent = ($effectiveFree / (float) $total) * 100;

            if ($minFreeBytes > 0 && $effectiveFree < $minFreeBytes) {
                return [
                    'ok' => false,
                    'reason' => sprintf(
                        'Aguardando recursos: disco livre baixo em %s (%s livres efetivos; minimo %s).',
                        $path,
                        $this->formatBytes($effectiveFree),
                        $this->formatBytes($minFreeBytes)
                    ),
                    'checks' => ['disk' => compact('path', 'free', 'effectiveFree', 'total', 'freePercent')],
                ];
            }

            if ($minFreePercent > 0 && $freePercent < $minFreePercent) {
                return [
                    'ok' => false,
                    'reason' => sprintf(
                        'Aguardando recursos: disco livre baixo em %s (%.1f%% livre; minimo %.1f%%).',
                        $path,
                        $freePercent,
                        $minFreePercent
                    ),
                    'checks' => ['disk' => compact('path', 'free', 'effectiveFree', 'total', 'freePercent')],
                ];
            }
        }

        return ['ok' => true, 'reason' => null, 'checks' => ['disk' => ['paths' => $paths]]];
    }

    private function checkMemory(): array
    {
        $minMb = max(0, (int) env('TORRENT_MIN_AVAILABLE_MEMORY_MB', 768));
        if ($minMb <= 0 || !is_readable('/proc/meminfo')) {
            return ['ok' => true, 'reason' => null, 'checks' => ['memory' => ['skipped' => true]]];
        }

        $meminfo = (string) @file_get_contents('/proc/meminfo');
        if (!preg_match('/^MemAvailable:\s+(\d+)\s+kB/m', $meminfo, $matches)) {
            return ['ok' => true, 'reason' => null, 'checks' => ['memory' => ['skipped' => true]]];
        }

        $availableMb = (int) floor(((int) $matches[1]) / 1024);
        if ($availableMb < $minMb) {
            return [
                'ok' => false,
                'reason' => sprintf(
                    'Aguardando recursos: memoria disponivel baixa (%dMB; minimo %dMB).',
                    $availableMb,
                    $minMb
                ),
                'checks' => ['memory' => compact('availableMb', 'minMb')],
            ];
        }

        return ['ok' => true, 'reason' => null, 'checks' => ['memory' => compact('availableMb', 'minMb')]];
    }

    private function checkLoad(): array
    {
        $maxPerCore = max(0.0, (float) env('TORRENT_MAX_LOAD_AVG_PER_CORE', 1.5));
        if ($maxPerCore <= 0) {
            return ['ok' => true, 'reason' => null, 'checks' => ['load' => ['skipped' => true]]];
        }

        $load = sys_getloadavg();
        $oneMinute = isset($load[0]) ? (float) $load[0] : 0.0;
        $cores = $this->cpuCores();
        $maxLoad = $cores * $maxPerCore;

        if ($oneMinute > $maxLoad) {
            return [
                'ok' => false,
                'reason' => sprintf(
                    'Aguardando recursos: carga alta (load %.2f; limite %.2f para %d core(s)).',
                    $oneMinute,
                    $maxLoad,
                    $cores
                ),
                'checks' => ['load' => compact('oneMinute', 'maxLoad', 'cores')],
            ];
        }

        return ['ok' => true, 'reason' => null, 'checks' => ['load' => compact('oneMinute', 'maxLoad', 'cores')]];
    }

    private function cpuCores(): int
    {
        if (is_readable('/proc/cpuinfo')) {
            $cpuinfo = (string) @file_get_contents('/proc/cpuinfo');
            if (preg_match_all('/^processor\s*:/m', $cpuinfo, $matches) && count($matches[0]) > 0) {
                return count($matches[0]);
            }
        }

        return 1;
    }

    private function nearestExistingPath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '';
        }

        while ($path !== '' && !is_dir($path)) {
            $parent = dirname($path);
            if ($parent === $path) {
                return '';
            }
            $path = $parent;
        }

        return $path;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024 * 1024) {
            return sprintf('%.1fGB', $bytes / 1024 / 1024 / 1024);
        }

        if ($bytes >= 1024 * 1024) {
            return sprintf('%.0fMB', $bytes / 1024 / 1024);
        }

        return $bytes . 'B';
    }
}
