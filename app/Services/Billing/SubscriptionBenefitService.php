<?php

namespace App\Services\Billing;

use App\Models\BandwidthCredit;
use App\Models\Donation;
use App\Models\UsageWindow;
use App\Models\User;
use App\Services\BandwidthQuotaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SubscriptionBenefitService
{
    public function __construct(private BandwidthQuotaService $bandwidthQuotaService)
    {
    }

    public function applyApprovedDonation(Donation $donation): void
    {
        if (strtolower((string) $donation->status) !== 'approved') {
            return;
        }

        if ($donation->benefits_applied_at !== null) {
            return;
        }

        if (!$donation->user_id) {
            return;
        }

        DB::transaction(function () use ($donation) {
            $freshDonation = Donation::query()->lockForUpdate()->find($donation->id);
            if (!$freshDonation || $freshDonation->benefits_applied_at !== null) {
                return;
            }

            $user = User::query()->lockForUpdate()->find($freshDonation->user_id);
            if (!$user) {
                return;
            }

            try {
                $type = strtolower((string) ($freshDonation->product_type ?: ProductCatalogService::TYPE_DONATION));
                if ($type === ProductCatalogService::TYPE_PLAN) {
                    $interval = strtolower((string) ($freshDonation->billing_interval ?: ProductCatalogService::INTERVAL_ANNUAL));
                    if ($interval === ProductCatalogService::INTERVAL_MONTHLY) {
                        $this->applyMonthlyPlanBenefit($user, $freshDonation);
                    } else {
                        $this->applyPlanBenefit($user, $freshDonation);
                    }
                } elseif ($type === ProductCatalogService::TYPE_TOPUP) {
                    $this->applyTopupBenefit($user, $freshDonation);
                }

                $freshDonation->benefits_applied_at = now();
                $freshDonation->benefits_apply_error = null;
                $freshDonation->save();
            } catch (\Throwable $e) {
                $freshDonation->benefits_apply_error = mb_substr($e->getMessage(), 0, 4000);
                $freshDonation->save();
                throw $e;
            }
        });
    }

    // -------------------------------------------------------------------------
    // Annual plan benefit (unchanged from original)
    // -------------------------------------------------------------------------

    private function applyPlanBenefit(User $user, Donation $donation): void
    {
        $planCode = strtolower((string) ($donation->product_code ?? ''));
        if ($planCode === '') {
            return;
        }

        $monthlyBytes = (int) max(0, $donation->bytes_granted);
        if ($monthlyBytes <= 0) {
            return;
        }

        $now = now();
        $previousPlanCode  = strtolower((string) ($user->subscription_plan_code ?? ''));
        $currentExpireDate = $user->plan_expire_date ? \Illuminate\Support\Carbon::parse($user->plan_expire_date) : null;
        $hasActivePlan     = $previousPlanCode !== '' && $currentExpireDate?->endOfDay()->isFuture();

        if ($hasActivePlan && $this->isPlanDowngrade($previousPlanCode, $planCode)) {
            return;
        }
        $isUpgrade = $hasActivePlan && $this->isPlanUpgrade($previousPlanCode, $planCode);

        $start = $now->copy();
        if ($currentExpireDate && $currentExpireDate->isFuture()) {
            $start = $currentExpireDate;
        }

        $hadPremium = $user->hasReachedAnnualSupport();
        $user->subscription_plan_code    = $planCode;
        $user->subscription_started_at   = $now;
        $user->plan_expire_date           = $isUpgrade
            ? $start->toDateString()
            : $start->copy()->addYear()->toDateString();

        if (!$hadPremium && $user->show_premium_library_on_console !== true) {
            $user->show_premium_library_on_console = null;
        }
        $user->save();

        $windowKey  = $now->format('Y-m');
        $usageWindow = UsageWindow::query()
            ->where('user_id', $user->id)
            ->where('window_key', $windowKey)
            ->lockForUpdate()
            ->first();

        if (!$usageWindow) {
            UsageWindow::create([
                'user_id'      => $user->id,
                'window_key'   => $windowKey,
                'bytes_used'   => 0,
                'bytes_limit'  => $monthlyBytes,
            ]);
            return;
        }

        if ((int) $usageWindow->bytes_limit < $monthlyBytes) {
            $usageWindow->bytes_limit = $monthlyBytes;
            $usageWindow->save();
        }
    }

    // -------------------------------------------------------------------------
    // Monthly plan benefit (recurring)
    // -------------------------------------------------------------------------

    private function applyMonthlyPlanBenefit(User $user, Donation $donation): void
    {
        $planCode     = strtolower((string) ($donation->product_code ?? ''));
        $monthlyBytes = (int) max(0, $donation->bytes_granted);

        if ($planCode === '' || $monthlyBytes <= 0) {
            return;
        }

        $now               = now();
        $previousPlanCode  = strtolower((string) ($user->subscription_plan_code ?? ''));
        $currentExpireDate = $user->plan_expire_date ? \Illuminate\Support\Carbon::parse($user->plan_expire_date) : null;
        $hasActivePlan     = $previousPlanCode !== '' && $currentExpireDate?->endOfDay()->isFuture();

        if ($hasActivePlan && $this->isPlanDowngrade($previousPlanCode, $planCode)) {
            Log::info('Monthly plan downgrade blocked', [
                'user_id'      => $user->id,
                'current_plan' => $previousPlanCode,
                'target_plan'  => $planCode,
                'donation_id'  => $donation->id,
            ]);
            return;
        }

        // For monthly renewals, extend from expiry date if still in the future;
        // otherwise start from now.
        $start = ($currentExpireDate && $currentExpireDate->isFuture())
            ? $currentExpireDate->copy()
            : $now->copy();

        $hadPremium = $user->hasReachedAnnualSupport();
        $user->subscription_plan_code  = $planCode;
        $user->subscription_started_at = $now;
        $user->plan_expire_date        = $start->addMonth()->toDateString();

        if (!$hadPremium && $user->show_premium_library_on_console !== true) {
            $user->show_premium_library_on_console = null;
        }
        $user->save();

        $windowKey   = $now->format('Y-m');
        $usageWindow = UsageWindow::query()
            ->where('user_id', $user->id)
            ->where('window_key', $windowKey)
            ->lockForUpdate()
            ->first();

        if (!$usageWindow) {
            UsageWindow::create([
                'user_id'     => $user->id,
                'window_key'  => $windowKey,
                'bytes_used'  => 0,
                'bytes_limit' => $monthlyBytes,
            ]);
            return;
        }

        if ((int) $usageWindow->bytes_limit < $monthlyBytes) {
            $usageWindow->bytes_limit = $monthlyBytes;
            $usageWindow->save();
        }
    }

    // -------------------------------------------------------------------------
    // Top-up benefit (unchanged)
    // -------------------------------------------------------------------------

    private function applyTopupBenefit(User $user, Donation $donation): void
    {
        $bonusBytes = (int) max(0, $donation->bytes_granted);
        if ($bonusBytes <= 0) {
            return;
        }

        $existingCredit = BandwidthCredit::query()
            ->where('donation_id', $donation->id)
            ->lockForUpdate()
            ->first();

        if ($existingCredit) {
            return;
        }

        $this->bandwidthQuotaService->createCredit(
            (int) $user->id,
            $bonusBytes,
            ProductCatalogService::TYPE_TOPUP,
            strtolower((string) ($donation->product_code ?? '')) ?: null,
            (int) $donation->id,
            now()->addYear()
        );
    }

    // -------------------------------------------------------------------------
    // Plan comparison helpers — work across both annual and monthly catalogs
    // -------------------------------------------------------------------------

    private function getPlanMonthlyBytes(string $planCode): int
    {
        $annual = (array) config('npshop_products.annual_plans', []);
        if (isset($annual[$planCode])) {
            return (int) (($annual[$planCode]['monthly_gb'] ?? 0) * 1024 * 1024 * 1024);
        }

        $monthly = (array) config('npshop_products.monthly_plans', []);
        if (isset($monthly[$planCode])) {
            return (int) (($monthly[$planCode]['monthly_gb'] ?? 0) * 1024 * 1024 * 1024);
        }

        return 0;
    }

    private function isPlanUpgrade(string $currentPlanCode, string $targetPlanCode): bool
    {
        $currentBytes = $this->getPlanMonthlyBytes($currentPlanCode);
        $targetBytes  = $this->getPlanMonthlyBytes($targetPlanCode);

        return $currentBytes > 0 && $targetBytes > $currentBytes;
    }

    private function isPlanDowngrade(string $currentPlanCode, string $targetPlanCode): bool
    {
        $currentBytes = $this->getPlanMonthlyBytes($currentPlanCode);
        $targetBytes  = $this->getPlanMonthlyBytes($targetPlanCode);

        return $currentBytes > 0 && $targetBytes > 0 && $targetBytes < $currentBytes;
    }

    private function resolveBaseMonthlyLimit(User $user): int
    {
        $limits = (array) config('bandwidth.monthly_limits', []);
        if (empty($limits)) {
            return 0;
        }

        $basic = (int) ($limits['basic'] ?? 0);
        if ($basic <= 0) {
            $first = (int) reset($limits);
            $basic = max(0, $first);
        }

        $planCode = strtolower((string) ($user->subscription_plan_code ?? ''));
        if ($planCode !== '' && array_key_exists($planCode, $limits)) {
            $value = (int) $limits[$planCode];
            if ($value > 0) {
                return $value;
            }
        }

        return max(0, $basic);
    }
}
