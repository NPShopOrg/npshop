<?php

namespace App\Services\Torrent;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Baixa ícone, banner e metadados de um título e grava a arte na VPS.
 *
 * Fonte: api.nlib.cc. As antigas integrações privadas de arte estão fora —
 * tinfoil devolve 523 e a conta B2 foi encerrada —, e é por isso que o app e o
 * site aparecem sem capa: `nps_resolve_game_assets` ainda monta URL do CDN morto.
 * A arte cai em public/gameimage/ com o MESMO nome que aquele helper procura
 * (`<tid>_icon.jpg` e `<tid>.jpg`), então basta o arquivo existir para a capa
 * voltar nas duas pontas.
 */
class GameArtworkFetcher
{
    private const BASE = 'https://api.nlib.cc/nx';

    /** Tamanho máximo aceito para uma arte — defesa contra resposta absurda. */
    private const MAX_BYTES = 8 * 1024 * 1024;

    /**
     * Metadados do título, ou null se a fonte não conhece esse ID.
     *
     * @return array{name:?string, publisher:?string, description:?string, release_date:?string}|null
     */
    public function metadata(string $titleId): ?array
    {
        $tid = $this->normalize($titleId);
        if ($tid === null) {
            return null;
        }

        // O índice local vem primeiro: é dado já resolvido, sem rede, e cobre
        // títulos que a nlib não conhece.
        $local = $this->indexRow($tid);
        if ($local !== null && $local->name !== null) {
            return [
                'name' => $local->name,
                'publisher' => $local->publisher,
                'description' => $local->description ?: $local->intro,
                'release_date' => null,
            ];
        }

        try {
            $res = Http::timeout(20)->acceptJson()->get(self::BASE . "/{$tid}");
            if (!$res->successful()) {
                return null;
            }
            $j = $res->json();
            if (!is_array($j) || ($j['id'] ?? null) === null) {
                return null;
            }

            return [
                'name' => $this->cleanString($j['name'] ?? null),
                'publisher' => $this->cleanString($j['publisher'] ?? null),
                'description' => $this->cleanString($j['description'] ?? null),
                'release_date' => $this->cleanString($j['releaseDate'] ?? null),
            ];
        } catch (\Throwable $e) {
            Log::info('artwork_metadata_failed', ['title_id' => $tid, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Garante ícone e banner em disco. Não rebaixa: arte que já existe é mantida,
     * então reprocessar um torrent não gasta rede à toa.
     *
     * @return array{icon:bool, banner:bool}
     */
    public function ensureArtwork(string $titleId, bool $force = false): array
    {
        $tid = $this->normalize($titleId);
        if ($tid === null) {
            return ['icon' => false, 'banner' => false];
        }

        // URLs diretas da eShop, quando o índice local as tem. É a melhor fonte:
        // é a arte oficial e não depende de a nlib conhecer o título.
        $row = $this->indexRow($tid);

        return [
            'icon' => $this->fetchInto($tid, 'icon', "{$tid}_icon.jpg", $force, $row->icon_url ?? null),
            'banner' => $this->fetchInto($tid, 'banner', "{$tid}.jpg", $force, $row->banner_url ?? null),
        ];
    }

    /** Linha do índice local para este title-ID, se existir. */
    private function indexRow(string $tid): ?object
    {
        try {
            return DB::table('torrent_metadata_index')
                ->where('title_id', $tid)
                ->orderByDesc('id')
                ->first();
        } catch (\Throwable) {
            // Tabela ainda não migrada: o fetcher segue só com a fonte remota.
            return null;
        }
    }

    /** A arte já está em disco? */
    public function hasArtwork(string $titleId): bool
    {
        $tid = $this->normalize($titleId);

        return $tid !== null && is_file(public_path("gameimage/{$tid}_icon.jpg"));
    }

    private function fetchInto(
        string $tid,
        string $kind,
        string $fileName,
        bool $force,
        ?string $preferredUrl = null
    ): bool {
        $dir = public_path('gameimage');
        $dest = $dir . DIRECTORY_SEPARATOR . $fileName;

        if (!$force && is_file($dest) && filesize($dest) > 0) {
            return true;
        }
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }

        // Ordem de tentativa: arte da eShop indicada pelo índice, depois a nlib
        // (ícone em 512x512; banner no tamanho nativo).
        $urls = array_values(array_filter([
            $preferredUrl,
            $kind === 'icon'
                ? self::BASE . "/{$tid}/icon/512/512"
                : self::BASE . "/{$tid}/banner",
        ]));

        foreach ($urls as $url) {
            if ($this->downloadTo($dest, $url)) {
                return true;
            }
        }

        return false;
    }

    private function downloadTo(string $dest, string $url): bool
    {
        // Grava direto no arquivo (sink) em vez de bufferizar a resposta.
        // Banner da eShop passa de 1 MB e, num lote de milhares, segurar o corpo
        // inteiro na memória estoura o memory_limit e derruba o comando.
        $tmp = $dest . '.tmp';

        try {
            $res = Http::timeout(60)->withOptions(['sink' => $tmp])->get($url);

            if (!$res->successful() || !is_file($tmp)) {
                @unlink($tmp);

                return false;
            }

            $size = (int) filesize($tmp);
            if ($size <= 0 || $size > self::MAX_BYTES) {
                @unlink($tmp);

                return false;
            }

            // A fonte responde 200 com HTML/JSON de erro para ID desconhecido;
            // gravar isso deixaria um "JPEG" quebrado no lugar da capa.
            $head = (string) file_get_contents($tmp, false, null, 0, 8);
            if (!$this->looksLikeImage($head)) {
                @unlink($tmp);

                return false;
            }

            // Escrita atômica: um leitor concorrente nunca vê JPEG pela metade.
            if (!rename($tmp, $dest)) {
                @unlink($tmp);

                return false;
            }
            @chmod($dest, 0664);

            return true;
        } catch (\Throwable $e) {
            @unlink($tmp);
            Log::info('artwork_fetch_failed', [
                'url' => $url,
                'dest' => basename($dest),
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /** Assinatura de JPEG ou PNG nos primeiros bytes. */
    private function looksLikeImage(string $body): bool
    {
        return str_starts_with($body, "\xFF\xD8\xFF")
            || str_starts_with($body, "\x89PNG\r\n\x1a\n");
    }

    private function cleanString(mixed $v): ?string
    {
        if (!is_string($v)) {
            return null;
        }
        $v = trim($v);

        return $v === '' ? null : $v;
    }

    private function normalize(string $titleId): ?string
    {
        $tid = strtoupper(trim($titleId));

        return preg_match('/^[0-9A-F]{16}$/', $tid) ? $tid : null;
    }
}
