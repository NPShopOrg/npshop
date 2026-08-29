<?php

namespace Tests\Feature;

use App\Models\DeviceCode;
use App\Models\HbAppBetaAccess;
use App\Models\HbAppRelease;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class HbAppUpdateCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_stable_release_for_regular_device(): void
    {
        $user = User::factory()->create(['type' => 'super admin']);
        $deviceId = 'AA11BB22CC33DD44';
        $this->makeApprovedDevice($user->id, $deviceId);

        HbAppRelease::query()->create([
            'version' => '2.4.0',
            'channel' => 'stable',
            'download_url' => 'https://community.example.invalid/files/stable-240.nro',
            'is_active' => true,
            'published_at' => now()->subMinute(),
        ]);
        HbAppRelease::query()->create([
            'version' => '2.5.0-beta.1',
            'channel' => 'beta',
            'download_url' => 'https://community.example.invalid/files/beta-250b1.nro',
            'is_active' => true,
            'published_at' => now()->subMinute(),
        ]);

        $response = $this->getJson('/api/hb/app-update/check', [
            'X-Device-ID' => $deviceId,
            'X-App-Version' => '2.3.0',
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('beta_eligible', false)
            ->assertJsonPath('channel', 'stable')
            ->assertJsonPath('latest_version', '2.4.0')
            ->assertJsonPath('has_update', true);
    }

    public function test_returns_beta_release_for_eligible_device(): void
    {
        $user = User::factory()->create(['type' => 'super admin']);
        $deviceId = 'EE11FF22AA33BB44';
        $this->makeApprovedDevice($user->id, $deviceId);

        HbAppRelease::query()->create([
            'version' => '2.4.0',
            'channel' => 'stable',
            'download_url' => 'https://community.example.invalid/files/stable-240.nro',
            'is_active' => true,
            'published_at' => now()->subMinute(),
        ]);
        HbAppRelease::query()->create([
            'version' => '2.5.0-beta.1',
            'channel' => 'beta',
            'download_url' => 'https://community.example.invalid/files/beta-250b1.nro',
            'is_active' => true,
            'published_at' => now()->subMinute(),
            'is_forced' => true,
        ]);

        HbAppBetaAccess::query()->create([
            'device_id' => $deviceId,
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/hb/app-update/check', [
            'X-Device-ID' => $deviceId,
            'X-App-Version' => '2.4.0',
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('beta_eligible', true)
            ->assertJsonPath('channel', 'beta')
            ->assertJsonPath('latest_version', '2.5.0-beta.1')
            ->assertJsonPath('is_forced', true);
    }

    public function test_offers_beta_when_requested_even_if_lower_than_current_stable(): void
    {
        $user = User::factory()->create(['type' => 'super admin']);
        $deviceId = 'AB11CD22EF33AA44';
        $this->makeApprovedDevice($user->id, $deviceId);

        HbAppRelease::query()->create([
            'version' => '2.4.7',
            'channel' => 'stable',
            'download_url' => 'https://community.example.invalid/files/stable-247.nro',
            'is_active' => true,
            'published_at' => now()->subMinute(),
        ]);
        HbAppRelease::query()->create([
            'version' => '2.4.7-18 beta',
            'channel' => 'beta',
            'download_url' => 'https://community.example.invalid/files/beta-247-18.nro',
            'is_active' => true,
            'published_at' => now()->subMinute(),
        ]);

        HbAppBetaAccess::query()->create([
            'user_id' => $user->id,
            'device_id' => $deviceId,
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/hb/app-update/check?channel=beta', [
            'X-Device-ID' => $deviceId,
            'X-App-Version' => '2.4.7',
            'X-App-Channel' => 'stable',
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('beta_eligible', true)
            ->assertJsonPath('channel', 'beta')
            ->assertJsonPath('latest_version', '2.4.7-18 beta')
            ->assertJsonPath('has_update', true);
    }

    public function test_alpha_user_gets_alpha_release_from_stable_client(): void
    {
        $user = User::factory()->create([
            'id' => 4809,
            'type' => 'premium',
        ]);
        $deviceId = 'AABBCCDDEEFF0011';
        $this->makeApprovedDevice($user->id, $deviceId);

        HbAppRelease::query()->create([
            'version' => '2.5.11',
            'channel' => 'stable',
            'download_url' => 'https://community.example.invalid/files/stable-2511.nro',
            'is_active' => true,
            'published_at' => now()->subMinutes(10),
        ]);
        HbAppRelease::query()->create([
            'version' => '2.6.0-1',
            'channel' => 'alpha',
            'download_url' => 'https://community.example.invalid/alpha/2600-1/NPShopSwitch.nro',
            'is_active' => true,
            'required_github_user_id' => 4809,
            'published_at' => now()->subMinute(),
        ]);

        $response = $this->getJson('/api/hb/app-update/check?channel=stable', [
            'X-Device-ID' => $deviceId,
            'X-App-Version' => '2.5.11',
            'X-App-Channel' => 'stable',
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('alpha_eligible', true)
            ->assertJsonPath('channel', 'alpha')
            ->assertJsonPath('latest_version', '2.6.0-1')
            ->assertJsonPath('has_update', true);
    }

    public function test_app_updates_page_defaults_to_current_active_releases_only(): void
    {
        $user = User::factory()->create();

        HbAppRelease::query()->create([
            'version' => '2.5.7',
            'channel' => 'stable',
            'download_url' => 'https://community.example.invalid/files/stable-old.nro',
            'changelog' => 'stable-old-changelog',
            'is_active' => true,
            'published_at' => now()->subDays(3),
        ]);
        HbAppRelease::query()->create([
            'version' => '2.5.8',
            'channel' => 'stable',
            'download_url' => 'https://community.example.invalid/files/stable-current.nro',
            'changelog' => 'stable-current-changelog',
            'is_active' => true,
            'published_at' => now()->subDay(),
        ]);
        HbAppRelease::query()->create([
            'version' => '2.5.8-8',
            'channel' => 'beta',
            'download_url' => 'https://community.example.invalid/files/beta-old.nro',
            'changelog' => 'beta-old-changelog',
            'is_active' => true,
            'published_at' => now()->subHours(3),
        ]);
        HbAppRelease::query()->create([
            'version' => '2.5.8-9',
            'channel' => 'beta',
            'download_url' => 'https://community.example.invalid/files/beta-current.nro',
            'changelog' => 'beta-current-changelog',
            'is_active' => true,
            'published_at' => now()->subHour(),
        ]);

        $response = $this->actingAs($user)->get(route('app-updates.index'));

        $response->assertOk();
        $response->assertSee('stable-current-changelog');
        $response->assertSee('beta-current-changelog');
        $response->assertSee('Download beta restrito a usuários com acesso ativo.');
        $response->assertDontSee('stable-old-changelog');
        $response->assertDontSee('beta-old-changelog');

        $historyResponse = $this->actingAs($user)->get(route('app-updates.index', ['show_all' => 1]));

        $historyResponse->assertOk();
        $historyResponse->assertSee('stable-current-changelog');
        $historyResponse->assertSee('stable-old-changelog');
        $historyResponse->assertSee('beta-old-changelog');
    }

    public function test_beta_user_app_updates_page_defaults_to_current_stable_and_beta_only(): void
    {
        $user = User::factory()->create();

        HbAppBetaAccess::query()->create([
            'user_id' => $user->id,
            'is_active' => true,
        ]);

        foreach ([
            ['2.5.7', 'stable', 'stable-old-changelog', 4],
            ['2.5.8', 'stable', 'stable-current-changelog', 3],
            ['2.5.8-8', 'beta', 'beta-old-changelog', 2],
            ['2.5.8-9', 'beta', 'beta-current-changelog', 1],
        ] as [$version, $channel, $changelog, $daysAgo]) {
            HbAppRelease::query()->create([
                'version' => $version,
                'channel' => $channel,
                'download_url' => "https://community.example.invalid/files/{$version}.nro",
                'changelog' => $changelog,
                'is_active' => true,
                'published_at' => now()->subDays($daysAgo),
            ]);
        }

        $response = $this->actingAs($user)->get(route('app-updates.index'));

        $response->assertOk();
        $response->assertSee('stable-current-changelog');
        $response->assertSee('beta-current-changelog');
        $response->assertDontSee('stable-old-changelog');
        $response->assertDontSee('beta-old-changelog');
    }

    public function test_admin_app_updates_defaults_to_current_releases_and_valid_beta_accesses(): void
    {
        $admin = User::factory()->create(['type' => 'super admin']);
        $activeBetaUser = User::factory()->create([
            'name' => 'Active Beta User',
            'email' => 'active-beta@example.com',
        ]);
        $inactiveBetaUser = User::factory()->create([
            'name' => 'Inactive Beta User',
            'email' => 'inactive-beta@example.com',
        ]);

        foreach ([
            ['2.5.7', 'stable', 'stable-old-admin', 4],
            ['2.5.8', 'stable', 'stable-current-admin', 3],
            ['2.5.8-8', 'beta', 'beta-old-admin', 2],
            ['2.5.8-9', 'beta', 'beta-current-admin', 1],
        ] as [$version, $channel, $changelog, $daysAgo]) {
            HbAppRelease::query()->create([
                'version' => $version,
                'channel' => $channel,
                'download_url' => "https://community.example.invalid/files/{$version}.nro",
                'changelog' => $changelog,
                'is_active' => true,
                'published_at' => now()->subDays($daysAgo),
            ]);
        }

        HbAppBetaAccess::query()->create([
            'user_id' => $activeBetaUser->id,
            'is_active' => true,
        ]);
        HbAppBetaAccess::query()->create([
            'user_id' => $inactiveBetaUser->id,
            'is_active' => false,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.app-updates.index'));

        $response->assertOk();
        $response->assertSee('stable-current-admin');
        $response->assertSee('beta-current-admin');
        $response->assertDontSee('stable-old-admin');
        $response->assertDontSee('beta-old-admin');
        $response->assertSee('active-beta@example.com');
        $response->assertDontSee('inactive-beta@example.com');

        $historyResponse = $this->actingAs($admin)->get(route('admin.app-updates.index', [
            'releases_view' => 'all',
            'beta_view' => 'all',
        ]));

        $historyResponse->assertOk();
        $historyResponse->assertSee('stable-old-admin');
        $historyResponse->assertSee('beta-old-admin');
        $historyResponse->assertSee('inactive-beta@example.com');
    }

    private function makeApprovedDevice(int $userId, string $deviceId): DeviceCode
    {
        return DeviceCode::query()->create([
            'device_code' => 'dev_' . Str::lower(Str::random(24)),
            'user_code' => 'UC-' . Str::upper(Str::random(8)),
            'device_id' => $deviceId,
            'serial' => 'XAW' . random_int(1000000000, 9999999999),
            'user_id' => $userId,
            'status' => 'approved',
            'interval_sec' => 5,
            'expires_at' => now()->addDays(7),
            'approved_at' => now(),
        ]);
    }
}
