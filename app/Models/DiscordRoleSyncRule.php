<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiscordRoleSyncRule extends Model
{
    protected $fillable = [
        'key',
        'name',
        'role_id',
        'role_config_path',
        'eligibility_type',
        'enabled',
        'priority',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'priority' => 'integer',
    ];
}

