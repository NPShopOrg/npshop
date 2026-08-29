<?php

namespace App\Jobs;

use App\Models\Game;
use App\Services\SwitchIgdbEnricher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class CommunityGamePipelineJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 120;

    public function __construct(
        public readonly string $titleId,
        public readonly int $submittedByUserId,
    ) {}

    public function middleware(): array
    {
        $lock = new WithoutOverlapping("community-pipeline:{$this->titleId}");
        $lock->dontRelease();
        return [$lock];
    }

    public function handle(SwitchIgdbEnricher $igdb): void
    {
        $titleId = strtoupper(trim($this->titleId));

        // Guard: skip if already active to avoid double-processing
        $exists = Game::query()
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
            ->where('status', 'active')
            ->exists();

        if ($exists) {
            Log::info("CommunityPipeline: {$titleId} already exists, skipping.");
            return;
        }

        Log::info("CommunityPipeline: starting for {$titleId} (submitted by user {$this->submittedByUserId})");

        try {
            $game = $this->ensureGameRecord($titleId);

            // Enrich metadata via IGDB
            $igdb->enrichByTitleId($titleId);

            // Sync assets (artwork, banners)
            Artisan::call('assets:sync-complete', [
                '--games-only' => true,
                '--force' => true,
                '--titleid' => [$titleId],
            ]);

            Log::info("CommunityPipeline: completed for {$titleId}");
        } catch (\Throwable $e) {
            Log::error("CommunityPipeline: failed for {$titleId}: {$e->getMessage()}");
            throw $e;
        }
    }

    private function ensureGameRecord(string $titleId): Game
    {
        $game = Game::query()->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])->first();

        if (!$game) {
            $game = new Game();
            $game->user_id = $this->submittedByUserId;
            $game->titleid = $titleId;
            $game->title = $titleId;
            $game->console = 'Switch';
            $game->shared = 1;
            // Política v3: só ativa se houver conteúdo v3 (manifest+install) no B2 — este
            // job só cria metadados, não garante que o NSP/chunks existam de fato.
            $tid = strtoupper($titleId);
            $hasV3 = false;
            try {
                $hasV3 = \Storage::disk('b2')->exists("games/{$tid}/base/manifest.json")
                    && \Storage::disk('b2')->exists("games/{$tid}/base/install.json");
            } catch (\Throwable) {
            }
            $game->status = $hasV3 ? 'active' : 'pending';
        }

        $game->storage_provider = 'b2';

        $path = "games/{$titleId}/base/{$titleId}.nsp";
        if (Schema::hasColumn('games', 'url')) {
            $game->url = $path;
        }
        if (Schema::hasColumn('games', 'filename')) {
            $game->filename = "{$titleId}.nsp";
        }
        if (Schema::hasColumn('games', 'drive_file_id')) {
            $game->drive_file_id = $path;
        }

        $game->save();

        return $game;
    }
}
