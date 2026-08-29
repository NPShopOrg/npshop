<?php

namespace App\Console\Commands;

use App\Services\SwitchIgdbEnricher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Curadoria de faixa etária (games.age_rating, formato BR: L/10+/12+/14+/16+/18+).
 * Avalia cada jogo ATIVO sem classificação e preenche pela melhor fonte disponível:
 *   1) gamedata.age_rating  — já normalizado (IGDB), copy direto (grátis).
 *   2) titledb.rating       — numérico (eShop/PEGI/ESRB) mapeado pra BR (grátis).
 *   3) IGDB live            — enrichByTitleId (rate-limited) pros que sobraram.
 * Nunca sobrescreve uma classificação já existente. Idempotente.
 */
class CurateAgeRatingCommand extends Command
{
    protected $signature = 'nps:curate-age-rating
        {--source=local : local (gamedata+titledb) | igdb | all}
        {--igdb-limit=0 : máx. de chamadas IGDB live (0 = nenhuma; use com --source=igdb|all)}
        {--defaults : política p/ quem sobrou SEM dado: Switch obscuro→12+, retro (resto)→L}
        {--dry-run : só mostra o que faria}';

    protected $description = 'Preenche games.age_rating avaliando cada jogo ativo (gamedata → titledb → IGDB)';

    private const VALID = ['L', '10+', '12+', '14+', '16+', '18+'];

