<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserBadge extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'badge_id',
        'earned_at',
        'is_manual',
    ];

    protected $casts = [
        'earned_at' => 'datetime',
        'is_manual' => 'boolean',
    ];
}
