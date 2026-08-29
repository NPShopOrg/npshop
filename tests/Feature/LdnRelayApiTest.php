<?php

namespace Tests\Feature;

use App\Models\LdnRelaySession;
use App\Services\LdnRelay\RelayConsoleAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LdnRelayApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('ldn-relay.api_key', 'relay-test-key');

        $this->app->bind(RelayConsoleAccessService::class, function () {
            return new class extends RelayConsoleAccessService {
                public function authorizePremiumConsole(string $rawConsoleId): array
                {
                    $normalized = strtoupper(preg_replace('/[^A-F0-9]/i', '', $rawConsoleId));
                    if (strlen($normalized) < 16) {
                        $normalized = str_pad($normalized, 16, 'A');
                    }

                    return [
                        'ok' => true,
                        'code' => 200,
                        'reason' => 'ok',
                        'console_id' => $normalized,
                    ];
                }
            };
        });
    }

    public function test_ldn_relay_accepts_requests_without_api_key_header(): void
    {
        $response = $this->postJson('/api/consoles/ldn-relay/heartbeat', [
            'console_id' => 'console-a',
        ]);

        $response->assertOk();
    }

    public function test_ldn_relay_session_lifecycle_and_packet_polling(): void
    {
        $headers = ['X-Ldn-Relay-Key' => 'relay-test-key'];

        $this->postJson('/api/consoles/ldn-relay/heartbeat', [
            'console_id' => 'A1B2C3D4E5F60708',
            'nickname' => 'Host',
            'udp_port' => 45000,
        ], $headers)->assertOk();

        $this->postJson('/api/consoles/ldn-relay/heartbeat', [
            'console_id' => 'C1D2E3F4A5B60718',
            'nickname' => 'Peer',
            'udp_port' => 45001,
        ], $headers)->assertOk();

        $createSession = $this->postJson('/api/consoles/ldn-relay/sessions', [
            'console_id' => 'A1B2C3D4E5F60708',
            'game_id' => '0100A5B00BDC6000',
            'region' => 'BR',
            'max_peers' => 4,
        ], $headers)->assertCreated();

        $sessionId = (int) $createSession->json('id');
        $this->assertNotNull(LdnRelaySession::find($sessionId));

        $this->postJson("/api/consoles/ldn-relay/sessions/{$sessionId}/join", [
            'console_id' => 'C1D2E3F4A5B60718',
        ], $headers)->assertOk();

        $this->postJson("/api/consoles/ldn-relay/sessions/{$sessionId}/relay", [
            'console_id' => 'A1B2C3D4E5F60708',
            'payload' => base64_encode('packet-1'),
        ], $headers)->assertStatus(202)->assertJson([
            'enqueued' => 1,
        ]);

        $poll = $this->getJson("/api/consoles/ldn-relay/sessions/{$sessionId}/poll?console_id=C1D2E3F4A5B60718&after_packet_id=0", $headers)
            ->assertOk();

        $poll->assertJsonPath('items.0.payload', base64_encode('packet-1'));
        $this->assertSame(1, count($poll->json('items')));

        $nextAfter = (int) $poll->json('next_after_packet_id');
        $this->getJson("/api/consoles/ldn-relay/sessions/{$sessionId}/poll?console_id=C1D2E3F4A5B60718&after_packet_id={$nextAfter}", $headers)
            ->assertOk()
            ->assertJsonCount(0, 'items');
    }

    public function test_ldn_relay_create_session_accepts_custom_room_code(): void
    {
        $headers = ['X-Ldn-Relay-Key' => 'relay-test-key'];

        $response = $this->postJson('/api/consoles/ldn-relay/sessions', [
            'console_id' => 'A1B2C3D4E5F60708',
            'game_id' => '0100A5B00BDC6000',
            'room_code' => 'room-test-01',
        ], $headers)->assertCreated();

        $response->assertJsonPath('room_code', 'ROOM-TEST-01');
        $this->assertDatabaseHas('ldn_relay_sessions', [
            'room_code' => 'ROOM-TEST-01',
        ]);
    }

    public function test_ldn_relay_create_session_rejects_custom_room_code_when_open_session_exists(): void
    {
        $headers = ['X-Ldn-Relay-Key' => 'relay-test-key'];

        $this->postJson('/api/consoles/ldn-relay/sessions', [
            'console_id' => 'A1B2C3D4E5F60708',
            'game_id' => '0100A5B00BDC6000',
            'room_code' => 'ROOM-SAME',
        ], $headers)->assertCreated();

        $this->postJson('/api/consoles/ldn-relay/sessions', [
            'console_id' => 'B1B2C3D4E5F60708',
            'game_id' => '0100A5B00BDC6001',
            'room_code' => 'room-same',
        ], $headers)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Room code is already in use.');
    }

    public function test_ldn_relay_create_session_reuses_closed_custom_room_code(): void
    {
        $headers = ['X-Ldn-Relay-Key' => 'relay-test-key'];

        $created = $this->postJson('/api/consoles/ldn-relay/sessions', [
            'console_id' => 'A1B2C3D4E5F60708',
            'game_id' => '0100A5B00BDC6000',
            'room_code' => 'ROOM-REUSE',
        ], $headers)->assertCreated();

        $sessionId = (int) $created->json('id');

        $this->postJson("/api/consoles/ldn-relay/sessions/{$sessionId}/leave", [
            'console_id' => 'A1B2C3D4E5F60708',
        ], $headers)->assertOk();

        $reused = $this->postJson('/api/consoles/ldn-relay/sessions', [
            'console_id' => 'B1B2C3D4E5F60708',
            'game_id' => '0100A5B00BDC6999',
            'room_code' => 'room-reuse',
        ], $headers)->assertCreated();

        $reused->assertJsonPath('id', $sessionId);
        $reused->assertJsonPath('room_code', 'ROOM-REUSE');

        $this->assertDatabaseHas('ldn_relay_sessions', [
            'id' => $sessionId,
            'room_code' => 'ROOM-REUSE',
            'game_id' => '0100A5B00BDC6999',
            'status' => LdnRelaySession::STATUS_OPEN,
        ]);
    }
}
