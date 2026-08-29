<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BandwidthCredit extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'donation_id',
        'source_type',
        'source_code',
        'granted_bytes',
        'remaining_bytes',
        'expires_at',
        'consumed_at',
    ];

    protected $casts = [
        'granted_bytes' => 'integer',
        'remaining_bytes' => 'integer',
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class);
    }
}
