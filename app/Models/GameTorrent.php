<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Um torrent publicado no catálogo (o contêiner). O que o console instala são os
 * `files` — ver GameTorrentFile.
 *
 * Não confundir com App\Models\Torrent: aquele é o pipeline de INGESTÃO (qBittorrent
 * baixa -> converte -> sobe pro B2), interno da operação. Este aqui é ENTREGA: é o
 * torrent que o console baixa.
 */
class GameTorrent extends Model
{
    use HasFactory;

    protected $fillable = [
        'info_hash',
        'name',
        'magnet',
        'torrent_path',
        'torrent_disk',
        'trackers',
        'total_bytes',
        'file_count',
        'piece_length',
        'is_active',
        'published_at',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'trackers' => 'array',
        'total_bytes' => 'integer',
        'file_count' => 'integer',
        'piece_length' => 'integer',
        'is_active' => 'boolean',
        'published_at' => 'datetime',
        'health_checked_at' => 'datetime',
        'seeders' => 'integer',
        'leechers' => 'integer',
        'peers_known' => 'integer',
        'peers_connectable' => 'integer',
        'trackers_ok' => 'integer',
        'trackers_tried' => 'integer',
    ];

    public function files(): HasMany
    {
        return $this->hasMany(GameTorrentFile::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Portão único de visibilidade — espelha Game::scopeVisible. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereNotNull('published_at');
    }

    /**
     * Magnet servível ao console. Se só temos o .torrent, sintetiza um magnet a
     * partir do infohash + trackers, que é suficiente para o cliente resolver.
     */
    public function resolveMagnet(): ?string
    {
        $magnet = trim((string) $this->magnet);
        if ($magnet !== '') {
            return $magnet;
        }

        $hash = trim((string) $this->info_hash);
        if ($hash === '') {
            return null;
        }

        $prefix = strlen($hash) === 64 ? 'urn:btmh:1220' : 'urn:btih:';
        $magnet = 'magnet:?xt=' . $prefix . $hash;
        if (($name = trim((string) $this->name)) !== '') {
            $magnet .= '&dn=' . rawurlencode($name);
        }
        foreach ((array) ($this->trackers ?? []) as $tracker) {
            $tracker = trim((string) $tracker);
            if ($tracker !== '') {
                $magnet .= '&tr=' . rawurlencode($tracker);
            }
        }

        return $magnet;
    }
}
