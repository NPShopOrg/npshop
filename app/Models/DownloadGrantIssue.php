<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DownloadGrantIssue extends Model
{
    protected $fillable = [
        'grant_uuid',
        'user_id',
        'file_id',
        'cdn_path',
        'url_sha256',
        'device_id',
        'client_ip',
        'user_agent',
        'issued_at',
        'expires_at',
    ];

    protected $casts = [
        'issued_at' => 'datetime',
        'expires_at' => 'datetime',
    ];
}
