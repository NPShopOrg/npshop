<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DownloadGrant extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'user_id',
        'device_id',
        'file_id',
        'bytes_expected',
        'bytes_accounted',
        'bytes_reported',
        'accounting_source',
        'accounted_at',
        'reported_at',
        'status',
        'expires_at',
    ];

    protected $casts = [
        'bytes_expected' => 'integer',
        'bytes_accounted' => 'integer',
        'bytes_reported' => 'integer',
        'accounted_at' => 'datetime',
        'reported_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
