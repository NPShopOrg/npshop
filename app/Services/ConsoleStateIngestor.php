<?php

namespace App\Services;

use App\Models\DeviceCode;
use App\Models\ConsoleState;
use App\Models\User;
use App\Support\ConsoleColorNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ConsoleStateIngestor
{
    public function ingestFromHeaders(Request $request, ?User $user, ?string $deviceId = null): void
    {
        $deviceId = DeviceAuth::normalizeDeviceId((string)($deviceId ?: $request->header('X-Device-ID', '')));
        if ($deviceId === '') {
            return;
        }

        try {
            $firmwareVersion = $this->header($request, 'X-Console-Firmware')
                ?: $this->header($request, 'X-Console-HOS');

            $controllerColors = $this->buildControllerColors($request);
            $systemMetadata = $this->buildSystemMetadata($request);

            ConsoleState::updateOrCreate(
                ['device_id' => $deviceId],
                [
                    'user_id' => $user?->id,
                    'firmware_version' => $firmwareVersion,
                    'controller_colors' => $controllerColors ?: null,
                    'system_metadata' => $systemMetadata ?: null,
                    'last_seen_at' => now(),
                    'report_at' => now(),
                ]
            );

            $this->syncDeviceCodeFromTelemetry($deviceId, $user, $request, $systemMetadata);
        } catch (\Throwable $e) {
            Log::warning('console_state_ingest_failed', [
                'device_id' => $deviceId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function buildControllerColors(Request $request): array
    {
        $leftMain = $this->firstHeader($request, ['X-Joycon-Left-Main', 'X-Controller-Left-Main']);
        $leftSub = $this->firstHeader($request, ['X-Joycon-Left-Sub', 'X-Controller-Left-Sub']);
        $rightMain = $this->firstHeader($request, ['X-Joycon-Right-Main', 'X-Controller-Right-Main']);
        $rightSub = $this->firstHeader($request, ['X-Joycon-Right-Sub', 'X-Controller-Right-Sub']);
        $singleMain = $this->firstHeader($request, ['X-Controller-Main']);
        $singleSub = $this->firstHeader($request, ['X-Controller-Sub']);
        $proMain = $this->header($request, 'X-Pro-Controller-Main');
        $proSub = $this->header($request, 'X-Pro-Controller-Sub');

        $colors = [];
        if ($leftMain || $leftSub) {
            $colors['joycon_left'] = array_filter([
                'main' => ConsoleColorNormalizer::normalizeValue($leftMain),
                'sub' => ConsoleColorNormalizer::normalizeValue($leftSub),
            ], fn($v) => $v !== null && $v !== '');
        }
        if ($rightMain || $rightSub) {
            $colors['joycon_right'] = array_filter([
                'main' => ConsoleColorNormalizer::normalizeValue($rightMain),
                'sub' => ConsoleColorNormalizer::normalizeValue($rightSub),
            ], fn($v) => $v !== null && $v !== '');
        }
        if ($proMain || $proSub) {
            $colors['pro_controller'] = array_filter([
                'main' => ConsoleColorNormalizer::normalizeValue($proMain),
                'sub' => ConsoleColorNormalizer::normalizeValue($proSub),
            ], fn($v) => $v !== null && $v !== '');
        }
        if ($singleMain || $singleSub) {
            $colors['controller'] = array_filter([
                'main' => ConsoleColorNormalizer::normalizeValue($singleMain),
                'sub' => ConsoleColorNormalizer::normalizeValue($singleSub),
            ], fn($v) => $v !== null && $v !== '');
        }

        return $colors;
    }

    private function buildSystemMetadata(Request $request): array
    {
        $meta = [
            'console_name' => $this->firstHeader($request, ['X-Console-Name', 'X-Console-Friendly-Name', 'X-Console-Nickname']),
            'account_display_name' => $this->firstHeader($request, ['X-Account-Display-Name', 'X-Console-Account-Name']),
            'bluetooth_name' => $this->firstHeader($request, ['X-Console-Bluetooth-Name', 'X-Console-Bt-Name']),
            'platform' => $this->header($request, 'X-Console-Platform'),
            'product_code' => $this->firstHeader($request, ['X-Console-Product-Code', 'X-Console-PC']),
            'hos_version' => $this->header($request, 'X-Console-HOS'),
            'hos_raw' => $this->header($request, 'X-Console-HOS-Raw'),
            'firmware_title' => $this->header($request, 'X-Console-Firmware-Title'),
            'firmware_platform' => $this->header($request, 'X-Console-Firmware-Platform'),
            'serial' => $this->header($request, 'X-Console-Serial'),
            'model' => $this->header($request, 'X-Console-Model'),
            'revision' => $this->header($request, 'X-Console-Revision'),
            'region' => $this->header($request, 'X-Console-Region'),
            'language' => $this->header($request, 'X-Console-Language'),
            'theme' => $this->header($request, 'X-Console-Theme'),
            'mode' => $this->firstHeader($request, ['X-Console-Mode', 'X-Console-Play-Mode']),
            'battery_percent' => $this->normalizePercent($this->firstHeader($request, ['X-Console-Battery', 'X-Console-Battery-Percent'])),
            'is_charging' => $this->toBool($this->header($request, 'X-Console-Is-Charging')),
            'is_docked' => $this->toBool($this->firstHeader($request, ['X-Console-Is-Docked', 'X-Console-Docked'])),
            'network_type' => $this->header($request, 'X-Console-Network-Type'),
            'wifi_strength' => $this->header($request, 'X-Console-Wifi-Strength'),
            'active_title_id' => $this->header($request, 'X-Console-Active-Title-Id'),
            'active_title_name' => $this->header($request, 'X-Console-Active-Title-Name'),
            'memory_free_bytes' => $this->header($request, 'X-Console-Memory-Free'),
            'storage_free_bytes' => $this->header($request, 'X-Console-Storage-Free'),
            'sd_free_bytes' => $this->header($request, 'X-Console-Sd-Free'),
            'hms_display' => ConsoleColorNormalizer::normalizeValue($this->header($request, 'X-Console-Hms-Display')),
            'hms_main' => ConsoleColorNormalizer::normalizeValue($this->header($request, 'X-Console-Hms-Main')),
            'hms_sub' => ConsoleColorNormalizer::normalizeValue($this->header($request, 'X-Console-Hms-Sub')),
            'hms_bezel' => ConsoleColorNormalizer::normalizeValue($this->header($request, 'X-Console-Hms-Bezel')),
            'lc_main' => ConsoleColorNormalizer::normalizeValue($this->firstHeader($request, ['X-Console-Lc-Main', 'X-Joycon-Left-Main', 'X-Controller-Left-Main'])),
            'lc_sub' => ConsoleColorNormalizer::normalizeValue($this->firstHeader($request, ['X-Console-Lc-Sub', 'X-Joycon-Left-Sub', 'X-Controller-Left-Sub'])),
            'rc_main' => ConsoleColorNormalizer::normalizeValue($this->firstHeader($request, ['X-Console-Rc-Main', 'X-Joycon-Right-Main', 'X-Controller-Right-Main'])),
            'rc_sub' => ConsoleColorNormalizer::normalizeValue($this->firstHeader($request, ['X-Console-Rc-Sub', 'X-Joycon-Right-Sub', 'X-Controller-Right-Sub'])),
            'cfw' => $this->header($request, 'X-Console-CFW'),
            'cfw_version' => $this->header($request, 'X-Console-CFW-Version'),
            'loader' => $this->header($request, 'X-Console-Loader'),
            'is_lite' => $this->toBool($this->header($request, 'X-Console-Is-Lite')),
            'is_oled' => $this->toBool($this->header($request, 'X-Console-Is-OLED')),
            'user_agent' => $request->userAgent(),
            'ip' => $request->ip(),
        ];

        return array_filter($meta, function ($v) {
            if (is_bool($v)) {
                return true;
            }
            return $v !== null && $v !== '';
        });
    }

    private function header(Request $request, string $name): ?string
    {
        $value = trim((string)$request->header($name, ''));
        if ($value === '') {
            return null;
        }
        return mb_substr($value, 0, 255);
    }

    private function firstHeader(Request $request, array $names): ?string
    {
        foreach ($names as $name) {
            $value = $this->header($request, $name);
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    private function toBool(?string $value): ?bool
    {
        if ($value === null) {
            return null;
        }
        $value = strtolower(trim($value));
        if (in_array($value, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($value, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }
        return null;
    }

    private function normalizePercent(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }

        $normalized = preg_replace('/[^0-9]/', '', $value);
        if ($normalized === '') {
            return null;
        }

        return max(0, min(100, (int) $normalized));
    }

    private function syncDeviceCodeFromTelemetry(
        string $deviceId,
        ?User $user,
        Request $request,
        array $systemMetadata
    ): void {
        $device = DeviceCode::where('device_id', $deviceId)->first();
        if (!$device) {
            return;
        }

        $model = (string)($systemMetadata['model'] ?? '');
        $switchModel = null;
        if (strcasecmp($model, 'Lite') === 0) {
            $switchModel = 'Lite';
        } elseif (strcasecmp($model, 'OLED') === 0) {
            $switchModel = 'OLED';
        } else {
            $switchModel = 'Padrão';
        }

        $leftMain = $this->firstHeader($request, ['X-Joycon-Left-Main', 'X-Controller-Left-Main']);
        $rightMain = $this->firstHeader($request, ['X-Joycon-Right-Main', 'X-Controller-Right-Main']);
        $serial = $this->header($request, 'X-Console-Serial');
        $consoleName = $this->firstHeader($request, ['X-Console-Name', 'X-Console-Friendly-Name', 'X-Console-Nickname']);

        $leftLabel = $leftMain ?: $this->header($request, 'X-Controller-Main');
        $rightLabel = $rightMain ?: $this->header($request, 'X-Controller-Main');

        if ($user && !$device->user_id) {
            $device->user_id = $user->id;
        }
        if ($serial) {
            $device->serial = mb_substr($serial, 0, 64);
        }
        if (!$device->profile_locked_at) {
            if ($consoleName) {
                $device->console_name = mb_substr($consoleName, 0, 64);
            }
            if ($switchModel) {
                $device->switch_model = $switchModel;
                $device->is_switch_lite = $switchModel === 'Lite';
                $device->is_switch_oled = $switchModel === 'OLED';
            }
            if ($leftLabel) {
                $device->joycon_left_color = mb_substr($leftLabel, 0, 64);
            }
            if ($rightLabel) {
                $device->joycon_right_color = mb_substr($rightLabel, 0, 64);
            }
            if ($device->joycon_left_color || $device->joycon_right_color) {
                $device->joycon_color = trim(
                    ($device->joycon_left_color ?: '') . ' / ' . ($device->joycon_right_color ?: ''),
                    ' /'
                );
            }
        }

        $device->save();
    }
}
