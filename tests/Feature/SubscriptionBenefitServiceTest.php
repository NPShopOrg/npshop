<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\UsageWindow;
use App\Models\User;
use App\Services\Billing\ProductCatalogService;
use App\Services\Billing\SubscriptionBenefitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionBenefitServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_upgrade_keeps_current_expiration_date_and_only_upgrades_bandwidth(): void
    {
        config()->set('npshop_products.annual_plans', [
            'toad' => ['name' => 'Toad', 'price' => 49.90, 'monthly_gb' => 25],
            'yoshi' => ['name' => 'Yoshi', 'price' => 99.90, 'monthly_gb' => 70],
        ]);

        $originalExpire = now()->addMonths(5)->toDateString();
        $user = User::factory()->create([
            'subscription_plan_code' => 'toad',
            'plan_expire_date' => $originalExpire,
        ]);

        $toadBytes = (int) (25 * 1024 * 1024 * 1024);
        $yoshiBytes = (int) (70 * 1024 * 1024 * 1024);
        $windowKey = now()->format('Y-m');

        UsageWindow::query()->create([
            'user_id' => $user->id,
            'window_key' => $windowKey,
            'bytes_used' => 1024,
            'bytes_limit' => $toadBytes,
        ]);

        $donation = Donation::query()->create([
            'user_id' => $user->id,
            'amount' => 99.90,
            'currency' => 'BRL',
            'status' => 'approved',
            'product_type' => ProductCatalogService::TYPE_PLAN,
            'product_code' => 'yoshi',
            'product_name' => 'Yoshi',
            'bytes_granted' => $yoshiBytes,
            'provider' => 'mercadopago',
            'transaction_id' => 'test-upgrade-' . now()->timestamp,
            'paid_at' => now(),
        ]);

        app(SubscriptionBenefitService::class)->applyApprovedDonation($donation);

        $user->refresh();
        $this->assertSame('yoshi', strtolower((string) $user->subscription_plan_code));
        $this->assertSame($originalExpire, $user->plan_expire_date?->toDateString());

        $usageWindow = UsageWindow::query()
            ->where('user_id', $user->id)
            ->where('window_key', $windowKey)
            ->firstOrFail();

        $this->assertSame($yoshiBytes, (int) $usageWindow->bytes_limit);
        $this->assertNotNull($donation->fresh()->benefits_applied_at);
    }

    public function test_active_plan_downgrade_is_ignored(): void
    {
        config()->set('npshop_products.annual_plans', [
            'toad' => ['name' => 'Toad', 'price' => 49.90, 'monthly_gb' => 25],
            'yoshi' => ['name' => 'Yoshi', 'price' => 99.90, 'monthly_gb' => 70],
        ]);

        $originalExpire = now()->addMonths(5)->toDateString();
        $user = User::factory()->create([
            'subscription_plan_code' => 'yoshi',
            'plan_expire_date' => $originalExpire,
        ]);

        $yoshiBytes = (int) (70 * 1024 * 1024 * 1024);
        $windowKey = now()->format('Y-m');

        UsageWindow::query()->create([
            'user_id' => $user->id,
            'window_key' => $windowKey,
            'bytes_used' => 1024,
            'bytes_limit' => $yoshiBytes,
        ]);

        $donation = Donation::query()->create([
            'user_id' => $user->id,
            'amount' => 49.90,
            'currency' => 'BRL',
            'status' => 'approved',
            'product_type' => ProductCatalogService::TYPE_PLAN,
            'product_code' => 'toad',
            'product_name' => 'Toad',
            'bytes_granted' => (int) (25 * 1024 * 1024 * 1024),
            'provider' => 'mercadopago',
            'transaction_id' => 'test-downgrade-' . now()->timestamp,
            'paid_at' => now(),
        ]);

        app(SubscriptionBenefitService::class)->applyApprovedDonation($donation);

        $user->refresh();
        $this->assertSame('yoshi', strtolower((string) $user->subscription_plan_code));
        $this->assertSame($originalExpire, $user->plan_expire_date?->toDateString());

        $usageWindow = UsageWindow::query()
            ->where('user_id', $user->id)
            ->where('window_key', $windowKey)
            ->firstOrFail();

        $this->assertSame($yoshiBytes, (int) $usageWindow->bytes_limit);
        $this->assertNotNull($donation->fresh()->benefits_applied_at);
    }
}
