<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Models\GameTorrent;
use App\Models\GameTorrentFile;
use App\Services\Torrent\TorrentCatalogPublisher;
use App\Services\Torrent\TorrentContentProber;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Último recurso de identificação: processa os torrents que o import GUARDOU sem
 * title-ID (nome/índice/titledb não resolveram) baixando só o começo/fim do maior
 * pacote e lendo o CNMT. Ver TorrentContentProber e NspTitleProbe.
 *
 *   php artisan nps:torrent-probe            # todos os pendentes
 *   php artisan nps:torrent-probe --id=123   # um específico
 *   php artisan nps:torrent-probe --purge     # apaga os que o probe não conseguiu
 */
class TorrentProbeCommand extends Command
{
    protected $signature = 'nps:torrent-probe
        {--id= : Sonda apenas este GameTorrent}
        {--limit=25 : Máximo de torrents por execução}
        {--purge : Apaga os torrents cujo probe falhou (em vez de deixá-los pendentes)}';

    protected $description = 'Identifica torrents sem title-ID lendo o conteúdo (baixa só o CNMT via qBittorrent).';

    public function handle(TorrentContentProber $prober, TorrentCatalogPublisher $publisher): int
    {
        if (!(bool) config('services.qbit.probe_enabled')) {
            $this->warn('Probe de conteúdo desligado (QBIT_PROBE_ENABLED=0). Nada a fazer.');

            return self::SUCCESS;
        }

        $pending = $this->pending();
        if ($pending->isEmpty()) {
            $this->info('Nenhum torrent pendente de probe.');

            return self::SUCCESS;
        }

        $ok = 0;
        $fail = 0;
        foreach ($pending as $torrent) {
            $this->line("→ probe {$torrent->info_hash} ({$torrent->name})");
            $results = $prober->probe($torrent);

            if ($results === []) {
                $fail++;
                if ($this->option('purge')) {
                    $torrent->delete();
                    $this->warn('  falhou — removido (--purge).');
                } else {
                    $this->warn('  falhou — deixado pendente para nova tentativa.');
                }
                continue;
            }

            foreach ($results as $r) {
                $this->adopt($torrent, $r);
                $this->info("  ✓ {$r['title_id']} ({$r['type']}, via {$r['via']}) — {$r['path']}");
            }
            $publisher->publish($torrent, $torrent->created_by);
            $ok++;
            $this->info('  publicado (' . count($results) . ' arquivo(s) identificado(s)).');
        }

        $this->info("Fim: identificados={$ok} falharam={$fail}.");

        return self::SUCCESS;
    }

    /** Torrents guardados pelo import sem nenhum arquivo casado. */
    private function pending()
    {
        $q = GameTorrent::query()
            ->whereNull('published_at')
            ->whereNotNull('torrent_path')
            ->whereDoesntHave('files')
            ->orderBy('id');

        if ($this->option('id')) {
            $q->where('id', (int) $this->option('id'));
        }

        return $q->limit((int) $this->option('limit'))->get();
    }

    /** @param array{title_id:string,base_title_id:string,type:string,file_index:int,path:string} $r */
    private function adopt(GameTorrent $torrent, array $r): void
    {
        $tid = strtoupper($r['title_id']);
        $base = strtoupper($r['base_title_id']);
        $kind = match (true) {
            str_contains($r['type'], 'patch') => 'update',
            str_contains($r['type'], 'addon'), str_contains($r['type'], 'dlc') => 'dlc',
            default => 'base',
        };

        GameTorrentFile::updateOrCreate(
            [
                'game_torrent_id' => $torrent->id,
                'file_index' => (int) $r['file_index'],
            ],
            [
                'path' => Str::limit((string) $r['path'], 1000, ''),
                'size_bytes' => 0,
                'game_id' => Game::query()->whereRaw('UPPER(TRIM(titleid)) = ?', [$base])->value('id'),
                'title_id' => $tid,
                'base_title_id' => $base,
                'kind' => $kind,
                'version' => null,
                'package_format' => strtolower(pathinfo((string) $r['path'], PATHINFO_EXTENSION)) ?: 'nsp',
                'is_active' => true,
            ]
        );
    }
}
