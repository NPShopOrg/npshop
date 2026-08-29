<?php

namespace App\Services\Torrent;

use App\Models\GameTorrent;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * ÚLTIMO RECURSO: identifica um torrent lendo o CONTEÚDO, quando nem o nome do arquivo
 * nem o índice nem a titledb resolveram. Baixa só o COMEÇO/FIM do maior pacote via
 * qBittorrent (header PFS0 + .tik/.cnmt), roda o NspTitleProbe e devolve o title-ID.
 *
 * ⚠️ Best-effort por natureza:
 *  - Depende de algum PEER servir a VPS. A memória registra que peers de datacenter
 *    frequentemente não entregam dado — então isto FALHA silenciosamente e volta null.
 *  - Precisa que o container ENXERGUE o diretório de download do qBittorrent
 *    (config services.qbit.download_path, montado read-only). Sem isso, retorna null
 *    com log claro — não quebra o import.
 *
 * Por isso NÃO roda inline no import (que tem de ser rápido): é um passo assíncrono,
 * disparado por comando/cron sobre os torrents que sobraram sem identidade.
 */
class TorrentContentProber
{
    /** Quanto esperar as peças de começo/fim chegarem antes de desistir. */
    private const POLL_SECONDS = 90;

    private const POLL_INTERVAL = 3;

    public function __construct(
        private readonly QbitClient $qbit,
        private readonly NspTitleProbe $probe,
        private readonly SwitchFilenameParser $names,
    ) {
    }

    /**
     * Identifica TODOS os arquivos instaláveis do torrent (base + update + DLC), não só
     * o maior. Cada NSP tem seu próprio .tik/.cnmt; o head/tail-piece do qBittorrent
     * baixa começo+fim de CADA arquivo selecionado, então dá pra ler a identidade de
     * todos sem baixar as bases inteiras. Devolve uma LISTA (vazia = nada identificado).
     *
     * @return array<int,array{title_id:string, base_title_id:string, type:string, via:string, file_index:int, path:string}>
     */
    public function probe(GameTorrent $torrent): array
    {
        // Mesmo diretório que o TorrentCompletedJob usa para ler o que o qBittorrent
        // baixou (host-side: /home/qbittorrent/Downloads). O probe roda no HOST, onde o
        // qBittorrent, o php artisan e os arquivos vivem — não dentro do container do app.
        // NÃO exigimos que o dir já exista: o qBittorrent o cria ao adicionar o torrent.
        $base = rtrim((string) config('services.torrent.download_path', ''), '/');
        if ($base === '') {
            Log::info('torrent_probe_skipped_no_download_path', ['torrent_id' => $torrent->id]);

            return [];
        }

        $torrentPath = $this->materializeTorrent($torrent);
        if ($torrentPath === null) {
            return [];
        }

        $hash = strtolower((string) $torrent->info_hash);
        $added = false;

        try {
            // addTorrentFile pode falhar por já estar no qBittorrent (retry, ou um
            // download em andamento). Nesse caso NÃO abortamos — seguimos e, no fim, só
            // limpamos o que NÓS adicionamos (não apagamos download pré-existente).
            // Usa torrentInfo (torrents/info devolve 200 vazio p/ hash ausente) e NÃO
            // getTorrentFiles (torrents/files dá 404 e o cliente lança — quebraria o cold start).
            $already = is_array($this->qbit->torrentInfo($hash));
            if (!$already) {
                if (!$this->qbit->addTorrentFile($torrentPath)) {
                    return [];
                }
                $added = true;
            }

            $files = $this->waitForFiles($hash);
            if ($files === []) {
                return [];
            }

            // TODOS os arquivos instaláveis (base + update + DLC), não só o maior. Cada um
            // tem .tik/.cnmt próprios; o head/tail-piece baixa começo+fim de CADA um. O que
            // não é jogo (NFO, txt) fica prio 0.
            $gameFiles = array_values(array_filter(
                $files,
                fn ($f) => $this->names->isGameFile((string) ($f['name'] ?? ''))
            ));
            if ($gameFiles === []) {
                return [];
            }

            $gameIdx = array_map(fn ($f) => (int) ($f['index'] ?? -1), $gameFiles);
            $nonGame = array_values(array_filter(
                array_map(fn ($f) => (int) ($f['index'] ?? -1), $files),
                fn ($i) => $i >= 0 && !in_array($i, $gameIdx, true)
            ));
            if ($nonGame !== []) {
                $this->qbit->setFilePriorities($hash, $nonGame, 0);
            }
            $this->qbit->setFilePriorities($hash, array_values(array_filter($gameIdx, fn ($i) => $i >= 0)), 7);
            $this->qbit->enableHeadTailPriority($hash);

            // Sonda cada arquivo de jogo; junta os identificados. O primeiro poll dá tempo
            // das peças de começo/fim de TODOS chegarem (todos estão prio 7 + head/tail),
            // então os seguintes tendem a resolver rápido. Dedup por title-ID.
            $results = [];
            $seenTid = [];
            foreach ($gameFiles as $gf) {
                $idx = (int) ($gf['index'] ?? -1);
                if ($idx < 0) {
                    continue;
                }
                $diskPath = $this->resolveDiskPath($base, $hash, (string) $gf['name']);
                if ($diskPath === null) {
                    Log::info('torrent_probe_file_not_visible', ['torrent_id' => $torrent->id, 'name' => $gf['name']]);
                    continue;
                }
                $r = $this->pollAndProbe($diskPath);
                if ($r === null) {
                    continue;
                }
                $tid = strtoupper((string) $r['title_id']);
                if (isset($seenTid[$tid])) {
                    continue;
                }
                $seenTid[$tid] = true;
                $results[] = array_merge($r, [
                    'file_index' => $idx,
                    'path' => (string) $gf['name'],
                ]);
            }

            return $results;
        } catch (\Throwable $e) {
            Log::warning('torrent_probe_failed', ['torrent_id' => $torrent->id, 'error' => $e->getMessage()]);

            return [];
        } finally {
            // Sempre limpa: não deixamos lixo (nem os bytes baixados) ocupando o host.
            if ($added) {
                $this->qbit->delete($hash, true);
            }
        }
    }

