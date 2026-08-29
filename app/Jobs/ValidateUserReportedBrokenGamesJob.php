<?php

namespace App\Jobs;

use App\Models\BrokenReport;
use App\Models\Game;
use App\Services\BrokenLinkDetector;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class ValidateUserReportedBrokenGamesJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public array $backoff = [60, 180, 300, 600, 900];

    public function handle(BrokenLinkDetector $detector): void
    {
        $reports = BrokenReport::query()
            ->with(['game' => fn ($query) => $query->withTrashed()])
            ->where('reason', BrokenReport::REASON_USER_REPORT)
            ->where('auto_detected', false)
            ->unvalidated()
            ->orderBy('id')
            ->limit(100)
            ->get();

        foreach ($reports as $report) {
            $game = $report->game;
            if (!$game) {
                $report->forceFill([
                    'validated_at' => now(),
                    'is_valid' => false,
                ])->save();
                continue;
            }

            $lock = Cache::lock("broken-validate:user-report:game:{$game->id}", 30);
            if (!$lock->get()) {
                continue;
            }

            try {
                $result = $detector->testUserReport($game);

                if (($result['skipped'] ?? false) === true) {
                    continue;
                }

                $isBroken = (bool) ($result['broken'] ?? false);
                $isDecisiveBroken = $this->isDecisiveBrokenResult($result);

                $report->forceFill([
                    'reason' => $result['reason'] ?? $report->reason,
                    'http_code' => $result['http_code'] ?? $report->http_code,
                    'tested_at' => now(),
                    'validated_at' => now(),
                    'is_valid' => $isDecisiveBroken,
                ])->save();

                // Reports manuais servem para ranking/triagem, não para
                // alterar visibilidade da biblioteca automaticamente.
            } catch (\Throwable $e) {
                report($e);
                $this->release(120);
            } finally {
                optional($lock)->release();
            }
        }
    }

    private function isDecisiveBrokenResult(array $result): bool
    {
        if (!(bool) ($result['broken'] ?? false)) {
            return false;
        }

        $reason = strtolower(trim((string) ($result['reason'] ?? '')));
        $httpCode = (int) ($result['http_code'] ?? 0);

        return $httpCode === 404
            || $reason === '404'
            || in_array($reason, BrokenReport::bunnyVerificationReasons(), true);
    }
}
