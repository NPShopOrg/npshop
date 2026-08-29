<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um arquivo instalável dentro de um torrent, já resolvido para um título do
 * catálogo. É a unidade que o console pede: o cliente prioriza as peças que cobrem
 * [offset, offset+size) deste arquivo e faz stream-install do NSP/NSZ enquanto baixa.
 */
class GameTorrentFile extends Model
{
    use HasFactory;

    public const KIND_BASE = 'base';
    public const KIND_UPDATE = 'update';
    public const KIND_DLC = 'dlc';

    protected $fillable = [
        'game_torrent_id',
        'file_index',
        'path',
        'size_bytes',
        'game_id',
        'title_id',
        'base_title_id',
        'kind',
        'version',
        'package_format',
        'is_active',
    ];

    protected $casts = [
        'file_index' => 'integer',
        'size_bytes' => 'integer',
        'is_active' => 'boolean',
    ];

    public function torrent(): BelongsTo
    {
        return $this->belongsTo(GameTorrent::class, 'game_torrent_id');
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /** Só o que está publicado — o arquivo E o torrent que o contém. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('game_torrent_files.is_active', true)
            ->whereHas('torrent', fn (Builder $t) => $t->visible());
    }

    /** Formato do pacote, inferido da extensão quando não foi informado. */
    public function resolvePackageFormat(): ?string
    {
        $format = strtolower(trim((string) $this->package_format));
        if ($format !== '') {
            return $format;
        }

        $ext = strtolower(pathinfo((string) $this->path, PATHINFO_EXTENSION));

        return in_array($ext, ['nsp', 'nsz', 'xci', 'xcz'], true) ? $ext : null;
    }
}
