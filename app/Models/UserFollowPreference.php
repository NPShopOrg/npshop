<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserFollowPreference extends Model
{
    use HasFactory;

    protected $fillable = [
        'follower_id',
        'followed_user_id',
        'notify_new_posts',
    ];

    protected $casts = [
        'notify_new_posts' => 'boolean',
    ];

    public function follower(): BelongsTo
    {
        return $this->belongsTo(User::class, 'follower_id');
    }

    public function followedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'followed_user_id');
    }
}
