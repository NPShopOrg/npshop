<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UsageWindow extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'window_key',
        'bytes_used',
        'bytes_limit',
    ];

    protected $casts = [
        'bytes_used' => 'integer',
        'bytes_limit' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
