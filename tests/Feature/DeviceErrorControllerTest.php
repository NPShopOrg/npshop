<?php

namespace Tests\Feature;

use App\Models\DeviceCode;
use App\Models\DeviceError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceErrorControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_normalizes_semver_variants_before_persisting_device_errors(): void
    {
        DeviceCode::create([
            'device_code' => 'dev-code-001',
            'user_code' => 'user-code-001',
            'device_id' => 'ABCDEF1234567890',
            'status' => 'approved',
            'interval_sec' => 5,
        ]);

        $response = $this
            ->withHeader('X-Device-ID', 'ABCDEF1234567890')
            ->postJson('/api/hb/device-errors', [
                'message' => 'Falha ao abrir tela inicial',
                'app_version' => 'v2.2.6-beta+15',
            ]);

        $response->assertCreated()
            ->assertJson([
                'ok' => true,
                'persisted' => true,
                'device_id' => 'ABCDEF1234567890',
            ]);

        $this->assertDatabaseHas('device_errors', [
            'device_id' => 'ABCDEF1234567890',
            'app_version' => '2.2.6',
            'message' => 'Falha ao abrir tela inicial',
        ]);
    }

    public function test_it_ignores_device_errors_with_unusable_app_version(): void
    {
        DeviceCode::create([
            'device_code' => 'dev-code-002',
            'user_code' => 'user-code-002',
            'device_id' => '1234ABCDEF567890',
            'status' => 'approved',
            'interval_sec' => 5,
        ]);

        $response = $this
            ->withHeader('X-Device-ID', '1234ABCDEF567890')
            ->postJson('/api/hb/device-errors', [
                'message' => 'Falha sem versao valida',
                'app_version' => 'release-candidate',
            ]);

        $response->assertStatus(202)
            ->assertJson([
                'ok' => true,
                'persisted' => false,
                'ignored' => true,
                'reason' => 'invalid_app_version',
                'app_version' => 'release-candidate',
                'device_id' => '1234ABCDEF567890',
            ]);

        $this->assertSame(0, DeviceError::query()->count());
    }
}
