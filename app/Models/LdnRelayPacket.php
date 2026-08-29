<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LdnRelayPacket extends Model
{
    use HasFactory;

    protected $fillable = [
        'session_id',
        'from_node_id',
        'to_node_id',
        'payload',
        'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(LdnRelaySession::class, 'session_id');
    }

    public function fromNode(): BelongsTo
    {
        return $this->belongsTo(LdnRelayNode::class, 'from_node_id');
    }

    public function toNode(): BelongsTo
    {
        return $this->belongsTo(LdnRelayNode::class, 'to_node_id');
    }
}

