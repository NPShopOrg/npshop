<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HbAppRelease extends Model
{
    protected $fillable = [
        'version',
        'channel',
        'download_url',
        'changelog',
        'is_active',
        'is_forced',
        'min_supported_version',
        'asset_name',
        'source',
        'published_at',
        'created_by',
        'updated_by',
        'required_github_user_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_forced' => 'boolean',
        'published_at' => 'datetime',
    ];
}
