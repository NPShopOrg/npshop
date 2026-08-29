<?php

namespace App\Console\Commands;

use App\Models\Game;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Corrige games cujo title ficou igual ao titleid (nome hex, não resolvido).
 * Propaga o nome real já conhecido localmente (gamedata → games → saves, via
 * Game::resolveTitleByTitleId) para games.title. Leve e sem download externo —
 * depende do gamedata estar populado (comando games:update-data / titledb).
 * Idempotente: só grava quando encontra um nome diferente do titleid.
 */
class FixHexTitlesCommand extends Command
{
    protected $signature = 'nps:fix-hex-titles
        {--dry-run : Não grava, só mostra o que faria}
        {--chunk=500 : Linhas por lote}';

    protected $description = 'Preenche games.title real onde ficou igual ao titleid (nome hex), a partir do gamedata';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $chunk = max(50, (int) $this->option('chunk'));

        $base = DB::table('games')
            ->whereNotNull('titleid')
            ->whereRaw("TRIM(titleid) <> ''")
            ->where(function ($q) {
                $q->whereRaw('UPPER(TRIM(title)) = UPPER(TRIM(titleid))')
                    ->orWhereNull('title')
                    ->orWhereRaw("TRIM(title) = ''")
                    ->orWhereRaw("title REGEXP '^[0-9A-Fa-f]{16}$'");
            });

        $total = (clone $base)->count();
        if ($total === 0) {
            $this->info('Nenhum game com título hex/igual ao titleid.');
            return self::SUCCESS;
        }

        $this->info("Candidatos (title hex/vazio/igual ao titleid): {$total}" . ($dry ? ' [dry-run]' : ''));

        $fixed = 0;
        $noSource = 0;

        (clone $base)->orderBy('id')->chunkById($chunk, function ($rows) use (&$fixed, &$noSource, $dry) {
            foreach ($rows as $r) {
                $tid = strtoupper(trim((string) $r->titleid));
                if ($tid === '') {
                    continue;
                }

                $name = Game::resolveTitleByTitleId($tid, null);
                $name = is_string($name) ? trim($name) : '';

                // Sem nome real disponível (resolveu pro próprio titleid) → pula.
                if ($name === '' || strcasecmp($name, $tid) === 0) {
                    $noSource++;
                    continue;
                }

                if ($dry) {
                    $this->line("  seria: {$tid} -> {$name}");
                    $fixed++;
                    continue;
                }

                DB::table('games')->where('id', $r->id)->update([
                    'title' => $name,
                    'updated_at' => now(),
                ]);
                $fixed++;
            }
        });

        $this->info(($dry ? 'Seriam corrigidos' : 'Corrigidos') . ": {$fixed} | sem fonte no gamedata: {$noSource}");

        return self::SUCCESS;
    }
}
