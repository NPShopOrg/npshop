<?php

namespace Tests\Feature;

use App\Models\DeviceCode;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManualPremiumSysmoduleQueueAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_premium_user_sees_sysmodule_queue_as_available_without_beta_access(): void
    {
        $user = User::factory()->create([
            'premium_grant_lifetime' => true,
        ]);

        DeviceCode::query()->create([
            'device_code' => Str::uuid()->toString(),
            'user_code' => Str::upper(Str::random(8)),
            'device_id' => 'A1B2C3D4E5F60718',
            'user_id' => (int) $user->id,
            'status' => 'approved',
            'expires_at' => now()->addDay(),
        ]);

        $this->assertFalse($user->hasBetaAccess());
        $this->assertTrue($user->hasReachedAnnualSupport());

        $this->actingAs($user)
            ->get('/google/files')
            ->assertOk()
            ->assertViewHas('canUseSysmoduleQueue', true)
            ->assertViewHas('sysmoduleQueueDevices', function ($devices): bool {
                return collect($devices)->pluck('device_id')->contains('A1B2C3D4E5F60718');
            });
    }

    public function test_manual_premium_user_sees_queue_on_community_library_without_beta_access(): void
    {
        $user = User::factory()->create([
            'premium_granted_from' => now()->subDay()->toDateString(),
            'premium_granted_until' => now()->addMonth()->toDateString(),
        ]);

        $this->assertFalse($user->hasBetaAccess());
        $this->assertTrue($user->hasReachedAnnualSupport());

        $this->actingAs($user)
            ->get('/community/games')
            ->assertOk()
            ->assertViewHas('canUseSysmoduleQueue', true);
    }

    public function test_manual_premium_user_can_enqueue_a_game(): void
    {
        $user = User::factory()->create([
            'premium_granted_from' => now()->subDay()->toDateString(),
            'premium_granted_until' => now()->addMonth()->toDateString(),
        ]);

        DeviceCode::query()->create([
            'device_code' => Str::uuid()->toString(),
            'user_code' => Str::upper(Str::random(8)),
            'device_id' => '1122334455667788',
            'user_id' => (int) $user->id,
            'status' => 'approved',
            'expires_at' => now()->addDay(),
        ]);

        $game = Game::query()->create([
            'user_id' => (int) $user->id,
            'status' => 'active',
            'type' => 'base',
            'titleid' => '0100A5B00BDC6000',
            'title' => 'Manual Premium Queue Test',
            'filename' => 'manual-premium-queue-test.nsp',
        ]);

        $this->actingAs($user)
            ->postJson('/consoles/sysmodule/install/queue', [
                'device_id' => '1122334455667788',
                'game_id' => (int) $game->id,
                'storage' => 'sd',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('status', 'queued');

        $this->assertDatabaseHas('sysmodule_install_jobs', [
            'device_id' => '1122334455667788',
            'game_id' => '0100A5B00BDC6000',
            'status' => 'queued',
        ]);
    }
}
