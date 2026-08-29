<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TitledbEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'titleid',
        'title',
        'has_updates',
        'banner_url',
        'icon_url',
        'description',
        'developer',
        'publisher',
        'categories',
        'release_date',
        'rating',
        'number_of_players',
        'versions',
        'cheats',
        'cnmts',
        'ncas',
    ];

    protected $casts = [
        'has_updates' => 'boolean',
        'categories' => 'array',
        'versions' => 'array',
        'cheats' => 'array',
        'cnmts' => 'array',
        'ncas' => 'array',
    ];
}
