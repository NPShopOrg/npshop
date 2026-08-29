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

class ValidateBrokenGamesJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public array $backoff = [60, 180, 300, 600, 900];

    private const AUTO_DELETE_THRESHOLD = 3;
    public function handle(BrokenLinkDetector $detector): void
    {
        $reports = BrokenReport::query()
            ->with(['game' => fn ($query) => $query->withTrashed()])
            ->unvalidated()
            ->orderBy('id')
            ->limit(30)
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

            $lock = Cache::lock("broken-validate:game:{$game->id}", 30);
            if (!$lock->get()) {
                continue;
            }

            try {
                $isManualUserReport = !$report->auto_detected
                    && (string) $report->reason === BrokenReport::REASON_USER_REPORT;

                $result = $isManualUserReport
                    ? $detector->testUserReport($game)
                    : $detector->test($game);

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

                if (!$isBroken) {
                    if (method_exists($game, 'trashed') && $game->trashed()) {
                        $game->restore();
                    }
                    continue;
                }

                if ($isManualUserReport || !$this->canReportAffectVisibility($report)) {
                    continue;
                }

                $allReports = BrokenReport::query()->where('game_id', $game->id);

                $autoFails = (clone $allReports)
                    ->where('auto_detected', true)
                    ->whereIn('reason', $this->softDeleteReasons())
                    ->where('is_valid', true)
                    ->count();

                // Avoid false positives from transient provider/API issues.
                // Automatic checks must fail repeatedly before hiding a game.
                $shouldSoftDelete = $autoFails >= self::AUTO_DELETE_THRESHOLD;
                if ($shouldSoftDelete && !(method_exists($game, 'trashed') && $game->trashed())) {
                    $game->delete();
                }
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

    private function softDeleteReasons(): array
    {
        return array_merge(['404'], BrokenReport::bunnyVerificationReasons());
    }

    private function canReportAffectVisibility(BrokenReport $report): bool
    {
        // Reports com identidade de device/manual servem para triagem,
        // não para esconder jogos automaticamente.
        if (!(bool) $report->auto_detected) {
            return false;
        }

        if (filled((string) ($report->device_id ?? ''))) {
            return false;
        }

        if (filled((string) ($report->device_fingerprint ?? ''))) {
            return false;
        }

        return true;
    }

}
