<?php

namespace App\Console\Commands;

use App\Models\DownloadGrant;
use App\Services\BandwidthQuotaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BandwidthFallbackAccountCommand extends Command
{
    public function __construct(private BandwidthQuotaService $bandwidthQuotaService)
    {
        parent::__construct();
    }

    protected $signature = 'bandwidth:fallback-account {--before-hours=6} {--limit=1000} {--dry-run}';

    protected $description = 'Fallback accounting using plausibility heuristic (time + no retry) when logs are delayed.';

    public function handle(): int
    {
        if ((bool) config('bandwidth.telemetry_only_accounting', true)) {
            $this->warn('Bandwidth fallback accounting disabled: telemetry-only accounting mode is active.');
            return self::SUCCESS;
        }

        $beforeHours = max(1, (int) $this->option('before-hours'));
        $limit = max(1, min((int) $this->option('limit'), 10000));
        $dryRun = (bool) $this->option('dry-run');
        $threshold = now()->subHours($beforeHours);
        $maxMbps = max(0.1, (float) config('bandwidth.fallback_accounting.max_mbps', 20));
        $expectedFraction = (float) config('bandwidth.fallback_accounting.expected_fraction', 0.35);
        $expectedFraction = min(1.0, max(0.0, $expectedFraction));

        $candidates = DownloadGrant::query()
            ->whereIn('status', ['issued', 'active', 'expired'])
            ->where('bytes_accounted', 0)
            ->where('created_at', '<=', $threshold)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($candidates->isEmpty()) {
            $this->info('No grants eligible for fallback accounting.');
            return self::SUCCESS;
        }

        if ($dryRun) {
            $eligible = 0;
            foreach ($candidates as $grant) {
                if ($this->isPlausibleToComplete($grant, $maxMbps) && !$this->hasLaterGrant($grant)) {
                    $eligible++;
                }
            }
            $this->info(sprintf('Dry-run: %d grants would be fallback-accounted (plausibility mode).', $eligible));
            return self::SUCCESS;
        }

        $defaultLimit = (int) (config('bandwidth.monthly_limits.basic') ?? 0);
        $defaultLimit = max(0, $defaultLimit);

        $processed = 0;
        DB::transaction(function () use ($candidates, $defaultLimit, $maxMbps, $expectedFraction, &$processed) {
            foreach ($candidates as $candidate) {
                $grant = DownloadGrant::query()
                    ->where('id', $candidate->id)
                    ->lockForUpdate()
                    ->first();

                if (!$grant) {
                    continue;
                }
                if ((int) $grant->bytes_accounted > 0) {
                    continue;
                }
                if (!in_array($grant->status, ['issued', 'active', 'expired'], true)) {
                    continue;
                }
                if (!$this->isPlausibleToComplete($grant, $maxMbps)) {
                    continue;
                }
                if ($this->hasLaterGrant($grant)) {
                    continue;
                }

                $estimated = (int) floor(max(0, (int) $grant->bytes_expected) * $expectedFraction);
                if ((int) $grant->bytes_expected > 0 && $estimated <= 0) {
                    $estimated = 1;
                }
                $grant->bytes_accounted = $estimated;
                if ($grant->status !== 'expired') {
                    $grant->status = 'active';
                }
                $grant->accounting_source = 'fallback_plausible';
                $grant->accounted_at = now();
                $grant->save();

                $this->bandwidthQuotaService->applyUsage(
                    (int) $grant->user_id,
                    $grant->created_at->copy()->setTimezone(config('app.timezone')),
                    $estimated,
                    $defaultLimit
                );

                $processed++;
            }
        });

        $this->info(sprintf('Fallback-accounted %d grants.', $processed));
        return self::SUCCESS;
    }

    private function isPlausibleToComplete(DownloadGrant $grant, float $maxMbps): bool
    {
        $expectedBytes = max(0, (int) $grant->bytes_expected);
        if ($expectedBytes <= 0) {
            return false;
        }

        $requiredSeconds = (int) ceil(($expectedBytes * 8) / ($maxMbps * 1_000_000));
        $ageSeconds = max(0, now()->diffInSeconds($grant->created_at));

        return $ageSeconds >= $requiredSeconds;
    }

    private function hasLaterGrant(DownloadGrant $grant): bool
    {
        return DownloadGrant::query()
            ->where('id', '!=', $grant->id)
            ->where('user_id', $grant->user_id)
            ->where('file_id', $grant->file_id)
            ->where('created_at', '>', $grant->created_at)
            ->exists();
    }
}
