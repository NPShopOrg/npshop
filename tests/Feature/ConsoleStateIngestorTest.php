<?php

namespace Tests\Feature;

use App\Models\ConsoleState;
use App\Services\ConsoleStateIngestor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class ConsoleStateIngestorTest extends TestCase
{
    use RefreshDatabase;

    public function test_ingestor_normalizes_controller_and_nintendo_palette_colors_from_headers(): void
    {
        $deviceId = 'A1B2C3D4E5F60001';
        $request = Request::create('/api/hb/device/auth', 'POST');
        $request->headers->set('X-Device-ID', $deviceId);
        $request->headers->set('X-Joycon-Left-Main', '#0ab9e6ff');
        $request->headers->set('X-Joycon-Left-Sub', 'rgb(0, 30, 30)');
        $request->headers->set('X-Joycon-Right-Main', 'rgba(255, 60, 40, 1)');
        $request->headers->set('X-Joycon-Right-Sub', '#1e0a0aff');
        $request->headers->set('X-Pro-Controller-Main', '#323232ff');
        $request->headers->set('X-Pro-Controller-Sub', '#000');
        $request->headers->set('X-Controller-Main', '#ffffffff');
        $request->headers->set('X-Controller-Sub', '#222222ff');
        $request->headers->set('X-Console-Hms-Display', '#555555ff');
        $request->headers->set('X-Console-Hms-Main', '#323232ff');
        $request->headers->set('X-Console-Hms-Sub', '#ffffff');
        $request->headers->set('X-Console-Hms-Bezel', '#000000ff');
        $request->headers->set('X-Console-Lc-Main', '#0ab9e6ff');
        $request->headers->set('X-Console-Lc-Sub', '#001e1eff');
        $request->headers->set('X-Console-Rc-Main', '#ff3c28ff');
        $request->headers->set('X-Console-Rc-Sub', '#1e0a0aff');

        app(ConsoleStateIngestor::class)->ingestFromHeaders($request, null, $deviceId);

        $state = ConsoleState::query()
            ->where('device_id', $deviceId)
            ->firstOrFail();

        $this->assertSame('#0AB9E6', $state->controller_colors['joycon_left']['main'] ?? null);
        $this->assertSame('#001E1E', $state->controller_colors['joycon_left']['sub'] ?? null);
        $this->assertSame('#FF3C28', $state->controller_colors['joycon_right']['main'] ?? null);
        $this->assertSame('#1E0A0A', $state->controller_colors['joycon_right']['sub'] ?? null);
        $this->assertSame('#323232', $state->controller_colors['pro_controller']['main'] ?? null);
        $this->assertSame('#000000', $state->controller_colors['pro_controller']['sub'] ?? null);
        $this->assertSame('#FFFFFF', $state->controller_colors['controller']['main'] ?? null);
        $this->assertSame('#222222', $state->controller_colors['controller']['sub'] ?? null);
        $this->assertSame('#555555', $state->system_metadata['hms_display'] ?? null);
        $this->assertSame('#323232', $state->system_metadata['hms_main'] ?? null);
        $this->assertSame('#FFFFFF', $state->system_metadata['hms_sub'] ?? null);
        $this->assertSame('#000000', $state->system_metadata['hms_bezel'] ?? null);
        $this->assertSame('#0AB9E6', $state->system_metadata['lc_main'] ?? null);
        $this->assertSame('#001E1E', $state->system_metadata['lc_sub'] ?? null);
        $this->assertSame('#FF3C28', $state->system_metadata['rc_main'] ?? null);
        $this->assertSame('#1E0A0A', $state->system_metadata['rc_sub'] ?? null);
    }
}
