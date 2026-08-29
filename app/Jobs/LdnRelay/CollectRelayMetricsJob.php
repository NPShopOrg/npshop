<?php

namespace App\Jobs\LdnRelay;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Services\LdnRelay\RelayMetricsService;

class CollectRelayMetricsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct()
    {
        //
    }

    public function handle(RelayMetricsService $metricsService)
    {
        $metricsService->flushMetricsToSql();
    }
}
