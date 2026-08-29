<?php

namespace App\Services;

use App\Models\BandwidthCredit;
use App\Models\DeviceCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FirstDeviceTrialService
{
    private const SOURCE_TYPE = 'first_device_trial';

    public function __construct(
        private readonly BandwidthQuotaService $bandwidthQuotaService
    ) {
    }

    /**
     * Concede trial único (por usuário) quando o primeiro device é aprovado.
     */
    public function grantIfEligible(User $user, string $deviceId): bool
    {
        $userId = (int) ($user->id ?? 0);
        $normalizedDeviceId = DeviceAuth::normalizeDeviceId($deviceId);
        $trialBytes = max(0, (int) config('homebrew.first_device_trial_bytes', 0));
        $trialDays = max(1, (int) config('homebrew.first_device_trial_days', 1));

        if ($userId <= 0 || $normalizedDeviceId === '' || $trialBytes <= 0) {
            return false;
        }

        return (bool) DB::transaction(function () use ($user, $userId, $normalizedDeviceId, $trialBytes, $trialDays) {
            $alreadyGranted = BandwidthCredit::query()
                ->where('user_id', $userId)
                ->where('source_type', self::SOURCE_TYPE)
                ->exists();

            if ($alreadyGranted) {
                return false;
            }

            $approvedStatuses = ['approved', 'active', 'enabled', 'ok'];

            $approvedDeviceIds = DeviceCode::query()
                ->where('user_id', $userId)
                ->whereNull('deleted_at')
                ->whereIn('status', $approvedStatuses)
                ->select('device_id')
                ->distinct()
                ->pluck('device_id')
                ->filter()
                ->values();

            if ($approvedDeviceIds->count() !== 1 || (string) $approvedDeviceIds->first() !== $normalizedDeviceId) {
                return false;
            }

            $credit = $this->bandwidthQuotaService->createCredit(
                $userId,
                $trialBytes,
                self::SOURCE_TYPE,
                'device:' . $normalizedDeviceId,
                null,
                now()->addDays($trialDays)
            );

            if ($credit === null) {
                return false;
            }

            // Garante que o trial ative a biblioteca premium no console automaticamente.
            // Cobre false e null: null pode ser sobrescrito com false pelo app (estado stale).
            if ($user->show_premium_library_on_console !== true) {
                $user->show_premium_library_on_console = null;
                $user->save();
            }

            Log::info('first_device_trial_granted', [
                'user_id' => $userId,
                'device_id' => $normalizedDeviceId,
                'bytes' => $trialBytes,
                'days' => $trialDays,
                'credit_id' => (int) $credit->id,
            ]);

            return true;
        });
    }
}
