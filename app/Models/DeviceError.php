<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DeviceError extends Model
{
    use HasFactory;

    protected $fillable = [
        'device_id',
        'user_id',
        'source',
        'severity',
        'code',
        'message',
        'context',
        'telemetry_version',
        'app_version',
        'sysmodule_version',
        'program_id',
        'hos_version',
        'firmware_version',
        'cfw',
        'cfw_version',
        'atmosphere_version',
        'console_model',
        'current_ip',
        'network_type',
        'network_connected',
        'wifi_percent',
        'applet_mode',
        'ip_address',
        'user_agent',
        'reported_at',
    ];

    protected $casts = [
        'context' => 'array',
        'network_connected' => 'boolean',
        'applet_mode' => 'boolean',
        'reported_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
