<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class CacheSwitchGameImagesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 7200;
    public int $tries = 1;

    public function __construct(
        public bool $onlyMissing = true,
        public bool $force = false
    ) {
    }

    public function handle(): void
    {
        $params = [];

        if ($this->force) {
            $params['--force'] = true;
        } elseif ($this->onlyMissing) {
            $params['--only-missing'] = true;
        }

        Log::info('CacheSwitchGameImagesJob started', [
            'only_missing' => $this->onlyMissing,
            'force' => $this->force,
            'params' => $params,
        ]);

        $exitCode = Artisan::call('games:cache-images', $params);
        $output = trim((string) Artisan::output());

        if ($exitCode !== 0) {
            Log::error('CacheSwitchGameImagesJob failed', [
                'exit_code' => $exitCode,
                'output' => mb_substr($output, 0, 4000),
            ]);

            throw new \RuntimeException("games:cache-images failed with exit code {$exitCode}");
        }

        Log::info('CacheSwitchGameImagesJob finished', [
            'exit_code' => $exitCode,
            'output' => mb_substr($output, 0, 2000),
        ]);
    }
}

