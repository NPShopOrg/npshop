<?php

namespace App\Services;

use App\Models\Donation;
use App\Models\DonationMonthlyCost;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DonationTransparencyService
{
    private const COST_KEYS = [
        'storage',
        'egress',
        'vps',
        'maintenance',
        'support',
    ];

    /**
     * @return array<string,mixed>
     */
    public function monthlySnapshot(?Carbon $month = null): array
    {
        $this->refreshCurrentMonthSnapshot();
        $this->lockPastMonths();

        $month = ($month ?: now())->copy()->startOfMonth();
        $timelineFrom = $month->copy();
        $carryStart = $this->carryoverStartMonth();
        if ($carryStart->lt($timelineFrom)) {
            $timelineFrom = $carryStart->copy();
        }

        $timeline = $this->buildTimeline($timelineFrom, $month);
        $row = $timeline[$month->format('Y-m')] ?? null;

        if (!$row) {
            $cost = $this->resolveMonthCosts($month);
            $baseGoal = (float) ($cost['base_goal'] ?? 0);

            return [
                'month_key' => $month->format('Y-m'),
                'month_label' => $month->format('m/Y'),
                'raised' => 0.0,
                'supporters' => 0,
                'base_goal' => $baseGoal,
                'carryover_in' => 0.0,
                'target_raw' => $baseGoal,
                'target_display' => $baseGoal,
                'progress_percent' => 0.0,
                'balance_after' => $baseGoal,
                'carryover_note' => null,
            ];
        }

        return $row;
    }

    /**
     * @return array<string,mixed>
     */
    public function annualHistory(?int $year = null): array
    {
        $this->refreshCurrentMonthSnapshot();
        $this->lockPastMonths();

        $year = $year ?: (int) now()->year;
        $from = Carbon::create($year, 1, 1)->startOfMonth();
        $to = Carbon::create($year, 12, 1)->startOfMonth();
        if ($year === (int) now()->year) {
            $to = now()->copy()->startOfMonth();
        }

        $timeline = $this->buildTimeline($from, $to);
        $rows = array_values($timeline);

        $summary = [
            'goal_base_total' => round(array_sum(array_map(static fn(array $r): float => (float) ($r['base_goal'] ?? 0), $rows)), 2),
            'goal_with_carryover_total' => round(array_sum(array_map(static fn(array $r): float => (float) ($r['target_raw'] ?? 0), $rows)), 2),
            'raised_total' => round(array_sum(array_map(static fn(array $r): float => (float) ($r['raised'] ?? 0), $rows)), 2),
            'supporters_total' => array_sum(array_map(static fn(array $r): int => (int) ($r['supporters'] ?? 0), $rows)),
            'ending_balance' => (float) ($rows !== [] ? end($rows)['balance_after'] : 0),
        ];

        return [
            'year' => $year,
            'months' => $rows,
            'summary' => $summary,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function fullHistory(): array
    {
        $this->refreshCurrentMonthSnapshot();
        $this->lockPastMonths();

        $from = $this->carryoverStartMonth();
        $to = now()->copy()->startOfMonth();
        $timeline = $this->buildTimeline($from, $to);
        $rows = array_values($timeline);

        $summary = [
            'goal_base_total' => round(array_sum(array_map(static fn(array $r): float => (float) ($r['base_goal'] ?? 0), $rows)), 2),
            'goal_with_carryover_total' => round(array_sum(array_map(static fn(array $r): float => (float) ($r['target_raw'] ?? 0), $rows)), 2),
            'raised_total' => round(array_sum(array_map(static fn(array $r): float => (float) ($r['raised'] ?? 0), $rows)), 2),
            'supporters_total' => array_sum(array_map(static fn(array $r): int => (int) ($r['supporters'] ?? 0), $rows)),
            'ending_balance' => (float) ($rows !== [] ? end($rows)['balance_after'] : 0),
        ];

        return [
            'from' => $from->format('Y-m'),
            'to' => $to->format('Y-m'),
            'months' => $rows,
            'summary' => $summary,
        ];
    }

    /**
     * @return array{components: array<string,float>, total: float}
     */
    public function costBreakdown(?Carbon $month = null): array
    {
        $this->refreshCurrentMonthSnapshot();
        $this->lockPastMonths();

        $month = ($month ?: now())->copy()->startOfMonth();
        $costs = $this->resolveMonthCosts($month);

        $components = [];
        foreach (self::COST_KEYS as $key) {
            $components[$key] = round((float) ($costs[$key] ?? 0), 2);
        }

        return [
            'components' => $components,
            'total' => round((float) ($costs['base_goal'] ?? 0), 2),
        ];
    }

    public function refreshCurrentMonthSnapshot(): void
    {
        $nowMonth = now()->startOfMonth();
        $monthKey = $nowMonth->format('Y-m');
        $liveCosts = $this->readLiveCostsFromSettings();

        $existing = DonationMonthlyCost::query()->where('month_key', $monthKey)->first();
        if ($existing && $existing->is_locked) {
            return;
        }

        DonationMonthlyCost::query()->updateOrCreate(
            ['month_key' => $monthKey],
            [
                'storage' => $liveCosts['storage'],
                'egress' => $liveCosts['egress'],
                'vps' => $liveCosts['vps'],
                'maintenance' => $liveCosts['maintenance'],
                'support' => $liveCosts['support'],
                'base_goal' => $liveCosts['base_goal'],
                'is_locked' => false,
                'locked_at' => null,
            ]
        );
    }

    public function lockPastMonths(): void
    {
        $currentMonthKey = now()->format('Y-m');

        DonationMonthlyCost::query()
            ->where('month_key', '<', $currentMonthKey)
            ->where('is_locked', false)
            ->update([
                'is_locked' => true,
                'locked_at' => now(),
            ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int,DonationMonthlyCost>
     */
    public function recentCostSnapshots(int $months = 12)
    {
        $months = max(1, min(36, $months));
        $start = now()->copy()->subMonths($months - 1)->startOfMonth()->format('Y-m');

        return DonationMonthlyCost::query()
            ->where('month_key', '>=', $start)
            ->orderByDesc('month_key')
            ->get();
    }

    /**
     * @return array<string,float>
     */
    private function readLiveCostsFromSettings(): array
    {
        $defaults = (array) config('community_costs.monthly_brl', []);
        $components = [];

        foreach (self::COST_KEYS as $key) {
            $default = (float) ($defaults[$key] ?? 0);
            $value = (float) Setting::get('donation_cost_' . $key, $default);
            $components[$key] = round($value, 2);
        }

        $components['base_goal'] = round(array_sum($components), 2);

        return $components;
    }

    /**
     * @return array<string,float>
     */
    private function resolveMonthCosts(Carbon $month): array
    {
        $month = $month->copy()->startOfMonth();
        $monthKey = $month->format('Y-m');
        $currentKey = now()->format('Y-m');

        if ($monthKey === $currentKey) {
            $this->refreshCurrentMonthSnapshot();
        }

        $row = DonationMonthlyCost::query()->where('month_key', $monthKey)->first();

        if (!$row) {
            $live = $this->readLiveCostsFromSettings();

            $row = DonationMonthlyCost::query()->create([
                'month_key' => $monthKey,
                'storage' => $live['storage'],
                'egress' => $live['egress'],
                'vps' => $live['vps'],
                'maintenance' => $live['maintenance'],
                'support' => $live['support'],
                'base_goal' => $live['base_goal'],
                'is_locked' => $monthKey < $currentKey,
                'locked_at' => $monthKey < $currentKey ? now() : null,
            ]);
        }

        return [
            'storage' => (float) $row->storage,
            'egress' => (float) $row->egress,
            'vps' => (float) $row->vps,
            'maintenance' => (float) $row->maintenance,
            'support' => (float) $row->support,
            'base_goal' => (float) $row->base_goal,
        ];
    }

    private function carryoverStartMonth(): Carbon
    {
        $fallback = now()->copy()->startOfYear()->format('Y-m');
        $raw = trim((string) Setting::get('donation_carryover_start_ym', $fallback));

        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $raw)) {
            $raw = $fallback;
        }

        return Carbon::createFromFormat('Y-m', $raw)->startOfMonth();
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function buildTimeline(Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfMonth();
        $to = $to->copy()->startOfMonth();

        if ($from->gt($to)) {
            return [];
        }

        $carryStart = $this->carryoverStartMonth();
        $initialCarryover = round((float) Setting::get('donation_initial_carryover', 0), 2);

        $queryFrom = $from->copy();
        if ($carryStart->lt($queryFrom)) {
            $queryFrom = $carryStart->copy();
        }

        $monthlyTotals = Donation::query()
            ->where('status', 'approved')
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$queryFrom->copy()->startOfMonth(), $to->copy()->endOfMonth()])
            ->selectRaw("DATE_FORMAT(paid_at, '%Y-%m') as month_key")
            ->selectRaw('COALESCE(SUM(amount), 0) as raised')
            ->selectRaw('COUNT(*) as donations_count')
            ->selectRaw('COUNT(DISTINCT user_id) as supporters')
            ->groupBy(DB::raw("DATE_FORMAT(paid_at, '%Y-%m')"))
            ->get()
            ->keyBy('month_key');

        $rows = [];
        $balance = $initialCarryover;
        $cursor = $from->copy();

        while ($cursor->lte($to)) {
            $monthKey = $cursor->format('Y-m');
            $isCarryoverActive = $cursor->gte($carryStart);

            $cost = $this->resolveMonthCosts($cursor);
            $baseGoal = (float) ($cost['base_goal'] ?? 0);

            $totals = $monthlyTotals->get($monthKey);
            $raised = round((float) ($totals->raised ?? 0), 2);
            $supporters = (int) ($totals->supporters ?? 0);

            $carryoverIn = $isCarryoverActive ? round($balance, 2) : 0.0;
            $targetRaw = round($baseGoal + $carryoverIn, 2);
            $targetDisplay = max(0, $targetRaw);
            $progressPercent = $targetDisplay > 0
                ? round(min(100, ($raised / $targetDisplay) * 100), 2)
                : 100.0;

            $balanceAfter = $isCarryoverActive
                ? round($targetRaw - $raised, 2)
                : 0.0;

            if ($isCarryoverActive) {
                $balance = $balanceAfter;
            }

            $rows[$monthKey] = [
                'month_key' => $monthKey,
                'month_label' => $cursor->format('m/Y'),
                'raised' => $raised,
                'supporters' => $supporters,
                'storage' => round((float) ($cost['storage'] ?? 0), 2),
                'egress' => round((float) ($cost['egress'] ?? 0), 2),
                'vps' => round((float) ($cost['vps'] ?? 0), 2),
                'maintenance' => round((float) ($cost['maintenance'] ?? 0), 2),
                'support' => round((float) ($cost['support'] ?? 0), 2),
                'base_goal' => $baseGoal,
                'carryover_in' => $carryoverIn,
                'target_raw' => $targetRaw,
                'target_display' => round($targetDisplay, 2),
                'progress_percent' => $progressPercent,
                'balance_after' => $balanceAfter,
                'carryover_note' => $this->carryoverNote($carryoverIn),
            ];

            $cursor->addMonthNoOverflow();
        }

        return $rows;
    }

    private function carryoverNote(float $carryoverIn): ?string
    {
        if (abs($carryoverIn) < 0.01) {
            return null;
        }

        if ($carryoverIn > 0) {
            return 'Déficit transportado do mês anterior: R$ ' . number_format($carryoverIn, 2, ',', '.');
        }

        return 'Superávit transportado do mês anterior: R$ ' . number_format(abs($carryoverIn), 2, ',', '.');
    }
}
