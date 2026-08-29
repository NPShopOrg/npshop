<?php

namespace App\Services;

use App\Exceptions\QuotaExceededException;
use App\Models\Donation;
use App\Models\DownloadGrant;
use App\Models\UsageWindow;
use App\Models\User;
use App\Services\Billing\ProductCatalogService;
use Illuminate\Support\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DownloadAuthorizationService
{
    public function __construct(private BandwidthQuotaService $bandwidthQuotaService)
    {
    }

    /**
     * @return array{grant_uuid:string,remaining_quota:int,expires_at:string}
     */
    public function authorizeDownload(User $user, string $deviceId, string $fileId, int $fileSizeBytes): array
    {
        if ($fileSizeBytes < 0) {
            $fileSizeBytes = 0;
        }

        $normalizedDeviceId = mb_substr(trim($deviceId), 0, 64);
        $normalizedFileId = mb_substr(trim($fileId), 0, 1024);
        $windowKey = now()->format('Y-m');
        $monthlyLimit = $this->resolveMonthlyLimit($user);

        return DB::transaction(function () use ($user, $normalizedDeviceId, $normalizedFileId, $fileSizeBytes, $windowKey, $monthlyLimit) {
            $usageWindow = UsageWindow::query()
                ->where('user_id', $user->id)
                ->where('window_key', $windowKey)
                ->lockForUpdate()
                ->first();

            if (!$usageWindow) {
                try {
                    $legacyBytesUsed = UsageWindow::query()
                        ->where('user_id', $user->id)
                        ->whereIn('window_key', $this->legacyWeekWindowKeysForMonth(now()))
                        ->sum('bytes_used');

                    $usageWindow = UsageWindow::create([
                        'user_id' => $user->id,
                        'window_key' => $windowKey,
                        'bytes_limit' => $monthlyLimit,
                        'bytes_used' => max(0, (int) $legacyBytesUsed),
                    ]);
                } catch (QueryException) {
                    $usageWindow = UsageWindow::query()
                        ->where('user_id', $user->id)
                        ->where('window_key', $windowKey)
                        ->lockForUpdate()
                        ->firstOrFail();
                }
            }

            if ((int) $usageWindow->bytes_limit !== $monthlyLimit) {
                $usageWindow->bytes_limit = $monthlyLimit;
                $usageWindow->save();
            }

            $remainingQuota = $this->bandwidthQuotaService->totalRemainingQuota($user->id, $usageWindow);

            $reusableGrant = $this->findReusableGrant($user->id, $normalizedDeviceId, $normalizedFileId);
            if ($reusableGrant instanceof DownloadGrant) {
                return [
                    'grant_uuid' => $reusableGrant->uuid,
                    'remaining_quota' => $remainingQuota,
                    'expires_at' => $reusableGrant->expires_at->toIso8601String(),
                ];
            }

            if ($remainingQuota <= 0) {
                throw new QuotaExceededException('monthly_bandwidth_quota_exceeded');
            }

            $requiredQuotaBytes = $this->bandwidthQuotaService->quotaDebitForDownloadedBytes($fileSizeBytes);
            if ($requiredQuotaBytes > 0 && $remainingQuota < $requiredQuotaBytes) {
                throw new QuotaExceededException('insufficient_bandwidth_for_download');
            }

            $grant = DownloadGrant::create([
                'uuid' => (string) Str::uuid(),
                'user_id' => $user->id,
                'device_id' => $normalizedDeviceId,
                'file_id' => $normalizedFileId,
                'bytes_expected' => $fileSizeBytes,
                'bytes_accounted' => 0,
                'status' => 'issued',
                'expires_at' => now()->addMinutes(10),
            ]);

            return [
                'grant_uuid' => $grant->uuid,
                'remaining_quota' => $remainingQuota,
                'expires_at' => $grant->expires_at->toIso8601String(),
            ];
        });
    }

    private function findReusableGrant(int $userId, string $deviceId, string $fileId): ?DownloadGrant
    {
        if ($userId <= 0 || $deviceId === '' || $fileId === '') {
            return null;
        }

        $reuseSeconds = max(0, (int) config('bandwidth.grant_reuse_seconds', 120));
        if ($reuseSeconds <= 0) {
            return null;
        }

        return DownloadGrant::query()
            ->where('user_id', $userId)
            ->where('device_id', $deviceId)
            ->where('file_id', $fileId)
            ->whereIn('status', ['issued', 'active'])
            ->where('expires_at', '>', now())
            ->where('created_at', '>=', now()->subSeconds($reuseSeconds))
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();
    }

    private function resolveMonthlyLimit(User $user): int
    {
        // Free accounts do not have premium download quota.
        if (!$user->hasAnnualPremiumAccess()) {
            return 0;
        }

        $bestLimit = 0;

        $subscriptionPlan = trim(strtolower((string) ($user->subscription_plan_code ?? '')));
        $planExpiresAt = !empty($user->plan_expire_date) ? Carbon::parse($user->plan_expire_date)->endOfDay() : null;
        $hasActiveSubscription = $subscriptionPlan !== '' && (!$planExpiresAt || $planExpiresAt->isFuture());

        if ($hasActiveSubscription) {
            $subscriptionBytes = $this->resolveSubscriptionPlanBytes($user, $subscriptionPlan);
            if ($subscriptionBytes > 0) {
                $bestLimit = max($bestLimit, $subscriptionBytes);
            }
        }

        $manualGrantPlan = trim(strtolower((string) ($user->premium_grant_plan_code ?? '')));
        if ($manualGrantPlan !== '') {
            $bestLimit = max($bestLimit, $this->resolvePlanBytesFromCatalog($manualGrantPlan, true));
        }

        $supportTotal12m = $user->hasAnnualPremiumAccess() ? $user->totalDonationsLastMonths(12) : 0.0;
        $planBySupport = $this->resolvePlanCodeBySupportTotal($supportTotal12m);
        if ($planBySupport !== null) {
            $bestLimit = max($bestLimit, $this->resolvePlanBytesFromCatalog($planBySupport, true));
        }

        if ($user->hasAnnualPremiumAccess()) {
            $defaultPremiumPlan = trim(strtolower((string) config('referrals.default_premium_plan_code', 'toad')));
            if ($defaultPremiumPlan !== '') {
                $bestLimit = max($bestLimit, $this->resolvePlanBytesFromCatalog($defaultPremiumPlan, true));
            }
        }

        if ($bestLimit > 0) {
            return $bestLimit;
        }

        return 0;
    }

    private function resolveSubscriptionPlanBytes(User $user, string $subscriptionPlan): int
    {
        $planCode = trim(strtolower($subscriptionPlan));
        if ($planCode === '') {
            return 0;
        }

        $latestPlanDonation = Donation::query()
            ->where('user_id', $user->id)
            ->where('status', 'approved')
            ->whereNotNull('paid_at')
            ->where('product_type', ProductCatalogService::TYPE_PLAN)
            ->where('product_code', $planCode)
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->first(['billing_interval']);

        $isMonthly = strtolower((string) ($latestPlanDonation?->billing_interval ?? ProductCatalogService::INTERVAL_ANNUAL))
            === ProductCatalogService::INTERVAL_MONTHLY;

        $catalog = (array) config($isMonthly ? 'npshop_products.monthly_plans' : 'npshop_products.annual_plans', []);
        $monthlyGb = (float) ($catalog[$planCode]['monthly_gb'] ?? 0);

        return $monthlyGb > 0 ? (int) floor($monthlyGb * 1024 * 1024 * 1024) : 0;
    }

    private function resolvePlanCodeBySupportTotal(float $supportTotal12m): ?string
    {
        $plans = (array) config('npshop_products.annual_plans', []);
        if ($supportTotal12m <= 0 || empty($plans)) {
            return null;
        }

        $tolerance = 0.20;
        $bestCode = null;
        $bestPrice = 0.0;

        foreach ($plans as $code => $plan) {
            $normalizedCode = trim(strtolower((string) $code));
            if ($normalizedCode === '') {
                continue;
            }

            $price = (float) ($plan['price'] ?? 0);
            if ($price <= 0 || ($supportTotal12m + $tolerance) < $price) {
                continue;
            }

            $planLimit = $this->resolvePlanBytesFromCatalog($normalizedCode, true);
            if ($planLimit <= 0) {
                continue;
            }

            if ($price >= $bestPrice) {
                $bestCode = $normalizedCode;
                $bestPrice = $price;
            }
        }

        return $bestCode;
    }

    private function resolvePlanBytesFromCatalog(string $planCode, bool $preferAnnual = false): int
    {
        $planCode = trim(strtolower($planCode));
        if ($planCode === '') {
            return 0;
        }

        $annual = (array) config('npshop_products.annual_plans', []);
        $monthly = (array) config('npshop_products.monthly_plans', []);

        $pick = $preferAnnual ? [$annual, $monthly] : [$monthly, $annual];
        foreach ($pick as $catalog) {
            $gb = (float) ($catalog[$planCode]['monthly_gb'] ?? 0);
            if ($gb > 0) {
                return (int) floor($gb * 1024 * 1024 * 1024);
            }
        }

        return 0;
    }

    /**
     * @return array<int,string>
     */
    private function legacyWeekWindowKeysForMonth(Carbon $reference): array
    {
        $start = $reference->copy()->startOfMonth()->startOfWeek();
        $end = $reference->copy()->endOfMonth()->endOfWeek();
        $keys = [];

        while ($start <= $end) {
            $keys[] = $start->format('o-\\WW');
            $start->addWeek();
        }

        return array_values(array_unique($keys));
    }
}
