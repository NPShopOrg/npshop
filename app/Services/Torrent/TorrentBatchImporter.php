<?php

namespace App\Services\Torrent;

use App\Models\GameTorrent;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use ZipArchive;

/**
 * Importa um lote de torrents: um `.torrent` solto ou um `.zip` cheio deles.
 *
 * Cada torrent é processado de forma INDEPENDENTE — um arquivo corrompido ou
 * duplicado não derruba o lote, vira uma linha de erro no relatório. Enviar 300
 * torrents e perder tudo no de número 12 seria inutilizável.
 */
class TorrentBatchImporter
{
    /** Teto de entradas do zip: evita zip-bomb ocupando o worker por horas. */
    private const MAX_ENTRIES = 2000;

    /** Teto por .torrent de dentro do zip. Metainfo real não passa disso. */
    private const MAX_TORRENT_BYTES = 20 * 1024 * 1024;

    public function __construct(
        private readonly GameTorrentImporter $importer,
        private readonly TorrentCatalogPublisher $publisher,
    ) {
    }

    /**
     * @return array<int, array{name:string, status:string, message:string,
     *                          torrent_id:?int, matched:int, games:int, updates:int, dlcs:int}>
     */
    public function importUpload(string $path, string $originalName, ?int $userId, bool $publish, ?int $maxEntries = null): array
    {
        if ($this->looksLikeZip($path)) {
            return $this->importZip($path, $userId, $publish, $maxEntries);
        }

        $raw = (string) file_get_contents($path);

        return [$this->importOne($originalName, $raw, $userId, $publish)];
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    private function importZip(string $path, ?int $userId, bool $publish, ?int $maxEntries = null): array
    {
        // O envio da comunidade passa um teto menor que o do admin: um zip de 2000
        // torrents vindo de fora prende o worker por muito tempo e nao ha motivo
        // legitimo para um envio unico ser tao grande.
        $limit = $maxEntries !== null ? max(1, min($maxEntries, self::MAX_ENTRIES)) : self::MAX_ENTRIES;

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Não consegui abrir o .zip.');
        }

        $results = [];
        $seen = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            if ($seen >= $limit) {
                $results[] = $this->row('(lote truncado)', 'aviso',
                    'Parei em ' . $limit . ' torrents. Envie o resto em outro zip.');
                break;
            }

            $stat = $zip->statIndex($i);
            if ($stat === false) {
                continue;
            }

            $name = (string) $stat['name'];
            // Diretórios e lixo de empacotador (__MACOSX, .DS_Store) fora.
            if (str_ends_with($name, '/') || str_contains($name, '__MACOSX') || basename($name) === '.DS_Store') {
                continue;
            }
            if (!str_ends_with(strtolower($name), '.torrent')) {
                continue;
            }
            $seen++;

            if ((int) $stat['size'] > self::MAX_TORRENT_BYTES) {
                $results[] = $this->row(basename($name), 'erro', 'Arquivo grande demais para ser um .torrent.');
                continue;
            }

            $raw = $zip->getFromIndex($i);
            if ($raw === false || $raw === '') {
                $results[] = $this->row(basename($name), 'erro', 'Não consegui ler do zip.');
                continue;
            }

            $results[] = $this->importOne(basename($name), $raw, $userId, $publish);
        }

        $zip->close();

        if ($results === []) {
            throw new RuntimeException('O .zip não tem nenhum arquivo .torrent dentro.');
        }

        return $results;
    }

    /** @return array<string,mixed> */
    private function importOne(string $name, string $raw, ?int $userId, bool $publish): array
    {
        try {
            $result = $this->importer->importFromFile($raw, $userId, $publish);
            /** @var GameTorrent $torrent */
            $torrent = $result['torrent'];

            $matched = (int) $result['matched'];
            if ($matched === 0) {
                // Sem nenhum arquivo com title-ID: nome, índice e titledb não resolveram.
                // Se o probe de conteúdo (último recurso) estiver ligado, GUARDAMOS o
                // torrent sem publicar para o nps:torrent-probe tentar ler o CNMT depois
                // — é lento e best-effort, não pode segurar o import. Senão, some como antes.
                if ((bool) config('services.qbit.probe_enabled')
                    && config('services.torrent.download_path')
                    && $torrent->torrent_path) {
                    return $this->row($name, 'aguardando',
                        'Sem title-ID no nome/índice/titledb — enfileirado para probe de conteúdo.',
                        $torrent->id);
                }

                // Publicar isso só criaria entrada morta no catálogo.
                $torrent->delete();

                return $this->row($name, 'ignorado',
                    'Nenhum arquivo com title-ID reconhecível (' . (int) $result['skipped'] . ' ignorado(s)).');
            }

            $pub = $this->publisher->publish($torrent, $userId);

            $msg = sprintf(
                '%d arquivo(s): %d base, %d update(s), %d DLC(s).',
                $matched, $pub['games'], $pub['updates'], $pub['dlcs']
            );
            if ($pub['artwork'] > 0) {
                $msg .= ' Capa baixada.';
            }
            if ($result['unmatched'] !== []) {
                $msg .= ' Sem title-ID: ' . implode(', ', array_slice($result['unmatched'], 0, 2))
                    . (count($result['unmatched']) > 2 ? ' e outros' : '') . '.';
            }

            return $this->row($torrent->name ?: $name, 'ok', $msg, $torrent->id, $matched,
                $pub['games'], $pub['updates'], $pub['dlcs']);
        } catch (\Throwable $e) {
            Log::warning('torrent_batch_import_failed', ['name' => $name, 'error' => $e->getMessage()]);

            return $this->row($name, 'erro', $e->getMessage());
        }
    }

    /** @return array<string,mixed> */
    private function row(
        string $name,
        string $status,
        string $message,
        ?int $torrentId = null,
        int $matched = 0,
        int $games = 0,
        int $updates = 0,
        int $dlcs = 0
    ): array {
        return [
            'name' => $name,
            'status' => $status,
            'message' => $message,
            'torrent_id' => $torrentId,
            'matched' => $matched,
            'games' => $games,
            'updates' => $updates,
            'dlcs' => $dlcs,
        ];
    }

    /** Assinatura local do PK zip — não confia na extensão enviada. */
    private function looksLikeZip(string $path): bool
    {
        $fh = @fopen($path, 'rb');
        if ($fh === false) {
            return false;
        }
        $magic = (string) fread($fh, 4);
        fclose($fh);

        return str_starts_with($magic, "PK\x03\x04")
            || str_starts_with($magic, "PK\x05\x06")
            || str_starts_with($magic, "PK\x07\x08");
    }
}
