<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MarketplaceWatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'query',
        'category',
        'provider',
        'sort_order',
        'is_active',
        'meta',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'meta' => 'array',
    ];
}
