<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LdnRelayRuntimeStat extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'bind_host',
        'bind_port',
        'pid',
        'status',
        'packets_in',
        'packets_out',
        'errors',
        'last_error',
        'started_at',
        'last_packet_at',
        'last_heartbeat_at',
        'stopped_at',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
        'started_at' => 'datetime',
        'last_packet_at' => 'datetime',
        'last_heartbeat_at' => 'datetime',
        'stopped_at' => 'datetime',
    ];
}

