<?php

namespace App\Services\Billing;

use Illuminate\Http\Request;

class CurrencyResolverService
{
    /** ISO 4217 codes for Eurozone members */
    private const EU_COUNTRIES = [
        'AT', 'BE', 'CY', 'EE', 'FI', 'FR', 'DE', 'GR', 'IE',
        'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PT', 'SK', 'SI', 'ES',
    ];

    public function resolveCurrencyByCountry(string $countryCode): string
    {
        $code = strtoupper(trim($countryCode));

        if ($code === 'BR') {
            return 'BRL';
        }

        if ($code === 'GB') {
            return 'GBP';
        }

        if (in_array($code, self::EU_COUNTRIES, true)) {
            return 'EUR';
        }

        return 'USD';
    }

    /**
     * Resolve currency from the current HTTP request.
     * Prefers Cloudflare CF-IPCountry header; falls back to USD.
     */
    public function resolveFromRequest(Request $request): string
    {
        // Cloudflare sets this header with the two-letter country code.
        $cfCountry = strtoupper(trim((string) $request->header('CF-IPCountry', '')));

        if ($cfCountry !== '' && $cfCountry !== 'XX' && $cfCountry !== 'T1') {
            return $this->resolveCurrencyByCountry($cfCountry);
        }

        return 'USD';
    }

    /**
     * Returns the two-letter country code from the request, or empty string.
     */
    public function countryCodeFromRequest(Request $request): string
    {
        $cfCountry = strtoupper(trim((string) $request->header('CF-IPCountry', '')));

        if ($cfCountry !== '' && $cfCountry !== 'XX' && $cfCountry !== 'T1') {
            return $cfCountry;
        }

        return '';
    }
}
