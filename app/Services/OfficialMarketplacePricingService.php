<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class OfficialMarketplacePricingService
{
    public function searchOffers(string $query, ?string $provider = null, int $limit = 6): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $offers = [];

        if ($provider === null || $provider === 'mercadolivre') {
            $offers = array_merge($offers, $this->searchMercadoLivre($query, $limit));
        }

        if ($provider === null || $provider === 'rakuten') {
            $offers = array_merge($offers, $this->searchRakuten($query, $limit));
        }

        return collect($offers)
            ->take($limit)
            ->values()
            ->all();
    }

    public function isMercadoLivreConfigured(): bool
    {
        return trim((string) config('services.affiliates.marketplaces.mercadolivre.access_token', '')) !== '';
    }

    public function isRakutenConfigured(): bool
    {
        return trim((string) config('services.affiliates.marketplaces.rakuten.access_token', '')) !== '';
    }

    public function hasConfiguredProvider(): bool
    {
        return $this->isMercadoLivreConfigured() || $this->isRakutenConfigured();
    }

    protected function searchMercadoLivre(string $query, int $limit): array
    {
        $token = trim((string) config('services.affiliates.marketplaces.mercadolivre.access_token', ''));
        $siteId = trim((string) config('services.affiliates.marketplaces.mercadolivre.site_id', 'MLB'));

        if ($token === '') {
            return [];
        }

        $response = Http::timeout(20)
            ->acceptJson()
            ->withToken($token)
            ->get("https://api.mercadolibre.com/sites/{$siteId}/search", [
                'q' => $query,
                'limit' => $limit,
            ]);

        if (!$response->ok()) {
            return [];
        }

        $results = (array) data_get($response->json(), 'results', []);

        return collect($results)->map(function (array $item) use ($query) {
            $price = $this->normalizeMoney(data_get($item, 'price'));
            $originalPrice = $this->normalizeMoney(data_get($item, 'original_price'));
            $currency = strtoupper(trim((string) data_get($item, 'currency_id', 'BRL')));
            $rawUrl = (string) data_get($item, 'permalink', '');
            $affiliateUrl = nps_affiliate_inject_provider_tracking($rawUrl, 'mercadolivre');
            $isAffiliate = nps_affiliate_has_provider_tracking($affiliateUrl, 'mercadolivre');

            return [
                'provider' => 'mercadolivre',
                'label' => 'Mercado Livre',
                'title' => (string) data_get($item, 'title', $query),
                'description' => __('Oferta oficial encontrada via API do Mercado Livre'),
                'category' => null,
                'url' => $affiliateUrl,
                'image_url' => $this->normalizeMarketplaceImageUrl((string) (data_get($item, 'thumbnail') ?: data_get($item, 'secure_thumbnail', ''))),
                'price_amount' => $price,
                'compare_at_amount' => $originalPrice,
                'currency' => $currency,
                'is_affiliate' => $isAffiliate,
                'meta' => [
                    'source' => 'mercadolivre_api',
                    'query' => $query,
                    'item_id' => data_get($item, 'id'),
                    'condition' => data_get($item, 'condition'),
                    'tracking_detected' => $isAffiliate ? 1 : 0,
                ],
            ];
        })
            ->filter(fn (array $item) => $item['url'] !== '' && $item['price_amount'] !== null)
            ->values()
            ->all();
    }

    protected function searchRakuten(string $query, int $limit): array
    {
        $apiUrl = trim((string) config('services.affiliates.marketplaces.rakuten.api_url', ''));
        $accessToken = trim((string) config('services.affiliates.marketplaces.rakuten.access_token', ''));
        $language = trim((string) config('services.affiliates.marketplaces.rakuten.language', 'en_US'));

        if ($apiUrl === '' || $accessToken === '') {
            return [];
        }

        $response = Http::timeout(20)
            ->accept('application/xml,text/xml')
            ->withHeaders([
                'Authorization' => 'Bearer ' . $accessToken,
            ])
            ->get($apiUrl, array_filter([
                'keyword' => $query,
                'language' => $language !== '' ? $language : null,
                'hits' => max(1, min(30, $limit)),
            ], static fn ($value) => $value !== null && $value !== ''));

        if (!$response->ok()) {
            return [];
        }

        try {
            $xml = @simplexml_load_string($response->body());
        } catch (\Throwable) {
            return [];
        }

        if (!$xml) {
            return [];
        }

        $items = $xml->item ?? [];
        $results = [];
        foreach ($items as $item) {
            $results[] = $item;
        }

        return collect($results)->map(function (\SimpleXMLElement $row) use ($query) {
            $basePrice = $this->normalizeMoney((string) ($row->price ?? ''));
            $salePrice = $this->normalizeMoney((string) ($row->saleprice ?? ''));
            $currentPrice = $salePrice ?? $basePrice;
            $compareAtAmount = null;
            if ($salePrice !== null && $basePrice !== null && $salePrice < $basePrice) {
                $compareAtAmount = $basePrice;
            }
            $currency = strtoupper(trim((string) ($row->price['currency'] ?? $row->saleprice['currency'] ?? '')));
            $primaryCategory = trim((string) ($row->category->primary ?? ''));
            $secondaryCategory = trim((string) ($row->category->secondary ?? ''));

            return [
                'provider' => 'rakuten',
                'label' => 'Rakuten',
                'title' => trim((string) ($row->productname ?? '')) ?: $query,
                'description' => __('Oferta oficial encontrada via API da Rakuten'),
                'category' => $primaryCategory !== '' ? $primaryCategory : null,
                'url' => trim((string) ($row->linkurl ?? '')),
                'image_url' => $this->normalizeMarketplaceImageUrl(trim((string) ($row->imageurl ?? ''))),
                'price_amount' => $currentPrice,
                'compare_at_amount' => $compareAtAmount,
                'currency' => $currency !== '' ? $currency : 'USD',
                'is_affiliate' => true,
                'meta' => [
                    'source' => 'rakuten_api',
                    'query' => $query,
                    'mid' => trim((string) ($row->mid ?? '')),
                    'merchant_name' => trim((string) ($row->merchantname ?? '')),
                    'link_id' => trim((string) ($row->linkid ?? '')),
                    'sku' => trim((string) ($row->sku ?? '')),
                    'upc_code' => trim((string) ($row->upccode ?? '')),
                    'category_secondary' => $secondaryCategory !== '' ? $secondaryCategory : null,
                ],
            ];
        })
            ->filter(fn (array $item) => $item['url'] !== '' && $item['price_amount'] !== null)
            ->values()
            ->all();
    }

    protected function normalizeMoney(mixed $amount): ?float
    {
        if ($amount === null || $amount === '' || !is_numeric($amount)) {
            return null;
        }

        return round((float) $amount, 2);
    }

    protected function normalizeMarketplaceImageUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        if (str_contains($url, 'mlstatic.com')) {
            $url = preg_replace('/-I\.(jpg|jpeg|png|webp)$/i', '-O.$1', $url) ?: $url;
        }

        return $url;
    }
}
