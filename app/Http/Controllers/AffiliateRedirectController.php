<?php

namespace App\Http\Controllers;

use App\Models\AffiliateClick;
use App\Models\MarketplaceOffer;
use App\Services\AnalyticsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AffiliateRedirectController extends Controller
{
    public function __invoke(Request $request, AnalyticsService $analyticsService): RedirectResponse
    {
        $startedAt = microtime(true);
        abort_unless($request->hasValidSignature(false), 403);

        $validated = $request->validate([
            'target' => ['required', 'url', 'max:4000'],
            'provider' => ['required', 'string', 'max:32'],
            'channel' => ['nullable', 'string', 'max:32'],
            'source_type' => ['nullable', 'string', 'max:32'],
            'source_key' => ['nullable', 'string', 'max:64'],
            'title' => ['nullable', 'string', 'max:255'],
            'offer_id' => ['nullable', 'integer'],
            'price_amount' => ['nullable', 'numeric', 'min:0'],
            'is_affiliate' => ['nullable', 'boolean'],
        ]);

        $offerId = isset($validated['offer_id']) ? (int) $validated['offer_id'] : null;
        $offer = $offerId ? MarketplaceOffer::query()->find($offerId) : null;
        $clickedAt = now();
        $isAffiliate = (bool) ($validated['is_affiliate'] ?? false);
        $priceAmount = isset($validated['price_amount']) && is_numeric($validated['price_amount'])
            ? round((float) $validated['price_amount'], 2)
            : null;
        $commissionRate = $this->providerCommissionRate((string) $validated['provider']);
        $commissionEstimate = ($isAffiliate && $priceAmount !== null && $commissionRate > 0)
            ? round($priceAmount * $commissionRate, 2)
            : null;

        $click = AffiliateClick::query()->create([
            'user_id' => auth()->id(),
            'marketplace_offer_id' => $offer?->id,
            'provider' => Str::lower((string) $validated['provider']),
            'channel' => Str::lower((string) ($validated['channel'] ?? 'affiliate')),
            'source_type' => Str::lower((string) ($validated['source_type'] ?? 'offer')),
            'source_key' => $validated['source_key'] ?? null,
            'title' => $validated['title'] ?? $offer?->title,
            'destination_url' => (string) $validated['target'],
            'redirect_url' => (string) $validated['target'],
            'provider_response_time_ms' => max(0, (int) round((microtime(true) - $startedAt) * 1000)),
            'is_affiliate' => $isAffiliate,
            'clicked_at' => $clickedAt,
            'commission_amount' => $commissionEstimate,
            'meta' => [
                'ip_hash' => sha1((string) $request->ip()),
                'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
                'referer' => Str::limit((string) $request->headers->get('referer', ''), 512, ''),
                'price_amount' => $priceAmount,
                'commission_rate' => $commissionRate > 0 ? $commissionRate : null,
                'commission_estimate' => $commissionEstimate,
            ],
        ]);

        $analyticsService->track('affiliate_click', [
            'provider' => $click->provider,
            'channel' => $click->channel,
            'source_type' => $click->source_type,
            'is_affiliate' => $click->is_affiliate ? 1 : 0,
        ], [
            'user_id' => auth()->id(),
        ]);

        return redirect()
            ->away((string) $validated['target'], 302)
            ->header('Cache-Control', 'no-store, no-cache, max-age=0, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    private function providerCommissionRate(string $provider): float
    {
        $provider = strtolower(trim($provider));

        $configured = (float) config('services.affiliates.marketplaces.' . $provider . '.estimated_commission_rate', 0);
        if ($configured > 0) {
            return min(1, $configured);
        }

        return match ($provider) {
            'amazon' => 0.04,
            'mercadolivre' => 0.03,
            'rakuten' => 0.02,
            default => 0.0,
        };
    }
}
