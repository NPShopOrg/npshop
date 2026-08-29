<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class BandwidthEnsureCommand extends Command
{
    protected $signature = 'bandwidth:ensure
        {--window= : Month window in Y-m format (default: current month)}
        {--user= : Ensure quota only for a specific user id}
        {--chunk=500 : Chunk size}
        {--allow-downgrade : Deprecated flag kept for compatibility (downgrade is default)}
        {--no-downgrade : Keep existing bytes_limit if it is already higher}
        {--dry-run : Simulate without persisting changes}';

    protected $description = 'Alias for bandwidth:ensure-premium-quota.';

    public function handle(): int
    {
        $params = array_filter([
            '--window' => $this->option('window'),
            '--user' => $this->option('user'),
            '--chunk' => $this->option('chunk'),
            '--allow-downgrade' => (bool) $this->option('allow-downgrade'),
            '--no-downgrade' => (bool) $this->option('no-downgrade'),
            '--dry-run' => (bool) $this->option('dry-run'),
        ], function ($value, $key) {
            if (in_array($key, ['--allow-downgrade', '--no-downgrade', '--dry-run'], true)) {
                return (bool) $value;
            }

            return !is_null($value) && $value !== '';
        }, ARRAY_FILTER_USE_BOTH);

        $exitCode = Artisan::call('bandwidth:ensure-premium-quota', $params);
        $output = trim((string) Artisan::output());
        if ($output !== '') {
            $this->line($output);
        }

        return (int) $exitCode;
    }
}
