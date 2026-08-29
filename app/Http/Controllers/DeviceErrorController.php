<?php

namespace App\Http\Controllers;

use App\Models\DeviceError;
use App\Services\DeviceAuth;
use App\Support\HbErrorCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class DeviceErrorController extends Controller
{
    private const STABLE_APP_VERSION_PATTERN = '/^\d+\.\d+\.\d+$/';

    public function __construct(private DeviceAuth $deviceAuth)
    {
    }

    public function store(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: false);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 401);
        }

        $payload = $request->validate([
            'source' => 'nullable|string|max:64',
            'severity' => 'nullable|string|in:debug,info,warn,error,fatal',
            'code' => 'nullable|string|max:64',
            'message' => 'required|string|max:255',
            'context' => 'nullable|array',
            'telemetry_version' => 'nullable|integer|min:1|max:999',
            'app_version' => 'nullable|string|max:32',
            'sysmodule_version' => 'nullable|integer|min:0',
            'program_id' => 'nullable|string|max:32',
            'hos_version' => 'nullable|string|max:32',
            'firmware_version' => 'nullable|string|max:64',
            'cfw' => 'nullable|string|max:64',
            'cfw_version' => 'nullable|string|max:64',
            'atmosphere_version' => 'nullable|string|max:64',
            'console_model' => 'nullable|string|max:64',
            'current_ip' => 'nullable|string|max:64',
            'network_type' => 'nullable|string|max:32',
            'network_connected' => 'nullable|boolean',
            'wifi_percent' => 'nullable|integer|min:0|max:100',
            'applet_mode' => 'nullable|boolean',
            'reported_at' => 'nullable|date',
        ]);

        $rawAppVersion = isset($payload['app_version'])
            ? trim((string) $payload['app_version'])
            : DeviceAuth::rawAppVersion($request);
        $appVersion = $this->normalizeStableAppVersion($rawAppVersion);

        if ($appVersion === null) {
            telemetry()->trackRejectedDeviceErrorVersion($rawAppVersion);

            Log::info('Device error ignorado por app_version invalida.', [
                'app_version' => $rawAppVersion,
                'device_id' => (string) ($auth['device_id'] ?? ''),
                'source' => (string) ($payload['source'] ?? 'app'),
            ]);

            return response()->json([
                'ok' => true,
                'persisted' => false,
                'ignored' => true,
                'reason' => 'invalid_app_version',
                'app_version' => $rawAppVersion,
                'device_id' => (string) ($auth['device_id'] ?? ''),
            ], 202);
        }

        $normalizedCode = HbErrorCatalog::normalizeCode((string) ($payload['code'] ?? ''));
        $severity = (string) ($payload['severity'] ?? 'error');
        if ($normalizedCode === 'ok' && in_array($severity, ['error', 'fatal'], true)) {
            $severity = 'info';
        }
        $safeContext = is_array($payload['context'] ?? null) ? $payload['context'] : [];
        $safeContext['normalized_error_code'] = $normalizedCode;
        $safeContext['normalized_error_category'] = HbErrorCatalog::category($normalizedCode);
        $safeContext['normalized_user_message'] = HbErrorCatalog::userMessage(
            $normalizedCode,
            (string) ($payload['message'] ?? '')
        );
        if ($normalizedCode === 'ok') {
            $safeContext['telemetry_misclassified_ok'] = true;
        }

        $deviceError = DeviceError::create([
            'device_id' => (string)($auth['device_id'] ?? ''),
            'user_id' => $auth['user']?->id,
            'source' => (string)($payload['source'] ?? 'app'),
            'severity' => $severity,
            'code' => $normalizedCode,
            'message' => (string)$payload['message'],
            'context' => $safeContext,
            'telemetry_version' => $payload['telemetry_version'] ?? null,
            'app_version' => $appVersion,
            'sysmodule_version' => $payload['sysmodule_version'] ?? null,
            'program_id' => $payload['program_id'] ?? null,
            'hos_version' => $payload['hos_version'] ?? (string)$request->header('X-Console-HOS', ''),
            'firmware_version' => $payload['firmware_version'] ?? (string)$request->header('X-Console-Firmware', ''),
            'cfw' => $payload['cfw'] ?? (string)$request->header('X-Console-CFW', ''),
            'cfw_version' => $payload['cfw_version'] ?? (string)$request->header('X-Console-CFW-Version', ''),
            'atmosphere_version' => $payload['atmosphere_version'] ?? null,
            'console_model' => $payload['console_model'] ?? (string)$request->header('X-Console-Model', ''),
            'current_ip' => $payload['current_ip'] ?? null,
            'network_type' => $payload['network_type'] ?? null,
            'network_connected' => $payload['network_connected'] ?? null,
            'wifi_percent' => $payload['wifi_percent'] ?? null,
            'applet_mode' => $payload['applet_mode'] ?? null,
            'ip_address' => (string)$request->ip(),
            'user_agent' => (string)$request->userAgent(),
            'reported_at' => $payload['reported_at'] ?? now(),
        ]);

        return response()->json([
            'ok' => true,
            'persisted' => true,
            'id' => $deviceError->id,
            'device_id' => $deviceError->device_id,
        ], 201);
    }

    private function normalizeStableAppVersion(string $appVersion): ?string
    {
        if ($appVersion === '') {
            return null;
        }

        if (preg_match(self::STABLE_APP_VERSION_PATTERN, $appVersion) === 1) {
            return $appVersion;
        }

        $normalized = ltrim($appVersion, "vV \t\n\r\0\x0B");
        if (preg_match('/(\d+\.\d+\.\d+)/', $normalized, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }
}
