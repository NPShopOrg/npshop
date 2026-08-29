<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BandwidthEnsurePremiumQuotaCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');

        config()->set('bandwidth.monthly_limits', [
            'basic' => 100 * 1024 * 1024 * 1024,
            'toad' => 25 * 1024 * 1024 * 1024,
        ]);
        config()->set('npshop_products.annual_plans', [
            'toad' => ['name' => 'Toad', 'price' => 49.90, 'monthly_gb' => 25],
        ]);

        $this->rebuildSchema();
    }

    public function test_uses_toad_quota_for_premium_donor_without_active_subscription(): void
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Tester',
            'email' => 'tester@example.com',
            'password' => bcrypt('secret'),
            'subscription_plan_code' => null,
            'plan_expire_date' => null,
            'plan' => null,
            'type' => 'basic',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('donations')->insert([
            'user_id' => $userId,
            'amount' => 50.00,
            'status' => 'approved',
            'paid_at' => now()->subDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('bandwidth:ensure-premium-quota --window=' . now()->format('Y-m'))
            ->assertExitCode(0);

        $this->assertDatabaseHas('usage_windows', [
            'user_id' => $userId,
            'window_key' => now()->format('Y-m'),
            'bytes_limit' => 25 * 1024 * 1024 * 1024,
        ]);
    }

    public function test_allow_downgrade_reconciles_existing_wrong_limit_for_eligible_donor(): void
    {
        $window = now()->format('Y-m');
        $userId = DB::table('users')->insertGetId([
            'name' => 'Tester2',
            'email' => 'tester2@example.com',
            'password' => bcrypt('secret'),
            'subscription_plan_code' => null,
            'plan_expire_date' => null,
            'plan' => null,
            'type' => 'basic',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('donations')->insert([
            'user_id' => $userId,
            'amount' => 50.00,
            'status' => 'approved',
            'paid_at' => now()->subDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('usage_windows')->insert([
            'user_id' => $userId,
            'window_key' => $window,
            'bytes_used' => 1 * 1024 * 1024 * 1024,
            'bytes_limit' => 100 * 1024 * 1024 * 1024,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('bandwidth:ensure-premium-quota --window=' . $window . ' --allow-downgrade')
            ->assertExitCode(0);

        $this->assertDatabaseHas('usage_windows', [
            'user_id' => $userId,
            'window_key' => $window,
            'bytes_limit' => 25 * 1024 * 1024 * 1024,
        ]);
    }

    private function rebuildSchema(): void
    {
        Schema::dropIfExists('usage_windows');
        Schema::dropIfExists('donations');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('subscription_plan_code')->nullable();
            $table->date('plan_expire_date')->nullable();
            $table->string('plan')->nullable();
            $table->string('type')->nullable();
            $table->boolean('premium_grant_lifetime')->default(false);
            $table->date('premium_granted_from')->nullable();
            $table->date('premium_granted_until')->nullable();
            $table->string('premium_grant_plan_code')->nullable();
            $table->timestamps();
        });

        Schema::create('donations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('referral_user_id')->nullable();
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('status')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('usage_windows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('window_key', 16);
            $table->unsignedBigInteger('bytes_used')->default(0);
            $table->unsignedBigInteger('bytes_limit');
            $table->timestamps();
            $table->unique(['user_id', 'window_key']);
        });
    }
}
