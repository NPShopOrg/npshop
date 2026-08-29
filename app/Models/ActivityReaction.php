<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityReaction extends Model
{
    /** Tipos de reação suportados (chave => emoji). */
    public const TYPES = [
        'like' => '👍',
        'love' => '❤️',
        'fire' => '🔥',
        'trophy' => '🏆',
        'wow' => '😮',
    ];

    public static function isValidType(string $type): bool
    {
        return array_key_exists($type, self::TYPES);
    }

    protected $fillable = [
        'activity_event_id', 'user_id', 'reaction',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(ActivityEvent::class, 'activity_event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
