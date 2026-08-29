<?php

namespace App\Console\Commands;

use App\Models\DownloadGrant;
use App\Models\UsageWindow;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BandwidthRebalancePremiumQuotaCommand extends Command
{
    protected $signature = 'bandwidth:rebalance-premium-quota
        {--window= : Janela mensal no formato Y-m (default: mês atual)}
        {--target-egress-gb= : Egress total alvo do mês (GB)}
        {--target-egress-bytes= : Egress total alvo do mês (bytes)}
        {--extra-egress-gb=0 : Egress extra para redistribuir (GB), somado ao uso real do mês}
        {--extra-egress-bytes=0 : Egress extra para redistribuir (bytes), somado ao uso real do mês}
        {--chunk=500 : Chunk size}
        {--reset-usage : Zera bytes_used dos usuários ao recalcular}
        {--dry-run : Simula sem persistir}';

    protected $description = 'Rebalanceia a cota mensal premium usando egress disponível e peso proporcional por suporte 12m.';

    public function handle(): int
    {
        $windowKey = trim((string) ($this->option('window') ?: now()->format('Y-m')));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $windowKey)) {
            $this->error('Invalid --window. Use Y-m, ex: 2026-05');
            return self::INVALID;
        }

        $monthStart = Carbon::createFromFormat('Y-m', $windowKey)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $premiumSince = $monthEnd->copy()->subMonths(12)->startOfDay();

        $chunkSize = max(50, min(5000, (int) $this->option('chunk')));
        $dryRun = (bool) $this->option('dry-run');
        $resetUsage = (bool) $this->option('reset-usage');

        $observedMonthEgressBytes = (int) DownloadGrant::query()
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->sum(DB::raw('COALESCE(bytes_accounted, bytes_expected, 0)'));

        $extraBytes = max(0,
            $this->toBytes((string) $this->option('extra-egress-bytes'))
            + $this->gbToBytes((string) $this->option('extra-egress-gb'))
        );

        $targetBytesInput = max(0,
            $this->toBytes((string) $this->option('target-egress-bytes'))
            + $this->gbToBytes((string) $this->option('target-egress-gb'))
        );

        $targetPoolBytes = $targetBytesInput > 0
            ? $targetBytesInput
            : max(0, $observedMonthEgressBytes + $extraBytes);

        if ($targetPoolBytes <= 0) {
            $this->error('Egress alvo zerado. Informe --target-egress-gb/bytes ou --extra-egress-gb/bytes.');
            return self::INVALID;
        }

        $eligibleUsers = $this->eligibleUsers($premiumSince, $monthEnd, $chunkSize, $windowKey);
        if ($eligibleUsers === []) {
            $this->warn('Nenhum usuário premium elegível encontrado.');
            return self::SUCCESS;
        }

        $totalFloor = array_sum(array_map(fn (array $u) => (int) $u['floor_bytes'], $eligibleUsers));
        if ($totalFloor > $targetPoolBytes) {
            $this->warn('Uso atual acima do pool alvo. Ajustando pool para não reduzir abaixo do consumido.');
            $targetPoolBytes = $totalFloor;
        }

        $extraPool = max(0, $targetPoolBytes - $totalFloor);
        $totalWeight = array_sum(array_map(fn (array $u) => (float) $u['weight'], $eligibleUsers));
        $totalWeight = $totalWeight > 0 ? $totalWeight : count($eligibleUsers);

        $allocated = 0;
        $allocations = [];

        foreach ($eligibleUsers as $user) {
            $share = $extraPool > 0
                ? (int) floor(($extraPool * (float) $user['weight']) / $totalWeight)
                : 0;

            $limit = (int) $user['floor_bytes'] + $share;
            $allocations[] = [
                'user_id' => (int) $user['id'],
                'bytes_used' => (int) $user['bytes_used'],
                'bytes_limit' => max(0, $limit),
                'weight' => (float) $user['weight'],
            ];
            $allocated += $share;
        }

        $remainder = max(0, $extraPool - $allocated);
        if ($remainder > 0 && !empty($allocations)) {
            usort($allocations, fn (array $a, array $b) => $b['weight'] <=> $a['weight']);
            $idx = 0;
            while ($remainder > 0) {
                $allocations[$idx]['bytes_limit']++;
                $remainder--;
                $idx = ($idx + 1) % count($allocations);
            }
        }

        $updated = 0;
        $created = 0;
        if (!$dryRun) {
            DB::transaction(function () use ($allocations, $windowKey, $resetUsage, &$updated, &$created) {
                foreach ($allocations as $row) {
                    $window = UsageWindow::query()
                        ->where('user_id', $row['user_id'])
                        ->where('window_key', $windowKey)
                        ->lockForUpdate()
                        ->first();

                    if (!$window) {
                        UsageWindow::query()->create([
                            'user_id' => $row['user_id'],
                            'window_key' => $windowKey,
                            'bytes_used' => $resetUsage ? 0 : (int) $row['bytes_used'],
                            'bytes_limit' => (int) $row['bytes_limit'],
                        ]);
                        $created++;
                        continue;
                    }

                    $window->bytes_limit = (int) $row['bytes_limit'];
                    if ($resetUsage) {
                        $window->bytes_used = 0;
                    }
                    $window->save();
                    $updated++;
                }
            });
        }

        $this->info(sprintf(
            'Rebalance premium quota [%s] users=%d observed_egress=%d target_pool=%d dry_run=%s reset_usage=%s created=%d updated=%d',
            $windowKey,
            count($eligibleUsers),
            $observedMonthEgressBytes,
            $targetPoolBytes,
            $dryRun ? 'yes' : 'no',
            $resetUsage ? 'yes' : 'no',
            $created,
            $updated
        ));

        return self::SUCCESS;
    }

    /**
     * @return array<int,array{id:int,weight:float,bytes_used:int,floor_bytes:int}>
     */
    private function eligibleUsers(Carbon $premiumSince, Carbon $windowEnd, int $chunkSize, string $windowKey): array
    {
        $rows = [];

        $query = User::query()
            ->select(['id'])
            ->withSum([
                'donations as support_total_12m' => fn ($q) => $q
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
            ->orderBy('id');

        $query->chunkById($chunkSize, function ($users) use (&$rows, $windowKey) {
            $ids = $users->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($ids === []) {
                return;
            }

            $usageByUser = UsageWindow::query()
                ->where('window_key', $windowKey)
                ->whereIn('user_id', $ids)
                ->get()
                ->keyBy('user_id');

            foreach ($users as $user) {
                $support = max(0.0, (float) ($user->support_total_12m ?? 0));
                $weight = $support > 0 ? $support : 1.0;

                $window = $usageByUser->get((int) $user->id);
                $used = $window ? max(0, (int) $window->bytes_used) : 0;

                $rows[] = [
                    'id' => (int) $user->id,
                    'weight' => $weight,
                    'bytes_used' => $used,
                    'floor_bytes' => $used,
                ];
            }
        });

        return $rows;
    }

    private function toBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || !is_numeric($value)) {
            return 0;
        }

        return max(0, (int) floor((float) $value));
    }

    private function gbToBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || !is_numeric($value)) {
            return 0;
        }

        $gb = max(0, (float) $value);

        return (int) floor($gb * 1024 * 1024 * 1024);
    }
}
