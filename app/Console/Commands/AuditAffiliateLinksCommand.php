<?php

namespace App\Console\Commands;

use App\Models\GamePurchaseLink;
use App\Models\MarketplaceOffer;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AuditAffiliateLinksCommand extends Command
{
    protected $signature = 'affiliate:audit-links
        {--limit=100 : Maximo de registros por execucao}
        {--timeout=10 : Timeout em segundos por request}
        {--max-redirects=5 : Maximo de saltos aceitos}
        {--provider= : Filtra por provider}';

    protected $description = 'Valida links afiliados e registra status HTTP/redirect chain para evitar envio de trafego perdido.';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $timeout = max(2, (int) $this->option('timeout'));
        $maxRedirects = max(1, (int) $this->option('max-redirects'));
        $provider = strtolower(trim((string) $this->option('provider')));

        $processed = 0;

        $processed += $this->auditPurchaseLinks($limit, $timeout, $maxRedirects, $provider);

        if ($processed < $limit) {
            $processed += $this->auditMarketplaceOffers($limit - $processed, $timeout, $maxRedirects, $provider);
        }

        $this->info("Affiliate audit finished. Checked {$processed} link(s).");

        return self::SUCCESS;
    }

    private function auditPurchaseLinks(int $limit, int $timeout, int $maxRedirects, string $provider): int
    {
        $links = GamePurchaseLink::query()
            ->where('is_active', true)
            ->when($provider !== '', fn ($query) => $query->where('provider', $provider))
            ->orderByRaw('CASE WHEN last_checked_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('last_checked_at')
            ->limit($limit)
            ->get();

        foreach ($links as $link) {
            $result = $this->probeTarget(
                nps_affiliate_target_url((string) $link->url, (array) ($link->meta ?? [])),
                $timeout,
                $maxRedirects
            );

            $meta = (array) ($link->meta ?? []);
            $meta['affiliate_health'] = $result['meta'];

            $link->forceFill([
                'last_checked_at' => now(),
                'last_http_status' => $result['status'],
                'meta' => $meta,
            ])->save();
        }

        return $links->count();
    }

    private function auditMarketplaceOffers(int $limit, int $timeout, int $maxRedirects, string $provider): int
    {
        $offers = MarketplaceOffer::query()
            ->where('is_active', true)
            ->when($provider !== '', fn ($query) => $query->where('provider', $provider))
            ->orderByRaw('CASE WHEN last_checked_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('last_checked_at')
            ->limit($limit)
            ->get();

        foreach ($offers as $offer) {
            $result = $this->probeTarget(
                nps_affiliate_target_url((string) $offer->url, (array) ($offer->meta ?? [])),
                $timeout,
                $maxRedirects
            );

            $meta = (array) ($offer->meta ?? []);
            $meta['affiliate_health'] = $result['meta'];

            $offer->forceFill([
                'last_checked_at' => now(),
                'last_http_status' => $result['status'],
                'meta' => $meta,
            ])->save();
        }

        return $offers->count();
    }

    private function probeTarget(?string $url, int $timeout, int $maxRedirects): array
    {
        $startedAt = microtime(true);

        if ($url === null || !filter_var($url, FILTER_VALIDATE_URL)) {
            return [
                'status' => null,
                'meta' => [
                    'checked_at' => now()->toIso8601String(),
                    'final_url' => null,
                    'redirect_chain' => [],
                    'response_time_ms' => 0,
                    'error' => 'invalid_url',
                ],
            ];
        }

        $chain = [];
        $currentUrl = $url;
        $status = null;
        $error = null;

        try {
            for ($hop = 0; $hop <= $maxRedirects; $hop++) {
                $response = Http::timeout($timeout)
                    ->withoutRedirecting()
                    ->withHeaders([
                        'User-Agent' => 'NPShop affiliate auditor/1.0',
                        'Accept' => 'text/html,application/xhtml+xml',
                    ])
                    ->get($currentUrl);

                $status = $response->status();
                $chain[] = [
                    'url' => $currentUrl,
                    'status' => $status,
                ];

                if (!$response->redirect()) {
                    break;
                }

                $location = trim((string) $response->header('Location', ''));
                if ($location === '') {
                    $error = 'redirect_without_location';
                    break;
                }

                if ($hop === $maxRedirects) {
                    $error = 'redirect_chain_exceeded';
                    break;
                }

                $currentUrl = $this->resolveRedirectUrl($currentUrl, $location);
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();

            Log::warning('affiliate:audit-links failed to probe target', [
                'url' => $currentUrl,
                'error' => $error,
            ]);
        }

        return [
            'status' => $status,
            'meta' => [
                'checked_at' => now()->toIso8601String(),
                'final_url' => $currentUrl,
                'redirect_chain' => $chain,
                'response_time_ms' => max(0, (int) round((microtime(true) - $startedAt) * 1000)),
                'error' => $error,
            ],
        ];
    }

    private function resolveRedirectUrl(string $baseUrl, string $location): string
    {
        if (filter_var($location, FILTER_VALIDATE_URL)) {
            return $location;
        }

        return (string) UriResolver::resolve(new Uri($baseUrl), new Uri($location));
    }
}
