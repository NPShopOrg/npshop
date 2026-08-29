<?php

namespace App\Services\LdnRelay;

use App\Models\DeviceCode;
use App\Models\User;

class RelayConsoleAccessService
{
    /**
     * @return array{
     *     ok: bool,
     *     code: int,
     *     reason: string,
     *     console_id?: string,
     *     user?: User
     * }
     */
    public function authorizePremiumConsole(string $rawConsoleId): array
    {
        $consoleId = $this->normalizeConsoleId($rawConsoleId);
        if ($consoleId === null) {
            return [
                'ok' => false,
                'code' => 400,
                'reason' => 'invalid_console_id',
            ];
        }

        $device = DeviceCode::query()
            ->with('user')
            ->where('device_id', $consoleId)
            ->first();

        if (!$device) {
            return [
                'ok' => false,
                'code' => 403,
                'reason' => 'console_not_registered',
            ];
        }

        $status = strtolower((string) ($device->status ?? ''));
        $approvedStatuses = ['approved', 'active', 'enabled', 'ok'];
        if (!in_array($status, $approvedStatuses, true) || empty($device->user_id) || !$device->user) {
            return [
                'ok' => false,
                'code' => 403,
                'reason' => 'console_not_approved',
            ];
        }

        $user = $device->user;
        $isPremium = (bool) ($user->premiumAccessSnapshot()['is_premium'] ?? false);
        if (!$isPremium) {
            return [
                'ok' => false,
                'code' => 403,
                'reason' => 'premium_required',
            ];
        }

        return [
            'ok' => true,
            'code' => 200,
            'reason' => 'ok',
            'console_id' => $consoleId,
            'user' => $user,
        ];
    }

    private function normalizeConsoleId(string $raw): ?string
    {
        $deviceId = strtoupper(preg_replace('/[^A-F0-9]/i', '', $raw));
        if (strlen($deviceId) < 16) {
            return null;
        }

        return $deviceId;
    }
}

