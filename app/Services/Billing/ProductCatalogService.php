<?php

namespace App\Services\Billing;

class ProductCatalogService
{
    public const TYPE_DONATION = 'donation';
    public const TYPE_PLAN = 'plan';
    public const TYPE_TOPUP = 'topup';

    public const INTERVAL_ANNUAL  = 'annual';
    public const INTERVAL_MONTHLY = 'monthly';

    public function annualPlans(): array
    {
        return (array) config('npshop_products.annual_plans', []);
    }

    public function monthlyPlans(): array
    {
        return (array) config('npshop_products.monthly_plans', []);
    }

    public function dataPacks(): array
    {
        return (array) config('npshop_products.data_packs', []);
    }

    public function annualSupportThreshold(): float
    {
        $prices = collect($this->annualPlans())
            ->map(fn(array $plan): float => round((float) ($plan['price'] ?? 0), 2))
            ->filter(fn(float $price): bool => $price > 0);

        return (float) ($prices->min() ?? 49.90);
    }

    /**
     * Find a product by type, code and optional billing interval.
     * Existing callers pass only (type, code) and get annual plan behaviour.
     */
    public function find(string $type, string $code, string $billingInterval = self::INTERVAL_ANNUAL): ?array
    {
        $type     = strtolower(trim($type));
        $code     = strtolower(trim($code));
        $interval = strtolower(trim($billingInterval));

        if ($type === self::TYPE_PLAN) {
            if ($interval === self::INTERVAL_MONTHLY) {
                return $this->findMonthlyPlan($code);
            }
            return $this->findAnnualPlan($code);
        }

        if ($type === self::TYPE_TOPUP) {
            $pack = $this->dataPacks()[$code] ?? null;
            if (!$pack) {
                return null;
            }

            return [
                'type'             => self::TYPE_TOPUP,
                'code'             => $code,
                'name'             => (string) ($pack['name'] ?? strtoupper($code)),
                'price'            => (float) ($pack['price'] ?? 0),
                'bytes'            => (int) (($pack['data_gb'] ?? 0) * 1024 * 1024 * 1024),
                'billing_interval' => self::INTERVAL_ANNUAL,
            ];
        }

        return null;
    }

    private function findAnnualPlan(string $code): ?array
    {
        $plan = $this->annualPlans()[$code] ?? null;
        if (!$plan) {
            return null;
        }

        return [
            'type'             => self::TYPE_PLAN,
            'code'             => $code,
            'name'             => (string) ($plan['name'] ?? strtoupper($code)),
            'price'            => (float) ($plan['price'] ?? 0),
            'coins_value'      => (float) ($plan['price'] ?? 0),
            'bytes'            => (int) (($plan['monthly_gb'] ?? 0) * 1024 * 1024 * 1024),
            'billing_interval' => self::INTERVAL_ANNUAL,
        ];
    }

    private function findMonthlyPlan(string $code): ?array
    {
        $plan = $this->monthlyPlans()[$code] ?? null;
        if (!$plan) {
            return null;
        }

        return [
            'type'             => self::TYPE_PLAN,
            'code'             => $code,
            'name'             => (string) ($plan['name'] ?? strtoupper($code)),
            'price'            => (float) ($plan['coins_value'] ?? 0),
            'coins_value'      => (float) ($plan['coins_value'] ?? 0),
            'bytes'            => (int) (($plan['monthly_gb'] ?? 0) * 1024 * 1024 * 1024),
            'billing_interval' => self::INTERVAL_MONTHLY,
        ];
    }

    public function buildExternalReference(
        int $userId,
        string $type,
        ?string $code = null,
        int $baseCents = 0,
        int $creditCents = 0,
        ?string $referralCode = null,
        ?int $referralUserId = null,
        int $referralDiscountCents = 0,
        int $referralBonusBytes = 0,
        int $referralCommissionCents = 0,
        string $billingInterval = self::INTERVAL_ANNUAL
    ): string {
        $type     = strtolower(trim($type));
        $code     = strtolower(trim((string) $code));
        $code     = preg_replace('/[^a-z0-9_]/', '', $code) ?: 'none';
        $interval = in_array($billingInterval, [self::INTERVAL_ANNUAL, self::INTERVAL_MONTHLY], true)
            ? $billingInterval
            : self::INTERVAL_ANNUAL;
        $referralCode = strtoupper(trim((string) $referralCode));
        $referralCode = preg_replace('/[^A-Z0-9]/', '', $referralCode) ?: 'none';

        return sprintf(
            'user_%d_type_%s_code_%s_base_%d_credit_%d_ref_%s_refuid_%d_refd_%d_refb_%d_refc_%d_interval_%s_t_%d',
            $userId,
            preg_replace('/[^a-z]/', '', $type) ?: self::TYPE_DONATION,
            $code,
            max(0, $baseCents),
            max(0, $creditCents),
            $referralCode,
            max(0, (int) $referralUserId),
            max(0, $referralDiscountCents),
            max(0, $referralBonusBytes),
            max(0, $referralCommissionCents),
            $interval,
            time()
        );
    }

