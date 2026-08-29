<?php

namespace Tests\Feature;

use App\Models\ConsoleState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsoleStateReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_accepts_nested_controller_colors_payload(): void
    {
        $payload = [
            'device_id' => 'DEVICE1234567890',
            'firmware_version' => '18.1.0',
            'controller_colors' => [
                'joycon_left' => [
                    'main' => '#0AB9E6FF',
                    'sub' => '#001E1EFF',
                ],
                'joycon_right' => [
                    'main' => '#FF3C28FF',
                    'sub' => '#1E0A0AFF',
                ],
                'pro_controller' => [
                    'main' => '#323232FF',
                    'sub' => '#000000FF',
                ],
                'controller' => [
                    'main' => '#FFFFFFFF',
                    'sub' => '#222222FF',
                ],
            ],
            'system_metadata' => [
                'serial' => 'XAW00000000001',
                'region' => 'BR',
                'platform' => 'Switch',
            ],
        ];

        $response = $this->postJson('/api/consoles/state/report', $payload);

        $response->assertOk()
            ->assertJson([
                'ok' => true,
                'device_id' => 'DEVICE1234567890',
            ]);

        $state = ConsoleState::query()
            ->where('device_id', 'DEVICE1234567890')
            ->firstOrFail();

        $this->assertSame('#0AB9E6', $state->controller_colors['joycon_left']['main'] ?? null);
        $this->assertSame('#000000', $state->controller_colors['pro_controller']['sub'] ?? null);
        $this->assertSame('XAW00000000001', $state->system_metadata['serial'] ?? null);
        $this->assertSame('BR', $state->system_metadata['region'] ?? null);
    }

    public function test_report_normalizes_legacy_and_rgb_controller_colors(): void
    {
        $payload = [
            'device_id' => 'DEVICE-RGB-123',
            'controller_colors' => [
                'joycon_left' => '#0ab9e6ff',
                'joycon_right' => [
                    'main' => 'rgba(255, 60, 40, 1)',
                    'sub' => 'rgb(30, 10, 10)',
                ],
                'controller' => [
                    'main' => ' #323232ff ',
                ],
            ],
        ];

        $response = $this->postJson('/api/consoles/state/report', $payload);

        $response->assertOk();

        $state = ConsoleState::query()
            ->where('device_id', 'DEVICE-RGB-123')
            ->firstOrFail();

        $this->assertSame('#0AB9E6', $state->controller_colors['joycon_left']['main'] ?? null);
        $this->assertSame('#FF3C28', $state->controller_colors['joycon_right']['main'] ?? null);
        $this->assertSame('#1E0A0A', $state->controller_colors['joycon_right']['sub'] ?? null);
        $this->assertSame('#323232', $state->controller_colors['controller']['main'] ?? null);
    }

    public function test_report_normalizes_installed_games_aliases_and_drops_titleid_as_title(): void
    {
        $payload = [
            'device_id' => 'DEVICE-GAMES-ALIAS',
            'installed_games' => [
                [
                    'titleId' => '0100152000022000',
                    'name' => 'Mario Kart 8 Deluxe',
                    'version' => '1.0.0',
                    'size_bytes' => 1234,
                ],
                [
                    'titleid' => '01006BB00C6F0000',
                    'title' => '01006BB00C6F0000',
                    'version' => '2.0.0',
                ],
            ],
        ];

        $response = $this->postJson('/api/consoles/state/report', $payload);
        $response->assertOk()->assertJsonPath('ok', true);

        $state = ConsoleState::query()
            ->where('device_id', 'DEVICE-GAMES-ALIAS')
            ->firstOrFail();

        $games = is_array($state->installed_games) ? $state->installed_games : [];
        $this->assertCount(2, $games);
        $this->assertSame('0100152000022000', $games[0]['title_id'] ?? null);
        $this->assertSame('Mario Kart 8 Deluxe', $games[0]['title'] ?? null);
        $this->assertSame('01006BB00C6F0000', $games[1]['title_id'] ?? null);
        $this->assertArrayNotHasKey('title', $games[1]);
    }
}
