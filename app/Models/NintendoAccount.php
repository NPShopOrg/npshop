<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Conta Nintendo EMITIDA pela NPShop. Agora 1:N com o user (uma por perfil).
 * is_primary marca a conta "canônica" do user (contrato legado /api/hb/nintendo-account).
 * Ver NintendoAccountService.
 */
class NintendoAccount extends Model
{
    protected $fillable = ['user_id', 'is_primary', 'label', 'naid', 'nsa', 'friend_code', 'key_material'];

    protected $casts = [
        'key_material' => 'array',
        'is_primary' => 'boolean',
    ];

    // Gera o friend_code na criação se ainda não veio setado (determinístico da NSA, único).
    protected static function booted(): void
    {
        static::creating(function (NintendoAccount $acct) {
            if (empty($acct->friend_code) && !empty($acct->nsa)) {
                $acct->friend_code = self::generateFriendCode($acct->nsa);
            }
        });
    }

    /** Deriva um friend_code SW-XXXX-XXXX-XXXX determinístico da NSA (16hex) + salt. */
    public static function deriveFriendCode(string $nsa, int $salt = 0): string
    {
        // 15 hex = 60 bits <= PHP_INT_MAX (64-bit) -> hexdec é int exato, sem GMP.
        $h = hash('sha256', 'npshop-fc:' . strtolower($nsa) . ':' . $salt);
        $n = hexdec(substr($h, 0, 15)) % 1000000000000; // 12 dígitos
        $d = str_pad((string) $n, 12, '0', STR_PAD_LEFT);
        return 'SW-' . substr($d, 0, 4) . '-' . substr($d, 4, 4) . '-' . substr($d, 8, 4);
    }

    /** Friend code único (determinístico da NSA; bumpa o salt na colisão astronômica). */
    public static function generateFriendCode(string $nsa): string
    {
        for ($salt = 0; ; $salt++) {
            $code = self::deriveFriendCode($nsa, $salt);
            if (!self::where('friend_code', $code)->exists()) {
                return $code;
            }
        }
    }

    /** Normaliza um código digitado ("sw 1234 5678 9012", "1234-5678-9012") p/ SW-XXXX-XXXX-XXXX. */
    public static function normalizeFriendCode(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $code); // só os 12 dígitos
        if (strlen($digits) !== 12) {
            return null;
        }
        return 'SW-' . substr($digits, 0, 4) . '-' . substr($digits, 4, 4) . '-' . substr($digits, 8, 4);
    }

    /** Resolve um friend_code -> conta (pra "adicionar amigo por código"). */
    public static function byFriendCode(?string $code): ?NintendoAccount
    {
        $norm = self::normalizeFriendCode($code);
        return $norm ? self::where('friend_code', $norm)->first() : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Perfil dono desta conta Nintendo (1 perfil = 1 conta). */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class, 'nintendo_account_id');
    }

    public function deviceLinks(): HasMany
    {
        return $this->hasMany(NintendoDeviceLink::class);
    }

    public function scopePrimary($query)
    {
        return $query->where('is_primary', true);
    }
}
