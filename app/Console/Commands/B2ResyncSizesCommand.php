<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Models\GameDlc;
use App\Models\GameUpdate;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

class B2ResyncSizesCommand extends Command
{
    protected $signature = 'b2:resync-sizes
        {--dry-run : Only report differences without writing to DB}
        {--limit=0 : Max records to process per type (0 = no limit)}
        {--only= : Restrict to one type: game|update|dlc}
        {--all : Process all rows, not only rows with size <= 0}
        {--direct : Disable indexed mode and query remote size per file}';

    protected $description = 'Backfill fileSize/size_bytes from B2 real object size.';
    /** @var array<string,int>|null */
    private ?array $b2SizeIndex = null;
    private bool $indexedMode = false;

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $limit = max(0, (int) $this->option('limit'));
        $only = strtolower(trim((string) $this->option('only')));
        $all = (bool) $this->option('all');
        $this->indexedMode = $all && !(bool) $this->option('direct');

        if ($only !== '' && !in_array($only, ['game', 'update', 'dlc'], true)) {
            $this->error('Invalid --only value. Use: game|update|dlc');
            return self::INVALID;
        }

        $types = $only !== '' ? [$only] : ['game', 'update', 'dlc'];
        $report = [
            'checked' => 0,
            'changed' => 0,
            'failed' => 0,
            'skipped' => 0,
        ];

        if ($this->indexedMode) {
            $this->buildB2SizeIndex();
        }

        foreach ($types as $type) {
            $this->info("Processing {$type}s...");
            $this->processType($type, $dryRun, $limit, $all, $report);
        }

        $this->newLine();
        $this->info('B2 size resync finished.');
        $this->line('Checked: ' . $report['checked']);
        $this->line('Changed: ' . $report['changed']);
        $this->line('Failed : ' . $report['failed']);
        $this->line('Skipped: ' . $report['skipped']);

        return self::SUCCESS;
    }

    private function processType(string $type, bool $dryRun, int $limit, bool $all, array &$report): void
    {
        $query = $this->queryForType($type, $all);
        $processed = 0;

        $query->chunkById(100, function ($rows) use ($type, $dryRun, $limit, &$processed, &$report) {
            foreach ($rows as $row) {
                if ($limit > 0 && $processed >= $limit) {
                    return false;
                }

                $processed++;
                $report['checked']++;

                $path = $this->resolveB2Path($type, $row);
                if ($path === '') {
                    $report['skipped']++;
                    continue;
                }

                try {
                    $realSize = $this->resolveRemoteSize($path);
                    if ($realSize <= 0) {
                        $report['failed']++;
                        $reason = $this->indexedMode ? 'not found in index or invalid size' : 'invalid remote size';
                        $this->warn("  [{$type} #{$row->id}] {$reason}: {$path}");
                        continue;
                    }

                    $currentSize = $this->extractCurrentSize($row);
                    if ($currentSize === $realSize) {
                        continue;
                    }

                    $report['changed']++;
                    $this->line("  [{$type} #{$row->id}] {$currentSize} -> {$realSize}" . ($dryRun ? ' (dry-run)' : ''));

                    if (!$dryRun) {
                        $this->applySize($row, $realSize);
                    }
                } catch (\Throwable $e) {
                    $report['failed']++;
                    $this->warn("  [{$type} #{$row->id}] error: {$e->getMessage()}");
                }
            }

            return true;
        });
    }

    private function buildB2SizeIndex(): void
    {
        $this->info('Building B2 size index (listContents recursive)...');
        $this->b2SizeIndex = [];

        try {
            $driver = Storage::disk('b2')->getDriver();
            $count = 0;

            foreach ($driver->listContents('', true) as $attributes) {
                if (!method_exists($attributes, 'isFile') || !$attributes->isFile()) {
                    continue;
                }

                if (!method_exists($attributes, 'path') || !method_exists($attributes, 'fileSize')) {
                    continue;
                }

                $path = $this->normalizeB2Path((string) $attributes->path());
                $size = max(0, (int) ($attributes->fileSize() ?? 0));
                if ($path === '' || $size <= 0) {
                    continue;
                }

                $this->b2SizeIndex[$path] = $size;
                $count++;

                if (($count % 100000) === 0) {
                    $this->line("  indexed {$count} files...");
                }
            }

            $this->info('B2 size index ready: ' . number_format(count($this->b2SizeIndex)) . ' files.');
        } catch (\Throwable $e) {
            $this->warn('Failed to build B2 index, falling back to direct mode: ' . $e->getMessage());
            $this->b2SizeIndex = null;
            $this->indexedMode = false;
        }
    }

    private function resolveRemoteSize(string $path): int
    {
        if ($this->indexedMode && is_array($this->b2SizeIndex)) {
            return max(0, (int) ($this->b2SizeIndex[$path] ?? 0));
        }

        try {
            return max(0, (int) Storage::disk('b2')->size($path));
        } catch (\Throwable) {
            return 0;
        }
    }

    private function queryForType(string $type, bool $all): Builder
    {
        $query = match ($type) {
            'update' => GameUpdate::query()
                ->where('storage_provider', 'b2')
                ->orderBy('id'),
            'dlc' => GameDlc::query()
                ->where('storage_provider', 'b2')
                ->orderBy('id'),
            default => Game::query()
                ->where('storage_provider', 'b2')
                ->orderBy('id'),
        };

        if ($all) {
            return $query;
        }

        if ($type === 'game') {
            return $query->where(function (Builder $q): void {
                $q->whereNull('fileSize')->orWhere('fileSize', '<=', 0);
            });
        }

        return $query->where(function (Builder $q): void {
            $q->whereNull('fileSize')
                ->orWhere('fileSize', '<=', 0)
                ->orWhereNull('size_bytes')
                ->orWhere('size_bytes', '<=', 0);
        });
    }

    private function resolveB2Path(string $type, object $row): string
    {
        $candidates = [];

        if ($type === 'game') {
            $candidates = [(string) ($row->url ?? ''), (string) ($row->drive_file_id ?? '')];
        } else {
            $candidates = [
                (string) ($row->url ?? ''),
                (string) ($row->drive_file_id ?? ''),
                (string) ($row->bunny_url ?? ''),
            ];
        }

        foreach ($candidates as $candidate) {
            $normalized = $this->normalizeB2Path($candidate);
            if ($normalized !== '') {
                return $normalized;
            }
        }

        return '';
    }

    private function normalizeB2Path(string $value): string
    {
        $raw = trim($value);
        if ($raw === '') {
            return '';
        }

        if (filter_var($raw, FILTER_VALIDATE_URL) !== false) {
            $raw = (string) parse_url($raw, PHP_URL_PATH);
        }

        $path = trim(str_replace('\\', '/', $raw));
        $path = preg_replace('#/+#', '/', $path) ?? $path;
        $path = ltrim($path, '/');

        $bucket = trim((string) config('filesystems.disks.b2.bucket', env('B2_BUCKET', '')), '/');
        if ($bucket !== '' && str_starts_with($path, $bucket . '/')) {
            $path = substr($path, strlen($bucket) + 1);
        }

        return trim($path, '/');
    }

    private function extractCurrentSize(object $row): int
    {
        $size = (int) ($row->fileSize ?? 0);
        if ($size > 0) {
            return $size;
        }

        return max(0, (int) ($row->size_bytes ?? 0));
    }

    private function applySize(object $row, int $size): void
    {
        $row->fileSize = $size;
        if ($row instanceof GameUpdate || $row instanceof GameDlc) {
            $row->size_bytes = $size;
        }
        $row->save();
    }
}
