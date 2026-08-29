<?php

namespace Tests\Unit;

use App\Services\Billing\CurrencyResolverService;
use Tests\TestCase;

class CurrencyResolverServiceTest extends TestCase
{
    private CurrencyResolverService $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = new CurrencyResolverService();
    }

    // -------------------------------------------------------------------------
    // Country → currency mapping
    // -------------------------------------------------------------------------

    public function test_brazil_maps_to_brl(): void
    {
        $this->assertSame('BRL', $this->resolver->resolveCurrencyByCountry('BR'));
    }

    public function test_us_maps_to_usd(): void
    {
        $this->assertSame('USD', $this->resolver->resolveCurrencyByCountry('US'));
    }

    public function test_gb_maps_to_gbp(): void
    {
        $this->assertSame('GBP', $this->resolver->resolveCurrencyByCountry('GB'));
    }

    public function test_de_maps_to_eur(): void
    {
        $this->assertSame('EUR', $this->resolver->resolveCurrencyByCountry('DE'));
    }

    public function test_fr_maps_to_eur(): void
    {
        $this->assertSame('EUR', $this->resolver->resolveCurrencyByCountry('FR'));
    }

    public function test_es_maps_to_eur(): void
    {
        $this->assertSame('EUR', $this->resolver->resolveCurrencyByCountry('ES'));
    }

    public function test_it_maps_to_eur(): void
    {
        $this->assertSame('EUR', $this->resolver->resolveCurrencyByCountry('IT'));
    }

    public function test_jp_fallback_to_usd(): void
    {
        $this->assertSame('USD', $this->resolver->resolveCurrencyByCountry('JP'));
    }

    public function test_ca_fallback_to_usd(): void
    {
        $this->assertSame('USD', $this->resolver->resolveCurrencyByCountry('CA'));
    }

    public function test_au_fallback_to_usd(): void
    {
        $this->assertSame('USD', $this->resolver->resolveCurrencyByCountry('AU'));
    }

    public function test_mx_fallback_to_usd(): void
    {
        $this->assertSame('USD', $this->resolver->resolveCurrencyByCountry('MX'));
    }

    public function test_in_fallback_to_usd(): void
    {
        $this->assertSame('USD', $this->resolver->resolveCurrencyByCountry('IN'));
    }

    public function test_za_fallback_to_usd(): void
    {
        $this->assertSame('USD', $this->resolver->resolveCurrencyByCountry('ZA'));
    }

    public function test_empty_country_fallback_to_usd(): void
    {
        $this->assertSame('USD', $this->resolver->resolveCurrencyByCountry(''));
    }

    public function test_unknown_country_fallback_to_usd(): void
    {
        $this->assertSame('USD', $this->resolver->resolveCurrencyByCountry('XX'));
    }

    // -------------------------------------------------------------------------
    // resolveFromRequest — reads CF-IPCountry header
    // -------------------------------------------------------------------------

    public function test_resolve_from_request_uses_cf_header_br(): void
    {
        $request = new \Illuminate\Http\Request();
        $request->headers->set('CF-IPCountry', 'BR');

        $this->assertSame('BRL', $this->resolver->resolveFromRequest($request));
    }

    public function test_resolve_from_request_uses_cf_header_us(): void
    {
        $request = new \Illuminate\Http\Request();
        $request->headers->set('CF-IPCountry', 'US');

        $this->assertSame('USD', $this->resolver->resolveFromRequest($request));
    }

    public function test_resolve_from_request_falls_back_to_usd_when_no_header(): void
    {
        $request = new \Illuminate\Http\Request();

        $this->assertSame('USD', $this->resolver->resolveFromRequest($request));
    }

    public function test_resolve_from_request_ignores_cloudflare_xx_sentinel(): void
    {
        $request = new \Illuminate\Http\Request();
        $request->headers->set('CF-IPCountry', 'XX');

        $this->assertSame('USD', $this->resolver->resolveFromRequest($request));
    }
}
