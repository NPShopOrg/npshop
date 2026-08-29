<?php

namespace App\Jobs\LdnRelay;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Services\LdnRelay\RelayLifecycleService;
use Illuminate\Support\Facades\Log;

class CleanupIdleRelaysJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     *
     * @param  RelayLifecycleService  $lifecycleService
     * @return void
     */
    public function handle(RelayLifecycleService $lifecycleService)
    {
        Log::info("Starting CleanupIdleRelaysJob...");
        $lifecycleService->cleanupIdleRelays();
        Log::info("Finished CleanupIdleRelaysJob.");
    }
}
