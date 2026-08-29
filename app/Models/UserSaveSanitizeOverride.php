<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserSaveSanitizeOverride extends Model
{
    protected $fillable = [
        'user_id',
        'title_id',
        'mode',
        'keep_n',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'keep_n' => 'integer',
    ];
}