    public function handle(SwitchIgdbEnricher $igdb): int
    {
        $dry = (bool) $this->option('dry-run');
        $source = strtolower((string) $this->option('source'));
        $doLocal = in_array($source, ['local', 'all'], true);
        $doIgdb  = in_array($source, ['igdb', 'all'], true);

        $missing = fn () => DB::table('games')->where('is_active', 1)
            ->where(function ($q) {
                $q->whereNull('age_rating')->orWhereRaw("TRIM(age_rating) = ''");
            });

        $this->info('Sem classificação (ativos) no início: ' . $missing()->count());

        $totalGamedata = 0; $totalTitledb = 0; $totalIgdb = 0;

        // ---- 1) gamedata.age_rating -> games (copy direto) ----
        if ($doLocal) {
            $base = DB::table('games as g')
                ->join('gamedata as gd', DB::raw('UPPER(TRIM(gd.titleid))'), '=', DB::raw('UPPER(TRIM(g.titleid))'))
                ->where('g.is_active', 1)
                ->where(function ($q) {
                    $q->whereNull('g.age_rating')->orWhereRaw("TRIM(g.age_rating) = ''");
                })
                ->whereIn('gd.age_rating', self::VALID);

            $totalGamedata = (clone $base)->count();
            if (!$dry && $totalGamedata > 0) {
                (clone $base)->update([
                    'g.age_rating' => DB::raw('gd.age_rating'),
                    'g.updated_at' => now(),
                ]);
            }
            $this->line("  [gamedata] " . ($dry ? 'preencheria' : 'preenchidos') . ": {$totalGamedata}");
        }

        // ---- 2) titledb.rating (numérico) -> BR ----
        if ($doLocal) {
            // faixas: <7=L, 7-11=10+, 12-13=12+, 14-15=14+, 16-17=16+, >=18=18+
            $buckets = [
                ['max' => 7,   'br' => 'L'],
                ['max' => 12,  'br' => '10+'],
                ['max' => 14,  'br' => '12+'],
                ['max' => 16,  'br' => '14+'],
                ['max' => 18,  'br' => '16+'],
                ['max' => 999, 'br' => '18+'],
            ];
            $floor = 0;
            foreach ($buckets as $b) {
                $q = DB::table('games as g')
                    ->join('titledb_entries as t', DB::raw('LOWER(TRIM(t.titleid))'), '=', DB::raw('LOWER(TRIM(g.titleid))'))
                    ->where('g.is_active', 1)
                    ->where(function ($qq) {
                        $qq->whereNull('g.age_rating')->orWhereRaw("TRIM(g.age_rating) = ''");
                    })
                    ->whereNotNull('t.rating')
                    ->where('t.rating', '>=', $floor)
                    ->where('t.rating', '<', $b['max']);
                $n = (clone $q)->count();
                if ($n > 0) {
                    if (!$dry) {
                        (clone $q)->update(['g.age_rating' => $b['br'], 'g.updated_at' => now()]);
                    }
                    $totalTitledb += $n;
                }
                $floor = $b['max'];
            }
            $this->line("  [titledb] " . ($dry ? 'preencheria' : 'preenchidos') . ": {$totalTitledb}");
        }

        // ---- 3) IGDB live (pros que sobraram) ----
        if ($doIgdb) {
            $limit = max(0, (int) $this->option('igdb-limit'));
            if ($limit === 0) {
                $this->warn('  [igdb] pulado: passe --igdb-limit=N para habilitar chamadas live.');
            } else {
                $rows = $missing()->select('titleid')->limit($limit)->get();
                $bar = $this->output->createProgressBar($rows->count());
                $bar->start();
                foreach ($rows as $r) {
                    if (!$dry) {
                        try {
                            $res = $igdb->enrichByTitleId((string) $r->titleid);
                            if (($res['ok'] ?? false)) {
                                // enrichByTitleId já grava age_rating se achou; confere.
                                $now = DB::table('games')->whereRaw('UPPER(TRIM(titleid)) = ?', [strtoupper(trim((string) $r->titleid))])->value('age_rating');
                                if (trim((string) $now) !== '') {
                                    $totalIgdb++;
                                }
                            }
                        } catch (\Throwable) {
                        }
                        usleep(280000); // ~3.5 req/s (limite IGDB é 4/s)
                    }
                    $bar->advance();
                }
                $bar->finish();
                $this->newLine();
                $this->line("  [igdb] " . ($dry ? 'tentaria' : 'classificados') . ": {$totalIgdb}/" . $rows->count());
            }
        }

        // ---- 4) Política de fallback (sem dado): Switch->12+, retro->L ----
        $totalDefaults = 0;
        if ($this->option('defaults')) {
            // Switch obscuro (sem dado em fonte nenhuma) → 12+.
            $sw = DB::table('games')->where('is_active', 1)->where('console', 'Switch')
                ->where(function ($q) {
                    $q->whereNull('age_rating')->orWhereRaw("TRIM(age_rating) = ''");
                });
            $nSw = (clone $sw)->count();
            if (!$dry && $nSw > 0) {
                (clone $sw)->update(['age_rating' => '12+', 'updated_at' => now()]);
            }
            // Retro (todo o resto ainda sem classificação) → L.
            $rt = DB::table('games')->where('is_active', 1)
                ->where(function ($q) {
                    $q->whereNull('age_rating')->orWhereRaw("TRIM(age_rating) = ''");
                });
            $nRt = (clone $rt)->count();
            if (!$dry && $nRt > 0) {
                (clone $rt)->update(['age_rating' => 'L', 'updated_at' => now()]);
            }
            $totalDefaults = $nSw + $nRt;
            $this->line('  [defaults] ' . ($dry ? 'aplicaria' : 'aplicados') . ": Switch→12+ ({$nSw}) · retro→L ({$nRt})");
        }

        $this->newLine();
        $this->info(($dry ? '[dry-run] ' : '') . 'Total preenchido: ' . ($totalGamedata + $totalTitledb + $totalIgdb + $totalDefaults));
        $this->info('Sem classificação (ativos) agora: ' . $missing()->count());

        if (!$dry && ($totalGamedata + $totalTitledb + $totalIgdb + $totalDefaults) > 0) {
            \App\Services\Catalog\CatalogCacheVersion::bump();
        }

        return self::SUCCESS;
    }
}
