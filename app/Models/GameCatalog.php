<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GameCatalog extends Model
{
    protected $fillable = [
        'titleid',
        'first_seen_at',
        'announced_at',
    ];

    protected $casts = [
        'first_seen_at' => 'datetime',
        'announced_at' => 'datetime',
    ];
}
