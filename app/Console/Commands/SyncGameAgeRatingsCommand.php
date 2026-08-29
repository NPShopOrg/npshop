<?php

namespace App\Console\Commands;

use App\Services\GameAgeRatingResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncGameAgeRatingsCommand extends Command
{
    protected $signature = 'games:sync-age-ratings
        {--limit=0 : Limita a quantidade de titleids processados (0 = sem limite)}
        {--dry-run : Apenas simula sem gravar}';

    protected $description = 'Reconcilia classificação indicativa (eShop -> IGDB -> fallback) para games e gamedata.';

    public function handle(GameAgeRatingResolver $resolver): int
    {
        $limit = max(0, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');

        $query = DB::table('games')
            ->selectRaw('UPPER(TRIM(titleid)) as titleid')
            ->selectRaw('MAX(COALESCE(eshop_nsuid, "")) as eshop_nsuid')
            ->whereRaw("TRIM(COALESCE(titleid, '')) <> ''")
            ->groupByRaw('UPPER(TRIM(titleid))')
            ->orderBy('titleid');

        if ($limit > 0) {
            $query->limit($limit);
        }

        $targets = $query->get();
        $total = $targets->count();
        if ($total === 0) {
            $this->info('Nenhum titleid elegível encontrado.');
            return self::SUCCESS;
        }

        $updatedGames = 0;
        $updatedGamedata = 0;
        $resolvedCount = 0;
        $skippedCount = 0;

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        foreach ($targets as $target) {
            $titleId = strtoupper(trim((string) ($target->titleid ?? '')));
            if ($titleId === '') {
                $skippedCount++;
                $bar->advance();
                continue;
            }

            $resolved = $resolver->resolveForTitle($titleId, (string) ($target->eshop_nsuid ?? ''));
            if ($resolved === null) {
                $skippedCount++;
                $bar->advance();
                continue;
            }

            $resolvedCount++;
            if (!$dryRun) {
                $updatedGames += DB::table('games')
                    ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
                    ->where(function ($q) use ($resolved) {
                        $q->whereNull('age_rating')
                            ->orWhereRaw("UPPER(TRIM(COALESCE(age_rating, ''))) <> ?", [$resolved]);
                    })
                    ->update(['age_rating' => $resolved, 'updated_at' => now()]);

                $updatedGamedata += DB::table('gamedata')
                    ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
                    ->where(function ($q) use ($resolved) {
                        $q->whereNull('age_rating')
                            ->orWhereRaw("UPPER(TRIM(COALESCE(age_rating, ''))) <> ?", [$resolved]);
                    })
                    ->update(['age_rating' => $resolved]);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info(sprintf(
            'Concluído. titleids=%d resolved=%d skipped=%d updated_games=%d updated_gamedata=%d dry_run=%s',
            $total,
            $resolvedCount,
            $skippedCount,
            $updatedGames,
            $updatedGamedata,
            $dryRun ? 'yes' : 'no'
        ));

        return self::SUCCESS;
    }
}

