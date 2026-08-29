<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserPushNotification extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'created_by',
        'type',
        'title',
        'message',
        'action_url',
        'payload',
        'is_read',
        'read_at',
        'expires_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'is_read' => 'boolean',
        'read_at' => 'datetime',
        'expires_at' => 'datetime',
    ];
}
