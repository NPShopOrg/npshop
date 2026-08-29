<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;
use App\Models\GamePurchaseLink;

class Game extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected static array $titleByTitleIdCache = [];

    protected static function booted(): void
    {
        static::deleting(function (self $game): void {
            // Sempre remove reports vinculados quando o jogo for excluido.
            $game->brokenReports()->delete();
        });

        static::updating(function (self $game): void {
            // Status de jogo fica imutavel apos criacao para evitar alteracoes manuais/acidentais.
            if ($game->isDirty('status')) {
                throw new LogicException('Alteracao de status de game nao permitida.');
            }
        });

        // Qualquer criacao/alteracao/remocao de jogo invalida o cache do catalogo (hbindex),
        // para o jogo aparecer/sumir na hora em vez de esperar o TTL de 5 min expirar.
        // Bulk via DB::table nao dispara estes eventos -> esses pontos chamam bump() explicito.
        $invalidate = static fn () => \App\Services\Catalog\CatalogCacheVersion::bump();
        static::saved($invalidate);
        static::deleted($invalidate);
        static::restored($invalidate);
    }

    protected $table = 'games';

    protected $fillable = [
        'titleid',
        'image',
        'banner',
        'console',
        'console_slug',
        'title',
        'fileSize',
        'md5Checksum',
        'shared',
        'status',
        'user_id',
        'storage_provider',
        'description',
        'age_rating',
        'eshop_nsuid',
        'eshop_region',
        'url',
        'filename',
        'drive_file_id',
    ];

    public function getBannerUrlAttribute(): ?string
    {
        // Banner sabidamente ausente no B2 → devolve o ícone (que existe em ~100%),
        // cobrindo também usos como background-image CSS (onde o fallback JS não chega).
        $bannerKnownMissing = $this->has_banner !== null && !$this->has_banner;
        $path = ($bannerKnownMissing && $this->image) ? $this->image : $this->banner;
        if (!$path) return null;

        // Arte serve do disco da VPS (public/gameimage). A CDN do B2 morreu junto
        // com a conta; o caminho guardado no banco vira só a origem do nome.
        return \App\Services\GameLocalImageCache::localUrl($path);
    }

    public function getImageUrlAttribute(): ?string
    {
        if (!$this->image) return null;

        return \App\Services\GameLocalImageCache::localUrl($this->image);
    }

    public function getTypeBadgeAttribute(): string
    {
        return '<span class="badge bg-dark">BASE</span>';
    }

    public function gameData()
    {
        return $this->belongsTo(GameData::class, 'titleid', 'titleid');
    }

    public function retroMetadata()
    {
        return $this->belongsTo(RetroGameMetadata::class, 'titleid', 'titleid');
    }

    public function nswpediaMetadata()
    {
        return $this->hasOne(NswpediaGameMetadata::class, 'titleid', 'titleid');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function updates()
    {
        return $this->hasMany(GameUpdate::class, 'base_title_id', 'titleid');
    }

    public function dlcs()
    {
        return $this->hasMany(GameDlc::class, 'base_title_id', 'titleid');
    }

    /**
     * Arquivos instaláveis por torrent deste jogo — base, updates e DLCs juntos.
     * Segue a mesma chave de updates()/dlcs(): base_title_id -> titleid.
     */
    public function torrentFiles()
    {
        return $this->hasMany(GameTorrentFile::class, 'base_title_id', 'titleid');
    }

    public function shares()
    {
        return $this->hasMany(GameShare::class);
    }

    public function libraryUsers()
    {
        return $this->belongsToMany(User::class, 'user_titles', 'titleid', 'user_id', 'titleid', 'id')
            ->withPivot(['id', 'source_share_id'])
            ->withTimestamps();
    }

    public function brokenReports()
    {
        return $this->hasMany(BrokenReport::class);
    }

    public function purchaseLinks()
    {
        return $this->hasMany(GamePurchaseLink::class, 'titleid', 'titleid')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('provider');
    }

    public function getBrokenFlagAttribute(): bool
    {
        return $this->brokenReports()
            ->whereNull('validated_at')
            ->exists();
    }

    public function scopeActiveGames(Builder $query): Builder
    {
        return $query
            ->whereNull($this->getTable() . '.deleted_at')
            ->where('status', 'active');
    }

    /**
     * Portão único de visibilidade de um jogo no catálogo/biblioteca.
     * status='active' (ciclo de vida) + is_active=1 (switch reversível de visibilidade).
     * deleted_at IS NULL já vem do SoftDeletes. Usar SEMPRE isto — comunidade e pessoal
     * divergiam (pessoal não checava is_active), deixando órfãos quebrados visíveis.
     */
    public function scopeVisible(Builder $query): Builder
    {
        $table = $this->getTable();

        return $query
            ->where($table . '.status', 'active')
            ->where($table . '.is_active', 1);
    }

    public function scopeOnlyBrokenSuspects(Builder $query): Builder
    {
        return $query->whereHas('brokenReports', function (Builder $q) {
            $q->whereNull('validated_at')
                ->orWhere('is_valid', true);
        });
    }

    public function scopeActive($q)
    {
        return $q->where('status', 'active');
    }

    /**
     * @deprecated No-op intencional. status é imutável (ver Game::booted) e NÃO propagamos
     * status por família — um mirror ruim não deve derrubar o jogo globalmente
     * (ver ProxyDownloadController). Para esconder um jogo, use is_active=0.
     * Mantido só para não quebrar chamadas antigas; não faz nada de propósito.
     */
    public static function markFamilyStatus(int $gameId, string $status): void
    {
        // intencionalmente vazio — ver docblock.
    }

    public static function resolveTitleByTitleId(?string $titleId, ?string $fallback = null): string
    {
        $normalized = self::normalizeTitleId($titleId);
        $cleanFallback = self::cleanLabel($fallback);

        if ($normalized === null) {
            return $cleanFallback ?? __('Unknown');
        }

        if (array_key_exists($normalized, self::$titleByTitleIdCache)) {
            return self::$titleByTitleIdCache[$normalized] ?: ($cleanFallback ?? $normalized);
        }

        $gameDataTitle = GameData::query()
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$normalized])
            ->whereNotNull('name')
            ->whereRaw("TRIM(name) <> ''")
            ->value('name');
        $gameDataTitle = self::cleanLabel($gameDataTitle);

        $gameTitle = null;
        if ($gameDataTitle === null) {
            $gameTitle = static::query()
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$normalized])
                ->whereNotNull('title')
                ->whereRaw("TRIM(title) <> ''")
                // Um title == titleid (hex) NÃO é nome: ignora, senão um registro
                // stale "resolve" pra si mesmo e nunca puxa metadado (titledb/nacp).
                ->whereRaw('UPPER(TRIM(title)) <> ?', [$normalized])
                ->value('title');
            $gameTitle = self::cleanLabel($gameTitle);
        }

        // titledb_entries: metadado da comunidade por titleid. É o que o SyncTitledb
        // e o seedTitledb (nacp_name do Control NCA) alimentam — sem ler aqui, esses
        // nomes nunca chegavam ao catálogo.
        $titledbTitle = null;
        if ($gameDataTitle === null && $gameTitle === null) {
            $titledbTitle = DB::table('titledb_entries')
                ->whereRaw('LOWER(TRIM(titleid)) = ?', [strtolower($normalized)])
                ->whereNotNull('title')
                ->whereRaw("TRIM(title) <> ''")
                ->value('title');
            $titledbTitle = self::cleanLabel($titledbTitle);
        }

        $saveTitle = null;
        if ($gameDataTitle === null && $gameTitle === null && $titledbTitle === null) {
            $saveTitle = DB::table('saves')
                ->whereRaw('UPPER(TRIM(title_id)) = ?', [$normalized])
                ->whereNotNull('game_name')
                ->whereRaw("TRIM(game_name) <> ''")
                ->orderByDesc('updated_at')
                ->value('game_name');
            $saveTitle = self::cleanLabel($saveTitle);
        }

        $resolved = $gameDataTitle ?? $gameTitle ?? $titledbTitle ?? $saveTitle ?? $cleanFallback ?? $normalized;

        self::$titleByTitleIdCache[$normalized] = $resolved;

        return $resolved;
    }

    protected static function normalizeTitleId(?string $titleId): ?string
    {
        $raw = strtoupper(trim((string)$titleId));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/([A-F0-9]{16})/', $raw, $match)) {
            return $match[1];
        }

        return null;
    }

    protected static function cleanLabel(?string $value): ?string
    {
        $label = trim((string)$value);
        if ($label === '') {
            return null;
        }

        // Reject raw title IDs persisted as labels (e.g. "0100ABCD1234EF00").
        if (preg_match('/^[A-F0-9]{16}$/i', $label) === 1) {
            return null;
        }

        if (in_array(strtolower($label), ['unknown', 'unknow', 'jogo desconhecido'], true)) {
            return null;
        }

        return $label;
    }

    protected function resolveSignedImageAsset($value, bool $banner = false): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        if (!function_exists('nps_b2_signed_cdn_url')) {
            return $raw;
        }

        if (
            function_exists('nps_b2_cdn_relative_image_path')
            && function_exists('nps_b2_cdn_image_exists')
        ) {
            $relative = nps_b2_cdn_relative_image_path($raw);
            if ($relative !== null && !nps_b2_cdn_image_exists($relative)) {
                $titleId = function_exists('nps_normalize_titleid')
                    ? nps_normalize_titleid((string) $this->getRawOriginal('titleid'))
                    : null;
                if ($titleId !== null && !str_starts_with($titleId, '05')) {
                    return $banner
                        ? "https://tinfoil.media/thi/{$titleId}/0/0/"
                        : "https://tinfoil.media/ti/{$titleId}/0/0/";
                }
            }
        }

        return nps_b2_signed_cdn_url($raw) ?? $raw;
    }

}