    /**
     * @return array{
     *   user_id:int|null,
     *   type:string,
     *   code:string|null,
     *   base_cents:int,
     *   credit_cents:int,
     *   referral_code:string|null,
     *   referral_user_id:int|null,
     *   referral_discount_cents:int,
     *   referral_bonus_bytes:int,
     *   referral_commission_cents:int,
     *   billing_interval:string
     * }
     */
    public function parseExternalReference(?string $reference): array
    {
        $ref = trim((string) $reference);
        $result = [
            'user_id'                  => null,
            'type'                     => self::TYPE_DONATION,
            'code'                     => null,
            'base_cents'               => 0,
            'credit_cents'             => 0,
            'referral_code'            => null,
            'referral_user_id'         => null,
            'referral_discount_cents'  => 0,
            'referral_bonus_bytes'     => 0,
            'referral_commission_cents'=> 0,
            'billing_interval'         => self::INTERVAL_ANNUAL,
        ];

        if ($ref === '') {
            return $result;
        }

        if (preg_match('/user_(\d+)/', $ref, $m)) {
            $result['user_id'] = (int) $m[1];
        }
        if (preg_match('/type_([a-z]+)(?:_(?:code|base|credit|ref|refuid|refd|refb|refc|interval|t)_|$)/', $ref, $m)) {
            $result['type'] = strtolower($m[1]);
        }
        if (preg_match('/code_([a-z0-9_]+?)(?:_(?:base|credit|ref|refuid|refd|refb|refc|interval|t)_|$)/', $ref, $m)) {
            $code = strtolower($m[1]);
            $result['code'] = $code !== 'none' ? $code : null;
        }
        if (preg_match('/base_(\d+)/', $ref, $m)) {
            $result['base_cents'] = (int) $m[1];
        }
        if (preg_match('/credit_(\d+)/', $ref, $m)) {
            $result['credit_cents'] = (int) $m[1];
        }
        if (preg_match('/ref_([A-Z0-9]+)/', $ref, $m)) {
            $refCode = strtoupper((string) $m[1]);
            $result['referral_code'] = $refCode !== 'NONE' ? $refCode : null;
        }
        if (preg_match('/refuid_(\d+)/', $ref, $m)) {
            $result['referral_user_id'] = (int) $m[1];
        }
        if (preg_match('/refd_(\d+)/', $ref, $m)) {
            $result['referral_discount_cents'] = (int) $m[1];
        }
        if (preg_match('/refb_(\d+)/', $ref, $m)) {
            $result['referral_bonus_bytes'] = (int) $m[1];
        }
        if (preg_match('/refc_(\d+)/', $ref, $m)) {
            $result['referral_commission_cents'] = (int) $m[1];
        }
        if (preg_match('/interval_(annual|monthly)/', $ref, $m)) {
            $result['billing_interval'] = $m[1];
        }

        return $result;
    }

    /**
     * Legacy fallback: old checkouts sometimes saved only user_<id> in external_reference.
     *
     * @return array{type:string,code:string}|null
     */
    public function inferPlanFromAmount(float $amount): ?array
    {
        $product = $this->inferProductFromAmount($amount);
        if (($product['type'] ?? null) !== self::TYPE_PLAN) {
            return null;
        }

        return $product;
    }

    /**
     * Legacy fallback for payments created outside the current catalog-aware checkout.
     *
     * @return array{type:string,code:string}|null
     */
    public function inferProductFromAmount(float $amount): ?array
    {
        $targetCents = (int) round(max(0, $amount) * 100);
        if ($targetCents <= 0) {
            return null;
        }

        $toleranceCents = 20;
        $exactPlan = $this->matchClosestCatalogPrice($targetCents, $this->annualPlans(), $toleranceCents);
        if ($exactPlan !== null) {
            return [
                'type' => self::TYPE_PLAN,
                'code' => $exactPlan,
            ];
        }

        $exactTopup = $this->matchClosestCatalogPrice($targetCents, $this->dataPacks(), $toleranceCents);
        if ($exactTopup !== null) {
            return [
                'type' => self::TYPE_TOPUP,
                'code' => $exactTopup,
            ];
        }

        $affordableTopup = $this->matchBestAffordableCatalogPrice($targetCents, $this->dataPacks(), $toleranceCents);
        if ($affordableTopup !== null) {
            return [
                'type' => self::TYPE_TOPUP,
                'code' => $affordableTopup,
            ];
        }

        return null;
    }

    /**
     * Returns the monthly bandwidth in bytes for any plan code,
     * checking both annual and monthly catalogs.
     */
    public function getPlanMonthlyBytes(string $planCode): int
    {
        $code = strtolower(trim($planCode));

        $annual = $this->annualPlans()[$code] ?? null;
        if ($annual) {
            return (int) (($annual['monthly_gb'] ?? 0) * 1024 * 1024 * 1024);
        }

        $monthly = $this->monthlyPlans()[$code] ?? null;
        if ($monthly) {
            return (int) (($monthly['monthly_gb'] ?? 0) * 1024 * 1024 * 1024);
        }

        return 0;
    }

    private function matchClosestCatalogPrice(int $targetCents, array $catalog, int $toleranceCents): ?string
    {
        $bestCode  = null;
        $bestDelta = PHP_INT_MAX;

        foreach ($catalog as $code => $product) {
            $priceCents = (int) round(((float) ($product['price'] ?? $product['coins_value'] ?? 0)) * 100);
            $delta      = abs($priceCents - $targetCents);
            if ($delta <= $toleranceCents && $delta < $bestDelta) {
                $bestCode  = strtolower((string) $code);
                $bestDelta = $delta;
            }
        }

        return $bestCode;
    }

    private function matchBestAffordableCatalogPrice(int $targetCents, array $catalog, int $toleranceCents): ?string
    {
        $bestCode       = null;
        $bestPriceCents = 0;

        foreach ($catalog as $code => $product) {
            $priceCents = (int) round(((float) ($product['price'] ?? $product['coins_value'] ?? 0)) * 100);
            if ($priceCents <= 0 || $priceCents > ($targetCents + $toleranceCents)) {
                continue;
            }

            if ($priceCents >= $bestPriceCents) {
                $bestCode       = strtolower((string) $code);
                $bestPriceCents = $priceCents;
            }
        }

        return $bestCode;
    }
}
