<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GameRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'matched_game_id',
        'requested_title',
        'search_query',
        'notes',
        'status',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function matchedGame(): BelongsTo
    {
        return $this->belongsTo(Game::class, 'matched_game_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(GameRequestAttachment::class);
    }
}
