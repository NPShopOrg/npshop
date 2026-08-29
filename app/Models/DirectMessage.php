<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DirectMessage extends Model
{
    protected $fillable = [
        'sender_id',
        'recipient_id',
        'body',
        'read_at',
    ];

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function scopeBetweenUsers($query, int $firstUserId, int $secondUserId)
    {
        return $query->where(function ($messageQuery) use ($firstUserId, $secondUserId) {
            $messageQuery
                ->where('sender_id', $firstUserId)
                ->where('recipient_id', $secondUserId);
        })->orWhere(function ($messageQuery) use ($firstUserId, $secondUserId) {
            $messageQuery
                ->where('sender_id', $secondUserId)
                ->where('recipient_id', $firstUserId);
        });
    }
}
