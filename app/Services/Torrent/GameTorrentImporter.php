<?php

namespace App\Services\Torrent;

use App\Models\Game;
use App\Models\GameTorrent;
use App\Models\GameTorrentFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Transforma um .torrent em entrada de catálogo: cria o GameTorrent e uma linha
 * GameTorrentFile para cada arquivo INSTALÁVEL de dentro dele, já casado com o
 * título correspondente do catálogo.
 *
 * Arquivos que não são pacote instalável (readme, capas, NFO) não viram linha —
 * o console só recebe o que sabe instalar. O `file_index` preservado é o índice
 * real do arquivo no metainfo, que é o que o cliente usa para priorizar peças.
 */
class GameTorrentImporter
{
    public function __construct(
        private readonly TorrentMetaParser $meta,
        private readonly SwitchFilenameParser $names,
    ) {
    }

    /**
     * @param  string  $raw  conteúdo bruto do arquivo .torrent
     * @return array{torrent: GameTorrent, matched: int, skipped: int, unmatched: array<int,string>}
     */
    public function importFromFile(string $raw, ?int $userId = null, bool $publish = true): array
    {
        $parsed = $this->meta->parse($raw);

        if (GameTorrent::where('info_hash', $parsed['info_hash'])->exists()) {
            throw new RuntimeException('Este torrent já está no catálogo (infohash duplicado).');
        }

        // Guarda o .torrent: com ele o console começa a baixar sem depender de
        // DHT para buscar metadata, o que encurta bastante o tempo até a 1ª peça.
        $path = 'game-torrents/' . $parsed['info_hash'] . '.torrent';
        Storage::disk('local')->put($path, $raw);

        try {
            return $this->persist($parsed, $path, $userId, $publish);
        } catch (\Throwable $e) {
            // A escrita em disco não participa da transação: se o banco reverter,
            // o .torrent ficaria órfão em storage. Limpa antes de propagar.
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    /**
     * @param  array{info_hash:string, name:string, piece_length:?int, total_bytes:int, files:array, trackers:array}  $parsed
     * @return array{torrent: GameTorrent, matched: int, skipped: int, unmatched: array<int,string>}
     */
    private function persist(array $parsed, string $path, ?int $userId, bool $publish): array
    {
        return DB::transaction(function () use ($parsed, $path, $userId, $publish) {
            $torrent = GameTorrent::create([
                'info_hash' => $parsed['info_hash'],
                'name' => Str::limit($parsed['name'], 500, ''),
                'torrent_path' => $path,
                'torrent_disk' => 'local',
                'trackers' => $parsed['trackers'],
                'total_bytes' => $parsed['total_bytes'],
                'file_count' => count($parsed['files']),
                'piece_length' => $parsed['piece_length'],
                'is_active' => true,
                'published_at' => $publish ? now() : null,
                'created_by' => $userId,
            ]);

            $matched = 0;
            $skipped = 0;
            $unmatched = [];

            foreach ($parsed['files'] as $file) {
                if (!$this->names->isGameFile($file['path'])) {
                    $skipped++;
                    continue;
                }

                $info = $this->names->parse($file['path']);
                if ($info === null) {
                    // É um .nsp/.nsz, mas sem title-ID no nome: não dá para publicar
                    // com segurança (o console instalaria conteúdo não identificado).
                    $unmatched[] = basename($file['path']);
                    continue;
                }

                GameTorrentFile::create([
                    'game_torrent_id' => $torrent->id,
                    'file_index' => $file['index'],
                    'path' => Str::limit($file['path'], 1000, ''),
                    'size_bytes' => $file['size'],
                    'game_id' => $this->resolveGameId($info['base_titleid']),
                    'title_id' => $info['self_titleid'],
                    'base_title_id' => $info['base_titleid'],
                    'kind' => $info['type'],
                    'version' => $info['version_int'] !== null ? (string) $info['version_int'] : null,
                    'package_format' => strtolower(pathinfo($file['path'], PATHINFO_EXTENSION)),
                    'is_active' => true,
                ]);

                $matched++;
            }

            // Nenhum arquivo se identificou pelo nome? O índice de metadados sabe o
            // title-ID deste infohash — é dedução já feita na origem, a partir do
            // conteúdo. Sem isto, todo release cujo .nsz é só o nome do jogo ficaria
            // de fora do catálogo mesmo tendo metadados disponíveis.
            if ($matched === 0) {
                $matched = $this->adoptTitleIdFromIndex($torrent, $parsed['files']);
                if ($matched > 0) {
                    $unmatched = [];
                }
            }

            // Ainda sem identificação? O arquivo é um .nsp/.nsz válido mas com nome
            // "sujo" (ex.: "1-2-Switch.nsp", sem o [titleid][version]). O ideal seria
            // abrir o pacote e ler o CNMT, mas os bytes só existem depois do download —
            // no import só temos o metainfo. Então resolvemos pelo NOME contra a titledb
            // (match normalizado EXATO, sem chute), que é a mesma identidade que um probe
            // de conteúdo devolveria para a base. Update/DLC continuam dependendo do nome.
            if ($matched === 0) {
                $matched = $this->adoptTitleIdFromName($torrent, $parsed['files']);
                if ($matched > 0) {
                    $unmatched = [];
                }
            }

            return [
                'torrent' => $torrent->fresh('files'),
                'matched' => $matched,
                'skipped' => $skipped,
                'unmatched' => $unmatched,
            ];
        });
    }

    /**
     * Magnet não traz a lista de arquivos — ela só existe depois do fetch de
     * metadata (BEP 9). Cadastramos o torrent para o console já poder resolvê-lo,
     * mas sem mapa de arquivos ele fica fora do catálogo até alguém enviar o
     * .torrent ou até resolvermos a metadata.
     *
     * @return array{torrent: GameTorrent, matched: int, skipped: int, unmatched: array<int,string>}
     */
    public function importFromMagnet(string $magnet, ?int $userId = null): array
    {
        $hash = $this->infoHashFromMagnet($magnet);
        if ($hash === null) {
            throw new RuntimeException('Magnet inválido: não foi possível extrair o infohash.');
        }

        if (GameTorrent::where('info_hash', $hash)->exists()) {
            throw new RuntimeException('Este torrent já está no catálogo (infohash duplicado).');
        }

        $torrent = GameTorrent::create([
            'info_hash' => $hash,
            'name' => $this->displayNameFromMagnet($magnet) ?: ('magnet-' . substr($hash, 0, 8)),
            'magnet' => $magnet,
            'trackers' => $this->trackersFromMagnet($magnet),
            'is_active' => true,
            // Sem mapa de arquivos não há o que publicar ainda.
            'published_at' => null,
            'created_by' => $userId,
        ]);

        return ['torrent' => $torrent, 'matched' => 0, 'skipped' => 0, 'unmatched' => []];
    }

    /**
     * Última tentativa: usa o title-ID que o índice associa a este infohash.
     *
     * Aplica ao MAIOR arquivo instalável, que é a mesma heurística usada para
     * montar o índice (`match: file_title_id_largest`). Só serve para a BASE —
     * update e DLC continuam dependendo do nome, porque um title-ID sozinho não
     * distingue qual dos arquivos é qual.
     *
     * @param  array<int,array{index:int,path:string,size:int}>  $files
     */
    private function adoptTitleIdFromIndex(GameTorrent $torrent, array $files): int
    {
        $row = DB::table('torrent_metadata_index')
            ->where('info_hash', strtoupper($torrent->info_hash))
            ->first();

        if ($row === null || !preg_match('/^[0-9A-F]{16}$/', strtoupper((string) $row->title_id))) {
            return 0;
        }

        $candidates = array_values(array_filter(
            $files,
            fn (array $f) => $this->names->isGameFile($f['path'])
        ));
        if ($candidates === []) {
            return 0;
        }

        usort($candidates, fn ($a, $b) => $b['size'] <=> $a['size']);
        $biggest = $candidates[0];
        $tid = strtoupper((string) $row->title_id);

        GameTorrentFile::create([
            'game_torrent_id' => $torrent->id,
            'file_index' => $biggest['index'],
            'path' => Str::limit($biggest['path'], 1000, ''),
            'size_bytes' => $biggest['size'],
            'game_id' => $this->resolveGameId($tid),
            'title_id' => $tid,
            'base_title_id' => $tid,
            'kind' => 'base',
            'version' => null,
            'package_format' => strtolower(pathinfo($biggest['path'], PATHINFO_EXTENSION)),
            'is_active' => true,
        ]);

        return 1;
    }

    /**
     * Fallback por NOME: resolve o title-ID base contra a titledb quando o nome do
     * arquivo não traz o [titleid] mas é reconhecível como jogo (ex.: "1-2-Switch").
     *
     * Regra ANTI-FALSO-POSITIVO: só adota se a normalização do nome bater EXATAMENTE
     * com um único título da titledb. "1 2 switch" casa "1-2-Switch™" e NÃO
     * "Everybody 1-2-Switch!". Aplica ao MAIOR arquivo instalável (a base), igual ao
     * adoptTitleIdFromIndex. Zero adivinhação: ambíguo ou sem match → não publica.
     *
     * @param  array<int,array{index:int,path:string,size:int}>  $files
     */
    private function adoptTitleIdFromName(GameTorrent $torrent, array $files): int
    {
        $candidates = array_values(array_filter(
            $files,
            fn (array $f) => $this->names->isGameFile($f['path'])
        ));
        if ($candidates === []) {
            return 0;
        }

        usort($candidates, fn ($a, $b) => $b['size'] <=> $a['size']);
        $biggest = $candidates[0];

        // Tenta pelo nome do próprio arquivo; se ele não resolver, tenta o nome do
        // torrent (que às vezes é mais limpo que o do arquivo, e vice-versa).
        $tid = $this->titleIdFromName(basename($biggest['path']))
            ?? $this->titleIdFromName((string) $torrent->name);
        if ($tid === null) {
            return 0;
        }

        GameTorrentFile::create([
            'game_torrent_id' => $torrent->id,
            'file_index' => $biggest['index'],
            'path' => Str::limit($biggest['path'], 1000, ''),
            'size_bytes' => $biggest['size'],
            'game_id' => $this->resolveGameId($tid),
            'title_id' => $tid,
            'base_title_id' => $tid,
            'kind' => 'base',
            'version' => null,
            'package_format' => strtolower(pathinfo($biggest['path'], PATHINFO_EXTENSION)),
            'is_active' => true,
        ]);

        return 1;
    }

    /**
     * title-ID BASE de um nome livre, via titledb, com match normalizado EXATO.
     * Devolve null quando não há match ou quando é ambíguo (>1 título distinto).
     */
    private function titleIdFromName(string $rawName): ?string
    {
        $norm = $this->normalizeGameName($rawName);
        if (strlen($norm) < 2) {
            return null;
        }

        // LIKE frouxo só para ESTREITAR o conjunto (%1%2%switch%); a decisão real é
        // a igualdade normalizada em PHP, que ignora pontuação/™/maiúsculas.
        $like = '%' . str_replace(' ', '%', $norm) . '%';
        $rows = DB::table('titledb_entries')
            ->whereRaw('LOWER(title) LIKE ?', [$like])
            ->limit(200)
            ->get(['titleid', 'title']);

        $hits = [];
        foreach ($rows as $r) {
            if ($this->normalizeGameName((string) $r->title) === $norm) {
                $tid = strtoupper(trim((string) $r->titleid));
                if (preg_match('/^[0-9A-F]{16}$/', $tid)) {
                    // Normaliza para a BASE (…000): a titledb às vezes lista a entrada
                    // pela própria titleid, mas o que casamos aqui é sempre a base.
                    $hits[substr_replace($tid, '000', -3)] = true;
                }
            }
        }

        return count($hits) === 1 ? array_key_first($hits) : null;
    }

    /**
     * Normaliza um nome para comparação: tira extensão, [tags]/(tags), símbolos de
     * marca, e reduz tudo a minúsculas com tokens alfanuméricos separados por espaço.
     */
    private function normalizeGameName(string $name): string
    {
        $s = preg_replace('/\.(nsp|nsz|xci|xcz)$/i', '', $name);
        $s = preg_replace('/\[[^\]]*\]|\([^)]*\)/', ' ', (string) $s);
        $s = str_replace(['™', '®', '©'], '', (string) $s);
        $s = strtolower((string) $s);
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s);

        return trim(preg_replace('/\s+/', ' ', (string) $s));
    }

    /** Game do catálogo com esse title-ID base, se já existir. */
    private function resolveGameId(string $baseTitleId): ?int
    {
        return Game::query()
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [strtoupper(trim($baseTitleId))])
            ->value('id');
    }

