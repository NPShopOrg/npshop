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

class ScanBrokenGamesJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 180, 600];

    public function handle(BrokenLinkDetector $detector): void
    {
        $games = Game::query()
            ->activeGames()
            ->whereDoesntHave('brokenReports', function ($query) {
                $query->where('tested_at', '>=', now()->subHour());
            })
            ->inRandomOrder()
            ->limit(50)
            ->get();

        foreach ($games as $game) {
            $lock = Cache::lock("broken-scan:game:{$game->id}", 30);

            if (!$lock->get()) {
                continue;
            }

            try {
                $result = $detector->test($game);
                if (($result['skipped'] ?? false) === true) {
                    continue;
                }

                if ($result['broken'] !== true) {
                    continue;
                }

                $reason = (string) ($result['reason'] ?? '');
                if (!in_array($reason, BrokenReport::bunnyVerificationReasons(), true)) {
                    continue;
                }

                BrokenReport::create([
                    'game_id' => $game->id,
                    'user_id' => null,
                    'library' => $this->libraryOf($game),
                    'reason' => $reason,
                    'http_code' => $result['http_code'] ?? null,
                    'auto_detected' => true,
                    'tested_at' => now(),
                ]);
            } finally {
                optional($lock)->release();
            }
        }
    }

    private function libraryOf(Game $game): string
    {
        return (bool) ($game->is_premium ?? false)
            ? BrokenReport::LIBRARY_PREMIUM
            : BrokenReport::LIBRARY_COMMUNITY;
    }
}
