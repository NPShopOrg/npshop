<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LdnRelayAssignment extends Model
{
    use HasFactory;

    public const ACTION_IDLE = 'idle';
    public const ACTION_HOST_PRIVATE = 'host_private';
    public const ACTION_HOST_PUBLIC = 'host_public';
    public const ACTION_JOIN_PRIVATE = 'join_private';
    public const ACTION_JOIN_PUBLIC = 'join_public';

    public const ACTIONS = [
        self::ACTION_IDLE,
        self::ACTION_HOST_PRIVATE,
        self::ACTION_HOST_PUBLIC,
        self::ACTION_JOIN_PRIVATE,
        self::ACTION_JOIN_PUBLIC,
    ];

    protected $fillable = [
        'console_id',
        'user_id',
        'action',
        'game_id',
        'room_code',
        'session_id',
        'policy',
        'version',
        'enabled',
        'last_seen_at',
        'expires_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'policy' => 'array',
        'version' => 'integer',
        'enabled' => 'boolean',
        'session_id' => 'integer',
        'last_seen_at' => 'datetime',
        'expires_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where('enabled', true)
            ->where(function (Builder $inner) {
                $inner->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
