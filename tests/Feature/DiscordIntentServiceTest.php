<?php

namespace Tests\Feature;

use App\Models\HbAppBetaAccess;
use App\Models\User;
use App\Services\DiscordIntentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiscordIntentServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_beta_intent_grants_site_beta_access_immediately(): void
    {
        $user = User::factory()->create(['is_beta' => false]);

        $this->assertFalse($user->hasBetaAccess());

        app(DiscordIntentService::class)->handle($user, 'beta');

        $user->refresh();

        $this->assertTrue((bool) $user->is_beta);
        $this->assertTrue($user->hasBetaAccess());

        $this->assertDatabaseHas('hb_app_beta_accesses', [
            'user_id' => $user->id,
            'device_id' => null,
            'is_active' => true,
        ]);
    }

    public function test_beta_intent_reuses_existing_user_wide_beta_access(): void
    {
        $user = User::factory()->create(['is_beta' => false]);

        HbAppBetaAccess::query()->create([
            'user_id' => $user->id,
            'device_id' => null,
            'is_active' => false,
            'expires_at' => now()->subDay(),
            'notes' => 'Previous beta access.',
        ]);

        app(DiscordIntentService::class)->handle($user, 'beta');
        app(DiscordIntentService::class)->handle($user->fresh(), 'beta');

        $accesses = HbAppBetaAccess::query()
            ->where('user_id', $user->id)
            ->whereNull('device_id')
            ->get();

        $this->assertCount(1, $accesses);
        $this->assertTrue((bool) $accesses->first()->is_active);
        $this->assertNull($accesses->first()->expires_at);
    }
}
