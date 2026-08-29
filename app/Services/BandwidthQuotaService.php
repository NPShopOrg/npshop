<?php

namespace App\Services;

use App\Models\BandwidthCredit;
use App\Models\UsageWindow;
use Illuminate\Support\Carbon;

class BandwidthQuotaService
{
    /**
     * @return array{enabled:bool,numerator:int,denominator:int}
     */
    public function fairUsePolicy(): array
    {
        $enabled = (bool) config('bandwidth.fair_use.enabled', false);
        $numerator = max(0, (int) config('bandwidth.fair_use.quota_numerator', 1));
        $denominator = max(1, (int) config('bandwidth.fair_use.quota_denominator', 1));

        if ($numerator === 0) {
            return [
                'enabled' => true,
                'numerator' => 0,
                'denominator' => $denominator,
            ];
        }

        if (!$enabled) {
            return [
                'enabled' => false,
                'numerator' => 1,
                'denominator' => 1,
            ];
        }

        return [
            'enabled' => true,
            'numerator' => $numerator,
            'denominator' => $denominator,
        ];
    }

    public function quotaDebitForDownloadedBytes(int $downloadedBytes): int
    {
        $downloadedBytes = max(0, $downloadedBytes);
        if ($downloadedBytes === 0) {
            return 0;
        }

        $policy = $this->fairUsePolicy();
        $numerator = max(0, (int) ($policy['numerator'] ?? 1));
        $denominator = max(1, (int) ($policy['denominator'] ?? 1));

        if ($numerator === 0) {
            return 0;
        }
        if ($numerator === 1 && $denominator === 1) {
            return $downloadedBytes;
        }

        // Avoid overflow: (bytes * num / den) using quotient+remainder decomposition.
        $q = intdiv($downloadedBytes, $denominator);
        $r = $downloadedBytes % $denominator;

        return ($q * $numerator) + intdiv($r * $numerator, $denominator);
    }

    public function quotaDeltaFromDownloadedTotals(int $currentDownloadedBytes, int $targetDownloadedBytes): int
    {
        $current = $this->quotaDebitForDownloadedBytes(max(0, $currentDownloadedBytes));
        $target = $this->quotaDebitForDownloadedBytes(max(0, $targetDownloadedBytes));

        return max(0, $target - $current);
    }

    public function activeCreditBytes(int $userId, ?Carbon $at = null): int
    {
        if ($userId <= 0) {
            return 0;
        }

        return (int) $this->activeCreditsQuery($userId, $at)->sum('remaining_bytes');
    }

    public function hasActiveCredit(int $userId, ?Carbon $at = null): bool
    {
        if ($userId <= 0) {
            return false;
        }

        return $this->activeCreditsQuery($userId, $at)->exists();
    }

    public function totalRemainingQuota(int $userId, ?UsageWindow $usageWindow = null, ?Carbon $at = null): int
    {
        $monthlyRemaining = 0;
        if ($usageWindow) {
            $monthlyRemaining = max(0, (int) $usageWindow->bytes_limit - (int) $usageWindow->bytes_used);
        }

        if ($monthlyRemaining <= 0) {
            return PHP_INT_MAX;
        }

        return $monthlyRemaining + $this->activeCreditBytes($userId, $at);
    }

    /**
     * Consume monthly quota first. Any overflow is deducted from active credits ordered by expiry.
     *
     * @return array{usage_window:UsageWindow,monthly_used:int,credit_used:int}
     */
    public function applyUsage(int $userId, Carbon $moment, int $bytes, ?int $baseLimit = null): array
    {
        $windowKey = $moment->copy()->setTimezone(config('app.timezone'))->format('Y-m');
        $baseLimit = max(0, (int) ($baseLimit ?? 0));

        $usageWindow = UsageWindow::query()
            ->where('user_id', $userId)
            ->where('window_key', $windowKey)
            ->lockForUpdate()
            ->first();

        if (!$usageWindow) {
            $usageWindow = UsageWindow::create([
                'user_id' => $userId,
                'window_key' => $windowKey,
                'bytes_used' => 0,
                'bytes_limit' => $baseLimit,
            ]);
        } elseif ((int) $usageWindow->bytes_limit < $baseLimit) {
            $usageWindow->bytes_limit = $baseLimit;
            $usageWindow->save();
        }

        $bytes = max(0, $bytes);
        if ($bytes === 0) {
            return [
                'usage_window' => $usageWindow,
                'monthly_used' => 0,
                'credit_used' => 0,
            ];
        }

        $monthlyRemaining = max(0, (int) $usageWindow->bytes_limit - (int) $usageWindow->bytes_used);
        $monthlyUsed = min($monthlyRemaining, $bytes);
        if ($monthlyUsed > 0) {
            $usageWindow->bytes_used = (int) $usageWindow->bytes_used + $monthlyUsed;
        }

        $overflow = $bytes - $monthlyUsed;
        $creditUsed = 0;

        if ($overflow > 0) {
            $credits = $this->activeCreditsQuery($userId, $moment)
                ->lockForUpdate()
                ->orderBy('expires_at')
                ->orderBy('id')
                ->get();

            foreach ($credits as $credit) {
                if ($overflow <= 0) {
                    break;
                }

                $available = max(0, (int) $credit->remaining_bytes);
                if ($available <= 0) {
                    continue;
                }

                $deduction = min($available, $overflow);
                $credit->remaining_bytes = $available - $deduction;
                if ((int) $credit->remaining_bytes === 0) {
                    $credit->consumed_at = now();
                }
                $credit->save();

                $creditUsed += $deduction;
                $overflow -= $deduction;
            }
        }

        if ($overflow > 0) {
            $usageWindow->bytes_used = (int) $usageWindow->bytes_used + $overflow;
        }

        $usageWindow->save();

        return [
            'usage_window' => $usageWindow->fresh(),
            'monthly_used' => $monthlyUsed,
            'credit_used' => $creditUsed,
        ];
    }

    public function createCredit(int $userId, int $bytes, string $sourceType = 'topup', ?string $sourceCode = null, ?int $donationId = null, ?Carbon $expiresAt = null): ?BandwidthCredit
    {
        $bytes = max(0, $bytes);
        if ($userId <= 0 || $bytes <= 0) {
            return null;
        }

        return BandwidthCredit::query()->create([
            'user_id' => $userId,
            'donation_id' => $donationId,
            'source_type' => trim($sourceType) !== '' ? trim($sourceType) : 'topup',
            'source_code' => $sourceCode ?: null,
            'granted_bytes' => $bytes,
            'remaining_bytes' => $bytes,
            'expires_at' => ($expiresAt ?: now()->addYear()),
        ]);
    }

    private function activeCreditsQuery(int $userId, ?Carbon $at = null)
    {
        $at = $at ?: now();

        return BandwidthCredit::query()
            ->where('user_id', $userId)
            ->where('remaining_bytes', '>', 0)
            ->where(function ($query) use ($at) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', $at);
            });
    }
}
