<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonthlyPlanId extends Model
{
    protected $table = 'monthly_plan_ids';

    protected $fillable = [
        'plan_code',
        'provider',
        'currency',
        'external_plan_id',
    ];

    public static function findOrNull(string $planCode, string $provider, string $currency): ?self
    {
        return self::query()
            ->where('plan_code', $planCode)
            ->where('provider', $provider)
            ->where('currency', strtoupper($currency))
            ->first();
    }

    public static function upsertPlanId(string $planCode, string $provider, string $currency, string $externalPlanId): self
    {
        return self::query()->updateOrCreate(
            ['plan_code' => $planCode, 'provider' => $provider, 'currency' => strtoupper($currency)],
            ['external_plan_id' => $externalPlanId]
        );
    }
}
