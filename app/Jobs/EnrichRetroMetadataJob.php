<?php

namespace App\Jobs;

use App\Services\Retro\RetroMetadataEnricher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class EnrichRetroMetadataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 120;

    public function __construct(public string $titleid)
    {
    }

    public function handle(RetroMetadataEnricher $enricher): void
    {
        $result = $enricher->enrichByTitleId($this->titleid);
        if (!($result['ok'] ?? false)) {
            Log::warning('EnrichRetroMetadataJob failed', [
                'titleid' => $this->titleid,
                'reason' => $result['reason'] ?? 'unknown',
            ]);
        }
    }
}

