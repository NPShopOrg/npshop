<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Services\GameStorefrontService;
use Tests\TestCase;

class GameStorefrontServiceTest extends TestCase
{
    public function test_build_offer_formats_discounted_eshop_price(): void
    {
        $service = app(GameStorefrontService::class);

        $offer = $service->buildOffer([
            'price_base' => 29990,
            'price_discount' => 19990,
            'currency' => 'BRL',
            'last_synced_at' => '2026-03-01 18:00:00',
        ]);

        $this->assertNotNull($offer);
        $this->assertTrue($offer['is_on_sale']);
        $this->assertSame(33, $offer['discount_percent']);
        $this->assertSame('R$ 199,90', $offer['display_amount']);
        $this->assertSame('R$ 299,90', $offer['display_base_amount']);
    }

    public function test_build_links_uses_configured_affiliate_templates(): void
    {
        config()->set('services.affiliates.eshop.search_url', 'https://eshop.example/search?q={query}');
        config()->set('services.affiliates.eshop.affiliate_param', 'ref');
        config()->set('services.affiliates.eshop.affiliate_code', 'eshop-partner');
        config()->set('services.affiliates.marketplaces.amazon', [
            'enabled' => true,
            'label' => 'Amazon',
            'search_url' => 'https://amazon.example/s?k={query}&tag=legacy-tag&rh=n:1',
            'affiliate_param' => 'tag',
            'affiliate_code' => 'amazon-tag',
        ]);
        config()->set('services.affiliates.marketplaces.mercadolivre', [
            'enabled' => true,
            'label' => 'Mercado Livre',
            'search_url' => 'https://meli.example/{query_slug}',
            'affiliate_param' => '',
            'affiliate_code' => '',
        ]);
        config()->set('services.affiliates.marketplaces.rakuten', [
            'enabled' => true,
            'label' => 'Rakuten',
            'search_url' => 'https://rakuten.example/search/{query}',
            'affiliate_param' => 'scid',
            'affiliate_code' => 'rakuten-aff',
        ]);

        $service = app(GameStorefrontService::class);
        $game = new Game([
            'title' => 'The Legend of Zelda Tears of the Kingdom',
            'titleid' => '0100F2C0115B6000',
        ]);
        $game->setRelation('purchaseLinks', collect());

        $links = $service->buildLinks($game, ['title' => $game->title, 'region' => 'US']);

        $this->assertCount(4, $links);
        $this->assertSame('eshop', $links[0]['provider']);
        $this->assertStringContainsString('ref=eshop-partner', $links[0]['url']);
        $this->assertStringContainsString('tag=amazon-tag', $links[1]['url']);
        $this->assertSame(1, substr_count($links[1]['url'], 'tag='));
        $this->assertStringContainsString('rh=n%3A1', $links[1]['url']);
        $this->assertStringContainsString('the-legend-of-zelda-tears-of-the-kingdom', $links[2]['url']);
        $this->assertStringContainsString('scid=rakuten-aff', $links[3]['url']);
    }
}
