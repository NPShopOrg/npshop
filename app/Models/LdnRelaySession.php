<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LdnRelaySession extends Model
{
    use HasFactory;

    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'room_code',
        'game_id',
        'host_node_id',
        'status',
        'max_peers',
        'region',
        'last_seen_at',
        'closed_at',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
        'last_seen_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function hostNode(): BelongsTo
    {
        return $this->belongsTo(LdnRelayNode::class, 'host_node_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(LdnRelayNode::class, 'ldn_relay_session_members', 'session_id', 'node_id')
            ->withPivot(['last_poll_at', 'last_ack_packet_id'])
            ->withTimestamps();
    }

    public function packets(): HasMany
    {
        return $this->hasMany(LdnRelayPacket::class, 'session_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }
}

