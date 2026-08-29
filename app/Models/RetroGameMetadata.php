<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RetroGameMetadata extends Model
{
    protected $table = 'retro_game_metadata';
    protected $primaryKey = 'titleid';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'titleid',
        'normalized_name',
        'console_code',
        'console_name',
        'region',
        'summary',
        'genre',
        'developer',
        'publisher',
        'release_year',
        'cover_url',
        'screenshots_json',
        'source',
        'source_id',
        'match_score',
        'last_synced_at',
        'raw_json',
    ];

    protected $casts = [
        'screenshots_json' => 'array',
        'raw_json' => 'array',
        'last_synced_at' => 'datetime',
    ];
}

