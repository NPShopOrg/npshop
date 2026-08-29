<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * PERFIL de 1ª classe: um usuário LOCAL do Switch (account_uid) vinculado a UMA conta
 * NPShop e UMA conta Nintendo (naid/nsa). Pino entre user, console e conta Nintendo.
 *
 * Travessias:
 *   - conta -> console -> perfil : Profile::forDevice($deviceId)
 *   - conta -> perfil -> console : $user->profiles->pluck('device_id')
 */
class Profile extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id', 'nintendo_account_id', 'device_id', 'account_uid',
        'nickname', 'avatar_path', 'status',
        'linked_at', 'nsa_registered_at', 'last_seen_at',
    ];

    protected $casts = [
        'linked_at' => 'datetime',
        'nsa_registered_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    public const STATUS_DETECTED = 'detected';
    public const STATUS_PENDING = 'pending';
    public const STATUS_LINKED = 'linked';
    public const STATUS_REVOKED = 'revoked';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Identidade online do perfil (1 perfil = 1 conta Nintendo). */
    public function nintendoAccount(): BelongsTo
    {
        return $this->belongsTo(NintendoAccount::class, 'nintendo_account_id');
    }

    /** Console ATUAL do perfil (device_id -> DeviceCode). */
    public function console(): BelongsTo
    {
        return $this->belongsTo(DeviceCode::class, 'device_id', 'device_id');
    }

    public function consoleState(): BelongsTo
    {
        return $this->belongsTo(ConsoleState::class, 'device_id', 'device_id');
    }

    /** Histórico de consoles em que o perfil já apareceu. */
    public function consoleLinks(): HasMany
    {
        return $this->hasMany(ConsoleProfileLink::class);
    }

    public function linkCodes(): HasMany
    {
        return $this->hasMany(ProfileLinkCode::class);
    }

    public function isLinked(): bool
    {
        return $this->status === self::STATUS_LINKED && $this->user_id !== null;
    }

    /** Normaliza o uid local do Switch: 32-hex maiúsculo. */
    public static function normalizeUid(?string $uid): ?string
    {
        if ($uid === null) {
            return null;
        }
        $uid = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $uid));
        return preg_match('/^[0-9A-F]{32}$/', $uid) ? $uid : null;
    }

    /** Perfis atualmente ativos num console. */
    public function scopeForDevice($query, string $deviceId)
    {
        return $query->where('device_id', strtoupper($deviceId));
    }
}
