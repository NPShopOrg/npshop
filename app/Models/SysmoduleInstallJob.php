<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SysmoduleInstallJob extends Model
{
    use HasFactory;

    public const ACTION_INSTALL_STREAM = 'install_stream';
    public const ACTION_DOWNLOAD_INSTALL = 'download_install';
    public const ACTION_INSTALL = 'install';
    public const ACTION_DELETE_TITLE = 'delete_title';

    public const STATUS_QUEUED = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_DOWNLOADED = 'downloaded';
    public const STATUS_INSTALLED = 'installed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELED = 'canceled';

    public const ACTIVE_STATUSES = [
        self::STATUS_QUEUED,
        self::STATUS_RUNNING,
        self::STATUS_DOWNLOADED,
    ];

    public const TERMINAL_STATUSES = [
        self::STATUS_INSTALLED,
        self::STATUS_FAILED,
        self::STATUS_CANCELED,
    ];

    protected $fillable = [
        'task_id',
        'device_id',
        'game_id',
        'title_id',
        'delete_mode',
        'action',
        'idempotency_key',
        'status',
        'stage',
        'version',
        'download_url',
        'resolved_url',
        'content_name',
        'storage',
        'expected_size',
        'downloaded_bytes',
        'percent',
        'http_code',
        'authorization_token',
        'message',
        'retries',
        'metadata',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'version' => 'integer',
        'expected_size' => 'integer',
        'downloaded_bytes' => 'integer',
        'percent' => 'integer',
        'http_code' => 'integer',
        'retries' => 'integer',
        'metadata' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    public function scopeForDevice(Builder $query, string $deviceId): Builder
    {
        return $query->where('device_id', strtoupper(trim($deviceId)));
    }

    public function events(): HasMany
    {
        return $this->hasMany(SysmoduleInstallJobEvent::class, 'job_id');
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }
}