    /** Garante um caminho de arquivo .torrent que o QbitClient::addTorrentFile aceita. */
    private function materializeTorrent(GameTorrent $torrent): ?string
    {
        $rel = (string) $torrent->torrent_path;
        if ($rel === '' || !Storage::disk('local')->exists($rel)) {
            return null;
        }

        return Storage::disk('local')->path($rel);
    }

    /** @return array<int,array<string,mixed>> */
    private function waitForFiles(string $hash): array
    {
        $deadline = time() + 30;
        do {
            $files = $this->qbit->getTorrentFiles($hash);
            if ($files !== []) {
                return $files;
            }
            sleep(self::POLL_INTERVAL);
        } while (time() < $deadline);

        return [];
    }

    /** Resolve o caminho em disco do arquivo, tolerando layout flat ou em subpasta. */
    private function resolveDiskPath(string $base, string $hash, string $fileName): ?string
    {
        // qBittorrent salva tipicamente <base>/<torrent_name>/<file> ou <base>/<file>.
        $candidates = [
            $base . '/' . $fileName,
            $base . '/' . ltrim($fileName, '/'),
        ];
        // Espera o arquivo (sparse) aparecer.
        $deadline = time() + 30;
        do {
            foreach ($candidates as $c) {
                if (is_file($c)) {
                    return $c;
                }
            }
            sleep(self::POLL_INTERVAL);
        } while (time() < $deadline);

        return null;
    }

    /**
     * Tenta o probe repetidamente: o arquivo é sparse e as peças de começo/fim chegam
     * ao longo do tempo. O próprio NspTitleProbe valida (PFS0 + title-ID), então uma
     * leitura prematura só falha e a gente tenta de novo.
     *
     * @return array{title_id:string,base_title_id:string,type:string,via:string}|null
     */
    private function pollAndProbe(string $diskPath): ?array
    {
        $reader = static function (int $offset, int $len) use ($diskPath): ?string {
            $fh = @fopen($diskPath, 'rb');
            if ($fh === false) {
                return null;
            }
            try {
                if (@fseek($fh, $offset) !== 0) {
                    return null;
                }
                $buf = @fread($fh, $len);

                return $buf === false ? null : $buf;
            } finally {
                @fclose($fh);
            }
        };

        $deadline = time() + self::POLL_SECONDS;
        do {
            $r = $this->probe->probe($reader);
            if ($r !== null) {
                return $r;
            }
            sleep(self::POLL_INTERVAL);
        } while (time() < $deadline);

        return null;
    }
}
