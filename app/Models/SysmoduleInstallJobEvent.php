<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SysmoduleInstallJobEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'job_id',
        'task_id',
        'device_id',
        'from_status',
        'to_status',
        'from_stage',
        'to_stage',
        'downloaded_bytes',
        'percent',
        'http_code',
        'message',
        'correlation_id',
        'payload',
    ];

    protected $casts = [
        'downloaded_bytes' => 'integer',
        'percent' => 'integer',
        'http_code' => 'integer',
        'payload' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function job(): BelongsTo
    {
        return $this->belongsTo(SysmoduleInstallJob::class, 'job_id');
    }
}
