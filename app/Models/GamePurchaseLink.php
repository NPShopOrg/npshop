<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GamePurchaseLink extends Model
{
    use HasFactory;

    protected $fillable = [
        'titleid',
        'region',
        'provider',
        'label',
        'url',
        'is_affiliate',
        'is_active',
        'sort_order',
        'currency',
        'price_amount',
        'compare_at_amount',
        'last_checked_at',
        'last_http_status',
        'meta',
    ];

    protected $casts = [
        'is_affiliate' => 'boolean',
        'is_active' => 'boolean',
        'price_amount' => 'decimal:2',
        'compare_at_amount' => 'decimal:2',
        'last_checked_at' => 'datetime',
        'last_http_status' => 'integer',
        'meta' => 'array',
    ];

    public function game()
    {
        return $this->belongsTo(Game::class, 'titleid', 'titleid');
    }
}
