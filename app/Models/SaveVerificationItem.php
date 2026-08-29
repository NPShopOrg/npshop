<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaveVerificationItem extends Model
{
    protected $fillable = [
        'user_id',
        'save_id',
        'status',
        'provider_checked',
        'found_provider',
        'found_file_id',
        'found_path',
        'expected_path',
        'message',
        'checked_at',
        'dismissed_at',
    ];

    protected $casts = [
        'provider_checked' => 'array',
        'checked_at' => 'datetime',
        'dismissed_at' => 'datetime',
    ];
}

