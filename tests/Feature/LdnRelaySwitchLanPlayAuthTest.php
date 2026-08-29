<?php

namespace Tests\Feature;

use App\Models\DeviceCode;
use App\Models\LdnRelayNode;
use App\Models\LdnRelaySession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LdnRelaySwitchLanPlayAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_password_sha1_for_premium_approved_console(): void
    {
        config()->set('ldn-relay.api_key', 'relay-test-key');

        $user = User::factory()->create([
            'premium_grant_lifetime' => true,
            'tinfoilpassword' => 'abcd1234',
        ]);

        DeviceCode::query()->create([
            'device_code' => Str::uuid()->toString(),
            'user_code' => Str::upper(Str::random(8)),
            'device_id' => '00660916292FF00F',
            'user_id' => (int) $user->id,
            'status' => 'approved',
            'expires_at' => now()->addDay(),
        ]);

        $this->getJson('/api/consoles/ldn-relay/switch-lan-play-auth/relay-test-key?username=00660916292FF00F')
            ->assertOk()
            ->assertJson([
                'passwordSHA1' => sha1('abcd1234'),
            ]);
    }

    public function test_it_rejects_non_premium_console(): void
    {
        config()->set('ldn-relay.api_key', 'relay-test-key');

        $user = User::factory()->create([
            'premium_grant_lifetime' => false,
            'premium_granted_until' => now()->subDay()->toDateString(),
            'tinfoilpassword' => 'abcd1234',
        ]);

        DeviceCode::query()->create([
            'device_code' => Str::uuid()->toString(),
            'user_code' => Str::upper(Str::random(8)),
            'device_id' => '1122334455667788',
            'user_id' => (int) $user->id,
            'status' => 'approved',
            'expires_at' => now()->addDay(),
        ]);

        $this->getJson('/api/consoles/ldn-relay/switch-lan-play-auth/relay-test-key?username=1122334455667788')
            ->assertOk()
            ->assertJson([
                'error' => 'premium_required',
            ]);
    }

    public function test_it_accepts_room_code_mode_using_password_as_room_code(): void
    {
        config()->set('ldn-relay.api_key', 'relay-test-key');

        $user = User::factory()->create([
            'premium_grant_lifetime' => true,
            'tinfoilpassword' => 'abcd1234',
        ]);

        DeviceCode::query()->create([
            'device_code' => Str::uuid()->toString(),
            'user_code' => Str::upper(Str::random(8)),
            'device_id' => 'AABBCCDDEEFF0011',
            'user_id' => (int) $user->id,
            'status' => 'approved',
            'expires_at' => now()->addDay(),
        ]);

        $hostNode = LdnRelayNode::query()->create([
            'console_id' => 'HOST001122334455',
            'last_seen_at' => now(),
        ]);

        LdnRelaySession::query()->create([
            'room_code' => 'ROOM-ABC',
            'game_id' => '0100A5B00BDC6000',
            'host_node_id' => (int) $hostNode->id,
            'status' => LdnRelaySession::STATUS_OPEN,
            'max_peers' => 8,
            'last_seen_at' => now(),
        ]);

        $this->getJson('/api/consoles/ldn-relay/switch-lan-play-auth/relay-test-key?username=AABBCCDDEEFF0011:ROOM-ABC')
            ->assertOk()
            ->assertJson([
                'passwordSHA1' => sha1('ROOM-ABC'),
            ]);
    }

    public function test_it_rejects_room_code_mode_when_room_is_not_open(): void
    {
        config()->set('ldn-relay.api_key', 'relay-test-key');

        $user = User::factory()->create([
            'premium_grant_lifetime' => true,
            'tinfoilpassword' => 'abcd1234',
        ]);

        DeviceCode::query()->create([
            'device_code' => Str::uuid()->toString(),
            'user_code' => Str::upper(Str::random(8)),
            'device_id' => 'AABBCCDDEEFF0011',
            'user_id' => (int) $user->id,
            'status' => 'approved',
            'expires_at' => now()->addDay(),
        ]);

        $this->getJson('/api/consoles/ldn-relay/switch-lan-play-auth/relay-test-key?username=AABBCCDDEEFF0011:ROOM-NOT-OPEN')
            ->assertOk()
            ->assertJson([
                'error' => 'invalid_room_code',
            ]);
    }
}
