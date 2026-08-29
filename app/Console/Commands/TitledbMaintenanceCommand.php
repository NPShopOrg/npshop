<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Models\GameUpdate;
use App\Models\GameDlc;
use App\Models\TitledbEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class TitledbMaintenanceCommand extends Command
{
    protected $signature = 'titledb:maintenance';
    protected $description = 'Retroactively sanitize and rename all games, updates, and DLCs using TitleDB data';

    public function handle()
    {
        ini_set('memory_limit', '1G');
        DB::connection()->disableQueryLog();

        $this->info('Starting manual maintenance from TitleDB...');

        // 1. GAMES (Base)
        $gamesCount = Game::count();
        $this->info('Processing Base Games...');
        $bar = $this->output->createProgressBar($gamesCount);
        $bar->start();

        foreach (Game::cursor() as $game) {
            $titledb = TitledbEntry::where('titleid', strtolower((string)$game->titleid))->first();
            if ($titledb && !empty($titledb->title)) {
                $game->update(['title' => $titledb->title]);
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();

        // 2. UPDATES
        $updatesCount = GameUpdate::count();
        $this->info('Processing Game Updates...');
        $bar = $this->output->createProgressBar($updatesCount);
        $bar->start();

        foreach (GameUpdate::cursor() as $update) {
            $titledbSelf = TitledbEntry::where('titleid', strtolower((string)$update->program_id))->first();
            $titledbBase = TitledbEntry::where('titleid', strtolower((string)$update->base_title_id))->first();

            $newTitle = null;
            if ($titledbSelf && !empty($titledbSelf->title)) {
                $newTitle = $titledbSelf->title;
            } elseif ($titledbBase && !empty($titledbBase->title)) {
                $newTitle = $titledbBase->title;
            }

            if ($newTitle) {
                // Remove Updates associados a bases com has_updates falso, ou apenas renomeia
                if ($titledbBase && !$titledbBase->has_updates) {
                    // Update irrelevante pois TitleDB diz que nao tem atualizacao (lixo)
                    $update->delete();
                } else {
                    $update->update(['title' => $newTitle]);
                }
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();

        // 3. DLCs
        $dlcsCount = GameDlc::count();
        $this->info('Processing Game DLCs...');
        $bar = $this->output->createProgressBar($dlcsCount);
        $bar->start();

        foreach (GameDlc::cursor() as $dlc) {
            $titledbSelf = TitledbEntry::where('titleid', strtolower((string)$dlc->program_id))->first();
            $titledbBase = TitledbEntry::where('titleid', strtolower((string)$dlc->base_title_id))->first();

            $newTitle = null;
            if ($titledbSelf && !empty($titledbSelf->title)) {
                $newTitle = $titledbSelf->title;
            } elseif ($titledbBase && !empty($titledbBase->title)) {
                $newTitle = $titledbBase->title;
            }

            if ($newTitle) {
                $dlc->update(['name' => $newTitle]);
            }
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();

        // 4. BATCH DISCORD (games_catalog/discord_game_batches)
        // Opcional, caso também contenham nomes.
        $this->info('Cleaning up games catalog sync...');
        DB::table('discord_game_batches')
            ->join('titledb_entries', DB::raw('LOWER(discord_game_batches.titleid)'), '=', 'titledb_entries.titleid')
            ->update(['discord_game_batches.title' => DB::raw('titledb_entries.title')]);

        $this->info('Maintenance completed successfully!');
        return 0;
    }
}
