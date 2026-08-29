<?php

namespace App\Http\Controllers;

use App\Models\ConsoleState;
use App\Models\DeviceCode;
use App\Models\User;
use App\Services\ConsoleUpdateAvailabilityService;
use App\Services\DeviceAuth;
use App\Support\ConsoleColorNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class ConsoleStateController extends Controller
{
    private const APPROVED_DEVICE_STATUSES = ['approved', 'active', 'enabled', 'ok'];
    private const USER_BINDING_MODE_ENFORCE = 'enforce';
    private const USER_BINDING_MODE_SHADOW = 'shadow';
    private ConsoleUpdateAvailabilityService $consoleUpdateAvailability;

    public function __construct(ConsoleUpdateAvailabilityService $consoleUpdateAvailability)
    {
        $this->consoleUpdateAvailability = $consoleUpdateAvailability;
    }

    public function report(Request $request)
    {
        $input = $request->all();
        $normalizedDeviceId = DeviceAuth::normalizeDeviceId((string)($input['device_id'] ?? $request->header('X-Device-ID', '')));
        if ($normalizedDeviceId !== '') {
            $input['device_id'] = $normalizedDeviceId;
        }

        $input['installed_games'] = $this->sanitizeInstalledGames($input['installed_games'] ?? null);
        $input['installed_saves'] = $this->sanitizeInstalledSaves($input['installed_saves'] ?? null);
        $input['accounts'] = $this->sanitizeAccounts($input['accounts'] ?? null);
        $input['storage_stats'] = $this->sanitizeStorageStats($input['storage_stats'] ?? null);
        $input['software_versions'] = $this->sanitizeSoftwareVersions($input['software_versions'] ?? null);
        $input['system_metadata'] = $this->sanitizeSystemMetadata($input['system_metadata'] ?? null);

        if (array_key_exists('controller_colors', $input)) {
            $input['controller_colors'] = ConsoleColorNormalizer::prepareForValidation($input['controller_colors']);
        }

        $payload = Validator::make($input, [
            'device_id' => 'required|string|max:64',
            'alias' => 'nullable|string|max:64',
            'firmware_version' => 'nullable|string|max:64',
            'installed_games' => 'nullable|array|max:500',
            'installed_games.*.title_id' => 'required_with:installed_games|string|size:16',
            'installed_games.*.title' => 'nullable|string',
            'installed_games.*.version' => 'nullable|string',
            'installed_games.*.size_bytes' => 'nullable|integer|min:0',
            'installed_games.*.installed_update_version_int' => 'nullable|integer|min:0',
            'installed_saves' => 'nullable|array|max:2000',
            'installed_saves.*.title_id' => 'required_with:installed_saves|string|size:16',
            'installed_saves.*.account_uid' => 'nullable|string|max:32',
            'installed_saves.*.save_type' => 'nullable|integer|min:0|max:255',
            'installed_saves.*.save_rank' => 'nullable|integer|min:0|max:255',
            'installed_saves.*.save_index' => 'nullable|integer|min:0|max:65535',
            'installed_saves.*.space_id' => 'nullable|integer|min:0|max:255',
            'installed_saves.*.save_data_id' => 'nullable|integer|min:0',
            'accounts' => 'nullable|array|max:8',
            'accounts.*.account_uid' => 'required_with:accounts|string|max:32',
            'accounts.*.nickname' => 'nullable|string|max:64',
            'accounts.*.profile_image_jpeg_b64' => 'nullable|string|max:524288',
            'storage_stats' => 'nullable|array|max:8',
            'storage_stats.*.mount' => 'nullable|string|max:64',
            'storage_stats.*.total_bytes' => 'nullable|integer|min:0',
            'storage_stats.*.free_bytes' => 'nullable|integer|min:0',
            'storage_stats.*.available_bytes' => 'nullable|integer|min:0',
            'storage_stats.*.used_bytes' => 'nullable|integer|min:0',
            'software_versions' => 'nullable|array',
            'software_versions.app' => 'nullable|string|max:64',
            'software_versions.telemetry' => 'nullable|integer|min:0|max:999',
            'software_versions.hos' => 'nullable|string|max:64',
            'software_versions.firmware' => 'nullable|string|max:64',
            'software_versions.cfw' => 'nullable|string|max:64',
            'software_versions.cfw_version' => 'nullable|string|max:64',
            'software_versions.sysmodule_expected' => 'nullable|integer|min:0',
            'software_versions.sysmodule_active' => 'nullable|boolean',
            'software_versions.sysmodule_progress' => 'nullable|numeric|min:0|max:1',
            'software_versions.sysmodule_mode' => 'nullable|integer|min:0',
            'software_versions.sysmodule_ipc' => 'nullable|integer|min:0',
            'controller_colors' => 'nullable|array',
            'controller_colors.joycon_left' => 'nullable|array',
            'controller_colors.joycon_right' => 'nullable|array',
            'controller_colors.pro_controller' => 'nullable|array',
            'controller_colors.controller' => 'nullable|array',
            'controller_colors.joycon_left.main' => 'nullable|string',
            'controller_colors.joycon_left.sub' => 'nullable|string',
            'controller_colors.joycon_right.main' => 'nullable|string',
            'controller_colors.joycon_right.sub' => 'nullable|string',
            'controller_colors.pro_controller.main' => 'nullable|string',
            'controller_colors.pro_controller.sub' => 'nullable|string',
            'controller_colors.controller.main' => 'nullable|string',
            'controller_colors.controller.sub' => 'nullable|string',
            'system_metadata' => 'nullable|array',
            'system_metadata.region' => 'nullable|string',
            'system_metadata.serial' => 'nullable|string',
            'system_metadata.mode' => 'nullable|string',
            'system_metadata.platform' => 'nullable|string',
            'system_metadata.hos_version' => 'nullable|string',
            'system_metadata.hos_raw' => 'nullable|string',
            'system_metadata.firmware_title' => 'nullable|string',
            'system_metadata.firmware_platform' => 'nullable|string',
            'system_metadata.model' => 'nullable|string',
            'system_metadata.revision' => 'nullable|string',
            'system_metadata.cfw' => 'nullable|string',
            'system_metadata.cfw_version' => 'nullable|string',
            'system_metadata.loader' => 'nullable|string',
            'system_metadata.is_lite' => 'nullable|boolean',
            'system_metadata.is_oled' => 'nullable|boolean',
            'system_metadata.storage' => 'nullable|array',
            'system_metadata.storage.mount' => 'nullable|string|max:64',
            'system_metadata.storage.total_bytes' => 'nullable|integer|min:0',
            'system_metadata.storage.free_bytes' => 'nullable|integer|min:0',
            'system_metadata.storage.available_bytes' => 'nullable|integer|min:0',
            'system_metadata.storage.used_bytes' => 'nullable|integer|min:0',
            'system_metadata.versions' => 'nullable|array',
            'system_metadata.versions.app' => 'nullable|string|max:64',
            'system_metadata.versions.telemetry' => 'nullable|integer|min:0|max:999',
            'system_metadata.versions.hos' => 'nullable|string|max:64',
            'system_metadata.versions.firmware' => 'nullable|string|max:64',
            'system_metadata.versions.cfw' => 'nullable|string|max:64',
            'system_metadata.versions.cfw_version' => 'nullable|string|max:64',
            'system_metadata.versions.sysmodule_expected' => 'nullable|integer|min:0',
            'system_metadata.versions.sysmodule_active' => 'nullable|boolean',
            'system_metadata.versions.sysmodule_progress' => 'nullable|numeric|min:0|max:1',
            'system_metadata.versions.sysmodule_mode' => 'nullable|integer|min:0',
            'system_metadata.versions.sysmodule_ipc' => 'nullable|integer|min:0',
            'system_metadata.accounts_count' => 'nullable|integer|min:0',
            'system_metadata.installed_saves_count' => 'nullable|integer|min:0',
            'system_metadata.installed_games_count' => 'nullable|integer|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
        ])->validate();

        if (isset($payload['controller_colors'])) {
            $payload['controller_colors'] = ConsoleColorNormalizer::normalizeMap($payload['controller_colors']);
        }

        $deviceId = (string) ($payload['device_id'] ?? '');
        $resolvedUserId = $this->resolveApprovedUserIdFromDeviceId($deviceId);
        $payloadUserId = isset($payload['user_id']) ? (int) $payload['user_id'] : null;
        $mode = $this->userBindingMode();
        $effectiveUserId = $resolvedUserId;

        $isPayloadUserValid = $payloadUserId !== null && $payloadUserId > 0;
        if ($isPayloadUserValid && $payloadUserId !== $resolvedUserId) {
            $event = $mode === self::USER_BINDING_MODE_SHADOW
                ? 'console_state_user_mismatch_shadow'
                : 'console_state_user_mismatch_enforced';
            Log::warning($event, [
                'device_id' => $deviceId,
                'payload_user_id' => $payloadUserId,
                'resolved_user_id' => $resolvedUserId,
                'mode' => $mode,
            ]);

            if ($mode === self::USER_BINDING_MODE_SHADOW) {
                $effectiveUserId = $payloadUserId;
            }
            $this->trackUserBindingMetric($deviceId, 'mismatch');
        } elseif ($resolvedUserId !== null || $isPayloadUserValid) {
            $this->trackUserBindingMetric($deviceId, 'match');
        } else {
            $this->trackUserBindingMetric($deviceId, 'unresolved');
        }

        $attributes = [
            'user_id' => $effectiveUserId,
            'alias' => $payload['alias'] ?? null,
            'firmware_version' => $payload['firmware_version'] ?? null,
            'installed_games' => $payload['installed_games'] ?? null,
            'installed_saves' => $payload['installed_saves'] ?? null,
            'accounts' => $payload['accounts'] ?? null,
            'storage_stats' => $payload['storage_stats'] ?? null,
            'software_versions' => $payload['software_versions'] ?? null,
            'controller_colors' => $payload['controller_colors'] ?? null,
            'system_metadata' => $payload['system_metadata'] ?? null,
            'last_seen_at' => now(),
            'report_at' => now(),
        ];

        $attributes = $this->filterKnownConsoleStateColumns($attributes);

        try {
            $state = ConsoleState::updateOrCreate(
                ['device_id' => $payload['device_id']],
                $attributes
            );
            $partial = false;
        } catch (\Throwable $e) {
            Log::warning('console_state_report_partial_fallback', [
                'device_id' => $payload['device_id'] ?? null,
                'error' => $e->getMessage(),
            ]);

            $fallbackAttributes = $this->filterKnownConsoleStateColumns([
                'user_id' => $effectiveUserId,
                'alias' => $payload['alias'] ?? null,
                'firmware_version' => $payload['firmware_version'] ?? null,
                'last_seen_at' => now(),
                'report_at' => now(),
            ]);

            $state = ConsoleState::updateOrCreate(
                ['device_id' => $payload['device_id']],
                $fallbackAttributes
            );
            $partial = true;
        }

        $updatesAvailable = [];
        $effectiveUser = null;
        if ($effectiveUserId !== null && $effectiveUserId > 0) {
            $effectiveUser = User::find($effectiveUserId);
        }
        if ($effectiveUser && !empty($payload['installed_games']) && is_array($payload['installed_games'])) {
            try {
                $updatesAvailable = $this->consoleUpdateAvailability->buildForInstalledGames(
                    $effectiveUser,
                    $deviceId,
                    $payload['installed_games']
                );
            } catch (\Throwable $e) {
                Log::warning('console_state_updates_available_failed', [
                    'device_id' => $deviceId,
                    'user_id' => $effectiveUser->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return response()->json([
            'ok' => true,
            'partial' => $partial,
            'state_id' => $state->id,
            'device_id' => $state->device_id,
            'last_seen_at' => $state->last_seen_at?->toIso8601String(),
            'updates_available_count' => count($updatesAvailable),
            'updates_available' => $updatesAvailable,
            'updates_generated_at' => now()->toIso8601String(),
        ]);
    }

    public function index()
    {
        $states = ConsoleState::with('user')
            ->orderByRaw("last_seen_at DESC NULLS LAST")
            ->limit(100)
            ->get();

        return response()->json(['count' => $states->count(), 'data' => $states]);
    }

    public function sysmoduleAuth(Request $request)
    {
        $payload = $request->validate([
            'device_id' => 'required|string|max:64',
        ]);

        $deviceId = $payload['device_id'];

        // -------------------------------------------------
        // Anti-flood (5s)
        // -------------------------------------------------
        $floodKey = "sysmodule:auth:lock:{$deviceId}";
        if (Cache::has($floodKey)) {
            return response()->json(['ok' => true, 'cached' => true]);
        }
        Cache::put($floodKey, true, 5);

        // -------------------------------------------------
        // Cache device → user (7 dias)
        // -------------------------------------------------
        $userId = Cache::remember("device:{$deviceId}:user", now()->addDays(7), function () use ($deviceId) {
            return DeviceCode::where('device_id', $deviceId)->value('user_id');
        });

        if (!$userId) {
            return response()->json([
                'ok' => false,
                'error' => 'device_not_found'
            ], 404);
        }

        $user = User::find($userId);
        if (!$user) {
            return response()->json([
                'ok' => false,
                'error' => 'user_not_found'
            ], 404);
        }

        // -------------------------------------------------
        // Supporter rolling
        // -------------------------------------------------
        $until = $user->supporterValidUntil();
        $authorized = $user->hasReachedAnnualSupport();

        return response()->json([
            'ok' => true,
            'authorized' => $authorized,
            'support_valid_until' => $until?->timestamp,
            'server_time' => now()->timestamp,
        ]);
    }

    private function sanitizeInstalledGames($value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $out = [];
        foreach ($value as $item) {
            if (!is_array($item)) {
                continue;
            }

            $titleId = $this->normalizeInstalledGameTitleId($item);
            if (!preg_match('/^[0-9A-F]{16}$/', $titleId)) {
                continue;
            }

            $row = ['title_id' => $titleId];
            $title = $this->normalizeInstalledGameTitle($item, $titleId);
            if ($title !== null) {
                $row['title'] = $title;
            }
            if (isset($item['version'])) {
                $row['version'] = mb_substr(trim((string)$item['version']), 0, 64);
            }
            if (isset($item['size_bytes']) && is_numeric($item['size_bytes'])) {
                $row['size_bytes'] = max(0, (int)$item['size_bytes']);
            }
            if (isset($item['installed_update_version_int']) &&
                is_numeric($item['installed_update_version_int'])) {
                $row['installed_update_version_int'] = max(0, (int)$item['installed_update_version_int']);
            }

            $out[] = $row;
            if (count($out) >= 500) {
                break;
            }
        }

        return $out;
    }

    private function normalizeInstalledGameTitleId(array $item): string
    {
        $candidate = '';
        foreach (['title_id', 'titleId', 'titleid', 'id'] as $key) {
            $value = trim((string) ($item[$key] ?? ''));
            if ($value !== '') {
                $candidate = $value;
                break;
            }
        }

        return strtoupper($candidate);
    }

    private function normalizeInstalledGameTitle(array $item, string $titleId): ?string
    {
        $candidate = '';
        foreach (['title', 'name', 'display_name', 'game_name'] as $key) {
            $value = trim((string) ($item[$key] ?? ''));
            if ($value !== '') {
                $candidate = $value;
                break;
            }
        }

        if ($candidate === '') {
            return null;
        }

        if (strtoupper($candidate) === strtoupper($titleId)) {
            return null;
        }

        return mb_substr($candidate, 0, 255);
    }

    private function sanitizeInstalledSaves($value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $out = [];
        foreach ($value as $item) {
            if (!is_array($item)) {
                continue;
            }

            $titleId = strtoupper(trim((string)($item['title_id'] ?? '')));
            if (!preg_match('/^[0-9A-F]{16}$/', $titleId)) {
                continue;
            }

            $row = ['title_id' => $titleId];
            if (isset($item['account_uid'])) {
                $row['account_uid'] = mb_substr(trim((string)$item['account_uid']), 0, 32);
            }
            foreach (['save_type', 'save_rank', 'save_index', 'space_id', 'save_data_id'] as $k) {
                if (isset($item[$k]) && is_numeric($item[$k])) {
                    $row[$k] = max(0, (int)$item[$k]);
                }
            }

            $out[] = $row;
            if (count($out) >= 2000) {
                break;
            }
        }

        return $out;
    }

    private function sanitizeAccounts($value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $out = [];
        foreach ($value as $item) {
            if (!is_array($item)) {
                continue;
            }

            $uid = trim((string)($item['account_uid'] ?? ''));
            if ($uid === '') {
                continue;
            }

            $row = ['account_uid' => mb_substr($uid, 0, 32)];
            if (isset($item['nickname'])) {
                $row['nickname'] = mb_substr(trim((string)$item['nickname']), 0, 64);
            }
            if (isset($item['profile_image_jpeg_b64'])) {
                $avatar = trim((string)$item['profile_image_jpeg_b64']);
                if (strlen($avatar) > 524288) {
                    $avatar = '';
                }
                $row['profile_image_jpeg_b64'] = $avatar;
            }

            $out[] = $row;
            if (count($out) >= 8) {
                break;
            }
        }

        return $out;
    }

    private function sanitizeStorageStats($value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $out = [];
        foreach ($value as $item) {
            if (!is_array($item)) {
                continue;
            }

            $row = [];
            if (isset($item['mount'])) {
                $row['mount'] = mb_substr(trim((string)$item['mount']), 0, 64);
            }
            foreach (['total_bytes', 'free_bytes', 'available_bytes', 'used_bytes'] as $k) {
                if (isset($item[$k]) && is_numeric($item[$k])) {
                    $row[$k] = max(0, (int)$item[$k]);
                }
            }
            if (!empty($row)) {
                $out[] = $row;
            }
            if (count($out) >= 8) {
                break;
            }
        }

        return $out;
    }

    private function sanitizeSoftwareVersions($value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $out = [];
        foreach (['app', 'hos', 'firmware', 'cfw', 'cfw_version'] as $k) {
            if (isset($value[$k])) {
                $out[$k] = mb_substr(trim((string)$value[$k]), 0, 64);
            }
        }
        foreach (['telemetry', 'sysmodule_expected', 'sysmodule_mode', 'sysmodule_ipc'] as $k) {
            if (isset($value[$k]) && is_numeric($value[$k])) {
                $out[$k] = max(0, (int)$value[$k]);
            }
        }
        if (isset($value['sysmodule_active'])) {
            $out['sysmodule_active'] = (bool)$value['sysmodule_active'];
        }
        if (isset($value['sysmodule_progress']) && is_numeric($value['sysmodule_progress'])) {
            $out['sysmodule_progress'] = max(0.0, min(1.0, (float)$value['sysmodule_progress']));
        }

        return $out;
    }

    private function sanitizeSystemMetadata($value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        $out = [];
        foreach ($value as $k => $v) {
            if (is_scalar($v) || $v === null) {
                $out[$k] = is_string($v) ? mb_substr($v, 0, 255) : $v;
            } elseif (is_array($v)) {
                $out[$k] = $this->sanitizeSystemMetadata($v);
            }
        }

        return $out;
    }

    private function filterKnownConsoleStateColumns(array $attributes): array
    {
        static $allowed = null;

        if ($allowed === null) {
            $columns = Schema::getColumnListing((new ConsoleState())->getTable());
            $allowed = array_fill_keys($columns, true);
        }

        return array_filter(
            $attributes,
            static fn ($_value, $key) => isset($allowed[$key]),
            ARRAY_FILTER_USE_BOTH
        );
    }

    private function resolveApprovedUserIdFromDeviceId(string $deviceId): ?int
    {
        $normalizedDeviceId = DeviceAuth::normalizeDeviceId($deviceId);
        if ($normalizedDeviceId === '') {
            return null;
        }

        $cacheKey = "console_state:approved_user:{$normalizedDeviceId}";
        $cached = Cache::get($cacheKey);
        if (is_int($cached)) {
            return $cached > 0 ? $cached : null;
        }

        $record = DeviceCode::query()
            ->where('device_id', $normalizedDeviceId)
            ->whereIn('status', self::APPROVED_DEVICE_STATUSES)
            ->whereNotNull('user_id')
            ->latest('id')
            ->first(['user_id']);

        $userId = $record ? (int) $record->user_id : 0;
        Cache::put($cacheKey, $userId, now()->addSeconds(30));

        return $userId > 0 ? $userId : null;
    }

    private function userBindingMode(): string
    {
        $mode = strtolower(trim((string) config('homebrew.console_state_user_binding_mode', self::USER_BINDING_MODE_ENFORCE)));
        return in_array($mode, [self::USER_BINDING_MODE_ENFORCE, self::USER_BINDING_MODE_SHADOW], true)
            ? $mode
            : self::USER_BINDING_MODE_ENFORCE;
    }

    private function trackUserBindingMetric(string $deviceId, string $kind): void
    {
        $kind = strtolower(trim($kind));
        if (!in_array($kind, ['match', 'mismatch', 'unresolved'], true)) {
            return;
        }

        $date = now()->format('Ymd');
        $globalKey = "metrics:console_state:user_binding:{$kind}:{$date}";
        $deviceKey = "metrics:console_state:user_binding:device:{$deviceId}:{$kind}:{$date}";

        // Cache::increment can fail when key does not exist depending on driver.
        if (!Cache::has($globalKey)) {
            Cache::put($globalKey, 0, now()->addDays(7));
        }
        Cache::increment($globalKey);

        if ($deviceId !== '') {
            if (!Cache::has($deviceKey)) {
                Cache::put($deviceKey, 0, now()->addDays(7));
            }
            Cache::increment($deviceKey);
        }
    }
}
