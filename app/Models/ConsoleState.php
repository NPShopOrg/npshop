<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConsoleState extends Model
{
    use HasFactory;

    protected $fillable = [
        'device_id',
        'user_id',
        'alias',
        'firmware_version',
        'installed_games',
        'installed_saves',
        'accounts',
        'storage_stats',
        'software_versions',
        'controller_colors',
        'system_metadata',
        'last_seen_at',
        'report_at',
    ];

    protected $casts = [
        'installed_games' => 'array',
        'installed_saves' => 'array',
        'accounts' => 'array',
        'storage_stats' => 'array',
        'software_versions' => 'array',
        'controller_colors' => 'array',
        'system_metadata' => 'array',
        'last_seen_at' => 'datetime',
        'report_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Perfis atualmente ativos neste console (console -> perfil). */
    public function profiles()
    {
        return $this->hasMany(\App\Models\Profile::class, 'device_id', 'device_id');
    }
}
