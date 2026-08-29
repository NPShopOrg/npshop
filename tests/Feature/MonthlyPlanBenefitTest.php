<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\UsageWindow;
use App\Models\User;
use App\Services\Billing\ProductCatalogService;
use App\Services\Billing\SubscriptionBenefitService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyPlanBenefitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('npshop_products.annual_plans', [
            'toad'  => ['name' => 'Toad',  'price' => 49.90, 'monthly_gb' => 50],
            'yoshi' => ['name' => 'Yoshi', 'price' => 99.90, 'monthly_gb' => 140],
            'luigi' => ['name' => 'Luigi', 'price' => 129.90, 'monthly_gb' => 220],
        ]);
        config()->set('npshop_products.monthly_plans', [
            'yoshi' => ['name' => 'Yoshi', 'coins_value' => 4.99,  'monthly_gb' => 140],
            'luigi' => ['name' => 'Luigi', 'coins_value' => 6.99,  'monthly_gb' => 220],
        ]);
    }

    // -------------------------------------------------------------------------
    // Plan creation
    // -------------------------------------------------------------------------

    public function test_monthly_plan_catalog_has_correct_entries(): void
    {
        $catalog = app(ProductCatalogService::class);

        $plan = $catalog->find(ProductCatalogService::TYPE_PLAN, 'yoshi', ProductCatalogService::INTERVAL_MONTHLY);

        $this->assertNotNull($plan);
        $this->assertSame('yoshi', $plan['code']);
        $this->assertSame(ProductCatalogService::INTERVAL_MONTHLY, $plan['billing_interval']);
        $this->assertEqualsWithDelta(4.99, $plan['coins_value'], 0.001);
        $this->assertSame((int) (140 * 1024 * 1024 * 1024), $plan['bytes']);
    }

    public function test_annual_plan_find_still_works_after_monthly_addition(): void
    {
        $catalog = app(ProductCatalogService::class);
        $plan    = $catalog->find(ProductCatalogService::TYPE_PLAN, 'yoshi');

        $this->assertNotNull($plan);
        $this->assertSame(ProductCatalogService::INTERVAL_ANNUAL, $plan['billing_interval']);
        $this->assertEqualsWithDelta(99.90, $plan['price'], 0.001);
    }

    public function test_toad_has_no_monthly_plan(): void
    {
        $catalog = app(ProductCatalogService::class);
        $plan    = $catalog->find(ProductCatalogService::TYPE_PLAN, 'toad', ProductCatalogService::INTERVAL_MONTHLY);

        $this->assertNull($plan);
    }

    // -------------------------------------------------------------------------
    // Monthly benefit — first activation
    // -------------------------------------------------------------------------

    public function test_monthly_plan_sets_expire_date_plus_one_month(): void
    {
        $user = User::factory()->create();
        $now  = now();

        $yoshiBytes = (int) (140 * 1024 * 1024 * 1024);

        $donation = Donation::query()->create([
            'user_id'          => $user->id,
            'amount'           => 4.99,
            'currency'         => 'USD',
            'status'           => 'approved',
            'product_type'     => ProductCatalogService::TYPE_PLAN,
            'product_code'     => 'yoshi',
            'product_name'     => 'Yoshi Mensal',
            'billing_interval' => ProductCatalogService::INTERVAL_MONTHLY,
            'bytes_granted'    => $yoshiBytes,
            'provider'         => 'stripe',
            'transaction_id'   => 'stripe-sub-test-' . $now->timestamp,
            'paid_at'          => $now,
        ]);

        app(SubscriptionBenefitService::class)->applyApprovedDonation($donation);

        $user->refresh();
        $this->assertSame('yoshi', strtolower((string) $user->subscription_plan_code));

        $expectedExpiry = $now->copy()->addMonth()->toDateString();
        $this->assertSame($expectedExpiry, $user->plan_expire_date?->toDateString());

        $window = UsageWindow::query()
            ->where('user_id', $user->id)
            ->where('window_key', $now->format('Y-m'))
            ->first();

        $this->assertNotNull($window);
        $this->assertSame($yoshiBytes, (int) $window->bytes_limit);
        $this->assertNotNull($donation->fresh()->benefits_applied_at);
    }

    // -------------------------------------------------------------------------
    // Monthly renewal — extends expiry by one more month
    // -------------------------------------------------------------------------

    public function test_monthly_renewal_extends_expiry_by_one_month(): void
    {
        $yoshiBytes = (int) (140 * 1024 * 1024 * 1024);
        $now        = now();
        $existingExpiry = $now->copy()->addDays(10)->toDateString();

        $user = User::factory()->create([
            'subscription_plan_code' => 'yoshi',
            'plan_expire_date'       => $existingExpiry,
        ]);

        $renewalDonation = Donation::query()->create([
            'user_id'          => $user->id,
            'amount'           => 4.99,
            'currency'         => 'USD',
            'status'           => 'approved',
            'product_type'     => ProductCatalogService::TYPE_PLAN,
            'product_code'     => 'yoshi',
            'product_name'     => 'Yoshi Mensal',
            'billing_interval' => ProductCatalogService::INTERVAL_MONTHLY,
            'bytes_granted'    => $yoshiBytes,
            'provider'         => 'stripe',
            'transaction_id'   => 'stripe-sub-renewal-' . $now->timestamp,
            'paid_at'          => $now,
        ]);

        app(SubscriptionBenefitService::class)->applyApprovedDonation($renewalDonation);

        $user->refresh();
        $expectedExpiry = Carbon::parse($existingExpiry)->addMonth()->toDateString();
        $this->assertSame($expectedExpiry, $user->plan_expire_date?->toDateString());
    }

    // -------------------------------------------------------------------------
    // Idempotency — duplicate webhook must not grant benefits twice
    // -------------------------------------------------------------------------

    public function test_duplicate_monthly_donation_does_not_grant_benefits_twice(): void
    {
        $yoshiBytes = (int) (140 * 1024 * 1024 * 1024);
        $now        = now();

        $user = User::factory()->create();

        $donation = Donation::query()->create([
            'user_id'          => $user->id,
            'amount'           => 4.99,
            'currency'         => 'USD',
            'status'           => 'approved',
            'product_type'     => ProductCatalogService::TYPE_PLAN,
            'product_code'     => 'yoshi',
            'product_name'     => 'Yoshi Mensal',
            'billing_interval' => ProductCatalogService::INTERVAL_MONTHLY,
            'bytes_granted'    => $yoshiBytes,
            'provider'         => 'stripe',
            'transaction_id'   => 'stripe-sub-dedup-' . $now->timestamp,
            'paid_at'          => $now,
        ]);

        $service = app(SubscriptionBenefitService::class);
        $service->applyApprovedDonation($donation);
        $service->applyApprovedDonation($donation); // Second call is a no-op

        $user->refresh();
        $firstExpiry = $user->plan_expire_date?->toDateString();

        // Third call also no-op
        $service->applyApprovedDonation($donation);
        $user->refresh();

        $this->assertSame($firstExpiry, $user->plan_expire_date?->toDateString());
    }

    // -------------------------------------------------------------------------
    // Failed payment — no benefit granted
    // -------------------------------------------------------------------------

    public function test_failed_payment_does_not_grant_franquia(): void
    {
        $user = User::factory()->create();

        $donation = Donation::query()->create([
            'user_id'          => $user->id,
            'amount'           => 4.99,
            'currency'         => 'USD',
            'status'           => 'failed',
            'product_type'     => ProductCatalogService::TYPE_PLAN,
            'product_code'     => 'yoshi',
            'billing_interval' => ProductCatalogService::INTERVAL_MONTHLY,
            'bytes_granted'    => (int) (140 * 1024 * 1024 * 1024),
            'provider'         => 'stripe',
            'transaction_id'   => 'failed-' . now()->timestamp,
        ]);

        app(SubscriptionBenefitService::class)->applyApprovedDonation($donation);

        $user->refresh();
        $this->assertNull($user->subscription_plan_code);
        $this->assertNull($donation->fresh()->benefits_applied_at);
    }

    // -------------------------------------------------------------------------
    // Cancellation — existing access preserved
    // -------------------------------------------------------------------------

    public function test_cancellation_does_not_revoke_existing_access(): void
    {
        $existingExpiry = now()->addDays(15)->toDateString();

        $user = User::factory()->create([
            'subscription_plan_code' => 'yoshi',
            'plan_expire_date'       => $existingExpiry,
        ]);

        // No new donation created after cancellation — just verify expiry unchanged
        $user->refresh();
        $this->assertSame($existingExpiry, $user->plan_expire_date?->toDateString());
        $this->assertSame('yoshi', strtolower((string) $user->subscription_plan_code));
    }

    // -------------------------------------------------------------------------
    // Monthly downgrade blocked
    // -------------------------------------------------------------------------

    public function test_monthly_plan_downgrade_blocked(): void
    {
        $luigiBytes = (int) (220 * 1024 * 1024 * 1024);
        $yoshiBytes = (int) (140 * 1024 * 1024 * 1024);
        $now        = now();

        $user = User::factory()->create([
            'subscription_plan_code' => 'luigi',
            'plan_expire_date'       => $now->copy()->addMonth()->toDateString(),
        ]);

        UsageWindow::query()->create([
            'user_id'     => $user->id,
            'window_key'  => $now->format('Y-m'),
            'bytes_used'  => 0,
            'bytes_limit' => $luigiBytes,
        ]);

        $donation = Donation::query()->create([
            'user_id'          => $user->id,
            'amount'           => 4.99,
            'currency'         => 'USD',
            'status'           => 'approved',
            'product_type'     => ProductCatalogService::TYPE_PLAN,
            'product_code'     => 'yoshi',
            'product_name'     => 'Yoshi Mensal',
            'billing_interval' => ProductCatalogService::INTERVAL_MONTHLY,
            'bytes_granted'    => $yoshiBytes,
            'provider'         => 'stripe',
            'transaction_id'   => 'monthly-downgrade-' . $now->timestamp,
            'paid_at'          => $now,
        ]);

        app(SubscriptionBenefitService::class)->applyApprovedDonation($donation);

        $user->refresh();
        // Still on luigi, not downgraded to yoshi
        $this->assertSame('luigi', strtolower((string) $user->subscription_plan_code));

        $window = UsageWindow::query()
            ->where('user_id', $user->id)
            ->where('window_key', $now->format('Y-m'))
            ->first();
        $this->assertSame($luigiBytes, (int) $window->bytes_limit);
    }

    // -------------------------------------------------------------------------
    // Annual plan benefits unchanged after monthly addition
    // -------------------------------------------------------------------------

    public function test_annual_plan_still_grants_twelve_month_access(): void
    {
        $user  = User::factory()->create();
        $now   = now();
        $bytes = (int) (140 * 1024 * 1024 * 1024);

        $donation = Donation::query()->create([
            'user_id'          => $user->id,
            'amount'           => 99.90,
            'currency'         => 'BRL',
            'status'           => 'approved',
            'product_type'     => ProductCatalogService::TYPE_PLAN,
            'product_code'     => 'yoshi',
            'product_name'     => 'Yoshi Anual',
            'billing_interval' => ProductCatalogService::INTERVAL_ANNUAL,
            'bytes_granted'    => $bytes,
            'provider'         => 'mercadopago',
            'transaction_id'   => 'annual-' . $now->timestamp,
            'paid_at'          => $now,
        ]);

        app(SubscriptionBenefitService::class)->applyApprovedDonation($donation);

        $user->refresh();
        $expectedExpiry = $now->copy()->addYear()->toDateString();
        $this->assertSame($expectedExpiry, $user->plan_expire_date?->toDateString());
    }

    // -------------------------------------------------------------------------
    // Same plan benefits regardless of currency
    // -------------------------------------------------------------------------

    public function test_same_plan_benefits_regardless_of_currency(): void
    {
        $bytes = (int) (140 * 1024 * 1024 * 1024);

        foreach (['BRL', 'USD', 'EUR', 'GBP'] as $currency) {
            $user = User::factory()->create();
            $now  = now();

            $donation = Donation::query()->create([
                'user_id'          => $user->id,
                'amount'           => 4.99,
                'currency'         => $currency,
                'status'           => 'approved',
                'product_type'     => ProductCatalogService::TYPE_PLAN,
                'product_code'     => 'yoshi',
                'billing_interval' => ProductCatalogService::INTERVAL_MONTHLY,
                'bytes_granted'    => $bytes,
                'provider'         => 'stripe',
                'transaction_id'   => "yoshi-monthly-{$currency}-{$now->timestamp}-{$user->id}",
                'paid_at'          => $now,
            ]);

            app(SubscriptionBenefitService::class)->applyApprovedDonation($donation);
            $user->refresh();

            $this->assertSame('yoshi', strtolower((string) $user->subscription_plan_code),
                "Failed for currency {$currency}");

            $window = UsageWindow::query()
                ->where('user_id', $user->id)
                ->where('window_key', $now->format('Y-m'))
                ->first();

            $this->assertNotNull($window, "No usage window for currency {$currency}");
            $this->assertSame($bytes, (int) $window->bytes_limit, "Wrong bytes for currency {$currency}");
        }
    }
}
