<?php

namespace App\Console\Commands;

use App\Models\GamePurchaseLink;
use App\Models\MarketplaceOffer;
use Illuminate\Console\Command;

class SanitizeMercadoLivreAffiliateLinksCommand extends Command
{
    protected $signature = 'affiliate:sanitize-mercadolivre-links
        {--limit=0 : Limite maximo de registros por tabela (0 = sem limite)}
        {--dry-run : Apenas simula, sem persistir no banco}';

    protected $description = 'Padroniza links do Mercado Livre com tracking afiliado e corrige flag is_affiliate.';

    public function handle(): int
    {
        $limit = max(0, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');

        $offers = $this->sanitizeMarketplaceOffers($limit, $dryRun);
        $purchaseLinks = $this->sanitizeGamePurchaseLinks($limit, $dryRun);

        $this->table(
            ['dataset', 'scanned', 'changed', 'dry_run'],
            [
                ['marketplace_offers', $offers['scanned'], $offers['changed'], $dryRun ? 'yes' : 'no'],
                ['game_purchase_links', $purchaseLinks['scanned'], $purchaseLinks['changed'], $dryRun ? 'yes' : 'no'],
            ]
        );

        $this->info('Mercado Livre affiliate sanitization finished.');

        return self::SUCCESS;
    }

    /**
     * @return array{scanned:int,changed:int}
     */
    private function sanitizeMarketplaceOffers(int $limit, bool $dryRun): array
    {
        $scanned = 0;
        $changed = 0;

        $query = MarketplaceOffer::query()
            ->where('provider', 'mercadolivre')
            ->orderBy('id');

        if ($limit > 0) {
            $query->limit($limit);
        }

        $query->chunkById(200, function ($rows) use (&$scanned, &$changed, $dryRun, $limit) {
            foreach ($rows as $row) {
                if ($limit > 0 && $scanned >= $limit) {
                    return false;
                }

                $scanned++;

                $newUrl = nps_affiliate_inject_provider_tracking((string) $row->url, 'mercadolivre');
                $isAffiliate = nps_affiliate_has_provider_tracking($newUrl, 'mercadolivre');

                if ($newUrl !== (string) $row->url) {
                    $row->url = $newUrl;
                }

                if ((bool) $row->is_affiliate !== $isAffiliate) {
                    $row->is_affiliate = $isAffiliate;
                }

                if ($row->isDirty()) {
                    $changed++;
                    if (!$dryRun) {
                        $row->save();
                    }
                }
            }
        }, 'id');

        return ['scanned' => $scanned, 'changed' => $changed];
    }

    /**
     * @return array{scanned:int,changed:int}
     */
    private function sanitizeGamePurchaseLinks(int $limit, bool $dryRun): array
    {
        $scanned = 0;
        $changed = 0;

        $query = GamePurchaseLink::query()
            ->where('provider', 'mercadolivre')
            ->orderBy('id');

        if ($limit > 0) {
            $query->limit($limit);
        }

        $query->chunkById(200, function ($rows) use (&$scanned, &$changed, $dryRun, $limit) {
            foreach ($rows as $row) {
                if ($limit > 0 && $scanned >= $limit) {
                    return false;
                }

                $scanned++;

                $newUrl = nps_affiliate_inject_provider_tracking((string) $row->url, 'mercadolivre');
                $isAffiliate = nps_affiliate_has_provider_tracking($newUrl, 'mercadolivre');

                if ($newUrl !== (string) $row->url) {
                    $row->url = $newUrl;
                }

                if ((bool) $row->is_affiliate !== $isAffiliate) {
                    $row->is_affiliate = $isAffiliate;
                }

                if ($row->isDirty()) {
                    $changed++;
                    if (!$dryRun) {
                        $row->save();
                    }
                }
            }
        }, 'id');

        return ['scanned' => $scanned, 'changed' => $changed];
    }
}

