<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TinfoilResource extends Model
{
    use HasFactory;

    protected $fillable = [
        'title_id',
        'banner_url',
        'banner_path',
        'icon_url',
        'icon_path',
        'description',
        'fields',
        'scraped_at',
    ];

    protected $casts = [
        'fields' => 'array',
        'scraped_at' => 'datetime',
    ];
}
