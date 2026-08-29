<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DonationMonthlyCost extends Model
{
    protected $table = 'donation_monthly_costs';

    protected $fillable = [
        'month_key',
        'storage',
        'egress',
        'vps',
        'maintenance',
        'support',
        'base_goal',
        'is_locked',
        'locked_at',
    ];

    protected $casts = [
        'storage' => 'decimal:2',
        'egress' => 'decimal:2',
        'vps' => 'decimal:2',
        'maintenance' => 'decimal:2',
        'support' => 'decimal:2',
        'base_goal' => 'decimal:2',
        'is_locked' => 'boolean',
        'locked_at' => 'datetime',
    ];
}
