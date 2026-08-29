<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Services\CheatSlipsService;
use Illuminate\Console\Command;

class SyncCheatSlipsCommand extends Command
{
    protected $signature = 'cheatslips:sync {titleId? : The Title ID to sync} {--all : Sync all games with exists in the database}';
    protected $description = 'Sync cheats from CheatSlips.com';

    public function handle(CheatSlipsService $service): int
    {
        $titleId = $this->argument('titleId');

        if ($titleId) {
            $this->info("Syncing cheats for {$titleId}...");
            $result = $service->syncCheatsForTitleId($titleId);

            if ($result['ok']) {
                $counts = $result['counts'];
                $this->info("Success! Created: {$counts['created']}, Updated: {$counts['updated']}, Builds synced: {$counts['builds_synced']}");
            } else {
                $this->error("Failed: " . ($result['error'] ?? 'unknown error') . (isset($result['message']) ? " - " . $result['message'] : ''));
            }

            return self::SUCCESS;
        }

        if ($this->option('all')) {
            $this->info("Syncing cheats for all games in database...");

            $titleIds = Game::query()
                ->whereNotNull('titleid')
                ->distinct()
                ->pluck('titleid');

            foreach ($titleIds as $titleId) {
                $this->info("Syncing cheats for {$titleId}...");

                $result = $service->syncCheatsForTitleId($titleId);

                if ($result['ok']) {
                    $counts = $result['counts'];
                    $this->info("✔ {$titleId} → Created: {$counts['created']}, Updated: {$counts['updated']}, Builds synced: {$counts['builds_synced']}");
                } else {
                    $this->error("✖ {$titleId} → Failed: " . ($result['error'] ?? 'unknown error'));
                }
            }
            return self::SUCCESS;
        }

        $this->error("Please provide a Title ID or use --all");
        return self::FAILURE;
    }
}
