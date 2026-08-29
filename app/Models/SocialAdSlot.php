<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SocialAdSlot extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'headline',
        'cta_label',
        'body',
        'image_url',
        'target_url',
        'frequency',
        'impression_count',
        'click_count',
        'is_active',
        'starts_at',
        'ends_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function scopeActive($query)
    {
        return $query
            ->where('is_active', true)
            ->where(function ($inner) {
                $inner->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', now());
            })
            ->where(function ($inner) {
                $inner->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', now());
            });
    }

    public function getCtrAttribute(): float
    {
        $impressions = max(1, (int) $this->impression_count);

        return round(((int) $this->click_count / $impressions) * 100, 2);
    }
}
