<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use App\Models\Game;
use App\Models\User;
use App\Services\Storage\B2StorageProvider;
use GuzzleHttp\Client;
use Psr\Http\Message\ResponseInterface;

class CacheGameImages extends Command
{
    protected $signature = 'games:cache-images
        {--only-missing : Só tenta quando AINDA não existe arquivo local válido}
        {--missing : Processa apenas TitleIDs da fila Sem imagem/banner do catálogo administrativo}
        {--force : Rebaixa e sobrescreve mesmo que já exista no disco}
        {--prefer-eshop : Prioriza eshop_titles (icon_url/banner_url/hero_url) antes de gamedata/tinfoil}
        {--onlyStored : (legado) Mantém origem em games (titleid/banner/image)}
        {--saves-only : Usa a TABELA saves como origem (titleid/banner/image) em vez de gamedata}
        {--titleid= : Processa apenas este TITLEID (ex: 0100ABCD12345678)}';

    protected $description = 'Baixa banner e ícone (Tinfoil como fallback), usando titleid únicos de games e publicando no B2.';

    // Relativo ao disk("public") — não inclua "public/" aqui.
    private const FALLBACK_IMG_REL = 'assets/nogameimage.jpg';
    private const BLOCKED_IMAGE_HASHES = [
        // Placeholder padrão do NPShop
        '170fe4bfb88f9f913d2f16c8a4a647c4eb451eaacf4e873c6be2883cb03aa091',
        // Logo indevida encontrada em massa no cache local
        'cede7893219f98e73ffbcc6dee76a68cf736093b5bd363f9eab0a537c7f09588',
        // Placeholder remoto detectado em múltiplos TITLEIDs
        'a5fd8698cfbbd61ab4fd4ce2698fc5dcab4862436d84da0ab11325cae4480f54',
    ];
    private const B2_IMAGE_URL_TTL = 157680000; // 5 years
    private const IMAGE_FETCH_USER_AGENT = 'NPShop/1.0';
    private string $baseDir = 'site/images'; // relativo ao disk("public")
    private ?B2StorageProvider $b2 = null;
    private ?User $b2User = null;

    private function resolveBestImage(string $titleid, string $type = 'icon'): ?string
    {
        return $this->tryTinfoil($titleid, $type)
            ?? $this->tryEshop($titleid, $type)
            ?? $this->tryInternalMetadata($titleid, $type)
            ?? $this->tryNlib($titleid, $type);
    }

    private function tryInternalMetadata(string $titleid, string $type): ?string
    {
        $urls = $this->resolveInternalMetadataAssetUrls($titleid, $type);
        foreach ($urls as $url) {
            if (!is_string($url) || trim($url) === '') {
                continue;
            }
            $bytes = $this->downloadAndValidate($url);
            if (is_string($bytes) && $bytes !== '') {
                return $bytes;
            }
        }

        return null;
    }

    private function tryTinfoil(string $titleid, string $type): ?string
    {
        $url = $type === 'icon'
            ? "https://tinfoil.media/ti/{$titleid}/0/0/"
            : "https://tinfoil.media/thi/{$titleid}/0/0/";

        return $this->downloadAndValidate($url);
    }

    private function tryEshop(string $titleid, string $type): ?string
    {
        $client = new \GuzzleHttp\Client(['timeout' => 10]);

        $url = "https://ec.nintendo.com/apps/{$titleid}/BR";

        try {
            $resp = $client->request('GET', $url, ['stream' => true]);
            $html = (string) ($this->readBounded($resp, 4194304) ?? '');

            if (preg_match('/og:image.*content="([^"]+)"/i', $html, $m)) {
                return $this->downloadAndValidate($m[1]);
            }
        } catch (\Throwable $e) {
        }

        return null;
    }

    private function tryNlib(string $titleid, string $type): ?string
    {
        $url = $type === 'icon'
            ? "https://api.nlib.cc/nx/{$titleid}/icon/512/512/"
            : "https://api.nlib.cc/nx/{$titleid}/banner";

        return $this->downloadAndValidate($url);
    }

