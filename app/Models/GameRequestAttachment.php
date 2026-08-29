<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameRequestAttachment extends Model
{
    use HasFactory;

    protected $fillable = [
        'game_request_id',
        'path',
        'original_name',
        'mime',
        'size_bytes',
    ];

    public function gameRequest(): BelongsTo
    {
        return $this->belongsTo(GameRequest::class);
    }
}
