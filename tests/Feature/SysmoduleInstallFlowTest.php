<?php

namespace Tests\Feature;

use App\Models\ConsoleState;
use App\Models\DeviceCode;
use App\Models\SysmoduleInstallJob;
use App\Models\User;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class SysmoduleInstallFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_install_stream_pipeline_enqueue_pull_progress_to_completion(): void
    {
        $user = $this->makeAdminUser();
        $deviceId = 'A1B2C3D4E5F60718';
        $this->makeApprovedDevice($user->id, $deviceId);

        $enqueue = $this->actingAs($user, 'sanctum')->postJson('/api/consoles/sysmodule/install/enqueue', [
            'device_id' => $deviceId,
            'game_id' => '0100A5B00BDC6000',
            'download_url' => 'https://npshop.test/download/game/321',
            'storage' => 'sd',
            'expected_size' => 1000,
            'content_name' => 'Mario Kart 8 Deluxe',
            'metadata' => [
                'source' => 'admin_panel',
            ],
        ], [
            'X-Correlation-ID' => 'corr-flow-1',
        ])->assertOk();

        $taskId = (string) $enqueue->json('task_id');
        $this->assertNotSame('', $taskId);

        $pull = $this->postJson('/api/consoles/ldn-relay/assignment/pull', [
            'device_id' => $deviceId,
        ])->assertOk();

        $pull->assertJsonPath('action', 'install_stream');
        $pull->assertJsonPath('task_id', $taskId);
        $pull->assertJsonPath('version', 1);
        $pull->assertJsonPath('storage', 'sd');
        $pull->assertJsonPath('expected_size', 1000);

        $this->postJson('/api/consoles/sysmodule/install/progress', [
            'device_id' => $deviceId,
            'task_id' => $taskId,
            'status' => 'running',
            'stage' => 'download',
            'downloaded_bytes' => 500,
            'percent' => 50,
        ], [
            'X-Device-ID' => $deviceId,
            'X-Correlation-ID' => 'corr-flow-2',
        ])->assertOk()->assertJsonPath('status', 'running');

        $this->postJson('/api/consoles/sysmodule/install/progress', [
            'device_id' => $deviceId,
            'task_id' => $taskId,
            'status' => 'downloaded',
            'stage' => 'stage_ready',
            'downloaded_bytes' => 1000,
            'percent' => 100,
        ], [
            'X-Device-ID' => $deviceId,
            'X-Correlation-ID' => 'corr-flow-3',
        ])->assertOk()->assertJsonPath('status', 'downloaded');

        $done = $this->postJson('/api/consoles/sysmodule/install/progress', [
            'device_id' => $deviceId,
            'task_id' => $taskId,
            'status' => 'installed',
            'stage' => 'installed',
            'downloaded_bytes' => 1000,
            'percent' => 100,
        ], [
            'X-Device-ID' => $deviceId,
            'X-Correlation-ID' => 'corr-flow-4',
        ])->assertOk();

        $done->assertJsonPath('status', 'installed');

        $this->assertDatabaseHas('sysmodule_install_jobs', [
            'task_id' => $taskId,
            'device_id' => $deviceId,
            'status' => 'installed',
            'percent' => 100,
            'downloaded_bytes' => 1000,
            'version' => 1,
        ]);

        $job = SysmoduleInstallJob::query()->where('task_id', $taskId)->firstOrFail();
        $this->assertNotNull($job->finished_at);

        $this->assertDatabaseCount('sysmodule_install_job_events', 3);
    }

    public function test_enqueue_is_idempotent_for_same_task_id(): void
    {
        $user = $this->makeAdminUser();
        $deviceId = '1122334455667788';
        $this->makeApprovedDevice($user->id, $deviceId);

        $payload = [
            'task_id' => 'task-fixed-001',
            'device_id' => $deviceId,
            'game_id' => '0100A5B00BDC6000',
            'download_url' => 'https://npshop.test/download/game/654',
            'storage' => 'sd',
            'expected_size' => 987654,
        ];

        $first = $this->actingAs($user, 'sanctum')
            ->postJson('/api/consoles/sysmodule/install/enqueue', $payload)
            ->assertOk();

        $second = $this->actingAs($user, 'sanctum')
            ->postJson('/api/consoles/sysmodule/install/enqueue', $payload)
            ->assertOk();

        $first->assertJsonPath('task_id', 'task-fixed-001');
        $first->assertJsonPath('created', true);
        $second->assertJsonPath('task_id', 'task-fixed-001');
        $second->assertJsonPath('created', false);

        $this->assertDatabaseCount('sysmodule_install_jobs', 1);

        $job = SysmoduleInstallJob::query()->where('task_id', 'task-fixed-001')->firstOrFail();
        $this->assertSame(1, (int) $job->version);
    }

    public function test_progress_accepts_idempotent_retries_for_same_state(): void
    {
        $user = $this->makeAdminUser();
        $deviceId = 'AABBCCDDEEFF0011';
        $this->makeApprovedDevice($user->id, $deviceId);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/consoles/sysmodule/install/enqueue', [
                'task_id' => 'task-progress-idempotent',
                'device_id' => $deviceId,
                'game_id' => '0100A5B00BDC6000',
                'download_url' => 'https://npshop.test/download/game/777',
                'storage' => 'sd',
                'expected_size' => 1000,
            ])->assertOk();

        $payload = [
            'device_id' => $deviceId,
            'task_id' => 'task-progress-idempotent',
            'status' => 'running',
            'stage' => 'download',
            'downloaded_bytes' => 400,
            'percent' => 40,
        ];

        $headers = ['X-Device-ID' => $deviceId];

        $this->postJson('/api/consoles/sysmodule/install/progress', $payload, $headers)
            ->assertOk()
            ->assertJsonPath('status', 'running');

        $this->postJson('/api/consoles/sysmodule/install/progress', $payload, $headers)
            ->assertOk()
            ->assertJsonPath('status', 'running');

        $this->assertDatabaseHas('sysmodule_install_jobs', [
            'task_id' => 'task-progress-idempotent',
            'status' => 'running',
            'percent' => 40,
        ]);

        $this->assertDatabaseCount('sysmodule_install_job_events', 2);
    }

    public function test_pull_returns_manifest_for_client_2_3_0_and_keeps_legacy_download_url(): void
    {
        $user = $this->makeAdminUser();
        $deviceId = 'ABCDEF1234567890';
        $this->makeApprovedDevice($user->id, $deviceId);
        ConsoleState::query()->create([
            'device_id' => $deviceId,
            'software_versions' => ['app' => '2.3.0'],
        ]);

        $this->mockB2Signer();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/consoles/sysmodule/install/enqueue', [
                'task_id' => 'task-manifest-230',
                'device_id' => $deviceId,
                'game_id' => '0100A5B00BDC6000',
                'download_url' => 'https://npshop.test/download/game/999',
                'storage' => 'sd',
                'install_manifest' => [
                    'schema_version' => 1,
                    'title_id' => '0100A5B00BDC6000',
                    'files' => [
                        ['name' => 'a.cnmt.nca', 'url' => '/npshoptitles/0100A5B00BDC6000/contents/a.cnmt.nca', 'kind' => 'cnmt', 'size' => 128, 'order' => 1],
                        ['name' => 'b.nca', 'url' => '/npshoptitles/0100A5B00BDC6000/contents/b.nca', 'kind' => 'nca', 'size' => 1024, 'order' => 2],
                    ],
                ],
                'manifest_url' => '/npshoptitles/0100A5B00BDC6000/meta.json',
            ])->assertOk();

        $response = $this->postJson('/api/consoles/ldn-relay/assignment/pull', [
            'device_id' => $deviceId,
            'client_version' => '2.3.0',
        ])->assertOk();

        $response->assertJsonPath('action', 'install_stream');
        $response->assertJsonPath('code', 'ok');
        $response->assertJsonPath('message', 'ok');
        $response->assertJsonPath('task_id', 'task-manifest-230');
        $response->assertJsonPath('download_url', 'https://npshop.test/download/game/999');
        $response->assertJsonPath('manifest_url', 'https://signed.example/npshoptitles/0100A5B00BDC6000/meta.json');
        $response->assertJsonPath('install_manifest.files.0.url', 'https://signed.example/npshoptitles/0100A5B00BDC6000/contents/a.cnmt.nca');
        $response->assertJsonPath('install_manifest.files.1.url', 'https://signed.example/npshoptitles/0100A5B00BDC6000/contents/b.nca');
    }

    public function test_pull_keeps_legacy_download_for_client_2_2_9_without_manifest_payload(): void
    {
        $user = $this->makeAdminUser();
        $deviceId = 'ABCDEF1234567891';
        $this->makeApprovedDevice($user->id, $deviceId);
        ConsoleState::query()->create([
            'device_id' => $deviceId,
            'software_versions' => ['app' => '2.2.9'],
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/consoles/sysmodule/install/enqueue', [
                'task_id' => 'task-legacy-229',
                'device_id' => $deviceId,
                'game_id' => '0100A5B00BDC6000',
                'download_url' => 'https://npshop.test/download/game/111',
                'storage' => 'sd',
                'install_manifest' => [
                    'schema_version' => 1,
                    'title_id' => '0100A5B00BDC6000',
                    'files' => [
                        ['name' => 'b.nca', 'url' => '/npshoptitles/0100A5B00BDC6000/contents/b.nca', 'kind' => 'nca', 'size' => 1024, 'order' => 1],
                    ],
                ],
                'manifest_url' => '/npshoptitles/0100A5B00BDC6000/meta.json',
            ])->assertOk();

        $response = $this->postJson('/api/consoles/ldn-relay/assignment/pull', [
            'device_id' => $deviceId,
            'client_version' => '2.2.9',
        ])->assertOk();

        $response->assertJsonPath('action', 'install_stream');
        $response->assertJsonPath('download_url', 'https://npshop.test/download/game/111');
        $response->assertJsonPath('manifest_url', null);
        $response->assertJsonPath('install_manifest', null);
    }

    private function makeAdminUser(): User
    {
        return User::factory()->create([
            'username' => 'admin_' . Str::lower(Str::random(8)),
            'type' => 'super admin',
        ]);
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

    private function mockB2Signer(): void
    {
        $mock = Mockery::mock(B2StorageProvider::class);
        $mock->shouldReceive('temporaryOriginUrl')
            ->andReturnUsing(function (string $path) {
                return 'https://signed.example/' . ltrim($path, '/');
            });

        $this->app->instance(B2StorageProvider::class, $mock);
    }
}
