<?php

namespace Tests\Feature;

use App\Models\HbModPack;
use App\Models\User;
use App\Services\DeviceAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class HomebrewModPackControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolve_returns_latest_matching_pack_for_build(): void
    {
        $this->mockApprovedDeviceAuth();

        HbModPack::query()->create([
            'slug' => 'mod-v1',
            'name' => 'Compatibility Mod v1',
            'base_title_id' => '0100000000001000',
            'version' => '1.0.0',
            'target_build_ids' => ['AAAAAAAAAAAAAAAA'],
            'files' => [
                ['path' => '/mods/v1/file.bin', 'sha256' => str_repeat('a', 64)],
            ],
            'is_active' => true,
            'published_at' => now()->subDay(),
        ]);

        HbModPack::query()->create([
            'slug' => 'mod-v2-other-build',
            'name' => 'Compatibility Mod v2',
            'base_title_id' => '0100000000001000',
            'version' => '2.0.0',
            'target_build_ids' => ['BBBBBBBBBBBBBBBB'],
            'files' => [
                ['path' => '/mods/v2/file.bin', 'sha256' => str_repeat('b', 64)],
            ],
            'is_active' => true,
            'published_at' => now(),
        ]);

        $response = $this->getJson('/api/hb/mods/resolve?title_id=0100000000001000&build_id=AAAAAAAAAAAAAAAA', [
            'X-Device-ID' => 'DEVTEST1234',
            'X-App-Version' => '2.5.0',
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('selected_pack.slug', 'mod-v1')
            ->assertJsonPath('packs.0.slug', 'mod-v1');
    }

    public function test_status_flags_missing_versions_as_updates(): void
    {
        $this->mockApprovedDeviceAuth();

        HbModPack::query()->create([
            'slug' => 'mod-v1',
            'name' => 'Compatibility Mod v1',
            'base_title_id' => '0100000000001000',
            'version' => '1.0.0',
            'target_build_ids' => null,
            'files' => [['path' => '/mods/v1/file.bin']],
            'is_active' => true,
            'published_at' => now()->subDays(2),
        ]);

        HbModPack::query()->create([
            'slug' => 'mod-v2',
            'name' => 'Compatibility Mod v2',
            'base_title_id' => '0100000000001000',
            'version' => '1.1.0',
            'target_build_ids' => null,
            'files' => [['path' => '/mods/v2/file.bin']],
            'is_active' => true,
            'published_at' => now()->subDay(),
        ]);

        $response = $this->postJson('/api/hb/mods/status', [
            'titles' => [
                [
                    'title_id' => '0100000000001000',
                    'active_build_id' => 'AAAAAAAAAAAAAAAA',
                    'local_pack_versions' => ['1.0.0'],
                ],
            ],
        ], [
            'X-Device-ID' => 'DEVTEST1234',
            'X-App-Version' => '2.5.0',
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('data.0.has_mod_packs_available', true)
            ->assertJsonPath('data.0.has_mod_pack_update', true)
            ->assertJsonPath('data.0.missing_pack_versions.0', '1.1.0');
    }

    private function mockApprovedDeviceAuth(): void
    {
        $user = User::factory()->create();

        $deviceAuth = Mockery::mock(DeviceAuth::class);
        $deviceAuth->shouldReceive('check')
            ->andReturn([
                'ok' => true,
                'user' => $user,
                'device_id' => 'DEVTEST1234',
                'app_version' => '2.5.0',
            ]);

        $this->app->instance(DeviceAuth::class, $deviceAuth);
    }
}
