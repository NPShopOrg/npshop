<?php

namespace App\Services\Billing;

class PriceFormatterService
{
    /**
     * Format a coins value as a localised currency string.
     * The numeric value of coins maps 1:1 to the amount in the user's currency.
     *
     * BRL → R$ 4,99
     * USD → US$ 4.99
     * EUR → € 4.99
     * GBP → £4.99
     */
    public function formatCoins(float $coins, string $currency): string
    {
        $currency = strtoupper(trim($currency));

        return match ($currency) {
            'BRL' => 'R$ ' . number_format($coins, 2, ',', '.'),
            'EUR' => '€' . number_format($coins, 2, '.', ','),
            'GBP' => '£' . number_format($coins, 2, '.', ','),
            default => 'US$' . number_format($coins, 2, '.', ','),
        };
    }

    /**
     * Friendly label for a currency code, used in "Cobrado em {label}" UI copy.
     */
    public function currencyLabel(string $currency): string
    {
        return match (strtoupper(trim($currency))) {
            'BRL' => 'BRL (Real Brasileiro)',
            'EUR' => 'EUR (Euro)',
            'GBP' => 'GBP (Libra Esterlina)',
            default => 'USD (Dólar Americano)',
        };
    }

    /**
     * Short symbol for a currency (used inside badges/cards).
     */
    public function currencyShortLabel(string $currency): string
    {
        return strtoupper(trim($currency)) ?: 'USD';
    }
}
