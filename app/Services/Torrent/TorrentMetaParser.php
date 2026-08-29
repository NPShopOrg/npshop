<?php

namespace App\Services\Torrent;

use RuntimeException;

/**
 * Decodificador bencode + leitor de metainfo de arquivos .torrent.
 *
 * Sem dependência externa (não temos lib de bencode no projeto) e sem depender do
 * qBittorrent: o lado de ENTREGA precisa ler o .torrent na hora do upload, no
 * request do admin, para já cadastrar infohash, lista de arquivos e trackers.
 *
 * O infohash é o SHA-1 do valor bencodado do dicionário `info` EXATAMENTE como veio
 * no arquivo — não dá para re-serializar, porque qualquer diferença de ordem ou de
 * codificação muda o hash. Por isso o decodificador guarda os offsets de bytes do
 * `info` e o hash sai de um substr do buffer original.
 */
class TorrentMetaParser
{
    private string $data = '';
    private int $pos = 0;
    private int $depth = 0;
    private ?int $infoStart = null;
    private ?int $infoEnd = null;

    /**
     * @return array{
     *   info_hash:string, name:string, piece_length:?int, total_bytes:int,
     *   files:array<int, array{index:int, path:string, size:int}>,
     *   trackers:array<int, string>
     * }
     */
    public function parse(string $raw): array
    {
        if ($raw === '') {
            throw new RuntimeException('Arquivo .torrent vazio.');
        }

        $this->data = $raw;
        $this->pos = 0;
        $this->depth = 0;
        $this->infoStart = null;
        $this->infoEnd = null;

        $decoded = $this->decode();
        if (!is_array($decoded)) {
            throw new RuntimeException('Arquivo .torrent inválido: raiz não é um dicionário.');
        }

        $info = $decoded['info'] ?? null;
        if (!is_array($info)) {
            throw new RuntimeException('Arquivo .torrent inválido: dicionário "info" ausente.');
        }
        if ($this->infoStart === null || $this->infoEnd === null) {
            throw new RuntimeException('Não foi possível localizar o dicionário "info" para calcular o infohash.');
        }

        $infoHash = sha1(substr($this->data, $this->infoStart, $this->infoEnd - $this->infoStart));

        $name = (string) ($info['name'] ?? '');
        $files = $this->extractFiles($info, $name);

        return [
            'info_hash' => $infoHash,
            'name' => $name !== '' ? $name : ('torrent-' . substr($infoHash, 0, 8)),
            'piece_length' => isset($info['piece length']) ? (int) $info['piece length'] : null,
            'total_bytes' => array_sum(array_column($files, 'size')),
            'files' => $files,
            'trackers' => $this->extractTrackers($decoded),
        ];
    }

    /**
     * Lista de arquivos com o índice usado pelo cliente BitTorrent — a ORDEM da lista
     * `files` do metainfo. É esse índice que o console usa para priorizar peças.
     *
     * @return array<int, array{index:int, path:string, size:int}>
     */
    private function extractFiles(array $info, string $name): array
    {
        // Torrent de arquivo único: o próprio `name` é o arquivo, índice 0.
        if (!isset($info['files']) || !is_array($info['files'])) {
            return [[
                'index' => 0,
                'path' => $name,
                'size' => (int) ($info['length'] ?? 0),
            ]];
        }

        $files = [];
        foreach (array_values($info['files']) as $index => $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $components = $entry['path'] ?? ($entry['path.utf-8'] ?? []);
            if (!is_array($components) || $components === []) {
                continue;
            }

            $relative = implode('/', array_map('strval', $components));

            $files[] = [
                'index' => $index,
                // Prefixado com o nome do torrent, que no modo multi-arquivo é o diretório raiz.
                'path' => $name !== '' ? $name . '/' . $relative : $relative,
                'size' => (int) ($entry['length'] ?? 0),
            ];
        }

        return $files;
    }

    /** @return array<int, string> announce + announce-list, sem duplicatas. */
    private function extractTrackers(array $decoded): array
    {
        $trackers = [];

        $announce = trim((string) ($decoded['announce'] ?? ''));
        if ($announce !== '') {
            $trackers[] = $announce;
        }

        // announce-list é lista de TIERS, cada tier uma lista de URLs.
        foreach ((array) ($decoded['announce-list'] ?? []) as $tier) {
            foreach ((array) $tier as $url) {
                $url = trim((string) $url);
                if ($url !== '') {
                    $trackers[] = $url;
                }
            }
        }

        return array_values(array_unique($trackers));
    }

    // ── bencode ──────────────────────────────────────────────────────────────

    private function decode(): mixed
    {
        if ($this->pos >= strlen($this->data)) {
            throw new RuntimeException('Bencode truncado.');
        }

        return match ($this->data[$this->pos]) {
            'd' => $this->decodeDict(),
            'l' => $this->decodeList(),
            'i' => $this->decodeInt(),
            default => $this->decodeString(),
        };
    }

    private function decodeDict(): array
    {
        $this->pos++; // 'd'
        $this->depth++;
        $dict = [];

        while (true) {
            if ($this->pos >= strlen($this->data)) {
                throw new RuntimeException('Bencode truncado dentro de um dicionário.');
            }
            if ($this->data[$this->pos] === 'e') {
                $this->pos++;
                break;
            }

            $key = $this->decodeString();

            // Marca os limites do `info` de nível 1 para o cálculo do infohash.
            $isTopLevelInfo = $this->depth === 1 && $key === 'info';
            $start = $this->pos;

            $dict[$key] = $this->decode();

            if ($isTopLevelInfo && $this->infoStart === null) {
                $this->infoStart = $start;
                $this->infoEnd = $this->pos;
            }
        }

        $this->depth--;

        return $dict;
    }

    private function decodeList(): array
    {
        $this->pos++; // 'l'
        $list = [];

        while (true) {
            if ($this->pos >= strlen($this->data)) {
                throw new RuntimeException('Bencode truncado dentro de uma lista.');
            }
            if ($this->data[$this->pos] === 'e') {
                $this->pos++;
                break;
            }
            $list[] = $this->decode();
        }

        return $list;
    }

    private function decodeInt(): int
    {
        $this->pos++; // 'i'
        $end = strpos($this->data, 'e', $this->pos);
        if ($end === false) {
            throw new RuntimeException('Bencode: inteiro sem terminador.');
        }
        $value = substr($this->data, $this->pos, $end - $this->pos);
        $this->pos = $end + 1;

        if (!preg_match('/^-?\d+$/', $value)) {
            throw new RuntimeException('Bencode: inteiro inválido.');
        }

        return (int) $value;
    }

    private function decodeString(): string
    {
        $colon = strpos($this->data, ':', $this->pos);
        if ($colon === false) {
            throw new RuntimeException('Bencode: string sem separador.');
        }

        $lengthRaw = substr($this->data, $this->pos, $colon - $this->pos);
        if (!preg_match('/^\d+$/', $lengthRaw)) {
            throw new RuntimeException('Bencode: comprimento de string inválido.');
        }

        $length = (int) $lengthRaw;
        $this->pos = $colon + 1;

        if ($this->pos + $length > strlen($this->data)) {
            throw new RuntimeException('Bencode: string além do fim do buffer.');
        }

        $value = substr($this->data, $this->pos, $length);
        $this->pos += $length;

        return $value;
    }
}