    private function resolveInternalMetadataAssetUrls(string $titleid, string $type): array
    {
        $titleid = strtoupper(trim($titleid));
        if ($titleid === '') {
            return [];
        }

        $urls = [];

        $gameRows = DB::table('games')
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleid])
            ->orderByDesc('updated_at')
            ->get(['image', 'banner']);
        foreach ($gameRows as $row) {
            $candidate = $type === 'icon'
                ? (string) ($row->image ?? '')
                : (string) ($row->banner ?? '');
            $candidate = trim($candidate);
            if (filter_var($candidate, FILTER_VALIDATE_URL)) {
                $urls[] = $candidate;
            }
        }

        $gameDataColumns = ['image'];
        if (DB::getSchemaBuilder()->hasColumn('gamedata', 'cover_url')) {
            $gameDataColumns[] = 'cover_url';
        }
        $gameData = DB::table('gamedata')
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleid])
            ->first($gameDataColumns);
        if ($gameData) {
            if ($type === 'icon') {
                $icon = trim((string) ($gameData->image ?? ''));
                if (filter_var($icon, FILTER_VALIDATE_URL)) {
                    $urls[] = $icon;
                }
            } else {
                $cover = trim((string) ($gameData->cover_url ?? ''));
                $image = trim((string) ($gameData->image ?? ''));
                if (filter_var($cover, FILTER_VALIDATE_URL)) {
                    $urls[] = $cover;
                }
                if (filter_var($image, FILTER_VALIDATE_URL)) {
                    $urls[] = $image;
                }
            }
        }

        if (DB::getSchemaBuilder()->hasTable('titledb_entries')) {
            $titleDb = DB::table('titledb_entries')
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleid])
                ->first(['icon_url', 'banner_url']);
            if ($titleDb) {
                $picked = $type === 'icon'
                    ? trim((string) ($titleDb->icon_url ?? ''))
                    : trim((string) ($titleDb->banner_url ?? ''));
                if (filter_var($picked, FILTER_VALIDATE_URL)) {
                    $urls[] = $picked;
                }
            }
        }

        if (DB::getSchemaBuilder()->hasTable('eshop_titles')) {
            $eshop = $this->resolveEshopAssetUrls($titleid);
            $picked = $type === 'icon'
                ? trim((string) ($eshop['icon'] ?? ''))
                : trim((string) ($eshop['banner'] ?? ''));
            if (filter_var($picked, FILTER_VALIDATE_URL)) {
                $urls[] = $picked;
            }
        }

        $urls = array_values(array_unique(array_filter($urls, fn ($url) => is_string($url) && $url !== '')));
        return $urls;
    }

    private function decodeAndValidate(string $b64): ?string
    {
        if (preg_match('/^data:image\/.+;base64,(.*)$/', $b64, $m)) {
            $b64 = $m[1];
        }

        $bytes = base64_decode($b64, true);

        if (!$bytes || strlen($bytes) < 512) return null;

        if (function_exists('getimagesizefromstring')) {
            if (@getimagesizefromstring($bytes) === false) return null;
        }

        return $bytes;
    }

    private function downloadAndValidate(string $url): ?string
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        try {
            $client = new Client([
                'timeout' => 20,
                'headers' => [
                    'User-Agent' => self::IMAGE_FETCH_USER_AGENT,
                    'Accept' => 'image/*,*/*;q=0.8',
                ],
            ]);
            $response = $client->request('GET', $url, ['stream' => true]);

            return $this->validatedImageBytes($response);
        } catch (\Throwable) {
            return null;
        }
    }

    private function validatedImageBytes(ResponseInterface $response): ?string
    {
        if ($response->getStatusCode() !== 200) {
            return null;
        }
        if (!$this->looksLikeImage($response->getHeaderLine('Content-Type'))) {
            return null;
        }

        // Streams are consumable: read the response body exactly once.
        $bytes = $this->readBounded($response);
        if ($bytes === null) {
            return null;
        }
        if (strlen($bytes) < 512 || $this->isBlockedImageBytes($bytes)) {
            return null;
        }
        if (function_exists('getimagesizefromstring') && @getimagesizefromstring($bytes) === false) {
            return null;
        }

        return $bytes;
    }

    private function readBounded(ResponseInterface $response, int $maxBytes = 16777216): ?string
    {
        $declared = (int) $response->getHeaderLine('Content-Length');
        if ($declared > $maxBytes) {
            return null;
        }
        $body = $response->getBody();
        $buf = '';
        while (!$body->eof()) {
            $chunk = $body->read(131072);
            if ($chunk === '') {
                break;
            }
            $buf .= $chunk;
            if (strlen($buf) > $maxBytes) {
                return null;
            }
        }

        return $buf;
    }

    public function handle(): int
    {
        $onlyMissing = (bool)$this->option('only-missing');
        $missing = (bool)$this->option('missing');
        $force = (bool)$this->option('force');
        $titleidOpt = strtoupper(trim((string)($this->option('titleid') ?? '')));

        $this->b2 = app(B2StorageProvider::class);
        $this->b2User = new User();
        $this->info('Pipeline: Tinfoil -> eShop -> nlib');

        // =========================
        // SINGLE TITLEID
        // =========================
        if ($titleidOpt !== '') {
            if ($missing && !$this->missingCatalogTitleIdsQuery()
                ->whereRaw('UPPER(TRIM(g.titleid)) = ?', [$titleidOpt])
                ->exists()) {
                $this->line("~ {$titleidOpt} não está na fila de assets faltantes (skip)");
                return self::SUCCESS;
            }

            $this->processTitleIdNew($titleidOpt, $onlyMissing, $force);
            $this->info('Concluído (single).');
            return self::SUCCESS;
        }

        // =========================
        // BATCH
        // =========================
        $query = $missing
            ? $this->missingCatalogTitleIdsQuery()
            : DB::table('games')
                ->select(DB::raw('UPPER(TRIM(titleid)) as titleid'))
                ->whereNotNull('titleid')
                ->groupBy(DB::raw('UPPER(TRIM(titleid))'));

        $query
            ->orderBy('titleid')
            ->chunk(500, function ($rows) use ($onlyMissing, $force) {
                foreach ($rows as $row) {
                    $titleid = (string)$row->titleid;
                    if (!$titleid) continue;

                    $this->processTitleIdNew($titleid, $onlyMissing, $force);
                }
            });

        $this->info('Concluído.');
        return self::SUCCESS;
    }

    private function missingCatalogTitleIdsQuery()
    {
        return DB::table('games as g')
            ->selectRaw('UPPER(TRIM(g.titleid)) as titleid')
            ->selectRaw("SUM(CASE WHEN TRIM(COALESCE(g.image, '')) <> '' THEN 1 ELSE 0 END) as rows_with_image")
            ->selectRaw("SUM(CASE WHEN TRIM(COALESCE(g.banner, '')) <> '' THEN 1 ELSE 0 END) as rows_with_banner")
            ->whereNull('g.deleted_at')
            ->where('g.status', 'active')
            ->where(function ($query) {
                $query->whereRaw("LOWER(COALESCE(g.console, '')) LIKE ?", ['%switch%'])
                    ->orWhereNotNull('g.eshop_nsuid');
            })
            ->whereRaw("UPPER(TRIM(COALESCE(g.titleid, ''))) REGEXP '^[0-9A-F]{16}$'")
            ->groupBy(DB::raw('UPPER(TRIM(g.titleid))'))
            ->havingRaw('rows_with_image = 0 OR rows_with_banner = 0');
    }

    private function uploadToB2(string $path, string $bytes): bool
    {
        try {
            $tmp = tempnam(sys_get_temp_dir(), 'img_');

            file_put_contents($tmp, $bytes);

            $ok = $this->b2?->uploadLocalFile($tmp, ltrim($path, '/')) ?? false;

            @unlink($tmp);

            return $ok;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function processTitleIdNew(string $titleid, bool $onlyMissing, bool $force): void
    {
        $titleid = strtoupper(trim($titleid));
        $iconRel = $this->fixedRelPath($titleid, true);
        $bannerRel = $this->fixedRelPath($titleid, false);
        $hasCachedBanner = $this->b2Exists($bannerRel);
        $hasCachedIcon = $this->b2Exists($iconRel);

        if (!$force) {
            $this->applyExistingB2AssetUrls($titleid, $hasCachedIcon ? $iconRel : null, $hasCachedBanner ? $bannerRel : null);
        }

        if ($hasCachedBanner && $hasCachedIcon && !$force) {
            $this->line("✓ {$titleid} já completo no B2 (skip)");
            return;
        }

        if (!$force && $this->isRecentlyFailed($titleid)) {
            $this->line("~ {$titleid} pulado (falha recente)");
            return;
        }

        // BANNER

        if (!$hasCachedBanner || $force) {
            $bytes = $this->resolveBestImage($titleid, 'banner');

            if ($bytes && $this->saveAsJpg($bannerRel, $bytes)) {
                $url = $this->assetUrl($bannerRel);
                Game::where('titleid', $titleid)->update(['banner' => $url]);
                $this->line("✔ {$titleid} banner OK");
            } else {
                $this->line("✗ {$titleid} banner FAIL");
            }
        }

        // ICON

        if (!$hasCachedIcon || $force) {
            $bytes = $this->resolveBestImage($titleid, 'icon');

            if ($bytes && $this->saveAsJpg($iconRel, $bytes)) {
                $url = $this->assetUrl($iconRel);
                Game::where('titleid', $titleid)->update(['image' => $url]);
                $this->line("   ✔ icon OK");
            } else {
                $this->line("   ✗ icon FAIL");
                $this->markFailed($titleid);
            }
        }
    }

    private function applyExistingB2AssetUrls(string $titleid, ?string $iconRel, ?string $bannerRel): void
    {
        if ($iconRel !== null) {
            $iconUrl = $this->assetUrl($iconRel);
            if ($iconUrl) {
                Game::whereRaw('UPPER(TRIM(titleid)) = ?', [$titleid])
                    ->whereRaw("TRIM(COALESCE(image, '')) = ''")
                    ->update(['image' => $iconUrl]);
            }
        }

        if ($bannerRel !== null) {
            $bannerUrl = $this->assetUrl($bannerRel);
            if ($bannerUrl) {
                Game::whereRaw('UPPER(TRIM(titleid)) = ?', [$titleid])
                    ->whereRaw("TRIM(COALESCE(banner, '')) = ''")
                    ->update(['banner' => $bannerUrl]);
            }
        }
    }
    private function firstNonEmptyString(array $values): string
    {
        foreach ($values as $value) {
            $s = trim((string)$value);
            if ($s !== '') {
                return $s;
            }
        }

        return '';
    }

    /** Caminho relativo fixo (sempre .jpg). */
    private function fixedRelPath(string $titleid, bool $isIcon = false): string
    {
        $titleid = strtoupper(trim($titleid));
        return $isIcon
            ? "{$this->baseDir}/{$titleid}_icon.jpg"
            : "{$this->baseDir}/{$titleid}.jpg";
    }

    /**
     * Baixa do Tinfoil e salva como .jpg; retorna URL pública ou null.
     * type: 'banner' | 'icon'
     */
    private function downloadTinfoilAsset(Client $client, string $titleid, string $type = 'banner'): ?string
    {
        $titleid = strtoupper(trim($titleid));
        if ($titleid === '') return null;

        $url = $type === 'icon'
            ? "https://tinfoil.media/ti/{$titleid}/0/0/"
            : "https://tinfoil.media/thi/{$titleid}/0/0/";

        try {
            $resp = $client->request('GET', $url, ['stream' => true]);
            if ($resp->getStatusCode() !== 200) return null;

            $contentType = $resp->getHeaderLine('Content-Type');
            if (!$this->looksLikeImage($contentType)) return null;

            $bytes = $this->readBounded($resp);
            if ($bytes === null) return null;
            $relPath = $this->fixedRelPath($titleid, $type === 'icon');

            $ok = $this->saveAsJpg($relPath, $bytes);
            return $ok ? $this->assetUrl($relPath) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Fallback via nlib (api.nlib.cc) para banner/icon.
     * type: 'banner' | 'icon'
     */
    private function downloadNlibAsset(Client $client, string $titleid, string $type = 'banner'): ?string
    {
        $titleid = strtoupper(trim($titleid));
        if ($titleid === '') return null;

        $url = $type === 'icon'
            ? "https://api.nlib.cc/nx/{$titleid}/icon"
            : "https://api.nlib.cc/nx/{$titleid}/banner";

        try {
            $resp = $client->request('GET', $url, ['stream' => true]);
            if ($resp->getStatusCode() !== 200) return null;

            $contentType = $resp->getHeaderLine('Content-Type');
            if (!$this->looksLikeImage($contentType)) return null;

            $bytes = $this->readBounded($resp);
            if ($bytes === null) return null;
            $relPath = $this->fixedRelPath($titleid, $type === 'icon');

            $ok = $this->saveAsJpg($relPath, $bytes);
            return $ok ? $this->assetUrl($relPath) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Salva bytes como .jpg COM validação.
     */
    private function saveAsJpg(string $relPath, string $bytes): bool
    {
        if ($this->isBlockedImageBytes($bytes)) return false;

        if (strlen($bytes) < 512) return false;

        if (function_exists('getimagesizefromstring')) {
            if (@getimagesizefromstring($bytes) === false) return false;
        }

        // converte pra jpg
        if (function_exists('imagecreatefromstring')) {
            $img = @imagecreatefromstring($bytes);
            if ($img === false) return false;

            ob_start();
            imagejpeg($img, null, 90);
            $bytes = ob_get_clean();
            imagedestroy($img);

            if (!$bytes || strlen($bytes) < 512) return false;
        }

        return $this->uploadToB2Fast($relPath, $bytes);
    }

    private function uploadToB2Fast(string $path, string $bytes): bool
    {
        try {
            return $this->b2?->uploadString($bytes, ltrim($path, '/')) ?? false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function isValidCachedAsset(string $relPath): bool
    {
        return $this->b2Exists($relPath);
    }

    private function assetUrl(string $relPath): ?string
    {
        if ($this->b2Exists($relPath)) {
            return $this->b2PublicUrl($relPath);
        }

        return null;
    }

    private function b2Exists(string $relPath): bool
    {
        try {
            return $this->b2?->fileExists($this->b2User ?? new User(), ltrim($relPath, '/')) ?? false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function b2PublicUrl(string $relPath): ?string
    {
        try {
            return $this->b2?->generateCdnUrl(ltrim($relPath, '/'), self::B2_IMAGE_URL_TTL);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Checa se o header parece imagem. */
    private function looksLikeImage(?string $contentType): bool
    {
        if (!$contentType) return false;
        $t = strtolower(trim(explode(';', $contentType)[0]));
        return str_starts_with($t, 'image/');
    }

    private function isBlockedImageBytes(string $bytes): bool
    {
        if ($bytes === '') return true;
        return in_array(hash('sha256', $bytes), self::BLOCKED_IMAGE_HASHES, true);
    }

    private function isRecentlyFailed(string $titleid): bool
    {
        return Cache::has($this->failureCacheKey($titleid));
    }

    private function markFailed(string $titleid): void
    {
        Cache::put($this->failureCacheKey($titleid), true, now()->addHours(12));
    }

    private function failureCacheKey(string $titleid): string
    {
        return 'games:cache-images:failed:' . strtoupper(trim($titleid));
    }

    private function resolveEshopAssetUrls(string $titleid): array
    {
        $titleid = strtoupper(trim($titleid));
        if ($titleid === '') {
            return ['banner' => '', 'icon' => ''];
        }

        $link = DB::table('games')
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleid])
            ->whereNotNull('eshop_nsuid')
            ->whereRaw("TRIM(COALESCE(eshop_nsuid, '')) <> ''")
            ->orderByRaw(
                "CASE
                    WHEN UPPER(TRIM(COALESCE(eshop_region, ''))) = 'BR' THEN 0
                    ELSE 1
                END"
            )
            ->orderByDesc('updated_at')
            ->first(['eshop_nsuid', 'eshop_region']);

        $nsuid = trim((string)($link->eshop_nsuid ?? ''));
        if ($nsuid === '') {
            return ['banner' => '', 'icon' => ''];
        }

        $preferredRegion = strtoupper(trim((string)($link->eshop_region ?? '')));
        $row = DB::table('eshop_titles')
            ->where('nsuid', $nsuid)
            ->orderByRaw(
                "CASE
                    WHEN UPPER(TRIM(COALESCE(region, ''))) = 'BR' THEN 0
                    WHEN UPPER(TRIM(COALESCE(region, ''))) = ? THEN 1
                    ELSE 2
                END",
                [$preferredRegion]
            )
            ->orderByDesc('last_synced_at')
            ->first(['icon_url', 'banner_url', 'hero_url']);

        if (!$row) {
            return ['banner' => '', 'icon' => ''];
        }

        $iconUrl = trim((string)($row->icon_url ?? ''));
        $bannerUrl = trim((string)($row->banner_url ?? ''));
        $heroUrl = trim((string)($row->hero_url ?? ''));

        return [
            'icon' => filter_var($iconUrl, FILTER_VALIDATE_URL) ? $iconUrl : '',
            'banner' => filter_var($bannerUrl, FILTER_VALIDATE_URL)
                ? $bannerUrl
                : (filter_var($heroUrl, FILTER_VALIDATE_URL) ? $heroUrl : ''),
        ];
    }

    private function resolveEshopOgImageFromTitleId(Client $client, string $titleid, string $region = 'BR'): string
    {
        $titleid = strtoupper(trim($titleid));
        $region = strtoupper(trim($region));
        if ($titleid === '' || $region === '') {
            return '';
        }

        $url = "https://ec.nintendo.com/apps/{$titleid}/{$region}";

        try {
            $resp = $client->request('GET', $url, ['stream' => true]);
            if ($resp->getStatusCode() !== 200) {
                return '';
            }

            $html = (string) ($this->readBounded($resp, 4194304) ?? '');
            if ($html === '') {
                return '';
            }

            if (!preg_match('/<meta[^>]+(?:property|name)=["\'](?:og:image|twitter:image)["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $match)) {
                return '';
            }

            $image = trim((string)($match[1] ?? ''));
            if (!filter_var($image, FILTER_VALIDATE_URL)) {
                return '';
            }

            $lower = strtolower($image);
            if (str_contains($lower, 'og_nintendo.png') || str_contains($lower, '/2x1/')) {
                return '';
            }

            return $image;
        } catch (\Throwable $e) {
            return '';
        }
    }
}
