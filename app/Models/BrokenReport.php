<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class BrokenReport extends Model
{
    use HasFactory;

    public const LIBRARY_COMMUNITY = 'community';
    public const LIBRARY_PREMIUM = 'premium';
    public const REASON_USER_REPORT = 'user_report';
    public const REASON_ORIGINAL_LINK_UNAVAILABLE = 'original_link_unavailable';
    public const REASON_BUNNY_INVALID_PFS0 = 'bunny_invalid_pfs0';
    public const REASON_BUNNY_SIZE_MISMATCH = 'bunny_size_mismatch';
    public const REASON_BUNNY_PFS0_TRUNCATED = 'bunny_pfs0_truncated';

    protected $fillable = [
        'game_id',
        'user_id',
        'device_id',
        'device_fingerprint',
        'library',
        'reason',
        'http_code',
        'auto_detected',
        'tested_at',
        'validated_at',
        'is_valid',
    ];

    protected $casts = [
        'auto_detected' => 'boolean',
        'is_valid' => 'boolean',
        'tested_at' => 'datetime',
        'validated_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(BrokenReportAttachment::class);
    }

    public function scopeUnvalidated(Builder $query): Builder
    {
        return $query->whereNull('validated_at');
    }

    public function scopeMostReported(Builder $query): Builder
    {
        return $query->select('game_id', DB::raw('COUNT(*) as reports_count'))
            ->groupBy('game_id')
            ->orderByDesc('reports_count');
    }

    public function scopeDecisionEligible(Builder $query): Builder
    {
        return $query->whereIn('reason', static::decisionReasons());
    }

    public static function bunnyVerificationReasons(): array
    {
        return [
            static::REASON_BUNNY_INVALID_PFS0,
            static::REASON_BUNNY_SIZE_MISMATCH,
            static::REASON_BUNNY_PFS0_TRUNCATED,
        ];
    }

    public static function decisionReasons(): array
    {
        // Report manual/de device nao deve ser usado para acao automatica
        // de visibilidade/status.
        return static::bunnyVerificationReasons();
    }

    public static function adminMostReportedGames(int $limit = 20)
    {
        return static::query()
            ->mostReported()
            ->with('game:id,title,titleid,deleted_at')
            ->limit($limit)
            ->get();
    }

    public static function adminBrokenRatePerLibrary()
    {
        return static::query()
            ->select(
                'library',
                DB::raw('COUNT(*) as total_reports'),
                DB::raw('SUM(CASE WHEN is_valid = 1 THEN 1 ELSE 0 END) as confirmed_broken'),
                DB::raw('ROUND((SUM(CASE WHEN is_valid = 1 THEN 1 ELSE 0 END) / NULLIF(COUNT(*),0)) * 100, 2) as broken_rate_pct')
            )
            ->groupBy('library')
            ->get();
    }
}
