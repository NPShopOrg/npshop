<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MarketplaceOffer extends Model
{
    use HasFactory;

    protected $fillable = [
        'provider',
        'category',
        'platform',
        'title',
        'slug',
        'url',
        'image_url',
        'price_amount',
        'compare_at_amount',
        'currency',
        'is_affiliate',
        'is_active',
        'sort_order',
        'starts_at',
        'ends_at',
        'last_checked_at',
        'last_http_status',
        'meta',
    ];

    protected $casts = [
        'price_amount' => 'decimal:2',
        'compare_at_amount' => 'decimal:2',
        'is_affiliate' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'last_checked_at' => 'datetime',
        'last_http_status' => 'integer',
        'meta' => 'array',
    ];
}
