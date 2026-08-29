<?php

namespace App\Console\Commands;

use App\Jobs\SyncMercadoPagoDonationsJob;
use Carbon\Carbon;
use Illuminate\Console\Command;

class BackfillMercadoPagoDonations extends Command
{
    protected $signature = 'donations:sync'
        . ' {--from= : Start date (YYYY-MM-DD)}'
        . ' {--to= : End date (YYYY-MM-DD)}'
        . ' {--limit=100 : Results per request (max 200)}'
        . ' {--max-pages=10 : Maximum Mercado Pago pages to fetch in this run}';

    protected $description = 'Sync Mercado Pago donations via API for a given date range (defaults to last 2 days).';

    public function handle(): int
    {
        $from = $this->option('from');
        $to = $this->option('to');
        $limit = (int)$this->option('limit');
        $maxPages = (int)$this->option('max-pages');

        if ($limit < 1) {
            $limit = 1;
        }
        if ($maxPages < 1) {
            $maxPages = 1;
        }

        try {
            $start = $from ? Carbon::parse($from) : Carbon::now()->subDays(2);
            $end = $to ? Carbon::parse($to) : Carbon::now();
        } catch (\Exception $e) {
            $this->error('Invalid date format. Use YYYY-MM-DD. ' . $e->getMessage());
            return 1;
        }

        if ($start->gt($end)) {
            $this->error('Start date must be before or equal to end date.');
            return 1;
        }

        $start->startOfDay();
        $end->endOfDay();

        $this->info("Dispatching Mercado Pago sync: {$start->toDateTimeString()} -> {$end->toDateTimeString()} (limit {$limit}, max pages {$maxPages})");
        SyncMercadoPagoDonationsJob::dispatchSync($start, $end, $limit, $maxPages);
        $this->info('Sync job finished, check logs for details.');

        return 0;
    }
}
