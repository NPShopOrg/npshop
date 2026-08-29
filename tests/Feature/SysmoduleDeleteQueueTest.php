<?php

namespace Tests\Feature;

use App\Models\ConsoleState;
use App\Models\DeviceCode;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SysmoduleDeleteQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorization_enforce_owner_and_premium_for_delete_enqueue(): void
    {
        $owner = $this->makePremiumUser('owner');
        $outsider = $this->makePremiumUser('outsider');
        $deviceId = 'A1B2C3D4E5F60718';
        $this->makeApprovedDevice($owner, $deviceId);

        $this->actingAs($outsider)
            ->postJson('/consoles/sysmodule/install/queue/delete', [
                'device_id' => $deviceId,
                'title_ids' => ['0100A5B00BDC6000'],
                'delete_mode' => 'all',
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'device_not_allowed');

        $nonPremium = User::factory()->create([
            'username' => 'basic_' . Str::lower(Str::random(8)),
            'type' => 'padrao',
        ]);
        $this->makeApprovedDevice($nonPremium, '1122334455667788');

        $this->actingAs($nonPremium)
            ->postJson('/consoles/sysmodule/install/queue/delete', [
                'device_id' => '1122334455667788',
                'title_ids' => ['0100A5B00BDC6000'],
                'delete_mode' => 'all',
            ])
            ->assertStatus(403)
            ->assertJsonPath('code', 'premium_required');
    }

    public function test_delete_enqueue_validates_title_ids_and_limit(): void
    {
        $owner = $this->makePremiumUser('validator');
        $deviceId = 'A1B2C3D4E5F60719';
        $this->makeApprovedDevice($owner, $deviceId);

        $invalid = $this->actingAs($owner)
            ->postJson('/consoles/sysmodule/install/queue/delete', [
                'device_id' => $deviceId,
                'title_ids' => ['BAD-ID'],
                'delete_mode' => 'all',
            ]);

        $invalid->assertStatus(422)
            ->assertJsonValidationErrors(['title_ids.0']);

        $tooMany = [];
        for ($i = 0; $i < 21; $i++) {
            $tooMany[] = '0100A5B00BDC6' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
        }

        $this->actingAs($owner)
            ->postJson('/consoles/sysmodule/install/queue/delete', [
                'device_id' => $deviceId,
                'title_ids' => $tooMany,
                'delete_mode' => 'all',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title_ids']);
    }

    public function test_delete_enqueue_is_idempotent_for_pending_states(): void
    {
        $owner = $this->makePremiumUser('idempotent');
        $deviceId = 'A1B2C3D4E5F60720';
        $this->makeApprovedDevice($owner, $deviceId);

        $payload = [
            'device_id' => $deviceId,
            'title_ids' => ['0100A5B00BDC6000'],
            'delete_mode' => 'all',
        ];

        $first = $this->actingAs($owner)
            ->postJson('/consoles/sysmodule/install/queue/delete', $payload)
            ->assertOk();

        $second = $this->actingAs($owner)
            ->postJson('/consoles/sysmodule/install/queue/delete', $payload)
            ->assertOk();

        $first->assertJsonCount(1, 'created')
            ->assertJsonCount(0, 'skipped');
        $second->assertJsonCount(0, 'created')
            ->assertJsonCount(1, 'skipped')
            ->assertJsonPath('skipped.0.reason', 'already_queued');

        $this->assertDatabaseCount('sysmodule_install_jobs', 1);
        $this->assertDatabaseHas('sysmodule_install_jobs', [
            'device_id' => $deviceId,
            'action' => 'delete_title',
            'title_id' => '0100A5B00BDC6000',
            'delete_mode' => 'all',
            'status' => 'queued',
        ]);
    }

    public function test_assignment_pull_returns_delete_title_job_payload(): void
    {
        $owner = $this->makePremiumUser('pull');
        $deviceId = 'A1B2C3D4E5F60721';
        $this->makeApprovedDevice($owner, $deviceId);

        $enqueue = $this->actingAs($owner)
            ->postJson('/consoles/sysmodule/install/queue/delete', [
                'device_id' => $deviceId,
                'title_ids' => ['0100A5B00BDC6000'],
                'delete_mode' => 'all',
            ])
            ->assertOk();

        $taskId = (string) ($enqueue->json('created.0.task_id') ?? '');
        $this->assertNotSame('', $taskId);

        $this->postJson('/api/consoles/ldn-relay/assignment/pull', [
            'device_id' => $deviceId,
        ])->assertOk()
            ->assertJsonPath('action', 'delete_title')
            ->assertJsonPath('task_id', $taskId)
            ->assertJsonPath('version', 1)
            ->assertJsonPath('title_id', '0100A5B00BDC6000')
            ->assertJsonPath('delete_mode', 'all');
    }

    public function test_installed_games_endpoint_returns_latest_console_state_projection(): void
    {
        $owner = $this->makePremiumUser('installed');
        $deviceId = 'A1B2C3D4E5F60722';
        $this->makeApprovedDevice($owner, $deviceId);

        ConsoleState::query()->create([
            'device_id' => $deviceId,
            'user_id' => (int) $owner->id,
            'installed_games' => [
                ['title_id' => '0100A5B00BDC6000', 'title' => 'Mario Kart', 'version' => '1.2.0', 'size_bytes' => 123],
                ['title_id' => 'invalid', 'title' => 'should_skip'],
            ],
            'report_at' => now(),
            'last_seen_at' => now(),
        ]);

        $response = $this->actingAs($owner)
            ->getJson('/devices/' . $deviceId . '/installed-games')
            ->assertOk();

        $response->assertJsonPath('ok', true)
            ->assertJsonPath('device_id', $deviceId)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('installed_games.0.title_id', '0100A5B00BDC6000')
            ->assertJsonPath('installed_games.0.title', 'Mario Kart')
            ->assertJsonPath('installed_games.0.version', '1.2.0')
            ->assertJsonPath('installed_games.0.size_bytes', 123);
    }

    public function test_installed_games_endpoint_enriches_title_when_console_sends_titleid_as_name(): void
    {
        $owner = $this->makePremiumUser('installed_map');
        $deviceId = 'A1B2C3D4E5F60723';
        $this->makeApprovedDevice($owner, $deviceId);

        Game::query()->create([
            'user_id' => (int) $owner->id,
            'status' => 'active',
            'type' => 'base',
            'titleid' => '0100A5B00BDC6000',
            'title' => 'Mario Kart 8 Deluxe',
            'filename' => 'mario-kart-8-deluxe.nsp',
        ]);

        ConsoleState::query()->create([
            'device_id' => $deviceId,
            'user_id' => (int) $owner->id,
            'installed_games' => [
                ['title_id' => '0100A5B00BDC6000', 'title' => '0100A5B00BDC6000', 'version' => '1.2.0'],
            ],
            'report_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->actingAs($owner)
            ->getJson('/devices/' . $deviceId . '/installed-games')
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('installed_games.0.title', 'Mario Kart 8 Deluxe');
    }

    private function makePremiumUser(string $suffix): User
    {
        return User::factory()->create([
            'username' => 'admin_' . $suffix . '_' . Str::lower(Str::random(6)),
            'type' => 'super admin',
        ]);
    }

    private function makeApprovedDevice(User $user, string $deviceId): DeviceCode
    {
        return DeviceCode::query()->create([
            'device_code' => 'dev_' . Str::lower(Str::random(24)),
            'user_code' => 'UC-' . Str::upper(Str::random(8)),
            'device_id' => $deviceId,
            'serial' => 'XAW' . random_int(1000000000, 9999999999),
            'user_id' => (int) $user->id,
            'status' => 'approved',
            'interval_sec' => 5,
            'expires_at' => now()->addDays(7),
            'approved_at' => now(),
        ]);
    }
}