    private function infoHashFromMagnet(string $magnet): ?string
    {
        // btih hex (40) — o formato dominante.
        if (preg_match('/xt=urn:btih:([a-fA-F0-9]{40})/', $magnet, $m)) {
            return strtolower($m[1]);
        }

        // btih base32 (32 chars) — converte para hex.
        if (preg_match('/xt=urn:btih:([a-zA-Z2-7]{32})/', $magnet, $m)) {
            $decoded = $this->base32Decode(strtoupper($m[1]));

            return $decoded !== null ? bin2hex($decoded) : null;
        }

        // btmh (v2, multihash sha2-256 prefixado por 1220).
        if (preg_match('/xt=urn:btmh:1220([a-fA-F0-9]{64})/', $magnet, $m)) {
            return strtolower($m[1]);
        }

        return null;
    }

    private function displayNameFromMagnet(string $magnet): ?string
    {
        if (preg_match('/[?&]dn=([^&]+)/', $magnet, $m)) {
            return Str::limit(urldecode($m[1]), 500, '');
        }

        return null;
    }

    /** @return array<int, string> */
    private function trackersFromMagnet(string $magnet): array
    {
        preg_match_all('/[?&]tr=([^&]+)/', $magnet, $m);

        return array_values(array_unique(array_map('urldecode', $m[1] ?? [])));
    }

    private function base32Decode(string $input): ?string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';

        foreach (str_split($input) as $char) {
            $index = strpos($alphabet, $char);
            if ($index === false) {
                return null;
            }
            $bits .= str_pad(decbin($index), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $bytes .= chr(bindec($chunk));
            }
        }

        return $bytes;
    }
}
