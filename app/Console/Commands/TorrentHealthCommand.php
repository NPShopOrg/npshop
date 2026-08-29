<?php

namespace App\Console\Commands;

use App\Models\GameTorrent;
use App\Services\Torrent\TorrentHealthChecker;
use Illuminate\Console\Command;

/**
 * Atualiza a saúde dos torrents publicados.
 *
 * Cada torrent leva dezenas de segundos (announce em vários trackers + sondagem
 * de peers), então isto é trabalho de fila/cron, nunca de request web.
 */
class TorrentHealthCommand extends Command
{
    protected $signature = 'nps:torrent-health
        {--id=* : só estes torrents}
        {--limit=0 : no máximo N torrents (0 = todos)}
        {--stale=6 : pula quem foi checado nas últimas N horas (0 = checa todos)}
        {--only-published : ignora os despublicados}
        {--shards=1 : divide o catálogo em N fatias disjuntas (para rodar em paralelo)}
        {--shard=0 : qual fatia esta execução processa (0..shards-1)}';

    protected $description = 'Mede seeds/peers dos torrents do catálogo e grava o resultado';

    public function handle(TorrentHealthChecker $checker): int
    {
        $q = GameTorrent::query();

        if ($ids = array_filter((array) $this->option('id'))) {
            $q->whereIn('id', $ids);
        }
        if ($this->option('only-published')) {
            $q->where('is_active', true)->whereNotNull('published_at');
        }
        if (($stale = (int) $this->option('stale')) > 0) {
            $q->where(function ($w) use ($stale) {
                $w->whereNull('health_checked_at')
                  ->orWhere('health_checked_at', '<', now()->subHours($stale));
            });
        }

        // Sharding por resto de divisão do id: fatias DISJUNTAS e estáveis, então
        // N processos podem rodar juntos sem combinar nada entre si nem checar o
        // mesmo torrent duas vezes. O custo aqui é quase todo espera de rede
        // (announce + handshake), então paralelizar escala quase linear.
        $shards = max(1, (int) $this->option('shards'));
        if ($shards > 1) {
            $shard = (int) $this->option('shard');
            if ($shard < 0 || $shard >= $shards) {
                $this->error("--shard deve estar entre 0 e " . ($shards - 1));

                return self::FAILURE;
            }
            $q->whereRaw('MOD(id, ?) = ?', [$shards, $shard]);
        }

        // Mais antigo primeiro: com --limit, a fila gira sozinha entre execuções.
        $q->orderByRaw('health_checked_at IS NOT NULL, health_checked_at ASC');

        if (($limit = (int) $this->option('limit')) > 0) {
            $q->limit($limit);
        }

        $torrents = $q->get();
        if ($torrents->isEmpty()) {
            $this->info('Nada a checar.');

            return self::SUCCESS;
        }

        $this->info($torrents->count() . ' torrent(s) a checar...');
        $mortos = 0;

        foreach ($torrents as $t) {
            try {
                $r = $checker->checkAndStore($t);
            } catch (\Throwable $e) {
                $this->line('  <fg=red>x</> ' . mb_strimwidth($t->name, 0, 45, '…') . ': ' . $e->getMessage());
                continue;
            }

            $vivo = $r['peers_connectable'] > 0;
            if (!$vivo) {
                $mortos++;
            }

            $this->line(sprintf(
                '  %s %-45s fontes=%d/%d  seeds=%d  %s',
                $vivo ? '<fg=green>+</>' : '<fg=yellow>-</>',
                mb_strimwidth($t->name, 0, 44, '…'),
                $r['peers_connectable'],
                $r['peers_known'],
                $r['seeders'],
                $r['note']
            ));
        }

        $this->newLine();
        $this->info(sprintf('%d checado(s), %d sem nenhuma fonte alcançável.', $torrents->count(), $mortos));

        return self::SUCCESS;
    }
}
