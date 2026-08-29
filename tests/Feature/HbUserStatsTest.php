<?php

namespace Tests\Feature;

use App\Models\DeviceCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HbUserStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_lifetime_premium_is_returned_as_supporter_without_recent_donation(): void
    {
        config()->set('homebrew.min_supported_app_version', '2.5.1');

        $user = User::factory()->create([
            'type' => 'premium',
            'premium_grant_lifetime' => true,
        ]);

        DeviceCode::query()->create([
            'device_code' => Str::uuid()->toString(),
            'user_code' => Str::upper(Str::random(8)),
            'device_id' => '00671C1E68600C10',
            'user_id' => (int) $user->id,
            'status' => 'approved',
            'expires_at' => now()->addDay(),
        ]);

        $this->withHeaders([
            'X-Device-ID' => '00671C1E68600C10',
            'X-App-Version' => '2.5.1',
        ])->getJson('/api/hb/user-stats')
            ->assertOk()
            ->assertJsonPath('user.type', 'premium')
            ->assertJsonPath('user.is_supporter', true)
            ->assertJsonPath('user.has_approved_support_last_12_months', false)
            ->assertJsonPath('user.premium_library_enabled', true)
            ->assertJsonPath('user.premium_library_active', true);
    }
}
