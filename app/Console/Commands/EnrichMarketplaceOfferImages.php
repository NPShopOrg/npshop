<?php

namespace App\Console\Commands;

use App\Models\MarketplaceOffer;
use App\Services\MarketplaceSearchService;
use Illuminate\Console\Command;

class EnrichMarketplaceOfferImages extends Command
{
    protected $signature = 'offers:enrich-images
        {--limit=300 : Maximo de ofertas para processar}
        {--provider= : Filtra por marketplace}
        {--only-empty : Atualiza apenas ofertas sem image_url}
        {--dry-run : Apenas mostra o que seria atualizado}';

    protected $description = 'Enriquece ofertas monitoradas com image_url automatico baseado no catalogo local';

    public function __construct(
        protected MarketplaceSearchService $marketplaceSearchService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $provider = strtolower(trim((string) $this->option('provider')));
        $onlyEmpty = (bool) $this->option('only-empty');
        $dryRun = (bool) $this->option('dry-run');

        $query = MarketplaceOffer::query()
            ->where('is_active', true)
            ->when($provider !== '', fn ($q) => $q->where('provider', $provider))
            ->when($onlyEmpty, fn ($q) => $q->where(function ($n) {
                $n->whereNull('image_url')->orWhere('image_url', '');
            }))
            ->orderByRaw("CASE WHEN image_url IS NULL OR image_url = '' THEN 0 ELSE 1 END")
            ->orderByDesc('updated_at')
            ->limit($limit);

        $offers = $query->get();
        if ($offers->isEmpty()) {
            $this->info('Nenhuma oferta elegivel para enriquecimento.');
            return self::SUCCESS;
        }

        $processed = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($offers as $offer) {
            $processed++;

            $currentImage = trim((string) ($offer->image_url ?? ''));
            $title = trim((string) $offer->title);
            $queryHint = trim((string) data_get($offer->meta, 'query', ''));
            $targetQuery = $title !== '' ? $title : $queryHint;

            $resolvedImage = $this->marketplaceSearchService->catalogImageForQuery($targetQuery);
            if ($resolvedImage === null || $resolvedImage === '') {
                $skipped++;
                continue;
            }

            if ($currentImage !== '' && $currentImage === $resolvedImage) {
                $skipped++;
                continue;
            }

            if (!$dryRun) {
                $offer->forceFill([
                    'image_url' => $resolvedImage,
                ])->save();
            }

            $updated++;
            $this->line(sprintf(
                '[%s] #%d %s',
                $dryRun ? 'DRY' : 'OK',
                (int) $offer->id,
                mb_strimwidth($offer->title, 0, 90, '...')
            ));
        }

        $this->table(
            ['processed', 'updated', 'skipped', 'provider', 'mode'],
            [[
                $processed,
                $updated,
                $skipped,
                $provider !== '' ? $provider : 'all',
                $dryRun ? 'dry-run' : 'write',
            ]]
        );

        return self::SUCCESS;
    }
}

