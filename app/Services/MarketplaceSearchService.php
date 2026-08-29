<?php

namespace App\Services;

use App\Models\MarketplaceWatch;
use App\Models\Game;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class MarketplaceSearchService
{
    public function __construct(
        protected GameStorefrontService $storefrontService
    ) {
    }

    public function sections(): array
    {
        $databaseSections = $this->databaseSections();
        if (!empty($databaseSections)) {
            return $databaseSections;
        }

        return $this->defaultSections();
    }

    public function defaultSections(): array
    {
        return [
            [
                'title' => __('Consoles'),
                'items' => [
                    ['label' => 'Nintendo Switch OLED', 'query' => 'Nintendo Switch OLED', 'category' => __('Consoles')],
                    ['label' => 'Nintendo Switch Lite', 'query' => 'Nintendo Switch Lite', 'category' => __('Consoles')],
                    ['label' => 'Nintendo Switch 2', 'query' => 'Nintendo Switch 2', 'category' => __('Consoles')],
                ],
            ],
            [
                'title' => __('Acessorios'),
                'items' => [
                    ['label' => 'Joy-Con', 'query' => 'Joy-Con Nintendo Switch', 'category' => __('Acessorios')],
                    ['label' => 'Pro Controller', 'query' => 'Pro Controller Nintendo Switch', 'category' => __('Acessorios')],
                    ['label' => 'microSD', 'query' => 'microSD Nintendo Switch', 'category' => __('Acessorios')],
                    ['label' => 'Dock e carregador', 'query' => 'dock carregador Nintendo Switch', 'category' => __('Acessorios')],
                ],
            ],
            [
                'title' => __('Jogos e colecionaveis'),
                'items' => [
                    ['label' => 'Mario Kart', 'query' => 'Mario Kart Nintendo Switch', 'category' => __('Jogos e colecionaveis')],
                    ['label' => 'Zelda', 'query' => 'Zelda Nintendo Switch', 'category' => __('Jogos e colecionaveis')],
                    ['label' => 'Pokemon', 'query' => 'Pokemon Nintendo Switch', 'category' => __('Jogos e colecionaveis')],
                    ['label' => 'amiibo', 'query' => 'amiibo Nintendo', 'category' => __('Jogos e colecionaveis')],
                ],
            ],
        ];
    }

    public function seedDefaults(): int
    {
        if (!Schema::hasTable('marketplace_watches')) {
            return 0;
        }

        $created = 0;

        foreach ($this->defaultSections() as $section) {
            foreach ($section['items'] as $index => $item) {
                $watch = MarketplaceWatch::query()->firstOrCreate(
                    [
                        'query' => $item['query'],
                        'provider' => $item['provider'] ?? null,
                    ],
                    [
                        'title' => $item['label'],
                        'category' => $item['category'] ?? $section['title'],
                        'sort_order' => (($index + 1) * 10),
                        'is_active' => true,
                    ]
                );

                if ($watch->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        return $created;
    }

    public function automaticCardsForQuery(
        string $query,
        ?string $category = null,
        ?string $provider = null
    ): array {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        return collect($this->storefrontService->marketplaceLinksForQuery($query))
            ->whereIn('provider', ['mercadolivre', 'amazon'])
            ->when($provider, fn (Collection $links) => $links->where('provider', $provider))
            ->sortBy(fn (array $link) => match ($link['provider']) {
                'mercadolivre' => 0,
                'amazon' => 1,
                default => 5,
            })
            ->map(fn (array $link) => $this->mapLinkToCard($query, $link, $category))
            ->values()
            ->all();
    }

    public function featuredCards(?string $provider = null, ?string $category = null, int $limit = 12): array
    {
        return collect($this->sections())
            ->flatMap(function (array $section) {
                return collect($section['items'])->map(function (array $item) use ($section) {
                    return [
                        'label' => $item['label'],
                        'query' => $item['query'],
                        'category' => $item['category'] ?? $section['title'],
                    ];
                });
            })
            ->when($category, fn (Collection $items) => $items->where('category', $category))
            ->flatMap(fn (array $item) => $this->automaticCardsForQuery(
                query: $item['query'],
                category: $item['category'],
                provider: $provider
            ))
            ->take($limit)
            ->values()
            ->all();
    }

    public function catalogImageForQuery(string $query): ?string
    {
        return $this->resolveCatalogImageForQuery($query);
    }

    protected function mapLinkToCard(string $query, array $link, ?string $category = null): array
    {
        $catalogImage = $this->resolveCatalogImageForQuery($query);

        return [
            'provider' => (string) $link['provider'],
            'label' => (string) $link['label'],
            'title' => $query,
            'description' => __('Busca automatica por :query', ['query' => $query]),
            'category' => $category ?: __('Busca livre'),
            'url' => (string) $link['url'],
            'image_url' => $catalogImage,
            'is_affiliate' => (bool) ($link['is_affiliate'] ?? false),
        ];
    }

    protected function resolveCatalogImageForQuery(string $query): ?string
    {
        $normalizedQuery = trim($query);
        if ($normalizedQuery === '') {
            return null;
        }

        return Cache::remember(
            'offers:catalog-image:' . sha1(mb_strtolower($normalizedQuery, 'UTF-8')),
            now()->addHours(12),
            function () use ($normalizedQuery): ?string {
                if (!Schema::hasTable('games')) {
                    return null;
                }

                $candidate = Game::query()
                    ->select(['titleid', 'console', 'image', 'banner', 'title', 'filename'])
                    
                    ->whereNotNull('titleid')
                    ->where(function ($q) use ($normalizedQuery) {
                        $q->where('title', 'like', '%' . $normalizedQuery . '%')
                            ->orWhere('filename', 'like', '%' . $normalizedQuery . '%');
                    })
                    ->orderByRaw('CASE WHEN title LIKE ? THEN 0 ELSE 1 END', [$normalizedQuery . '%'])
                    ->orderByRaw('CASE WHEN title = ? THEN 0 ELSE 1 END', [$normalizedQuery])
                    ->orderByDesc('updated_at')
                    ->first();

                if (!$candidate) {
                    $tokens = collect(preg_split('/\s+/', mb_strtolower($normalizedQuery, 'UTF-8')) ?: [])
                        ->map(fn ($token) => trim((string) $token))
                        ->filter(fn ($token) => mb_strlen($token, 'UTF-8') >= 4)
                        ->take(4)
                        ->values();

                    if ($tokens->isNotEmpty()) {
                        $candidate = Game::query()
                            ->select(['titleid', 'console', 'image', 'banner', 'title', 'filename'])
                            
                            ->whereNotNull('titleid')
                            ->where(function ($q) use ($tokens) {
                                foreach ($tokens as $token) {
                                    $q->orWhereRaw('LOWER(COALESCE(title, "")) LIKE ?', ['%' . $token . '%'])
                                        ->orWhereRaw('LOWER(COALESCE(filename, "")) LIKE ?', ['%' . $token . '%']);
                                }
                            })
                            ->orderByDesc('updated_at')
                            ->first();
                    }
                }

                if (!$candidate) {
                    return $this->resolveMarketplaceReferenceImageForQuery($normalizedQuery)
                        ?: $this->resolveKeywordFallbackImageForQuery($normalizedQuery);
                }

                $assets = nps_resolve_game_assets(
                    titleId: (string) $candidate->titleid,
                    console: (string) ($candidate->console ?? 'Switch'),
                    image: (string) ($candidate->image ?? ''),
                    banner: (string) ($candidate->banner ?? '')
                );

                $image = trim((string) ($assets['image'] ?? '')) ?: null;
                if ($image !== null && str_contains(strtolower($image), 'tinfoil.media/')) {
                    $image = null;
                }

                return $image
                    ?: $this->resolveMarketplaceReferenceImageForQuery($normalizedQuery)
                    ?: $this->resolveKeywordFallbackImageForQuery($normalizedQuery);
            }
        );
    }

    protected function resolveMarketplaceReferenceImageForQuery(string $query): ?string
    {
        $siteId = trim((string) config('services.affiliates.marketplaces.mercadolivre.site_id', 'MLB'));
        if ($siteId === '') {
            $siteId = 'MLB';
        }

        try {
            $response = Http::timeout(8)
                ->acceptJson()
                ->get("https://api.mercadolibre.com/sites/{$siteId}/search", [
                    'q' => $query,
                    'limit' => 1,
                ]);
        } catch (\Throwable) {
            return null;
        }

        if (!$response->ok()) {
            return null;
        }

        $item = (array) data_get($response->json(), 'results.0', []);
        if (empty($item)) {
            return null;
        }

        $thumb = trim((string) (data_get($item, 'thumbnail') ?: data_get($item, 'secure_thumbnail', '')));
        if ($thumb === '' || !filter_var($thumb, FILTER_VALIDATE_URL)) {
            return null;
        }

        return preg_replace('/-I\.(jpg|jpeg|png|webp)$/i', '-O.$1', $thumb) ?: $thumb;
    }

    protected function resolveKeywordFallbackImageForQuery(string $query): ?string
    {
        $q = mb_strtolower(trim($query), 'UTF-8');
        if ($q === '') {
            return null;
        }

        $switchKeywords = ['switch', 'joy', 'controller', 'dock', 'carregador', 'microsd', 'amiibo', 'console', 'oled', 'lite'];
        foreach ($switchKeywords as $keyword) {
            if (str_contains($q, $keyword)) {
                return url('images/switch.png');
            }
        }

        $gameKeywords = ['zelda', 'mario', 'pokemon', 'kirby', 'metroid', 'smash', 'kart', 'party'];
        foreach ($gameKeywords as $keyword) {
            if (str_contains($q, $keyword)) {
                return url('assets/images/cartdrige.png');
            }
        }

        return url('images/switch.png');
    }

    protected function databaseSections(): array
    {
        if (!Schema::hasTable('marketplace_watches')) {
            return [];
        }

        $watches = MarketplaceWatch::query()
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get();

        if ($watches->isEmpty()) {
            return [];
        }

        return $watches
            ->groupBy(fn (MarketplaceWatch $watch) => (string) ($watch->category ?: __('Outros')))
            ->map(function (Collection $group, string $category) {
                return [
                    'title' => $category,
                    'items' => $group->map(fn (MarketplaceWatch $watch) => [
                        'label' => (string) $watch->title,
                        'query' => (string) $watch->query,
                        'category' => (string) ($watch->category ?: $category),
                        'provider' => $watch->provider ?: null,
                    ])->values()->all(),
                ];
            })
            ->values()
            ->all();
    }
}
