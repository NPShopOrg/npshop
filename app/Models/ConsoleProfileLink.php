<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Histórico perfil <-> console. Um registro por (perfil, console) já visto.
 * is_active = console atual do perfil. Rastreia migração de perfil entre consoles.
 */
class ConsoleProfileLink extends Model
{
    protected $fillable = [
        'profile_id', 'device_id', 'is_active', 'first_seen_at', 'last_seen_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function console(): BelongsTo
    {
        return $this->belongsTo(DeviceCode::class, 'device_id', 'device_id');
    }
}
