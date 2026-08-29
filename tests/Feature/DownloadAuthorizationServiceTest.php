<?php

namespace Tests\Feature;

use App\Exceptions\QuotaExceededException;
use App\Models\BandwidthCredit;
use App\Models\DownloadGrant;
use App\Models\UsageWindow;
use App\Models\User;
use App\Services\Billing\ProductCatalogService;
use App\Services\DownloadAuthorizationService;
use Illuminate\Support\Str;
use Tests\Support\BandwidthSchema;
use Tests\TestCase;

class DownloadAuthorizationServiceTest extends TestCase
{
    use BandwidthSchema;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('bandwidth.fair_use.enabled', true);
        config()->set('bandwidth.fair_use.quota_numerator', 1);
        config()->set('bandwidth.fair_use.quota_denominator', 10);
        config()->set('bandwidth.monthly_limits.basic', 1_000_000);
        config()->set('bandwidth.monthly_limits.toad', 2_500_000);
        config()->set('npshop_products.annual_plans', [
            'toad' => ['name' => 'Toad', 'price' => 49.90, 'monthly_gb' => 25],
        ]);
        $this->rebuildBandwidthTables();
    }

    public function test_authorizes_download_within_quota(): void
    {
        $user = User::create([
            'username' => 'tester',
            'name' => 'Tester',
            'email' => 'tester@example.com',
            'password' => bcrypt('secret'),
        ]);

        $user->donations()->create([
            'amount' => 50.00,
            'status' => 'approved',
            'paid_at' => now()->subDay(),
        ]);

        $service = app(DownloadAuthorizationService::class);
        $result = $service->authorizeDownload($user, 'DEVICE123', 'file-1', 500_000);

        $this->assertTrue(Str::isUuid($result['grant_uuid']));
        $this->assertSame(2_500_000, $result['remaining_quota']);
        $this->assertDatabaseHas('download_grants', [
            'uuid' => $result['grant_uuid'],
            'user_id' => $user->id,
            'status' => 'issued',
            'bytes_expected' => 500_000,
        ]);
        $this->assertDatabaseHas('usage_windows', [
            'user_id' => $user->id,
            'bytes_used' => 0,
            'bytes_limit' => 2_500_000,
        ]);
    }

    public function test_throws_when_quota_exceeded(): void
    {
        $user = User::create([
            'username' => 'tester2',
            'name' => 'Tester2',
            'email' => 'tester2@example.com',
            'password' => bcrypt('secret'),
        ]);

        $user->donations()->create([
            'amount' => 50.00,
            'status' => 'approved',
            'paid_at' => now()->subDay(),
        ]);

        UsageWindow::create([
            'user_id' => $user->id,
            'window_key' => now()->format('Y-m'),
            'bytes_used' => 2_500_000,
            'bytes_limit' => 2_500_000,
        ]);

        $service = app(DownloadAuthorizationService::class);

        $this->expectException(QuotaExceededException::class);
        $service->authorizeDownload($user, 'DEVICE123', 'file-2', 100);

        $this->assertSame(0, DownloadGrant::count());
    }

    public function test_authorizes_download_for_user_with_topup_credit_only(): void
    {
        $user = User::create([
            'username' => 'tester3',
            'name' => 'Tester3',
            'email' => 'tester3@example.com',
            'password' => bcrypt('secret'),
        ]);

        BandwidthCredit::query()->create([
            'user_id' => $user->id,
            'source_type' => 'topup',
            'source_code' => 'pokebola',
            'granted_bytes' => 900_000,
            'remaining_bytes' => 900_000,
            'expires_at' => now()->addMonths(6),
        ]);

        $service = app(DownloadAuthorizationService::class);
        $result = $service->authorizeDownload($user, 'DEVICE123', 'file-3', 250_000);

        $this->assertTrue(Str::isUuid($result['grant_uuid']));
        $this->assertSame(900_000, $result['remaining_quota']);
        $this->assertDatabaseHas('usage_windows', [
            'user_id' => $user->id,
            'bytes_limit' => 0,
            'bytes_used' => 0,
        ]);
    }

    public function test_authorizes_when_file_size_exceeds_raw_bandwidth_but_fair_use_quota_fits(): void
    {
        $user = User::create([
            'username' => 'tester4',
            'name' => 'Tester4',
            'email' => 'tester4@example.com',
            'password' => bcrypt('secret'),
        ]);

        UsageWindow::create([
            'user_id' => $user->id,
            'window_key' => now()->format('Y-m'),
            'bytes_used' => 800_000,
            'bytes_limit' => 1_000_000,
        ]);

        BandwidthCredit::query()->create([
            'user_id' => $user->id,
            'source_type' => 'topup',
            'source_code' => 'cogumelo',
            'granted_bytes' => 100_000,
            'remaining_bytes' => 100_000,
            'expires_at' => now()->addMonths(6),
        ]);

        $service = app(DownloadAuthorizationService::class);

        $result = $service->authorizeDownload($user, 'DEVICE123', 'file-oversize', 500_000);

        $this->assertTrue(Str::isUuid($result['grant_uuid']));
        $this->assertSame(300_000, $result['remaining_quota']);
        $this->assertDatabaseHas('download_grants', [
            'uuid' => $result['grant_uuid'],
            'user_id' => $user->id,
            'status' => 'issued',
            'bytes_expected' => 500_000,
        ]);
    }

    public function test_throws_when_file_size_exceeds_total_available_bandwidth_by_fair_use_policy(): void
    {
        $user = User::create([
            'username' => 'tester5',
            'name' => 'Tester5',
            'email' => 'tester5@example.com',
            'password' => bcrypt('secret'),
        ]);

        UsageWindow::create([
            'user_id' => $user->id,
            'window_key' => now()->format('Y-m'),
            'bytes_used' => 950_000,
            'bytes_limit' => 1_000_000,
        ]);

        BandwidthCredit::query()->create([
            'user_id' => $user->id,
            'source_type' => 'topup',
            'source_code' => 'cogumelo',
            'granted_bytes' => 100_000,
            'remaining_bytes' => 100_000,
            'expires_at' => now()->addMonths(6),
        ]);

        $service = app(DownloadAuthorizationService::class);

        $this->expectException(QuotaExceededException::class);
        $this->expectExceptionMessage('insufficient_bandwidth_for_download');
        $service->authorizeDownload($user, 'DEVICE123', 'file-oversize-fair-use', 2_000_000);
    }

    public function test_infers_topup_from_rounded_random_amount(): void
    {
        config()->set('npshop_products.data_packs', [
            'cogumelo' => ['name' => 'Cogumelo', 'price' => 9.90, 'data_gb' => 15],
            'pokebola' => ['name' => 'Pokebola', 'price' => 19.90, 'data_gb' => 25],
            'great_ball' => ['name' => 'Great Ball', 'price' => 34.90, 'data_gb' => 50],
        ]);

        $catalog = app(ProductCatalogService::class);

        $this->assertSame(
            ['type' => ProductCatalogService::TYPE_TOPUP, 'code' => 'pokebola'],
            $catalog->inferProductFromAmount(20.00)
        );
        $this->assertSame(
            ['type' => ProductCatalogService::TYPE_TOPUP, 'code' => 'pokebola'],
            $catalog->inferProductFromAmount(30.00)
        );
    }

    public function test_parse_external_reference_does_not_capture_suffix_as_code(): void
    {
        $catalog = app(ProductCatalogService::class);

        $parsed = $catalog->parseExternalReference(
            'user_123_type_donation_code_none_base_1000_credit_0_ref_none_refuid_0_refd_0_refb_0_refc_0_t_1772562965'
        );

        $this->assertSame(ProductCatalogService::TYPE_DONATION, $parsed['type']);
        $this->assertNull($parsed['code']);
        $this->assertSame(1000, $parsed['base_cents']);
    }

    public function test_parse_external_reference_stops_code_before_credit_token(): void
    {
        $catalog = app(ProductCatalogService::class);

        $parsed = $catalog->parseExternalReference(
            'user_321_type_topup_code_pokebola_credit_0_ref_none_refuid_0_refd_0_refb_0_refc_0_t_1772562965'
        );

        $this->assertSame(ProductCatalogService::TYPE_TOPUP, $parsed['type']);
        $this->assertSame('pokebola', $parsed['code']);
        $this->assertSame(0, $parsed['credit_cents']);
    }
}
