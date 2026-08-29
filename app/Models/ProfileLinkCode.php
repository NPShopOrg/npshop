<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Código + QR de vínculo de perfil (estilo Nintendo, espelho de DeviceCode).
 * Fluxo: console emite -> user aprova no portal configurado da comunidade -> perfil vinculado.
 */
class ProfileLinkCode extends Model
{
    protected $fillable = [
        'profile_id', 'device_id', 'account_uid', 'nickname',
        'link_code', 'user_code', 'user_id',
        'status', 'interval_sec', 'expires_at', 'approved_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_DENIED = 'denied';
    public const STATUS_EXPIRED = 'expired';

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING && !$this->isExpired();
    }

    /** Normaliza user_code p/ comparação: maiúsculo, formato XXXX-YYYY. */
    public static function normalizeUserCode(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        if (!preg_match('/^[A-Z0-9]{8}$/', $code)) {
            return null;
        }
        return substr($code, 0, 4) . '-' . substr($code, 4, 4);
    }
}
