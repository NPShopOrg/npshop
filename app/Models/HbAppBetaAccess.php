<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class HbAppBetaAccess extends Model
{
    protected $fillable = [
        'user_id',
        'device_id',
        'is_active',
        'expires_at',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'expires_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saved(function (self $access) {
            self::forgetUserBetaAccessCache($access->user_id);
            self::forgetUserBetaAccessCache($access->getOriginal('user_id'));
        });

        static::deleted(function (self $access) {
            self::forgetUserBetaAccessCache($access->user_id);
        });
    }

    private static function forgetUserBetaAccessCache($userId): void
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return;
        }

        Cache::forget("user:{$userId}:beta_access");
    }

    protected function expiresAt(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                if (!$value) {
                    return null;
                }

                $date = $value instanceof Carbon ? $value : Carbon::parse($value);

                return $date->year > 2000 ? $date : null;
            },
        );
    }

    public function scopeValid($query)
    {
        return $query->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
