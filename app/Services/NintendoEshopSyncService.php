<?php

namespace App\Services;

use App\Models\Game;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class NintendoEshopSyncService
{
    public function __construct(
        protected HttpFactory $http
    ) {
    }

    public function sync(array $options = []): array
    {
        $this->ensureEshopTables();

        $region = strtoupper(trim((string) ($options['region'] ?? 'BR')));
        $limit = max(1, (int) ($options['limit'] ?? 100));
        $refreshLinked = (bool) ($options['refresh_linked'] ?? false);
        $query = trim((string) ($options['query'] ?? ''));

        $targets = $refreshLinked
            ? $this->linkedTargets($region, $limit, $query)
            : $this->unlinkedTargets($region, $limit, $query);

        $stats = [
            'region' => $region,
            'targets' => $targets->count(),
            'processed' => 0,
            'upserted' => 0,
            'linked_games' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];

        foreach ($targets as $target) {
            try {
                $product = $this->fetchProductFromUrl($target['url'], $region);
                if (!$product) {
                    $stats['skipped']++;
                    continue;
                }

                $stats['upserted'] += $this->upsertProduct($product, $region) ? 1 : 0;
                $stats['linked_games'] += $this->linkGamesForProduct($product, $target);
                $stats['processed']++;
            } catch (\Throwable $e) {
                report($e);
                $stats['failed']++;
            }
        }

        return $stats;
    }

    public function unlinkedTargets(string $region, int $limit, string $query = ''): Collection
    {
        $games = Game::query()
            ->select(['id', 'titleid', 'title', 'filename', 'console', 'eshop_nsuid'])
            ->where('status', 'active')
            ->where(function ($builder) {
                $builder->whereNull('deleted_at');
            })
            ->where(function ($builder) {
                $builder->whereRaw('LOWER(COALESCE(console, "")) like ?', ['%switch%'])
                    ->orWhereNull('console');
            })
            ->when($query !== '', function ($builder) use ($query) {
                $builder->where(function ($nested) use ($query) {
                    $nested->where('title', 'like', '%' . $query . '%')
                        ->orWhere('filename', 'like', '%' . $query . '%')
                        ->orWhere('titleid', 'like', '%' . $query . '%');
                });
            })
            ->where(function ($builder) {
                $builder->whereNull('eshop_nsuid')
                    ->orWhereRaw("TRIM(COALESCE(eshop_nsuid, '')) = ''");
            })
            ->orderByRaw("COALESCE(title, '') ASC")
            ->orderBy('updated_at')
            ->limit(max($limit * 8, 500))
            ->get();

        if ($games->isEmpty()) {
            return collect();
        }

        $gamesBySlug = [];
        foreach ($games as $game) {
            foreach ($this->gameSlugCandidates($game->title ?: $game->filename) as $slug) {
                $gamesBySlug[$slug][] = [
                    'id' => (int) $game->id,
                    'titleid' => (string) $game->titleid,
                    'title' => (string) ($game->title ?: $game->filename ?: ''),
                ];
            }
        }

        $targets = collect();
        foreach ($this->fetchSitemapEntries($region) as $entry) {
            $slugKey = $entry['slug_key'];
            if (!isset($gamesBySlug[$slugKey])) {
                continue;
            }

            $targets->push([
                'url' => $entry['url'],
                'slug' => $entry['slug'],
                'slug_key' => $slugKey,
                'games' => collect($gamesBySlug[$slugKey])->unique('id')->values()->all(),
            ]);

            if ($targets->count() >= $limit) {
                break;
            }
        }

        return $targets;
    }

    public function linkedTargets(string $region, int $limit, string $query = ''): Collection
    {
        $this->ensureEshopTables();

        $rows = DB::table('games')
            ->join('eshop_titles', 'eshop_titles.nsuid', '=', 'games.eshop_nsuid')
            ->select([
                'eshop_titles.nsuid',
                'eshop_titles.region',
                'eshop_titles.product_url',
                'eshop_titles.slug',
                'games.titleid',
                'games.title',
            ])
            ->where('games.status', 'active')
            ->whereNotNull('games.eshop_nsuid')
            ->whereRaw("TRIM(COALESCE(eshop_titles.product_url, '')) <> ''")
            ->when($query !== '', function ($builder) use ($query) {
                $builder->where(function ($nested) use ($query) {
                    $nested->where('games.title', 'like', '%' . $query . '%')
                        ->orWhere('games.titleid', 'like', '%' . $query . '%')
                        ->orWhere('eshop_titles.slug', 'like', '%' . Str::slug($query) . '%');
                });
            })
            ->orderByRaw(
                "CASE
                    WHEN UPPER(TRIM(COALESCE(eshop_titles.region, ''))) = ? THEN 0
                    WHEN UPPER(TRIM(COALESCE(eshop_titles.region, ''))) = 'BR' THEN 1
                    ELSE 2
                END",
                [strtoupper(trim($region))]
            )
            ->orderBy('eshop_titles.last_synced_at')
            ->limit($limit)
            ->get();

        return collect($rows)->map(function ($row) use ($region) {
            return [
                'url' => $this->localizedProductUrl((string) $row->product_url, $region),
                'slug' => (string) $row->slug,
                'slug_key' => $this->normalizeSlugKey((string) $row->slug),
                'games' => [[
                    'titleid' => (string) $row->titleid,
                    'title' => (string) ($row->title ?? ''),
                ]],
                'nsuid' => (string) $row->nsuid,
            ];
        });
    }

    public function fetchSitemapEntries(string $region = 'US'): Collection
    {
        $locale = $this->localeFromRegion($region);
        $url = sprintf('https://www.nintendo.com/%s/store/sitemap.xml', $locale);
        $xml = $this->http->timeout(60)->retry(2, 500)->get($url)->throw()->body();

        if (!preg_match_all('#<loc>(https://www\.nintendo\.com/' . preg_quote($locale, '#') . '/store/products/[^<]+)</loc>#', $xml, $matches)) {
            return collect();
        }

        return collect($matches[1])->map(function (string $productUrl) {
            $slug = Str::of($productUrl)->beforeLast('/')->afterLast('/')->toString();

            return [
                'url' => $productUrl,
                'slug' => $slug,
                'slug_key' => $this->normalizeSlugKey($slug),
            ];
        });
    }

    public function fetchProductFromUrl(string $url, string $region = 'US'): ?array
    {
        $html = $this->http->timeout(60)->retry(2, 500)->get($url)->throw()->body();

        if (!preg_match('#<script id="__NEXT_DATA__" type="application/json">(.*?)</script>#s', $html, $match)) {
            return null;
        }

        $payload = json_decode($match[1], true);
        if (!is_array($payload)) {
            throw new RuntimeException('Nintendo product payload invalido.');
        }

        $apollo = $payload['props']['pageProps']['initialApolloState'] ?? null;
        if (!is_array($apollo)) {
            return null;
        }

        $slug = Str::of(parse_url($url, PHP_URL_PATH) ?: '')->beforeLast('/')->afterLast('/')->toString();
        $product = $this->selectBestProduct($apollo, $slug);

        if (!$product) {
            return null;
        }

        $screenshots = collect($product['productGallery'] ?? [])
            ->filter(fn ($asset) => strtolower(trim((string) ($asset['resourceType'] ?? 'image'))) === 'image')
            ->map(fn ($asset) => $this->cloudinaryAssetUrl($asset))
            ->filter()
            ->values()
            ->all();

        $iconUrl = $this->cloudinaryAssetUrl($product['productImage({"shape":"square"})'] ?? null)
            ?? $this->cloudinaryAssetUrl($product['productImage'] ?? null);
        $heroUrl = $this->cloudinaryAssetUrl($product['productHeroBanner'] ?? null)
            ?? $this->cloudinaryAssetUrl($product['heroBanner'] ?? null)
            ?? $screenshots[0]
            ?? $iconUrl;
        $bannerUrl = $heroUrl ?? $iconUrl;

        $prices = $product['prices({"personalized":false})'] ?? [];
        $regularPrice = $prices['regularPrice'] ?? null;
        $finalPrice = $prices['finalPrice'] ?? null;

        return [
            'nsuid' => trim((string) ($product['nsuid'] ?? '')),
            'region' => strtoupper($region),
            'slug' => $slug,
            'product_url' => $url,
            'title' => trim((string) ($product['name'] ?? '')) ?: null,
            'title_normalized' => $this->normalizeTitle((string) ($product['name'] ?? '')),
            'description' => trim((string) ($product['shortDescription'] ?? $product['description'] ?? '')) ?: null,
            'developers' => trim((string) ($product['developer'] ?? '')) ?: null,
            'publishers' => trim((string) ($product['softwarePublisher'] ?? $product['manufacturer'] ?? '')) ?: null,
            'genres' => collect($product['tags']['genres'] ?? [])
                ->map(fn ($genre) => trim((string) ($genre['label'] ?? '')))
                ->filter()
                ->values()
                ->all(),
            'release_date' => $this->normalizeDate($product['releaseDate'] ?? null),
            'players' => $product['numberOfPlayers']['system']['label'] ?? null,
            'icon_url' => $iconUrl,
            'hero_url' => $heroUrl,
            'banner_url' => $bannerUrl,
            'screenshots' => $screenshots,
            'price_base' => is_numeric($regularPrice) ? round((float) $regularPrice, 2) : null,
            'price_discount' => is_numeric($finalPrice) ? round((float) $finalPrice, 2) : null,
            'currency' => trim((string) ($prices['currency'] ?? '')) ?: null,
            'platform_code' => trim((string) ($product['platform']['code'] ?? '')) ?: null,
            'age_rating' => $this->extractAgeRating($product),
            'last_synced_at' => now(),
        ];
    }

    public function upsertProduct(array $product, string $region = 'US'): bool
    {
        $this->ensureEshopTables();

        if (($product['nsuid'] ?? '') === '' || ($product['title'] ?? '') === '') {
            return false;
        }

        $payload = [
                'region' => strtoupper($region),
                'slug' => $product['slug'] ?? null,
                'product_url' => $product['product_url'] ?? null,
                'title' => $product['title'],
                'title_normalized' => $product['title_normalized'] ?? $this->normalizeTitle((string) $product['title']),
                'description' => $product['description'] ?? null,
                'developers' => $product['developers'] ?? null,
                'publishers' => $product['publishers'] ?? null,
                'genres' => !empty($product['genres']) ? json_encode(array_values($product['genres'])) : null,
                'release_date' => $product['release_date'] ?? null,
                'players' => $product['players'] ?? null,
                'icon_url' => $product['icon_url'] ?? null,
                'hero_url' => $product['hero_url'] ?? null,
                'banner_url' => $product['banner_url'] ?? null,
                'screenshots' => !empty($product['screenshots']) ? json_encode(array_values($product['screenshots'])) : null,
                'price_base' => $product['price_base'] ?? null,
                'price_discount' => $product['price_discount'] ?? null,
                'currency' => $product['currency'] ?? null,
                'last_synced_at' => $product['last_synced_at'] ?? now(),
            ];

        if (Schema::hasColumn('eshop_titles', 'age_rating')) {
            $payload['age_rating'] = $product['age_rating'] ?? null;
        }

        DB::table('eshop_titles')->updateOrInsert(
            ['nsuid' => $product['nsuid']],
            $payload
        );

        $this->recordPriceSnapshot($product, $region);

        return true;
    }

    public function linkGamesForProduct(array $product, array $target = []): int
    {
        $nsuid = trim((string) ($product['nsuid'] ?? ''));
        if ($nsuid === '') {
            return 0;
        }

        $linked = 0;
        $titleNormalized = $this->normalizeTitle((string) ($product['title'] ?? ''));
        $slugKey = $this->normalizeSlugKey((string) ($product['slug'] ?? ''));
        $games = collect($target['games'] ?? []);

        foreach ($games as $game) {
            $gameTitle = (string) ($game['title'] ?? '');
            $matchesTitle = $titleNormalized !== '' && $this->normalizeTitle($gameTitle) === $titleNormalized;
            $matchesSlug = $slugKey !== '' && in_array($slugKey, $this->gameSlugCandidates($gameTitle), true);

            if (!$matchesTitle && !$matchesSlug) {
                continue;
            }

            $linked += DB::table('games')
                ->where('titleid', (string) ($game['titleid'] ?? ''))
                ->update([
                    'eshop_nsuid' => $nsuid,
                    'eshop_region' => strtoupper((string) ($product['region'] ?? 'US')),
                    'age_rating' => $product['age_rating'] ?? null,
                    'updated_at' => now(),
                ]);

            if (!empty($product['age_rating'])) {
                DB::table('gamedata')
                    ->where('titleid', (string) ($game['titleid'] ?? ''))
                    ->update(['age_rating' => (string) $product['age_rating']]);
            }
        }

        return $linked;
    }

    protected function selectBestProduct(array $apolloState, string $slug): ?array
    {
        $products = collect($apolloState)
            ->filter(fn ($value, $key) => str_starts_with((string) $key, 'Product:{'))
            ->filter(fn ($value) => is_array($value))
            ->values();

        if ($products->isEmpty()) {
            return null;
        }

        $normalizedSlug = $this->normalizeSlugKey($slug);

        return $products
            ->sortByDesc(function (array $product) use ($normalizedSlug) {
                $productSlug = $this->normalizeSlugKey((string) ($product['urlKey'] ?? ''));
                $platformCode = strtoupper(trim((string) ($product['platform']['code'] ?? '')));
                $hasNsuid = trim((string) ($product['nsuid'] ?? '')) !== '';
                $isGame = strtoupper(trim((string) ($product['topLevelCategory']['code'] ?? ''))) === 'GAMES';
                $isSwitch = in_array($platformCode, ['NINTENDO_SWITCH', 'HAC'], true);
                $isSwitch2 = $platformCode === 'NINTENDO_SWITCH_2';

                return ($productSlug === $normalizedSlug ? 1000 : 0)
                    + ($hasNsuid ? 400 : 0)
                    + ($isGame ? 200 : 0)
                    + ($isSwitch ? 100 : 0)
                    + ($isSwitch2 ? 50 : 0);
            })
            ->first(function (array $product) {
                return trim((string) ($product['nsuid'] ?? '')) !== '';
            });
    }

    protected function cloudinaryAssetUrl(mixed $asset): ?string
    {
        if (!is_array($asset)) {
            return null;
        }

        $resourceType = strtolower(trim((string) ($asset['resourceType'] ?? 'image')));
        if ($resourceType !== '' && $resourceType !== 'image') {
            return null;
        }

        $url = trim((string) ($asset['url'] ?? ''));
        if ($url !== '') {
            return $url;
        }

        $publicId = trim((string) ($asset['publicId'] ?? ''));
        if ($publicId === '') {
            return null;
        }

        return 'https://assets.nintendo.com/image/upload/f_auto/q_auto/' . ltrim($publicId, '/');
    }

    protected function extractAgeRating(array $product): ?string
    {
        $candidates = [
            data_get($product, 'ageRating.label'),
            data_get($product, 'ageRating.value'),
            data_get($product, 'esrbRating.label'),
            data_get($product, 'esrb.label'),
            data_get($product, 'contentRating.label'),
            data_get($product, 'rating.label'),
        ];

        foreach ($candidates as $candidate) {
            $normalized = $this->normalizeAgeRatingCandidate((string) $candidate);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        $tags = collect(data_get($product, 'tags', []))
            ->flatten(2)
            ->map(fn ($item) => is_scalar($item) ? (string) $item : '')
            ->filter()
            ->values();
        foreach ($tags as $tag) {
            $normalized = $this->normalizeAgeRatingCandidate((string) $tag);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        return null;
    }

    protected function normalizeAgeRatingCandidate(string $value): ?string
    {
        $raw = strtoupper(trim($value));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/\b(18)\+?\b/', $raw) === 1 || str_contains($raw, 'ADULT')) return '18+';
        if (preg_match('/\b(16)\+?\b/', $raw) === 1) return '16+';
        if (preg_match('/\b(14)\+?\b/', $raw) === 1 || str_contains($raw, 'TEEN')) return '14+';
        if (preg_match('/\b(12)\+?\b/', $raw) === 1) return '12+';
        if (preg_match('/\b(10)\+?\b/', $raw) === 1 || str_contains($raw, 'EVERYONE 10')) return '10+';
        if (str_contains($raw, 'EVERYONE') || str_contains($raw, 'LIVRE') || str_contains($raw, 'ALL')) return 'L';

        return null;
    }

    protected function normalizeDate(mixed $value): ?string
    {
        if (!$value) {
            return null;
        }

        try {
            return \Carbon\Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    protected function normalizeTitle(string $title): string
    {
        $title = str_replace(['™', '®', '©', '–', '—'], [' ', ' ', ' ', '-', '-'], $title);
        $title = Str::ascii($title);
        $title = Str::lower($title);
        $title = preg_replace('/[^a-z0-9]+/', ' ', $title);

        return trim((string) preg_replace('/\s+/', ' ', (string) $title));
    }

    protected function normalizeSlugKey(string $slug): string
    {
        $slug = Str::of($slug)
            ->lower()
            ->replaceMatches('/-(switch-2|switch|us)$/', '')
            ->replaceMatches('/-\d{5,}$/', '')
            ->replaceMatches('/-\d{11,16}-(switch-2|switch)$/', '')
            ->replaceMatches('/-\d{11,16}$/', '')
            ->replaceMatches('/[^a-z0-9-]+/', '-')
            ->trim('-')
            ->toString();

        return $slug;
    }

    protected function gameSlugCandidates(?string $title): array
    {
        $title = trim((string) $title);
        if ($title === '') {
            return [];
        }

        $base = Str::slug(str_replace(['™', '®', '©', '–', '—'], ' ', $title), '-');
        if ($base === '') {
            return [];
        }

        $variants = [
            $base,
            $this->normalizeSlugKey($base),
        ];

        $withoutEdition = Str::of($base)
            ->replaceMatches('/-(nintendo-switch-2-edition|nintendo-switch-edition|switch-2-edition|switch-edition)$/', '')
            ->toString();

        if ($withoutEdition !== '') {
            $variants[] = $withoutEdition;
            $variants[] = $this->normalizeSlugKey($withoutEdition);
        }

        return collect($variants)->filter()->unique()->values()->all();
    }

    protected function localeFromRegion(string $region): string
    {
        return match (strtoupper(trim($region))) {
            'BR' => 'pt-br',
            'US', '' => 'us',
            default => strtolower(trim($region)),
        };
    }

    protected function localizedProductUrl(string $url, string $region): string
    {
        $url = trim($url);
        if ($url === '') {
            return $url;
        }

        $locale = $this->localeFromRegion($region);

        return (string) preg_replace(
            '#https://www\.nintendo\.com/[^/]+/store/#i',
            'https://www.nintendo.com/' . $locale . '/store/',
            $url
        );
    }

    protected function recordPriceSnapshot(array $product, string $region): void
    {
        if (!Schema::hasTable('eshop_price_histories')) {
            return;
        }

        $nsuid = trim((string) ($product['nsuid'] ?? ''));
        if ($nsuid === '') {
            return;
        }

        $base = $product['price_base'] ?? null;
        $discount = $product['price_discount'] ?? null;
        $currency = trim((string) ($product['currency'] ?? '')) ?: null;

        if ($base === null && $discount === null && $currency === null) {
            return;
        }

        $latest = DB::table('eshop_price_histories')
            ->where('nsuid', $nsuid)
            ->where('region', strtoupper(trim($region)))
            ->orderByDesc('captured_at')
            ->first(['price_base', 'price_discount', 'currency', 'captured_at']);

        $samePrice = $latest
            && (string) $latest->price_base === (string) $base
            && (string) $latest->price_discount === (string) $discount
            && strtoupper(trim((string) $latest->currency)) === strtoupper((string) $currency);

        $capturedToday = $latest
            && $latest->captured_at
            && now()->isSameDay(\Carbon\Carbon::parse($latest->captured_at));

        if ($samePrice && $capturedToday) {
            return;
        }

        DB::table('eshop_price_histories')->insert([
            'nsuid' => $nsuid,
            'region' => strtoupper(trim($region)) ?: null,
            'price_base' => $base,
            'price_discount' => $discount,
            'currency' => $currency,
            'captured_at' => $product['last_synced_at'] ?? now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function ensureEshopTables(): void
    {
        if (!Schema::hasTable('eshop_titles')) {
            throw new RuntimeException('Tabela eshop_titles ausente neste ambiente.');
        }
    }
}
