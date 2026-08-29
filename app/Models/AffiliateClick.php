<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AffiliateClick extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'marketplace_offer_id',
        'provider',
        'channel',
        'source_type',
        'source_key',
        'title',
        'destination_url',
        'redirect_url',
        'provider_response_time_ms',
        'is_affiliate',
        'clicked_at',
        'converted_at',
        'conversion_value',
        'commission_amount',
        'meta',
    ];

    protected $casts = [
        'is_affiliate' => 'boolean',
        'provider_response_time_ms' => 'integer',
        'clicked_at' => 'datetime',
        'converted_at' => 'datetime',
        'conversion_value' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'meta' => 'array',
    ];

    public function offer()
    {
        return $this->belongsTo(MarketplaceOffer::class, 'marketplace_offer_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
