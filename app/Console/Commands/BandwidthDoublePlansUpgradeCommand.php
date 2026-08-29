<?php

namespace App\Console\Commands;

use App\Models\Donation;
use App\Models\Post;
use App\Models\UsageWindow;
use App\Models\User;
use App\Services\Billing\ProductCatalogService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class BandwidthDoublePlansUpgradeCommand extends Command
{
    protected $signature = 'bandwidth:double-plans-upgrade
        {--window= : Janela mensal no formato Y-m (default: mês atual)}
        {--chunk=500 : Tamanho do chunk}
        {--no-announcement : Não publicar anúncio no mural}
        {--dry-run : Simula sem persistir}';

    protected $description = 'Recalcula e aplica os novos limites mensais (planos dobrados) para usuários premium e publica anúncio global no mural.';

    public function handle(): int
    {
        $windowKey = trim((string) ($this->option('window') ?: now()->format('Y-m')));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $windowKey)) {
            $this->error('Invalid --window. Use Y-m, ex: 2026-05');
            return self::INVALID;
        }

        $dryRun = (bool) $this->option('dry-run');
        $chunkSize = max(50, min(5000, (int) $this->option('chunk')));
        $shouldAnnounce = !$this->option('no-announcement');
        $windowEnd = Carbon::createFromFormat('Y-m', $windowKey)->endOfMonth();
        $premiumSince = $windowEnd->copy()->subMonths(12)->startOfDay();

        $processed = 0;
        $created = 0;
        $updated = 0;

        User::query()
            ->select(['id', 'subscription_plan_code', 'plan_expire_date', 'plan', 'type', 'premium_grant_lifetime', 'premium_granted_from', 'premium_granted_until', 'premium_grant_plan_code'])
            ->withSum([
                'donations as support_total_12m' => fn($q) => $q
                    ->where('status', 'approved')
                    ->whereNotNull('paid_at')
                    ->whereBetween('paid_at', [$premiumSince, $windowEnd]),
            ], 'amount')
            ->where(function ($q) use ($premiumSince, $windowEnd) {
                $q->whereHas('donations', function ($dq) use ($premiumSince, $windowEnd) {
                    $dq->where('status', 'approved')
                        ->whereNotNull('paid_at')
                        ->whereBetween('paid_at', [$premiumSince, $windowEnd]);
                })->orWhere(function ($sq) use ($windowEnd) {
                    $sq->whereRaw("TRIM(COALESCE(subscription_plan_code, '')) <> ''")
                        ->whereNotNull('plan_expire_date')
                        ->whereDate('plan_expire_date', '>=', $windowEnd->toDateString());
                })->orWhereExists(function ($rq) {
                    $rq->selectRaw('1')
                        ->from('donations as rd')
                        ->whereColumn('rd.referral_user_id', 'users.id')
                        ->where('rd.status', 'approved')
                        ->whereNotNull('rd.paid_at');
                })->orWhereRaw("LOWER(TRIM(COALESCE(type, ''))) = 'super admin'")
                ->orWhere('premium_grant_lifetime', true)
                ->orWhere(function ($mq) use ($windowEnd) {
                    $mq->whereNotNull('premium_granted_until')
                        ->whereDate('premium_granted_until', '>=', $windowEnd->toDateString())
                        ->where(function ($sq) use ($windowEnd) {
                            $sq->whereNull('premium_granted_from')
                                ->orWhereDate('premium_granted_from', '<=', $windowEnd->toDateString());
                        });
                });
            })
            ->orderBy('id')
            ->chunkById($chunkSize, function ($users) use (&$processed, &$created, &$updated, $windowKey, $dryRun) {
                foreach ($users as $user) {
                    $processed++;
                    $requiredLimit = $this->resolveMonthlyLimit($user);
                    if ($requiredLimit <= 0) {
                        continue;
                    }

                    $usageWindow = UsageWindow::query()
                        ->where('user_id', $user->id)
                        ->where('window_key', $windowKey)
                        ->first();

                    if (!$usageWindow) {
                        $created++;
                        if (!$dryRun) {
                            UsageWindow::create([
                                'user_id' => $user->id,
                                'window_key' => $windowKey,
                                'bytes_used' => 0,
                                'bytes_limit' => $requiredLimit,
                            ]);
                        }
                        continue;
                    }

                    if ((int) $usageWindow->bytes_limit !== $requiredLimit) {
                        $updated++;
                        if (!$dryRun) {
                            $usageWindow->bytes_limit = $requiredLimit;
                            $usageWindow->save();
                        }
                    }
                }
            });

        $announced = false;
        if ($shouldAnnounce && !$dryRun) {
            $authorId = (int) (User::query()
                ->whereRaw("LOWER(TRIM(COALESCE(type, ''))) = 'super admin'")
                ->orderBy('id')
                ->value('id') ?? 0);

            if ($authorId > 0) {
                Post::query()->create([
                    'user_id' => $authorId,
                    'title' => 'Upgrade de banda aplicado em todos os planos',
                    'body' => 'A franquia mensal foi ampliada com base no recálculo de banda possível dentro do plano selecionado. Os limites de banda dos planos foram dobrados e já estão ativos para usuários elegíveis na janela atual.',
                    'is_public' => true,
                    'is_announcement' => true,
                    'is_admin_broadcast' => true,
                ]);
                $announced = true;
            }
        }

        $this->info(sprintf(
            'Bandwidth upgrade [%s] processed=%d created=%d updated=%d announced=%s dry_run=%s',
            $windowKey,
            $processed,
            $created,
            $updated,
            $announced ? 'yes' : 'no',
            $dryRun ? 'yes' : 'no'
        ));

        return self::SUCCESS;
    }

    private function resolveMonthlyLimit(User $user): int
    {
        $limits = (array) config('bandwidth.monthly_limits', []);
        if (empty($limits) || !$user->hasAnnualPremiumAccess()) {
            return 0;
        }

        $bestLimit = 0;
        $subscriptionPlan = trim(strtolower((string) ($user->subscription_plan_code ?? '')));
        $planExpiresAt = !empty($user->plan_expire_date) ? Carbon::parse($user->plan_expire_date)->endOfDay() : null;
        $hasActiveSubscription = $subscriptionPlan !== '' && (!$planExpiresAt || $planExpiresAt->isFuture());

        if ($hasActiveSubscription) {
            $subscriptionBytes = $this->resolveSubscriptionPlanBytes((int) $user->id, $subscriptionPlan);
            if ($subscriptionBytes > 0) {
                $bestLimit = max($bestLimit, $subscriptionBytes);
            }
        }

        $manualGrantPlan = trim(strtolower((string) ($user->premium_grant_plan_code ?? '')));
        if ($manualGrantPlan !== '') {
            $bestLimit = max($bestLimit, $this->resolvePlanBytesFromCatalog($manualGrantPlan, true));
        }

        $supportTotal12m = (float) ($user->support_total_12m ?? 0);
        $planBySupport = $this->resolvePlanCodeBySupportTotal($supportTotal12m);
        if ($planBySupport !== null) {
            $bestLimit = max($bestLimit, $this->resolvePlanBytesFromCatalog($planBySupport, true));
        }

        $defaultPremiumPlan = trim(strtolower((string) config('referrals.default_premium_plan_code', 'toad')));
        if ($defaultPremiumPlan !== '') {
            $bestLimit = max($bestLimit, $this->resolvePlanBytesFromCatalog($defaultPremiumPlan, true));
        }

        return max(0, $bestLimit);
    }

    private function resolveSubscriptionPlanBytes(int $userId, string $subscriptionPlan): int
    {
        $planCode = trim(strtolower($subscriptionPlan));
        if ($userId <= 0 || $planCode === '') {
            return 0;
        }

        $latestPlanDonation = Donation::query()
            ->where('user_id', $userId)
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
}
