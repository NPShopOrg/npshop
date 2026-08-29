<?php

namespace App\Console\Commands;

use App\Models\UsageWindow;
use App\Services\BandwidthQuotaService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BandwidthBackfillUsageWindowsCommand extends Command
{
    public function __construct(private BandwidthQuotaService $bandwidthQuotaService)
    {
        parent::__construct();
    }

    protected $signature = 'bandwidth:backfill-usage {--from=} {--to=}';

    protected $description = 'Backfill usage_windows (monthly) from download_grants applying fair-use quota debit policy.';

    public function handle(): int
    {
        $from = $this->option('from') ? Carbon::parse((string) $this->option('from'))->startOfDay() : null;
        $to = $this->option('to') ? Carbon::parse((string) $this->option('to'))->endOfDay() : null;

        $query = DB::table('download_grants')
            ->selectRaw('user_id')
            ->selectRaw("DATE_FORMAT(CONVERT_TZ(created_at, '+00:00', '+00:00'), '%Y-%m') as window_key")
            ->selectRaw('COALESCE(SUM(bytes_accounted), 0) as bytes_used')
            ->where('bytes_accounted', '>', 0)
            ->groupBy('user_id', 'window_key');

        if ($from) {
            $query->where('created_at', '>=', $from);
        }
        if ($to) {
            $query->where('created_at', '<=', $to);
        }

        $rows = $query->get();
        if ($rows->isEmpty()) {
            $this->info('No accounted grants found for selected range.');
            return self::SUCCESS;
        }

        $limits = (array) config('bandwidth.monthly_limits', []);
        $defaultLimit = (int) ($limits['basic'] ?? 0);
        $defaultLimit = max(0, $defaultLimit);

        $upserts = [];
        foreach ($rows as $row) {
            $upserts[] = [
                'user_id' => (int) $row->user_id,
                'window_key' => (string) $row->window_key,
                'bytes_used' => $this->bandwidthQuotaService->quotaDebitForDownloadedBytes(max(0, (int) $row->bytes_used)),
                'bytes_limit' => $defaultLimit,
                'updated_at' => now(),
                'created_at' => now(),
            ];
        }

        UsageWindow::upsert(
            $upserts,
            ['user_id', 'window_key'],
            ['bytes_used', 'updated_at']
        );

        $this->info(sprintf('Backfilled %d usage windows.', count($upserts)));
        return self::SUCCESS;
    }
}
