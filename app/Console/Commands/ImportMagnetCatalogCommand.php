<?php

namespace App\Console\Commands;

use App\Models\GameTorrent;
use App\Services\Torrent\GameTorrentImporter;
use App\Services\Torrent\QbitClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Converte uma lista de magnets em torrents publicados no catálogo.
 *
 * Magnet sozinho não serve ao console: sem a lista de arquivos não há como saber
 * qual .nsz instalar nem extrair o title-ID. Quem resolve isso é o qBittorrent
 * aqui na VPS, em modo `stopCondition=MetadataReceived` — ele busca só o metainfo
 * e para, sem baixar um byte de conteúdo. Daí exportamos o .torrent e seguimos o
 * mesmo caminho de um upload manual.
 *
 * Assim o NRO não precisa de DHT nem de BEP 9: recebe .torrent pronto.
 *
 * Formato esperado do JSON: lista de objetos com pelo menos `magnet`, e
 * opcionalmente `title`, `size`, `url` (usados só para log).
 */
class ImportMagnetCatalogCommand extends Command
{
    protected $signature = 'nps:import-magnets
        {file : caminho do JSON com a lista de magnets}
        {--limit=0 : processa no maximo N entradas (0 = todas)}
        {--batch=40 : quantos magnets resolver em paralelo no qBittorrent}
        {--timeout=600 : segundos que um magnet pode ficar tentando antes de desistir}
        {--keep-unmatched : publica mesmo quando nenhum arquivo casar com title-ID}
        {--dry-run : so mostra o que faria}';

    protected $description = 'Resolve magnets via qBittorrent (metadata-only) e publica no catálogo de torrents';

    public function handle(QbitClient $qbit, GameTorrentImporter $importer): int
    {
        $path = (string) $this->argument('file');
        if (!is_file($path)) {
            $this->error("Arquivo nao encontrado: {$path}");
            return self::FAILURE;
        }

        $rows = json_decode((string) file_get_contents($path), true);
        if (!is_array($rows)) {
            $this->error('JSON invalido (esperava uma lista).');
            return self::FAILURE;
        }

        $limit = (int) $this->option('limit');
        $timeout = max(15, (int) $this->option('timeout'));
        $dry = (bool) $this->option('dry-run');

        $stats = ['total' => 0, 'ja_tinha' => 0, 'sem_magnet' => 0, 'sem_metadata' => 0,
                  'publicado' => 0, 'sem_titleid' => 0, 'erro' => 0];

        // Fila de trabalho: so o que tem magnet e ainda nao esta no catalogo.
        $pending = [];
        foreach ($rows as $row) {
            $magnet = is_array($row) ? trim((string) ($row['magnet'] ?? '')) : '';
            if ($magnet === '') {
                $stats['sem_magnet']++;
                continue;
            }
            $hash = $this->infoHashFromMagnet($magnet);
            if ($hash === null) {
                $stats['erro']++;
                continue;
            }
            if (GameTorrent::where('info_hash', $hash)->exists()) {
                $stats['ja_tinha']++;
                continue;
            }
            $pending[] = [
                'hash' => $hash,
                'magnet' => $magnet,
                'title' => is_array($row) ? trim((string) ($row['title'] ?? '')) : '',
            ];
            if ($limit > 0 && count($pending) >= $limit) {
                break;
            }
        }

        $this->info(count($pending) . ' magnet(s) a resolver.');
        if ($dry) {
            foreach (array_slice($pending, 0, 20) as $p) {
                $this->line('  ~ ' . mb_strimwidth($p['title'] ?: $p['hash'], 0, 58, '…'));
            }
            return self::SUCCESS;
        }

        // Resolve em LOTE: esperar magnet por magnet daria dias, porque o custo e
        // quase todo espera de rede. O qBittorrent aguenta dezenas em metaDL ao
        // mesmo tempo, entao mantemos a janela cheia e colhemos quem fica pronto.
        $batchSize = max(1, (int) $this->option('batch'));
        $inFlight = [];   // hash => ['added' => ts, 'title' => ...]
        $queue = $pending;

        while ($queue !== [] || $inFlight !== []) {
            // 1. completa a janela
            while (count($inFlight) < $batchSize && $queue !== []) {
                $item = array_shift($queue);
                try {
                    if ($qbit->addMagnetMetadataOnly($item['magnet'])) {
                        $inFlight[$item['hash']] = ['added' => time(), 'title' => $item['title']];
                    } else {
                        $stats['erro']++;
                    }
                } catch (\Throwable $e) {
                    $stats['erro']++;
                }
            }

            if ($inFlight === []) {
                break;
            }

            sleep(5);

            // 2. colhe quem ja tem metadata e descarta quem estourou o tempo
            foreach ($inFlight as $hash => $meta) {
                $raw = null;
                try {
                    $raw = $qbit->exportTorrent($hash);
                } catch (\Throwable) {
                }

                $short = mb_strimwidth($meta['title'] ?: $hash, 0, 54, '…');

                if ($raw !== null && strlen($raw) > 100) {
                    $stats['total']++;
                    try {
                        $result = $importer->importFromFile($raw, null, true);
                        $matched = (int) $result['matched'];
                        if ($matched === 0 && !$this->option('keep-unmatched')) {
                            $result['torrent']->delete();
                            $stats['sem_titleid']++;
                            $this->line("  <fg=yellow>-</> {$short} (sem title-ID)");
                        } else {
                            $stats['publicado']++;
                            $this->line("  <fg=green>+</> {$short} ({$matched} arquivo(s))");
                        }
                    } catch (\Throwable $e) {
                        $stats['erro']++;
                        $this->line("  <fg=red>x</> {$short}: " . mb_strimwidth($e->getMessage(), 0, 60, '…'));
                    }
                } elseif ((time() - $meta['added']) < $timeout) {
                    continue;   // ainda dentro do prazo: segue tentando
                } else {
                    $stats['total']++;
                    $stats['sem_metadata']++;
                }

                unset($inFlight[$hash]);
                try {
                    $qbit->delete($hash, true);
                } catch (\Throwable) {
                }
            }
        }

        $this->newLine();
        $this->info('Resumo:');
        foreach ($stats as $k => $v) {
            $this->line(sprintf('  %-14s %d', $k, $v));
        }

        return self::SUCCESS;
    }

    /**
     * Adiciona o magnet em modo metadata-only e espera o metainfo chegar.
     * Devolve os bytes do .torrent, ou null se estourou o tempo.
     */
    private function resolveMagnet(QbitClient $qbit, string $magnet, string $hash, int $timeoutSec): ?string
    {
        if (!$qbit->addMagnetMetadataOnly($magnet)) {
            return null;
        }

        $deadline = time() + $timeoutSec;
        while (time() < $deadline) {
            // O export só devolve bencode válido depois que a metadata chegou;
            // é o sinal mais direto de "pronto", sem depender de campo de status.
            $raw = $qbit->exportTorrent($hash);
            if ($raw !== null && strlen($raw) > 100) {
                return $raw;
            }
            sleep(2);
        }

        return null;
    }

    private function infoHashFromMagnet(string $magnet): ?string
    {
        if (preg_match('/xt=urn:btih:([0-9A-Fa-f]{40})/', $magnet, $m)) {
            return strtolower($m[1]);
        }
        return null;
    }
}
