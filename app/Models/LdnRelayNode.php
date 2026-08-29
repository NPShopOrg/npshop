<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LdnRelayNode extends Model
{
    use HasFactory;

    protected $fillable = [
        'console_id',
        'nickname',
        'last_ip',
        'last_port',
        'last_seen_at',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
        'last_seen_at' => 'datetime',
    ];

    public function hostedSessions(): HasMany
    {
        return $this->hasMany(LdnRelaySession::class, 'host_node_id');
    }

    public function sessions(): BelongsToMany
    {
        return $this->belongsToMany(LdnRelaySession::class, 'ldn_relay_session_members', 'node_id', 'session_id')
            ->withPivot(['last_poll_at', 'last_ack_packet_id'])
            ->withTimestamps();
    }
}

