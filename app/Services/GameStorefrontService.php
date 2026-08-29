<?php

namespace App\Services;

use App\Models\Game;
use App\Models\GamePurchaseLink;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class GameStorefrontService
{
    public function forGame(Game $game): array
    {
        // 🔥 SEM eShop — sistema agora é B2-first
        return [
            'eshop' => null,
            'offer' => null,
            'links' => $this->buildLinks($game),
        ];
    }

    public function buildOffer(?array $eshop): ?array
    {
        // 🔥 completamente desativado
        return null;
    }

    public function buildLinks(Game $game, ?array $eshop = null): array
    {
        $query = trim((string) ($game->title ?? $game->filename ?? ''));

        if ($query === '') {
            return [];
        }

        $links = collect();

        // 🔥 marketplaces apenas
        foreach ((array) config('services.affiliates.marketplaces', []) as $provider => $providerConfig) {
            if (!(bool) ($providerConfig['enabled'] ?? false)) {
                continue;
            }

            $link = $this->buildSearchLink(
                provider: (string) $provider,
                label: (string) ($providerConfig['label'] ?? Str::headline((string) $provider)),
                template: (string) ($providerConfig['search_url'] ?? ''),
                query: $query,
                affiliateValue: (string) ($providerConfig['affiliate_code'] ?? ''),
                affiliateParam: (string) ($providerConfig['affiliate_param'] ?? ''),
                extra: []
            );

            if ($link) {
                $links->push($link);
            }
        }

        $manualLinks = $this->manualLinksFor($game);

        return $manualLinks
            ->concat($links)
            ->unique(fn (array $link) => strtolower($link['provider'] . '|' . $link['url']))
            ->sortBy([
                ['is_primary', 'desc'],
                ['health_rank', 'asc'],
                ['sort_order', 'asc'],
                ['label', 'asc'],
            ])
            ->values()
            ->all();
    }

    public function marketplaceLinksForQuery(string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $links = collect();

        foreach ((array) config('services.affiliates.marketplaces', []) as $provider => $providerConfig) {
            if (!(bool) ($providerConfig['enabled'] ?? false)) {
                continue;
            }

            $link = $this->buildSearchLink(
                provider: (string) $provider,
                label: (string) ($providerConfig['label'] ?? Str::headline((string) $provider)),
                template: (string) ($providerConfig['search_url'] ?? ''),
                query: $query,
                affiliateValue: (string) ($providerConfig['affiliate_code'] ?? ''),
                affiliateParam: (string) ($providerConfig['affiliate_param'] ?? ''),
                extra: []
            );

            if ($link) {
                $links->push($link);
            }
        }

        return $links->values()->all();
    }

    public function normalizeMoney(mixed $amount): ?float
    {
        if ($amount === null || $amount === '' || !is_numeric($amount)) {
            return null;
        }

        $value = (float) $amount;

        if ((int) $value === $value && $value >= 1000) {
            $value /= 100;
        }

        return round($value, 2);
    }

    public function formatMoney(float $amount, string $currency = ''): string
    {
        return match ($currency) {
            'BRL' => 'R$ ' . number_format($amount, 2, ',', '.'),
            'USD' => '$' . number_format($amount, 2, '.', ','),
            'EUR' => 'EUR ' . number_format($amount, 2, ',', '.'),
            default => number_format($amount, 2, ',', '.'),
        };
    }

    protected function manualLinksFor(Game $game): Collection
    {
        $links = $game->relationLoaded('purchaseLinks')
            ? $game->purchaseLinks
            : GamePurchaseLink::query()
                ->where('titleid', $game->titleid)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get();

        return collect($links)->map(function (GamePurchaseLink $link) {
            return [
                'provider' => (string) $link->provider,
                'label' => (string) $link->label,
                'url' => (string) $link->url,
                'is_affiliate' => (bool) $link->is_affiliate,
                'is_primary' => false,
                'sort_order' => (int) $link->sort_order,
                'price_amount' => $link->price_amount !== null ? (float) $link->price_amount : null,
                'display_price' => $link->price_amount !== null
                    ? $this->formatMoney((float) $link->price_amount, (string) ($link->currency ?? ''))
                    : null,
                'display_compare_at' => $link->compare_at_amount !== null
                    ? $this->formatMoney((float) $link->compare_at_amount, (string) ($link->currency ?? ''))
                    : null,
                'health_status' => $link->last_http_status,
                'health_rank' => nps_affiliate_health_rank($link->last_http_status),
                'health_label' => nps_affiliate_health_label($link->last_http_status),
                'meta' => (array) ($link->meta ?? []),
            ];
        });
    }

    protected function buildSearchLink(
        string $provider,
        string $label,
        string $template,
        string $query,
        string $affiliateValue = '',
        string $affiliateParam = '',
        array $extra = []
    ): ?array {
        $template = trim($template);

        if ($template === '') {
            return null;
        }

        // substitui placeholders
        $url = str_contains($template, '{query}') || str_contains($template, '{query_slug}')
            ? str_replace(
                ['{query}', '{query_slug}'],
                [rawurlencode($query), \Illuminate\Support\Str::slug($query, '-')],
                $template
            )
            : $template;

        // injeta afiliado simples (sem helper)
        if ($affiliateParam !== '' && $affiliateValue !== '') {
            $separator = str_contains($url, '?') ? '&' : '?';
            $url .= $separator . urlencode($affiliateParam) . '=' . urlencode($affiliateValue);
        }

        return array_merge([
            'provider' => $provider,
            'label' => $label,
            'url' => $url,
            'is_affiliate' => $affiliateValue !== '',
            'is_primary' => false,
            'sort_order' => 100,
            'health_rank' => 1,
            'health_label' => 'OK',
            'price_amount' => null,
            'display_price' => null,
            'meta' => [],
        ], $extra);
    }
}