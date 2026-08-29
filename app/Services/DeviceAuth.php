<?php

namespace App\Services;

use App\Models\DeviceCode;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class DeviceAuth
{
    private const STABLE_APP_VERSION_PATTERN = '/^\d+\.\d+\.\d+(?:-\d+)?$/';

    /** Normaliza como o controller fazia */
    public static function normalizeDeviceId(string $raw): string
    {
        return strtoupper(preg_replace('/[^A-F0-9]/i', '', $raw));
    }

    public static function normalizeAppVersion(?string $raw): ?string
    {
        $appVersion = trim((string) $raw);
        if ($appVersion === '') {
            return null;
        }

        if (preg_match(self::STABLE_APP_VERSION_PATTERN, $appVersion) === 1) {
            return $appVersion;
        }

        $normalized = ltrim($appVersion, "vV \t\n\r\0\x0B");
        if (preg_match('/(\d+\.\d+\.\d+(?:-\d+)?)/', $normalized, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    public static function rawAppVersion(Request $request): string
    {
        return trim((string) (
            $request->header('X-App-Version', $request->header('Version', ''))
        ));
    }

    public static function minimumSupportedAppVersion(): ?string
    {
        $configured = trim((string) config('homebrew.min_supported_app_version', ''));

        return self::normalizeAppVersion($configured);
    }

    public static function validateMinimumAppVersion(Request $request): ?array
    {
        $minimumVersion = self::minimumSupportedAppVersion();
        if ($minimumVersion === null) {
            return null;
        }

        $rawAppVersion = self::rawAppVersion($request);
        if ($rawAppVersion === '') {
            return [
                'ok' => false,
                'error' => 'missing_app_version',
                'code' => 426,
                'min_app_version' => $minimumVersion,
            ];
        }

        $appVersion = self::normalizeAppVersion($rawAppVersion);
        if ($appVersion === null) {
            return [
                'ok' => false,
                'error' => 'invalid_app_version',
                'code' => 426,
                'app_version' => $rawAppVersion,
                'min_app_version' => $minimumVersion,
            ];
        }

        if (self::compareAppVersions($appVersion, $minimumVersion) < 0) {
            return [
                'ok' => false,
                'error' => 'app_version_not_supported',
                'code' => 426,
                'app_version' => $appVersion,
                'min_app_version' => $minimumVersion,
            ];
        }

        return [
            'ok' => true,
            'app_version' => $appVersion,
            'min_app_version' => $minimumVersion,
        ];
    }

    public static function compareAppVersions(?string $left, ?string $right): int
    {
        $a = self::parseAppVersion($left);
        $b = self::parseAppVersion($right);
        if ($a === null && $b === null) {
            return 0;
        }
        if ($a === null) {
            return -1;
        }
        if ($b === null) {
            return 1;
        }

        foreach (['major', 'minor', 'patch'] as $part) {
            $cmp = ((int) $a[$part]) <=> ((int) $b[$part]);
            if ($cmp !== 0) {
                return $cmp;
            }
        }

        // Pre-release rule:
        // 2.4.7-18 (beta/prerelease) is lower than 2.4.7 (stable/final).
        if ((bool) $a['has_prerelease'] !== (bool) $b['has_prerelease']) {
            return (bool) $a['has_prerelease'] ? -1 : 1;
        }

        if ((bool) $a['has_prerelease'] && (bool) $b['has_prerelease']) {
            $cmp = ((int) $a['prerelease']) <=> ((int) $b['prerelease']);
            if ($cmp !== 0) {
                return $cmp;
            }
        }

        return 0;
    }

    private static function parseAppVersion(?string $raw): ?array
    {
        $normalized = self::normalizeAppVersion($raw);
        if ($normalized === null) {
            return null;
        }

        if (preg_match('/^(\d+)\.(\d+)\.(\d+)(?:-(\d+))?$/', $normalized, $m) !== 1) {
            return null;
        }

        return [
            'major' => (int) $m[1],
            'minor' => (int) $m[2],
            'patch' => (int) $m[3],
            'has_prerelease' => isset($m[4]) && $m[4] !== '',
            'prerelease' => isset($m[4]) ? (int) $m[4] : 0,
        ];
    }

    public static function errorPayload(array $result, bool $includeOk = false): array
    {
        $payload = [];

        if ($includeOk) {
            $payload['ok'] = false;
        }

        $payload['error'] = (string) ($result['error'] ?? 'unknown_error');

        if (array_key_exists('app_version', $result)) {
            $payload['app_version'] = $result['app_version'];
        }

        if (array_key_exists('min_app_version', $result)) {
            $payload['min_app_version'] = $result['min_app_version'];
        }

        $message = self::friendlyErrorMessage($payload['error'], $result);
        if ($message !== null) {
            $payload['message'] = $message;
            $payload['user_message'] = $message;
        }

        return $payload;
    }

    public static function friendlyErrorMessage(string $error, array $context = []): ?string
    {
        return match (trim($error)) {
            'missing_app_version' => 'Atualize o app para continuar. Esta versao nao envia o header de versao exigido pelo servidor.',
            'invalid_app_version' => 'Atualize o app para continuar. O servidor recebeu uma versao invalida neste request.',
            'app_version_not_supported' => sprintf(
                'Atualize o app para a versao %s ou superior para continuar.',
                (string) ($context['min_app_version'] ?? 'mais recente')
            ),
            default => null,
        };
    }

    /**
     * Checa o device a partir do header X-Device-ID.
     * $needApproved: se true, exige status “aprovado/ativo”.
     *
     * @return array{
     *   ok: bool,
     *   error?: string,
     *   code?: int,
     *   device_id?: string,
     *   status?: string,
     *   activated?: bool,
     *   user?: ?\App\Models\User,
     *   has_google_token?: bool,
     * }
     */
    public function check(Request $request, bool $needApproved = true, bool $enforceMinAppVersion = true): array
    {
        $versionGate = null;
        if ($enforceMinAppVersion) {
            $versionGate = self::validateMinimumAppVersion($request);
            if ($versionGate && !($versionGate['ok'] ?? false)) {
                return $versionGate;
            }
        }

        $rawDeviceId = (string) (
            $request->header('X-Device-ID')
            ?? $request->header('Device-Id')
            ?? $request->header('device_id')
            ?? $request->input('device_id')
            ?? $request->query('device_id', '')
        );

        $deviceId = self::normalizeDeviceId($rawDeviceId);

        if ($deviceId === '') {
            return [
                'ok' => false,
                'error' => 'missing_device_id',
                'code' => 400
            ];
        }

        $key = "devstat:$deviceId";

        $data = Cache::remember($key, 15, function () use ($deviceId) {

            $rec = DeviceCode::where('device_id', $deviceId)
                ->latest()
                ->first();

            if (!$rec) {
                return ['exists' => false];
            }

            $status = strtolower((string)($rec->status ?? 'pending'));
            $activated = in_array(
                $status,
                ['approved', 'active', 'enabled', 'ok'],
                true
            );

            return [
                'exists' => true,
                'device_id' => $deviceId,
                'status' => $status,
                'activated' => $activated,
                'user_id' => (int)($rec->user_id ?? 0),
            ];
        });

        if (empty($data['exists'])) {
            return [
                'ok' => false,
                'error' => 'device_not_registered',
                'code' => 401
            ];
        }

        if ($needApproved && empty($data['activated'])) {
            return [
                'ok' => false,
                'error' => 'device_not_approved',
                'code' => 403,
                'device_id' => $data['device_id'] ?? $deviceId,
                'status' => $data['status'] ?? 'pending',
                'activated' => false,
            ];
        }

        // Carrega usuário fresh do banco (nunca do cache)
        $user = null;
        if (!empty($data['user_id'])) {
            $user = User::find($data['user_id']);
        }

        return [
            'ok' => true,
            'device_id' => $data['device_id'] ?? $deviceId,
            'status' => $data['status'] ?? 'pending',
            'activated' => (bool)($data['activated'] ?? false),
            'user' => $user,
            'app_version' => $versionGate['app_version'] ?? self::normalizeAppVersion(self::rawAppVersion($request)),
            'min_app_version' => $versionGate['min_app_version'] ?? self::minimumSupportedAppVersion(),
            'has_google_token' => $user
                ? !empty($user->google_token)
                : false,
        ];
    }
}
