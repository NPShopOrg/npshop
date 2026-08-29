<?php

namespace App\Services;

use App\Models\Game;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Support\Facades\Http;

class GameLocalImageCache
{
    public function __construct(
        private B2StorageProvider $b2
    ) {
    }

    /**
     * Grava a arte no disco da VPS, em public/gameimage/.
     *
     * O nome do metodo (e o parametro $remotePath, no formato antigo
     * "site/images/<tid>[_icon].jpg") ficam por compatibilidade com os chamadores;
     * so o BASENAME e usado. O destino era o B2, cuja conta foi encerrada.
     */
    private function uploadToB2(string $remotePath, string $content): bool
    {
        $dir = public_path('gameimage');
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }

        $file = $dir . DIRECTORY_SEPARATOR . basename($remotePath);

        // Escrita atomica: um leitor concorrente nunca ve JPEG pela metade.
        $tmp = $file . '.tmp';
        if (file_put_contents($tmp, $content) === false) {
            @unlink($tmp);
            return false;
        }
        if (!rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }

        return true;
    }

    /** URL publica da arte local, ou null se ainda nao foi baixada. */
    public static function localUrl(?string $storedPath): ?string
    {
        $storedPath = trim((string) $storedPath);
        if ($storedPath === '') {
            return null;
        }

        $name = basename($storedPath);
        return is_file(public_path('gameimage/' . $name)) ? asset('gameimage/' . $name) : null;
    }

    private function fetchAndUpload(string $titleid, string $type): bool
    {
        $sourceUrl = $type === 'banner'
            ? "https://tinfoil.media/thi/{$titleid}/0/0/"
            : "https://tinfoil.media/ti/{$titleid}/0/0/";

        $remoteFile = "site/images/{$titleid}" . ($type === 'icon' ? '_icon' : '') . '.jpg';

        try {
            $res = Http::timeout(10)->get($sourceUrl);
            if ($res->successful() && strlen($res->body()) > 512) {
                return $this->uploadToB2($remoteFile, $res->body());
            }
        } catch (\Throwable $e) {
            // cai no fallback
        }

        // Fallback 1: arte oficial da eShop (Nintendo) quando o tinfoil não tem.
        if ($this->fetchFromEshop($titleid, $type, $remoteFile)) {
            return true;
        }

        // Fallback 2 (último): o ícone REAL de dentro do NSP (Control NCA). É a
        // arte definitiva — funciona pra qualquer jogo cujo NSP esteja íntegro.
        return $this->fetchFromNsp($titleid, $type, $remoteFile);
    }

    /** @var array<string,string|false> cache do ícone extraído do NSP por titleid */
    private array $nspIconCache = [];

    /**
     * Último recurso: extrai o ícone de dentro do NSP base (Control NCA → RomFS
     * → icon_*.dat, 256x256). Cacheia por titleid (banner+icon chamam junto).
     */
    private function fetchFromNsp(string $titleid, string $type, string $remoteFile): bool
    {
        $tid = strtoupper(trim($titleid));
        if (!array_key_exists($tid, $this->nspIconCache)) {
            $this->nspIconCache[$tid] = false;
            $url = (string) Game::where('titleid', $tid)->value('url');
            if ($url !== '' && str_ends_with(strtolower($url), '.nsp')) {
                $cdn = nps_cdn_base_url();
                try {
                    $jpeg = app(\App\Services\Nsp\NspIconExtractor::class)
                        ->extractIconJpeg($cdn . '/' . ltrim($url, '/'));
                    if ($jpeg !== null) {
                        $this->nspIconCache[$tid] = $jpeg;
                    }
                } catch (\Throwable $e) {
                    // desiste
                }
            }
        }

        $jpeg = $this->nspIconCache[$tid];
        if ($jpeg === false) {
            return false;
        }
        // O ícone é 256x256 (quadrado); serve pro icon e como fallback de banner.
        return $this->uploadToB2($remoteFile, $jpeg);
    }

    /**
     * Busca a arte oficial na página da eShop (og:image → assets.nintendo.com,
     * um Cloudinary) e sobe pro B2. Usado quando o tinfoil não tem o título.
     */
    private function fetchFromEshop(string $titleid, string $type, string $remoteFile): bool
    {
        $title = (string) Game::where('titleid', $titleid)->value('title');
        // sem nome real (ex.: título = o próprio titleid hex) → não dá pra inferir o slug
        if ($title === '' || preg_match('/^[0-9A-F]{16}$/i', $title)) {
            return false;
        }
        $base = $this->eshopOgImage($title);
        if ($base === null) {
            return false;
        }
        // og:image é o hero largo; recorta quadrado pro ícone, largo pro banner.
        $transform = $type === 'icon' ? 'c_fill,ar_1:1,w_512,f_auto,q_auto' : 'c_fill,w_1200,f_auto,q_auto';
        $url = preg_replace('#/image/upload/.*?/store/#', "/image/upload/{$transform}/store/", $base) ?? $base;
        try {
            $res = Http::timeout(15)->withHeaders(['User-Agent' => 'Mozilla/5.0'])->get($url);
            if ($res->successful() && strlen($res->body()) > 512) {
                return $this->uploadToB2($remoteFile, $res->body());
            }
        } catch (\Throwable $e) {
            // desiste
        }
        return false;
    }

    /** Tenta variantes de slug da eShop e retorna a og:image (assets.nintendo.com). */
    private function eshopOgImage(string $title): ?string
    {
        foreach ($this->eshopSlugCandidates($title) as $slug) {
            try {
                $res = Http::timeout(15)->withHeaders(['User-Agent' => 'Mozilla/5.0'])
                    ->get("https://www.nintendo.com/pt-br/store/products/{$slug}/");
                if ($res->successful()
                    && preg_match('#og:image"[^>]*content="(https://assets\.nintendo\.com/image/upload/[^"]+)"#', $res->body(), $m)) {
                    return $m[1];
                }
            } catch (\Throwable $e) {
                // tenta o próximo slug
            }
        }
        return null;
    }

    /** @return array<int,string> slugs candidatos (acentos transliterados). */
    private function eshopSlugCandidates(string $title): array
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: $title;
        $slugify = static fn (string $s): string => trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-');
        $full = $slugify($ascii);
        $main = $slugify((string) (preg_split('/[:\-–—]/u', $ascii)[0] ?? $ascii)); // antes do subtítulo
        $out = [];
        foreach (array_unique(array_filter([$full, $main])) as $s) {
            $out[] = $s . '-switch';
            $out[] = $s;
        }
        return $out;
    }

    public function propagateForTitleId(string $titleid): bool
    {
        $titleid = strtoupper(trim($titleid));
        if ($titleid === '') {
            return false;
        }

        $imageCdnUrl = (string) nps_b2_cdn_url("site/images/{$titleid}.jpg");
        $bannerCdnUrl = $imageCdnUrl;

        $this->fetchAndUpload($titleid, 'banner');
        $this->fetchAndUpload($titleid, 'icon');

        Game::where('titleid', $titleid)->update([
            'banner' => $bannerCdnUrl,
            'image' => $imageCdnUrl,
        ]);

        return true;
    }

    public function backfillUrlsOnly(string $titleid): bool
    {
        $titleid = strtoupper(trim($titleid));
        if ($titleid === '') {
            return false;
        }

        $imageCdnUrl = (string) nps_b2_cdn_url("site/images/{$titleid}.jpg");
        $bannerCdnUrl = $imageCdnUrl;

        Game::where('titleid', $titleid)->update([
            'banner' => $bannerCdnUrl,
            'image' => $imageCdnUrl,
        ]);

        return true;
    }
}
