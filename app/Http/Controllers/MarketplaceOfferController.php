<?php

namespace App\Http\Controllers;

use App\Models\MarketplaceOffer;
use App\Services\GameStorefrontService;
use App\Services\MarketplaceSearchService;
use App\Services\OfficialMarketplacePricingService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MarketplaceOfferController extends Controller
{
    public function index(
        Request $request,
        GameStorefrontService $storefrontService,
        MarketplaceSearchService $marketplaceSearchService,
        OfficialMarketplacePricingService $officialMarketplacePricingService
    ): View
    {
        $allowedProviders = ['amazon', 'mercadolivre'];
        $provider = strtolower(trim((string) $request->query('provider', '')));
        if ($provider !== '' && !in_array($provider, $allowedProviders, true)) {
            $provider = '';
        }
        $category = trim((string) $request->query('category', ''));
        $search = trim((string) $request->query('q', ''));

        $offers = MarketplaceOffer::query()
            ->where('is_active', true)
            ->whereIn('provider', $allowedProviders)
            ->when($provider !== '', fn ($query) => $query->where('provider', $provider))
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('title', 'like', '%' . $search . '%')
                        ->orWhere('platform', 'like', '%' . $search . '%')
                        ->orWhere('category', 'like', '%' . $search . '%');
                });
            })
            ->orderByRaw('CASE WHEN compare_at_amount IS NOT NULL AND price_amount IS NOT NULL AND compare_at_amount > price_amount THEN 0 ELSE 1 END')
            ->orderBy('sort_order')
            ->orderByDesc('updated_at')
            ->paginate(24)
            ->withQueryString();

        $automaticOffers = $search !== ''
            ? $marketplaceSearchService->automaticCardsForQuery(
                query: $search,
                category: $category !== '' ? $category : null,
                provider: $provider !== '' ? $provider : null
            )
            : $marketplaceSearchService->featuredCards(
                provider: $provider !== '' ? $provider : null,
                category: $category !== '' ? $category : null,
                limit: 12
            );

        $officialProvider = $provider === 'mercadolivre' ? 'mercadolivre' : null;
        $officialOffers = $search !== '' && $provider !== 'amazon'
            ? $officialMarketplacePricingService->searchOffers(
                query: $search,
                provider: $officialProvider ?? 'mercadolivre',
                limit: 6
            )
            : [];
        $officialOffers = collect($officialOffers)
            ->map(function (array $offer) use ($marketplaceSearchService) {
                if (empty($offer['image_url'])) {
                    $offer['image_url'] = $marketplaceSearchService->catalogImageForQuery((string) ($offer['title'] ?? ''));
                }

                return $offer;
            })
            ->values()
            ->all();

        $offers->setCollection(
            $offers->getCollection()->map(function (MarketplaceOffer $offer) use ($marketplaceSearchService) {
                if (empty($offer->image_url)) {
                    $offer->setAttribute('resolved_image_url', $marketplaceSearchService->catalogImageForQuery((string) $offer->title));
                } else {
                    $offer->setAttribute('resolved_image_url', (string) $offer->image_url);
                }

                return $offer;
            })
        );

        $quickSections = collect($marketplaceSearchService->sections())
            ->map(function (array $section) use ($storefrontService) {
                $items = collect($section['items'])->map(function (array $item) use ($storefrontService) {
                    return [
                        'label' => $item['label'],
                        'query' => $item['query'],
                        'links' => collect($storefrontService->marketplaceLinksForQuery($item['query']))
                            ->whereIn('provider', ['mercadolivre', 'amazon'])
                            ->sortBy(fn ($link) => match ($link['provider']) {
                                'mercadolivre' => 0,
                                'amazon' => 1,
                                default => 5,
                            })
                            ->values()
                            ->all(),
                    ];
                })->all();

                return [
                    'title' => $section['title'],
                    'items' => $items,
                ];
            })
            ->all();

        $providers = [
            'amazon' => 'Amazon',
            'mercadolivre' => 'Mercado Livre',
        ];

        $categories = MarketplaceOffer::query()
            ->where('is_active', true)
            ->whereIn('provider', $allowedProviders)
            ->whereNotNull('category')
            ->orderBy('category')
            ->distinct()
            ->pluck('category')
            ->merge(collect($marketplaceSearchService->sections())->pluck('title'))
            ->unique()
            ->sort()
            ->values();

        return view('offers.index', [
            'offers' => $offers,
            'automaticOffers' => $automaticOffers,
            'officialOffers' => $officialOffers,
            'providers' => $providers,
            'categories' => $categories,
            'activeProvider' => $provider,
            'activeCategory' => $category,
            'search' => $search,
            'quickSections' => $quickSections,
            'officialMarketplaceReady' => $officialMarketplacePricingService->hasConfiguredProvider(),
        ]);
    }
}
