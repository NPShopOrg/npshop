<?php

namespace App\Models;

use App\Models\PostComment;
use App\Models\PostMedia;
use App\Models\PostLike;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Post extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'reposted_post_id',
        'title',
        'body',
        'is_public',
        'media_url',
        'is_announcement',
        'is_admin_broadcast',
        'share_count',
    ];

    protected $casts = [
        'is_public' => 'boolean',
        'is_announcement' => 'boolean',
        'is_admin_broadcast' => 'boolean',
        'share_count' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function repostedPost(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reposted_post_id');
    }

    public function reposts(): HasMany
    {
        return $this->hasMany(self::class, 'reposted_post_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(PostComment::class)
            ->whereNull('parent_id')
            ->latest();
    }

    public function allComments(): HasMany
    {
        return $this->hasMany(PostComment::class)->latest();
    }

    public function likes(): HasMany
    {
        return $this->hasMany(PostLike::class);
    }

    public function mediaItems(): HasMany
    {
        return $this->hasMany(PostMedia::class)->orderBy('sort_order');
    }

    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }

    public function getFormattedBodyHtmlAttribute(): string
    {
        return Str::markdown((string) $this->body, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }
}
