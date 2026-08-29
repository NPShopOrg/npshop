<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Services\Catalog\CatalogCacheVersion;
use App\Services\Torrent\GameArtworkFetcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Popula o catálogo a partir do índice de metadados (infohash -> title-ID).
 *
 * O que ESTE comando faz: garante a linha de catálogo e baixa a arte de cada
 * título conhecido. O que ele NÃO faz: publicar. Sem `.torrent` o console não tem
 * de onde baixar, e uma entrada visível sem download é justamente o erro que
 * levou a desativar o catálogo inteiro.
 *
 * As linhas entram (ou continuam) INATIVAS. Quando o .torrent chegar, o
 * `TorrentCatalogPublisher` religa e vincula — e aí nome, descrição e capa já
 * estão prontos, sem rede.
 */
class ImportCatalogFromIndexCommand extends Command
{
    protected $signature = 'nps:import-catalog-from-index
        {--limit=0 : processa no máximo N títulos (0 = todos)}
        {--skip-artwork : só cria/atualiza as linhas, sem baixar imagem}
        {--force-artwork : rebaixa a arte mesmo se o arquivo já existir}
        {--dry-run : só mostra o que faria}';

    protected $description = 'Cria as linhas de catálogo e baixa a arte dos títulos do índice de metadados';

    public function handle(GameArtworkFetcher $artwork): int
    {
        $rows = DB::table('torrent_metadata_index')
            ->select('title_id', 'name', 'description', 'publisher', 'intro')
            ->orderBy('title_id')
            ->get()
            ->unique('title_id')
            ->values();

        if (($limit = (int) $this->option('limit')) > 0) {
            $rows = $rows->take($limit);
        }

        $this->info($rows->count() . ' título(s) no índice.');
        if ($this->option('dry-run')) {
            foreach ($rows->take(15) as $r) {
                $this->line("  ~ {$r->title_id}  {$r->name}");
            }

            return self::SUCCESS;
        }

        $stats = ['criado' => 0, 'atualizado' => 0, 'inalterado' => 0, 'arte' => 0, 'sem_arte' => 0];
        $bar = $this->output->createProgressBar($rows->count());
        $bar->start();

        foreach ($rows as $r) {
            $tid = strtoupper(trim((string) $r->title_id));
            $name = trim((string) ($r->name ?? ''));

            $game = Game::whereRaw('UPPER(TRIM(titleid)) = ?', [$tid])->first();

            if ($game === null) {
                Game::create([
                    'user_id' => 4809,
                    'titleid' => $tid,
                    'title' => Str::limit($name !== '' ? $name : $tid, 250, ''),
                    'console' => 'Switch',
                    'storage_provider' => 'b2',
                    'image' => "site/images/{$tid}_icon.jpg",
                    'banner' => "site/images/{$tid}.jpg",
                    'shared' => 0,
                    'status' => 'active',
                    // Inativo: sem torrent não há download. Quem publica é o
                    // TorrentCatalogPublisher, quando o .torrent chegar.
                    'is_active' => 0,
                ]);
                $stats['criado']++;
            } else {
                // Não sobrescreve título curado; só preenche o que está vazio.
                $mudou = false;
                if (blank($game->title) && $name !== '') {
                    $game->title = Str::limit($name, 250, '');
                    $mudou = true;
                }
                if (blank($game->image)) {
                    $game->image = "site/images/{$tid}_icon.jpg";
                    $mudou = true;
                }
                if (blank($game->banner)) {
                    $game->banner = "site/images/{$tid}.jpg";
                    $mudou = true;
                }
                if ($mudou) {
                    $game->save();
                    $stats['atualizado']++;
                } else {
                    $stats['inalterado']++;
                }
            }

            if (!$this->option('skip-artwork')) {
                $got = $artwork->ensureArtwork($tid, (bool) $this->option('force-artwork'));
                if ($got['icon'] || $got['banner']) {
                    $stats['arte']++;
                } else {
                    $stats['sem_arte']++;
                }
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        CatalogCacheVersion::bump();

        foreach ($stats as $k => $v) {
            $this->line(sprintf('  %-12s %d', $k, $v));
        }
        $this->newLine();
        $this->info('Catálogo preparado. As linhas seguem INATIVAS até existir torrent.');

        return self::SUCCESS;
    }
}
