<?php

namespace Tests\Feature;

use App\Services\OfficialMarketplacePricingService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OfficialMarketplacePricingServiceTest extends TestCase
{
    public function test_search_offers_includes_rakuten_results_when_configured(): void
    {
        config()->set('services.affiliates.marketplaces.rakuten', [
            'api_url' => 'https://api.linksynergy.test/productsearch/1.0',
            'access_token' => 'token',
            'language' => 'en_US',
        ]);

        Http::fake([
            'https://api.linksynergy.test/productsearch/1.0*' => Http::response(
                <<<'XML'
<result>
  <TotalMatches>1</TotalMatches>
  <TotalPages>1</TotalPages>
  <PageNumber>1</PageNumber>
  <item>
    <mid>1234</mid>
    <merchantname>Loja Rakuten</merchantname>
    <linkid>5678</linkid>
    <sku>SKU-1</sku>
    <productname>Nintendo Switch OLED</productname>
    <category>
      <primary>Video Games</primary>
      <secondary>Nintendo Switch~~Console</secondary>
    </category>
    <price currency="USD">379.80</price>
    <saleprice currency="USD">349.80</saleprice>
    <upccode>000111222</upccode>
    <linkurl>https://rakuten.example/aff-item</linkurl>
    <imageurl>https://cdn.example/image.jpg</imageurl>
  </item>
</result>
XML
                ,
                200,
                ['Content-Type' => 'application/xml']
            ),
        ]);

        $service = app(OfficialMarketplacePricingService::class);
        $offers = $service->searchOffers('Nintendo Switch', 'rakuten', 5);

        $this->assertCount(1, $offers);
        $this->assertSame('rakuten', $offers[0]['provider']);
        $this->assertSame('Rakuten', $offers[0]['label']);
        $this->assertSame('https://rakuten.example/aff-item', $offers[0]['url']);
        $this->assertSame(349.8, $offers[0]['price_amount']);
        $this->assertSame(379.8, $offers[0]['compare_at_amount']);
        $this->assertSame('USD', $offers[0]['currency']);
        $this->assertSame('rakuten_api', $offers[0]['meta']['source']);
    }
}
