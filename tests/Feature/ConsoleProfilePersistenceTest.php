<?php

namespace Tests\Feature;

use App\Models\DeviceCode;
use App\Models\User;
use App\Services\ConsoleStateIngestor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class ConsoleProfilePersistenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasColumn('device_codes', 'profile_locked_at')) {
            Schema::table('device_codes', function (Blueprint $table) {
                $table->timestamp('profile_locked_at')->nullable();
            });
        }
    }

    public function test_manual_console_profile_is_not_overwritten_by_telemetry(): void
    {
        $user = User::withoutEvents(function () {
            return User::create([
                'name' => 'Console Owner',
                'username' => 'console-owner',
                'email' => 'console-owner@example.com',
                'password' => Hash::make('secret123'),
            ]);
        });
        $device = DeviceCode::create([
            'device_id' => 'ABCDEF1234567890',
            'device_code' => 'dev_test_manual_profile',
            'user_code' => 'ABCD-EFGH',
            'user_id' => $user->id,
            'status' => 'approved',
            'interval_sec' => 5,
            'expires_at' => now()->addHour(),
            'console_name' => 'Switch Sala',
            'switch_model' => 'OLED',
            'joycon_left_color' => 'White',
            'joycon_right_color' => 'White',
            'joycon_color' => 'White',
            'is_switch_oled' => true,
            'is_switch_lite' => false,
            'profile_locked_at' => now(),
        ]);

        $request = Request::create('/api/device/status', 'POST');
        $request->headers->set('X-Device-ID', $device->device_id);
        $request->headers->set('X-Console-Name', 'Telemetry Name');
        $request->headers->set('X-Console-Model', 'Lite');
        $request->headers->set('X-Joycon-Left-Main', 'Neon Blue');
        $request->headers->set('X-Joycon-Right-Main', 'Neon Red');
        $request->headers->set('X-Console-Serial', 'XAW00000000001');

        app(ConsoleStateIngestor::class)->ingestFromHeaders($request, $user, $device->device_id);

        $device->refresh();

        $this->assertSame('Switch Sala', $device->console_name);
        $this->assertSame('OLED', $device->switch_model);
        $this->assertSame('White', $device->joycon_left_color);
        $this->assertSame('White', $device->joycon_right_color);
        $this->assertSame('White', $device->joycon_color);
        $this->assertTrue($device->is_switch_oled);
        $this->assertFalse($device->is_switch_lite);
        $this->assertSame('XAW00000000001', $device->serial);
    }
}
