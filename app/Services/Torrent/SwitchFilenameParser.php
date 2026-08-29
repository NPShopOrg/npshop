<?php

namespace App\Services\Torrent;

/**
 * Lê um nome de arquivo de conteúdo Switch e devolve title-ID, tipo e versão.
 *
 * Extraído do TorrentFileFilter (ingestão) para ser compartilhado com o lado de
 * ENTREGA (catálogo de torrents), que precisa da mesma regra para casar cada
 * arquivo de dentro do torrent com um título do catálogo.
 *
 * Regra de sufixo do title-ID:
 *   termina em 000 -> jogo base
 *   termina em 800 -> update  (base = titleid com os 3 últimos trocados por 000)
 *   qualquer outro -> DLC     (base = idem)
 */
class SwitchFilenameParser
{
    public const SUFFIX_BASE   = '000';
    public const SUFFIX_UPDATE = '800';

    /** Extensões de pacote instalável que nos interessam. */
    public const GAME_EXTENSIONS = ['nsp', 'nsz', 'xci', 'xcz'];

    /** O arquivo é um pacote instalável (pela extensão)? */
    public function isGameFile(string $filename): bool
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return in_array($ext, self::GAME_EXTENSIONS, true);
    }

    /**
     * @return array{type:string, base_titleid:string, self_titleid:string, version_int:?int}|null
     *         null quando o nome não traz um title-ID reconhecível.
     */
    public function parse(string $filename): ?array
    {
        $basename = pathinfo($filename, PATHINFO_FILENAME);

        // TitleID de 16 hex, entre colchetes/parênteses ou solto no nome.
        if (!preg_match('/\b([0-9A-Fa-f]{16})\b/', $basename, $m)) {
            return null;
        }
        $titleId = strtoupper($m[1]);

        // Versão: [v131072], (v131072) ou v131072_...
        $versionInt = null;
        if (preg_match('/[\[\(]v?(\d{1,10})[\]\)]/i', $basename, $vm)) {
            $versionInt = (int) $vm[1];
        } elseif (preg_match('/(?:^|[^A-Za-z0-9])v(\d{1,10})(?=[^0-9]|$)/i', $basename, $vm)) {
            $versionInt = (int) $vm[1];
        }

        $suffix = substr($titleId, -3);

        if ($suffix === self::SUFFIX_UPDATE) {
            return [
                'type' => 'update',
                'base_titleid' => substr_replace($titleId, '000', -3),
                'self_titleid' => $titleId,
                'version_int' => $versionInt,
            ];
        }

        if ($suffix === self::SUFFIX_BASE) {
            return [
                'type' => 'base',
                'base_titleid' => $titleId,
                'self_titleid' => $titleId,
                'version_int' => $versionInt,
            ];
        }

        return [
            'type' => 'dlc',
            'base_titleid' => substr_replace($titleId, '000', -3),
            'self_titleid' => $titleId,
            'version_int' => $versionInt,
        ];
    }
}
