<?php

namespace App\Console\Commands;

use App\Models\MarketplaceOffer;
use App\Services\MarketplaceSearchService;
use App\Services\OfficialMarketplacePricingService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SyncMarketplaceOffers extends Command
{
    protected $signature = 'offers:sync-marketplaces
        {--provider= : Filtra por marketplace}
        {--category= : Filtra por categoria}
        {--query= : Sincroniza apenas uma busca especifica}
        {--limit=24 : Limita a quantidade de registros processados}
        {--official-prices : Tenta enriquecer com precos reais via APIs oficiais suportadas}';

    protected $description = 'Materializa buscas monitoradas de Amazon e Mercado Livre na tabela de ofertas';

    public function __construct(
        protected MarketplaceSearchService $marketplaceSearchService,
        protected OfficialMarketplacePricingService $officialMarketplacePricingService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $provider = trim((string) $this->option('provider')) ?: null;
        $category = trim((string) $this->option('category')) ?: null;
        $query = trim((string) $this->option('query')) ?: null;
        $limit = max(1, (int) $this->option('limit'));
        $officialPrices = (bool) $this->option('official-prices');

        $items = $query !== null
            ? $this->marketplaceSearchService->automaticCardsForQuery($query, $category, $provider)
            : $this->marketplaceSearchService->featuredCards($provider, $category, $limit);

        $officialItems = [];
        if ($officialPrices) {
            $queries = $query !== null
                ? collect([$query])
                : collect($this->marketplaceSearchService->sections())
                    ->flatMap(fn (array $section) => collect($section['items'])->pluck('query'))
                    ->unique()
                    ->take($limit);

            $officialItems = $queries
                ->flatMap(fn (string $watchedQuery) => $this->officialMarketplacePricingService->searchOffers(
                    query: $watchedQuery,
                    provider: $provider,
                    limit: 3
                ))
                ->take($limit)
                ->values()
                ->all();
        }

        $items = collect($items)
            ->concat($officialItems)
            ->unique(fn (array $item) => strtolower(($item['provider'] ?? '') . '|' . ($item['url'] ?? '')))
            ->take($limit)
            ->values()
            ->all();

        $processed = 0;
        $created = 0;
        $updated = 0;

        foreach (array_slice($items, 0, $limit) as $item) {
            $offer = MarketplaceOffer::query()->updateOrCreate(
                [
                    'provider' => (string) $item['provider'],
                    'title' => (string) $item['title'],
                    'url' => (string) $item['url'],
                ],
                [
                    'category' => $item['category'] ?? null,
                    'platform' => 'Nintendo',
                    'slug' => Str::slug($item['title'] . '-' . $item['provider']),
                    'image_url' => $item['image_url'] ?? null,
                    'price_amount' => $item['price_amount'] ?? null,
                    'compare_at_amount' => $item['compare_at_amount'] ?? null,
                    'currency' => $item['currency'] ?? 'BRL',
                    'is_affiliate' => (bool) ($item['is_affiliate'] ?? false),
                    'is_active' => true,
                    'sort_order' => isset($item['price_amount']) && $item['price_amount'] !== null ? 40 : 120,
                    'meta' => array_merge([
                        'source' => isset($item['price_amount']) && $item['price_amount'] !== null
                            ? 'official_marketplace_api'
                            : 'automated_search',
                        'label' => $item['label'] ?? null,
                        'description' => $item['description'] ?? null,
                        'query' => $item['title'] ?? $query,
                    ], (array) ($item['meta'] ?? [])),
                ]
            );

            $processed++;
            if ($offer->wasRecentlyCreated) {
                $created++;
            } else {
                $updated++;
            }
        }

        $this->table(
            ['processed', 'created', 'updated', 'provider', 'category', 'query'],
            [[
                $processed,
                $created,
                $updated,
                $provider ?? 'all',
                $category ?? 'all',
                $query ?? 'featured',
            ]]
        );

        return self::SUCCESS;
    }
}
