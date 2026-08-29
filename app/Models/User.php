<?php

namespace App\Models;

use App\Models\Cheat;
use App\Models\CheatValidation;
use App\Models\LoginDetail;
use App\Models\Post;
use App\Models\PostLike;
use App\Models\UserBlock;
use App\Models\UserFollow;
use App\Models\UserMute;
use App\Models\Badge;
use App\Jobs\SyncDiscordRolesJob;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use App\Services\UserProfileBadgeService;
use App\Services\BandwidthQuotaService;
use App\Services\TinfoilProvisioningService;
use Spatie\Permission\Traits\HasRoles;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory;
    use HasApiTokens;
    use HasRoles;
    use Notifiable;
    use SoftDeletes;

    protected $fillable = [
        'username',
        'referral_code',
        'referred_by_user_id',
        'referral_commission_balance',
        'name',
        'title',
        'creator_bio',
        'creator_channel_name',
        'creator_channel_url',
        'creator_contact_email',
        'creator_media_kit_url',
        'email',
        'tinfoilpassword',
        'ftppassword',
        'phone',
        'social_profile_private',
        'social_discovery',
        'social_dm_privacy',
        'social_contact_privacy',
        'gender',
        'type',
        'is_active',
        'roles',
        'password',
        'avatar',
        'plan',
        'subscription_plan_code',
        'subscription_started_at',
        'lang',
        'is_certified',
        'plan_expire_date',
        'premium_grant_lifetime',
        'premium_granted_from',
        'premium_granted_until',
        'premium_grant_plan_code',
        'premium_grant_source',
        'premium_grant_note',
        'premium_granted_by',
        'created_by',
        'google_token',
        'onedrive_token',
        'save_storage_provider',
        'save_sanitize_mode',
        'save_sanitize_keep_n',
        'notify_email_system',
        'notify_email_news',
        'notify_push_enabled',
        'notify_push_system',
        'notify_push_news',
        'show_premium_library_on_console',
        'two_factor_secret',
        'two_factor_enabled',
        'primary_badge_id',
        'google_id',
        'github_id',
        'microsoft_id',
        'twitch_id',
        'discord_id',
        'discord_username',
        'discord_access_token',
        'discord_refresh_token',
        'is_beta',
        'social_avatar',
        'use_social_avatar',
        'avatar_source',
        'google_avatar',
        'github_avatar',
        'microsoft_avatar',
        'twitch_avatar',

    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'discord_access_token',
        'discord_refresh_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'use_social_avatar' => 'boolean',
        'is_certified' => 'boolean',
        'last_login_at' => 'datetime',
        'subscription_started_at' => 'datetime',
        'referred_by_user_id' => 'integer',
        'referral_commission_balance' => 'decimal:2',
        'premium_grant_lifetime' => 'boolean',
        'premium_granted_from' => 'date',
        'premium_granted_until' => 'date',
        'premium_granted_by' => 'integer',
        'two_factor_enabled' => 'boolean',
        'notify_email_system' => 'boolean',
        'notify_email_news' => 'boolean',
        'notify_push_enabled' => 'boolean',
        'notify_push_system' => 'boolean',
        'notify_push_news' => 'boolean',
        'show_premium_library_on_console' => 'boolean',
        'social_profile_private' => 'boolean',
        'save_sanitize_keep_n' => 'integer',
        'is_beta' => 'boolean',
        'is_contributor' => 'boolean',
        'contrib_banned' => 'boolean',
        'contrib_quota_bytes' => 'integer',
    ];

    protected $appends = [
        'normalized_type',
        'type_label',
        'phone_digits',
        'phone_url',
        'whatsapp_url',
        'social_dm_privacy_label',
        'social_contact_privacy_label',
    ];

    public const AVATAR_SOURCE_AUTO = 'auto';
    public const AVATAR_SOURCE_LOCAL = 'local';
    public const AVATAR_SOURCE_GOOGLE = 'google';
    public const AVATAR_SOURCE_GITHUB = 'github';
    public const AVATAR_SOURCE_MICROSOFT = 'microsoft';
    public const AVATAR_SOURCE_TWITCH = 'twitch';
    public const SOCIAL_PRIVACY_EVERYONE = 'everyone';
    public const SOCIAL_PRIVACY_FOLLOWERS = 'followers';
    public const SOCIAL_PRIVACY_NOBODY = 'nobody';
    /** Descoberta: aparece na busca de amigos vs. só entra por código online. */
    public const SOCIAL_DISCOVERY_SEARCHABLE = 'searchable';
    public const SOCIAL_DISCOVERY_CODE_ONLY = 'code_only';

    /** True se este perfil pode ser encontrado pela busca de amigos. */
    public function isSearchable(): bool
    {
        return (string) ($this->social_discovery ?: self::SOCIAL_DISCOVERY_SEARCHABLE)
            === self::SOCIAL_DISCOVERY_SEARCHABLE;
    }
    public static $gender = [
        'male' => 'Masculino',
        'female' => 'Feminino',
    ];
    public static $type = [
        'padrao' => 'Padrao',
        'premium' => 'Premium',
        'divulgador' => 'Divulgador',
        'apoiador' => 'Apoiador',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $user) {
            $user->type = self::normalizeAccountType($user->type);

            if (!empty($user->referral_code)) {
                return;
            }

            $user->referral_code = self::generateUniqueReferralCode();
        });

        static::saving(function (self $user) {
            $user->type = self::normalizeAccountType($user->type);
        });

        static::saved(function (self $user) {
            if (empty($user->id)) {
                return;
            }

            try {
                Artisan::call('bandwidth:ensure', [
                    '--user' => (int)$user->id,
                    '--allow-downgrade' => true,
                ]);
            } catch (\Throwable $e) {
                Log::error('Failed to run bandwidth ensure after user save', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }

            try {
                app(TinfoilProvisioningService::class)->ensureForUser($user);
            } catch (\Throwable $e) {
                Log::error('Failed to auto-provision Tinfoil user after user save', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }

            $discordId = trim((string) data_get($user, 'discord_id'));
            if ($discordId !== '' && $user->wasChanged([
                'discord_id',
                'is_beta',
                'premium_grant_lifetime',
                'premium_granted_from',
                'premium_granted_until',
                'premium_grant_source',
                'premium_grant_note',
                'premium_granted_by',
            ])) {
                SyncDiscordRolesJob::dispatch((int) $user->id);
            }
        });
    }

    /**
     * Get User tickets relationship
     */

    public function games()
    {
        return $this->hasMany(Game::class);
    }

    public function libraryTitles()
    {
        return $this->belongsToMany(GameData::class, 'user_titles', 'user_id', 'titleid', 'id', 'titleid')
            ->withPivot(['id', 'source_share_id'])
            ->withTimestamps();
    }

    public function saves()
    {
        return $this->hasMany(Save::class);
    }

    public function saveSanitizeOverrides()
    {
        return $this->hasMany(UserSaveSanitizeOverride::class);
    }

    public function gameFolders()
    {
        return $this->hasMany(GameFolder::class);
    }

    public function tinfoilUsers()
    {
        return $this->hasMany(\App\Models\TinfoilUser::class);
    }

    public function consoles()
    {
        return $this->hasMany(\App\Models\DeviceCode::class);
    }

    public function consoleStates()
    {
        return $this->hasMany(\App\Models\ConsoleState::class);
    }

    /** Perfis (usuários locais do Switch) vinculados a esta conta NPShop. */
    public function profiles()
    {
        return $this->hasMany(\App\Models\Profile::class);
    }

    /** Contas Nintendo emitidas para este user (1:N — uma por perfil). */
    public function nintendoAccounts()
    {
        return $this->hasMany(\App\Models\NintendoAccount::class);
    }

    /** Conta Nintendo canônica (contrato legado /api/hb/nintendo-account). */
    public function primaryNintendoAccount()
    {
        return $this->hasOne(\App\Models\NintendoAccount::class)->where('is_primary', true);
    }

    public function shares()
    {
        return $this->hasMany(\App\Models\GameShare::class, 'owner_id');
    }

    public function supportTickets()
    {
        return $this->hasMany(\App\Models\SupportTicket::class);
    }

    public function supportTicketMessages()
    {
        return $this->hasMany(\App\Models\SupportTicketMessage::class);
    }

    public function cheats()
    {
        return $this->hasMany(Cheat::class, 'created_by');
    }

    public function cheatValidations()
    {
        return $this->hasMany(CheatValidation::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class)->latest();
    }

    public function postLikes(): HasMany
    {
        return $this->hasMany(PostLike::class);
    }

    public function followers(): HasMany
    {
        return $this->hasMany(UserFollow::class, 'user_id')->approved();
    }

    public function following(): HasMany
    {
        return $this->hasMany(UserFollow::class, 'follower_id')->approved();
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    /** Title IDs (uppercase) na lista de desejos do usuário. */
    public function wishlistedTitleIds(): array
    {
        return $this->wishlists()
            ->pluck('titleid')
            ->map(fn ($t) => strtoupper(trim((string) $t)))
            ->all();
    }

    public function pendingFollowers(): HasMany
    {
        return $this->hasMany(UserFollow::class, 'user_id')->pending();
    }

    public function pendingFollowing(): HasMany
    {
        return $this->hasMany(UserFollow::class, 'follower_id')->pending();
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(UserBlock::class, 'user_id');
    }

    public function blockedBy(): HasMany
    {
        return $this->hasMany(UserBlock::class, 'blocked_user_id');
    }

    public function mutes(): HasMany
    {
        return $this->hasMany(UserMute::class, 'user_id');
    }

    public function mutedBy(): HasMany
    {
        return $this->hasMany(UserMute::class, 'muted_user_id');
    }

    public function isFollowedBy(?self $viewer): bool
    {
        if (!$viewer) {
            return false;
        }

        if ((int) $viewer->id === (int) $this->id) {
            return true;
        }

        return $this->followers()
            ->where('follower_id', (int) $viewer->id)
            ->exists();
    }

    public function canBeViewedBy(?self $viewer): bool
    {
        if ($this->hasBlocked($viewer) || $this->isBlockedBy($viewer)) {
            return false;
        }

        if (!(bool) ($this->social_profile_private ?? false)) {
            return true;
        }

        if (!$viewer) {
            return false;
        }

        if ((int) $viewer->id === (int) $this->id || $viewer->isSuperAdmin()) {
            return true;
        }

        return $this->isFollowedBy($viewer);
    }

    public function canReceiveDirectMessagesFrom(?self $viewer): bool
    {
        if (!$viewer) {
            return false;
        }

        if ($this->hasBlocked($viewer) || $this->isBlockedBy($viewer)) {
            return false;
        }

        if ((int) $viewer->id === (int) $this->id || $viewer->isSuperAdmin()) {
            return true;
        }

        $privacy = (string) ($this->social_dm_privacy ?: self::SOCIAL_PRIVACY_EVERYONE);

        return match ($privacy) {
            self::SOCIAL_PRIVACY_NOBODY => false,
            self::SOCIAL_PRIVACY_FOLLOWERS => $this->isFollowedBy($viewer),
            default => true,
        };
    }

    public function canShareDirectContactWith(?self $viewer): bool
    {
        if (!$this->phone_digits) {
            return false;
        }

        if (!$viewer) {
            return false;
        }

        if ($this->hasBlocked($viewer) || $this->isBlockedBy($viewer)) {
            return false;
        }

        if ((int) $viewer->id === (int) $this->id || $viewer->isSuperAdmin()) {
            return true;
        }

        $privacy = (string) ($this->social_contact_privacy ?: self::SOCIAL_PRIVACY_FOLLOWERS);

        return match ($privacy) {
            self::SOCIAL_PRIVACY_NOBODY => false,
            self::SOCIAL_PRIVACY_FOLLOWERS => $this->isFollowedBy($viewer),
            default => true,
        };
    }

    public function hasBlocked(?self $viewer): bool
    {
        if (!$viewer) {
            return false;
        }

        return $this->blocks()
            ->where('blocked_user_id', (int) $viewer->id)
            ->exists();
    }

    public function isBlockedBy(?self $viewer): bool
    {
        if (!$viewer) {
            return false;
        }

        return $this->blockedBy()
            ->where('user_id', (int) $viewer->id)
            ->exists();
    }

    public function hasMuted(?self $viewer): bool
    {
        if (!$viewer) {
            return false;
        }

        return $this->mutes()
            ->where('muted_user_id', (int) $viewer->id)
            ->exists();
    }

    public function isMutedBy(?self $viewer): bool
    {
        if (!$viewer) {
            return false;
        }

        return $this->mutedBy()
            ->where('user_id', (int) $viewer->id)
            ->exists();
    }

    public function donations()
    {
        return $this->hasMany(\App\Models\Donation::class);
    }

    public function scopePhantomCandidates(Builder $query, Carbon $threshold): Builder
    {
        return $query
            ->where(function (Builder $builder) use ($threshold) {
                $builder->where(function (Builder $inner) use ($threshold) {
                    $inner->whereNull('last_login_at')
                        ->where('created_at', '<', $threshold);
                })->orWhere('last_login_at', '<', $threshold);
            })
            ->whereRaw("LOWER(TRIM(COALESCE(type, ''))) <> 'super admin'")
            ->whereNull('google_id')
            ->whereNull('github_id')
            ->whereNull('microsoft_id')
            ->whereNull('twitch_id')
            ->whereNull('google_token')
            ->whereNull('onedrive_token')
            ->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('name', 'like', 'admin.%'))
            ->whereDoesntHave('games')
            ->whereDoesntHave('consoles')
            ->whereDoesntHave('saves');
    }

    public function badges(): BelongsToMany
    {
        return $this->belongsToMany(Badge::class, 'user_badges')
            ->withPivot(['earned_at', 'is_manual'])
            ->withTimestamps()
            ->orderByDesc('priority');
    }

    public function primaryBadge()
    {
        return $this->belongsTo(Badge::class, 'primary_badge_id');
    }

    public function loginDetails()
    {
        return $this->hasMany(LoginDetail::class);
    }

    public function hasPaidDonationInLastMonths(int $months = 12): bool
    {
        $since = Carbon::now()->subMonths($months);

        return $this->donations()
            ->where('status', 'paid')
            ->where('created_at', '>=', $since)
            ->exists();
    }

    public static function normalizeAccountType(?string $type): ?string
    {
        $raw = trim((string) $type);
        if ($raw === '') {
            return UserProfileBadgeService::TYPE_PADRAO;
        }

        return match (Str::lower($raw)) {
            'padrao', 'padrão', 'owner', 'usuario', 'usuário', 'user', 'client', 'cliente' => UserProfileBadgeService::TYPE_PADRAO,
            'premium' => UserProfileBadgeService::TYPE_PREMIUM,
            'divulgador' => UserProfileBadgeService::TYPE_DIVULGADOR,
            'apoiador' => UserProfileBadgeService::TYPE_APOIADOR,
            'super_admin', 'super admin' => 'super admin',
            default => $raw,
        };
    }

    public function getNormalizedTypeAttribute(): string
    {
        return self::normalizeAccountType($this->type) ?? UserProfileBadgeService::TYPE_PADRAO;
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->normalized_type) {
            UserProfileBadgeService::TYPE_PREMIUM => 'Premium',
            UserProfileBadgeService::TYPE_DIVULGADOR => 'Divulgador',
            UserProfileBadgeService::TYPE_APOIADOR => 'Apoiador',
            'super admin' => 'Super Admin',
            default => 'Padrão',
        };
    }

    public function creatorId()
    {
        if (self::normalizeAccountType($this->type) === 'super admin') {
            return $this->id;
        } else {
            return $this->created_by;
        }
    }

    public function createId()
    {
        if (self::normalizeAccountType($this->type) === 'super admin') {
            return $this->id;
        } else {
            return $this->created_by;
        }
    }

    public function isSuperAdmin(): bool
    {
        return self::normalizeAccountType($this->type) === 'super admin'
            || $this->hasRole('admin.super')
            || $this->hasRole('super admin')
            || $this->hasRole('super_admin');
    }

    /**
     * Quem administra qualquer domínio do admin (catálogo, infra, suporte...)
     * também contribui com o catálogo: conceder role admin.* liga is_contributor.
     *
     * SET-ONLY de propósito: tirar a role admin NÃO revoga contribuição (o cara
     * pode ter virado contribuidor por fora), e revogação é ação humana explícita
     * (contrib_banned / desmarcar o flag).
     */
    public function syncContributorFromAdminRoles(): bool
    {
        if (!Schema::hasColumn($this->getTable(), 'is_contributor')) {
            return false;
        }
        if ((bool) $this->is_contributor) {
            return false;
        }

        $isAdmin = $this->isSuperAdmin()
            || $this->roles()->where('name', 'like', 'admin.%')->exists();

        if (!$isAdmin) {
            return false;
        }

        $this->forceFill(['is_contributor' => true])->saveQuietly();

        return true;
    }

    public function isDivulgador(): bool
    {
        return self::normalizeAccountType($this->type) === UserProfileBadgeService::TYPE_DIVULGADOR;
    }

    public function canCreateAnnouncements(): bool
    {
        return $this->isSuperAdmin() || $this->isDivulgador();
    }

    public function canUseReferralProgram(): bool
    {
        $normalizedType = self::normalizeAccountType($this->type);

        return $this->isSuperAdmin() || in_array($normalizedType, [
            UserProfileBadgeService::TYPE_DIVULGADOR,
            UserProfileBadgeService::TYPE_PREMIUM,
        ], true);
    }

    public static function priceFormat($price)
    {
        return number_format((float) $price, 2, ',', '.') . ' coins';
    }

    public static function formatCoins(float $amount, int $decimals = 2): string
    {
        return number_format($amount, $decimals, ',', '.') . ' coins';
    }

    public function currencySymbol()
    {
        return 'coins';
    }

    public static function dateFormat($date)
    {
        return date('d/m/Y', strtotime($date));
    }

    public function timeFormat($time)
    {
        return date('H:i:s', strtotime($time));
    }

    public function getAvatarUrlAttribute()
    {
        $selected = $this->resolveSelectedAvatarSource();
        $socialUrl = $this->avatarFromSource($selected);

        if ($selected !== self::AVATAR_SOURCE_LOCAL && $socialUrl) {
            return $socialUrl;
        }

        if ($this->avatar && $this->avatar !== 'avatar.png') {
            return url('storage/upload/profile/' . $this->avatar);
        }

        if ($selected !== self::AVATAR_SOURCE_AUTO && $selected !== self::AVATAR_SOURCE_LOCAL) {
            return asset('storage/upload/profile/avatar.png');
        }

        $fallbackSocial = $this->avatarFromSource(self::AVATAR_SOURCE_AUTO);
        if ($fallbackSocial) {
            return $fallbackSocial;
        }

        return asset('storage/upload/profile/avatar.png');
    }

    public function getPhoneDigitsAttribute(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) ($this->phone ?? ''));
        $digits = is_string($digits) ? trim($digits) : '';

        if ($digits === '') {
            return null;
        }

        if (!str_starts_with($digits, '55') && strlen($digits) >= 10) {
            $digits = '55' . $digits;
        }

        return $digits;
    }

    public function getPhoneUrlAttribute(): ?string
    {
        if (!$this->phone_digits) {
            return null;
        }

        return 'tel:+' . $this->phone_digits;
    }

    public function getWhatsappUrlAttribute(): ?string
    {
        if (!$this->phone_digits) {
            return null;
        }

        return 'https://wa.me/' . $this->phone_digits;
    }

    public function getSocialDmPrivacyLabelAttribute(): string
    {
        return match ((string) ($this->social_dm_privacy ?: self::SOCIAL_PRIVACY_EVERYONE)) {
            self::SOCIAL_PRIVACY_FOLLOWERS => 'Somente seguidores',
            self::SOCIAL_PRIVACY_NOBODY => 'Ninguém',
            default => 'Todos',
        };
    }

    public function getSocialContactPrivacyLabelAttribute(): string
    {
        return match ((string) ($this->social_contact_privacy ?: self::SOCIAL_PRIVACY_FOLLOWERS)) {
            self::SOCIAL_PRIVACY_EVERYONE => 'Todos',
            self::SOCIAL_PRIVACY_NOBODY => 'Ninguém',
            default => 'Somente seguidores',
        };
    }

    public function resolveSelectedAvatarSource(): string
    {
        $allowed = [
            self::AVATAR_SOURCE_AUTO,
            self::AVATAR_SOURCE_LOCAL,
            self::AVATAR_SOURCE_GOOGLE,
            self::AVATAR_SOURCE_GITHUB,
            self::AVATAR_SOURCE_MICROSOFT,
            self::AVATAR_SOURCE_TWITCH,
        ];

        $source = strtolower((string)($this->avatar_source ?? ''));
        if (!in_array($source, $allowed, true)) {
            return $this->use_social_avatar ? self::AVATAR_SOURCE_AUTO : self::AVATAR_SOURCE_LOCAL;
        }

        return $source;
    }

    public function avatarFromSource(string $source): ?string
    {
        switch ($source) {
            case self::AVATAR_SOURCE_GOOGLE:
                return $this->google_avatar ?: null;
            case self::AVATAR_SOURCE_GITHUB:
                return $this->github_avatar ?: null;
            case self::AVATAR_SOURCE_MICROSOFT:
                return $this->microsoft_avatar ?: null;
            case self::AVATAR_SOURCE_TWITCH:
                return $this->twitch_avatar ?: null;
            case self::AVATAR_SOURCE_AUTO:
                return $this->social_avatar
                    ?: $this->google_avatar
                        ?: $this->github_avatar
                            ?: $this->microsoft_avatar
                                ?: $this->twitch_avatar
                                    ?: null;
            default:
                return null;
        }
    }

    public static function getIdByUser($id)
    {
        $user = User::find($id);
        return $user;
    }

    public function hasReachedAnnualSupport(float $minimum = 49.90, int $months = 12): bool
    {
        if ($this->hasActiveTrialPremiumAccess()) {
            return true;
        }

        if ($this->hasActiveNonTrialBandwidthCredit()) {
            return true;
        }

        return $this->hasAnnualPremiumAccess($minimum, $months);
    }

    public function hasAnnualPremiumAccess(float $minimum = 49.90, int $months = 12): bool
    {
        if ($this->hasActiveTrialPremiumAccess()) {
            return true;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->hasManualPremiumAccess()) {
            return true;
        }

        if ($this->hasReferralPremiumAccess()) {
            return true;
        }

        if (!empty($this->plan_expire_date)) {
            try {
                if (Carbon::parse($this->plan_expire_date)->endOfDay()->isFuture()) {
                    return true;
                }
            } catch (\Throwable) {
                // fallback para cálculo por doações abaixo
            }
        }

        $cacheKey = "user:{$this->id}:supporter_status";

        return Cache::remember($cacheKey, now()->addHours(12), function () use ($minimum, $months) {
            $snapshot = $this->annualSupportStatusSnapshot($minimum, $months);

            return (bool) ($snapshot['is_active'] ?? false);
        });
    }

    public function betaAccess()
    {
        return $this->hasMany(HbAppBetaAccess::class, 'user_id');
    }

    public function hasBetaAccess(): bool
    {
        return Cache::remember(
            "user:{$this->id}:beta_access",
            now()->addMinutes(5),
            fn () => $this->betaAccess()->valid()->exists()
        );
    }

    public function hasActiveSubscriptionPremiumAccess(): bool
    {
        $subscriptionPlan = trim((string) ($this->subscription_plan_code ?? ''));
        if ($subscriptionPlan === '' || empty($this->plan_expire_date)) {
            return false;
        }

        try {
            return Carbon::parse($this->plan_expire_date)->endOfDay()->isFuture();
        } catch (\Throwable) {
            return false;
        }
    }

    private function isTrialPlanCode(?string $planCode): bool
    {
        $normalized = strtolower(trim((string) $planCode));
        if ($normalized === '') {
            return false;
        }

        return str_contains($normalized, 'trial');
    }

    private function hasActiveNonTrialBandwidthCredit(): bool
    {
        if (empty($this->id)) {
            return false;
        }

        return BandwidthCredit::query()
            ->where('user_id', (int) $this->id)
            ->where('remaining_bytes', '>', 0)
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->whereRaw("LOWER(COALESCE(source_type, '')) <> 'first_device_trial'")
            ->exists();
    }

    private function hasActiveTrialPremiumAccess(): bool
    {
        if (empty($this->id)) {
            return false;
        }

        $hasTrialCredit = BandwidthCredit::query()
            ->where('user_id', (int) $this->id)
            ->where('remaining_bytes', '>', 0)
            ->whereRaw("LOWER(COALESCE(source_type, '')) = 'first_device_trial'")
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->exists();
        if ($hasTrialCredit) {
            return true;
        }

        // Check legacy is_trial_done trial
        if (
            isset($this->is_trial_done)
            && (int) $this->is_trial_done < 2
            && !empty($this->plan_expire_date)
        ) {
            try {
                if (Carbon::parse($this->plan_expire_date)->endOfDay()->isFuture()) {
                    return true;
                }
            } catch (\Throwable) {}
        }

        $subscriptionPlan = trim((string) ($this->subscription_plan_code ?? ''));
        if (!$this->isTrialPlanCode($subscriptionPlan) || empty($this->plan_expire_date)) {
            return false;
        }

        try {
            return Carbon::parse($this->plan_expire_date)->endOfDay()->isFuture();
        } catch (\Throwable) {
            return false;
        }
    }

    public function premiumAccessSnapshot(float $minimum = 49.90, int $months = 12, ?int $requiredReferralSales = null): array
    {
        $requiredReferralSales = max(1, (int) ($requiredReferralSales ?? config('referrals.premium_unlock_sales', 3)));
        $supportTotal = array_key_exists('support_total_12m', $this->attributes)
            ? (float) ($this->attributes['support_total_12m'] ?? 0)
            : $this->totalDonationsLastMonths($months);
        $referralSales = array_key_exists('referral_premium_sales_count', $this->attributes)
            ? (int) ($this->attributes['referral_premium_sales_count'] ?? 0)
            : Donation::query()
                ->where('referral_user_id', $this->id)
                ->where('status', 'approved')
                ->whereNotNull('paid_at')
                ->count();
        $hasActiveCredit = array_key_exists('has_active_credit', $this->attributes)
            ? (bool) ($this->attributes['has_active_credit'] ?? false)
            : $this->hasActiveNonTrialBandwidthCredit();

        if ($this->isSuperAdmin()) {
            return [
                'key' => 'super_admin',
                'is_premium' => true,
                'label' => 'Super Admin',
                'detail' => 'Acesso administrativo total',
                'badge_class' => 'bg-danger',
            ];
        }

        if ($hasActiveCredit) {
            return [
                'key' => 'premium_bonus',
                'is_premium' => true,
                'label' => 'Premium bônus',
                'detail' => 'Crédito de banda ativo',
                'badge_class' => 'bg-primary',
            ];
        }

        if ((bool) ($this->premium_grant_lifetime ?? false)) {
            return [
                'key' => 'premium_vitalicio',
                'is_premium' => true,
                'label' => 'Premium vitalício',
                'detail' => 'Grant manual permanente',
                'badge_class' => 'bg-warning text-dark',
            ];
        }

        if ($this->hasManualPremiumAccess()) {
            $from = !empty($this->premium_granted_from) ? Carbon::parse($this->premium_granted_from)->format('d/m/Y') : null;
            $until = !empty($this->premium_granted_until) ? Carbon::parse($this->premium_granted_until)->format('d/m/Y') : null;

            return [
                'key' => 'premium_temporario',
                'is_premium' => true,
                'label' => 'Premium temporário',
                'detail' => $from && $until
                    ? "Manual de {$from} até {$until}"
                    : ($until ? "Manual até {$until}" : 'Grant manual ativo'),
                'badge_class' => 'bg-warning text-dark',
            ];
        }

        if ($this->hasActiveSubscriptionPremiumAccess()) {
            $planCode = strtoupper(trim((string) ($this->subscription_plan_code ?? '')));
            $until = Carbon::parse($this->plan_expire_date)->format('d/m/Y');

            return [
                'key' => 'premium_assinatura',
                'is_premium' => true,
                'label' => 'Premium assinatura',
                'detail' => trim("{$planCode} até {$until}"),
                'badge_class' => 'bg-success',
            ];
        }

        if ($referralSales >= $requiredReferralSales) {
            return [
                'key' => 'premium_indicacao',
                'is_premium' => true,
                'label' => 'Premium por indicação',
                'detail' => $referralSales . ' vendas aprovadas',
                'badge_class' => 'bg-info text-dark',
            ];
        }

        if ($supportTotal >= $minimum) {
            return [
                'key' => 'premium_apoio',
                'is_premium' => true,
                'label' => 'Premium por apoio',
                'detail' => number_format($supportTotal, 2, ',', '.') . ' coins em 12 meses',
                'badge_class' => 'bg-success',
            ];
        }

        return [
            'key' => 'padrao',
            'is_premium' => false,
            'label' => 'Padrão',
            'detail' => $this->normalized_type !== UserProfileBadgeService::TYPE_PADRAO
                ? 'Tipo cadastrado: ' . $this->type_label
                : 'Sem premium ativo',
            'badge_class' => 'bg-secondary',
        ];
    }

    public function totalDonationsLastMonths(int $months = 12): float
    {
        $since = Carbon::now()->subMonths($months);

        return (float)$this->donations()
            ->where('status', 'approved')
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $since)
            ->sum('amount');
    }

    public function annualSupportStatusSnapshot(float $minimum = 49.90, int $months = 12): array
    {
        $cacheKey = sprintf(
            'user:%d:supporter_progress:%d:%d',
            (int) $this->id,
            (int) round($minimum * 100),
            $months
        );

        return Cache::remember($cacheKey, now()->addHours(12), function () use ($minimum, $months) {
            $supportTotal = $this->totalDonationsLastMonths($months);

            // This snapshot feeds multiple UI areas; it must reflect any active premium path,
            // not only donation-threshold unlock, to avoid false "missing donations" prompts.
            if ($this->isSuperAdmin()) {
                return [
                    'minimum' => round($minimum, 2),
                    'support_total' => round($supportTotal, 2),
                    'remaining' => 0.0,
                    'qualified_at' => null,
                    'valid_until' => null,
                    'is_active' => true,
                ];
            }

            if ($this->hasActiveNonTrialBandwidthCredit()) {
                return [
                    'minimum' => round($minimum, 2),
                    'support_total' => round($supportTotal, 2),
                    'remaining' => 0.0,
                    'qualified_at' => null,
                    'valid_until' => null,
                    'is_active' => true,
                ];
            }

            if ((bool) ($this->premium_grant_lifetime ?? false)) {
                return [
                    'minimum' => round($minimum, 2),
                    'support_total' => round($supportTotal, 2),
                    'remaining' => 0.0,
                    'qualified_at' => null,
                    'valid_until' => null,
                    'is_active' => true,
                ];
            }

            if ($this->hasManualPremiumAccess()) {
                $manualUntil = null;
                if (!empty($this->premium_granted_until)) {
                    try {
                        $manualUntil = Carbon::parse($this->premium_granted_until)->endOfDay();
                    } catch (\Throwable) {
                        $manualUntil = null;
                    }
                }

                return [
                    'minimum' => round($minimum, 2),
                    'support_total' => round($supportTotal, 2),
                    'remaining' => 0.0,
                    'qualified_at' => null,
                    'valid_until' => $manualUntil,
                    'is_active' => true,
                ];
            }

            if ($this->hasActiveSubscriptionPremiumAccess()) {
                $subscriptionUntil = null;
                if (!empty($this->plan_expire_date)) {
                    try {
                        $subscriptionUntil = Carbon::parse($this->plan_expire_date)->endOfDay();
                    } catch (\Throwable) {
                        $subscriptionUntil = null;
                    }
                }

                return [
                    'minimum' => round($minimum, 2),
                    'support_total' => round($supportTotal, 2),
                    'remaining' => 0.0,
                    'qualified_at' => null,
                    'valid_until' => $subscriptionUntil,
                    'is_active' => true,
                ];
            }

            if ($this->hasReferralPremiumAccess()) {
                return [
                    'minimum' => round($minimum, 2),
                    'support_total' => round($supportTotal, 2),
                    'remaining' => 0.0,
                    'qualified_at' => null,
                    'valid_until' => null,
                    'is_active' => true,
                ];
            }

            $donations = $this->donations()
                ->where('status', 'approved')
                ->whereNotNull('paid_at')
                ->orderBy('paid_at')
                ->get(['amount', 'paid_at']);

            $rollingWindow = [];
            $rollingTotal = 0.0;
            $qualifiedAt = null;

            foreach ($donations as $donation) {
                $paidAt = Carbon::parse($donation->paid_at);
                $windowStart = $paidAt->copy()->subMonths($months);

                while (!empty($rollingWindow) && $rollingWindow[0]['paid_at']->lt($windowStart)) {
                    $expired = array_shift($rollingWindow);
                    $rollingTotal -= (float) ($expired['amount'] ?? 0);
                }

                $before = $rollingTotal;
                $amount = (float) ($donation->amount ?? 0);
                $rollingWindow[] = [
                    'paid_at' => $paidAt,
                    'amount' => $amount,
                ];
                $rollingTotal += $amount;

                if ($before < $minimum && $rollingTotal >= $minimum) {
                    $qualifiedAt = $paidAt->copy();
                }
            }

            $validUntil = $qualifiedAt?->copy()->addMonths($months);

            return [
                'minimum' => round($minimum, 2),
                'support_total' => round($supportTotal, 2),
                'remaining' => round(max(0, $minimum - $supportTotal), 2),
                'qualified_at' => $qualifiedAt,
                'valid_until' => $validUntil,
                'is_active' => $validUntil?->isFuture() ?? false,
            ];
        });
    }

    public function supporterValidUntil(int $months = 12): ?Carbon
    {
        $cacheKey = "user:{$this->id}:supporter_until";

        return Cache::remember($cacheKey, now()->addHours(12), function () use ($months) {
            $snapshot = $this->annualSupportStatusSnapshot(49.90, $months);

            return $snapshot['valid_until'] ?? null;
        });
    }

    public function hasActiveSupporterStatus(): bool
    {
        $until = $this->supporterValidUntil();
        return $until && $until->isFuture();
    }

    public function hasActiveBandwidthCredit(): bool
    {
        if (empty($this->id)) {
            return false;
        }

        return app(BandwidthQuotaService::class)->hasActiveCredit((int) $this->id);
    }

    public function shouldShowPremiumLibraryOnConsole(): bool
    {
        if ($this->show_premium_library_on_console === null) {
            return true;
        }

        return (bool)$this->show_premium_library_on_console;
    }

    /**
     * O catálogo do console deixou de ser perk de assinatura.
     *
     * A trava existia porque a distribuição era nossa (B2) e cada download custava
     * banda. Com torrent os bytes vão direto do swarm para o console, então não há
     * mais custo por download para racionar. Premium hoje vale por serviço online e
     * save nativo, que têm gate próprio — ver `hasReachedAnnualSupport()` em
     * OlscSaveController e o /api/hb/online-access.
     *
     * O toggle do usuário (`shouldShowPremiumLibraryOnConsole`) continua valendo:
     * é preferência de exibição, não cobrança.
     */
    public function canAccessPremiumLibraryOnConsole(): bool
    {
        return true;
    }

    public function isPremiumLibraryActiveOnConsole(): bool
    {
        return $this->canAccessPremiumLibraryOnConsole()
            && $this->shouldShowPremiumLibraryOnConsole();
    }

    public function setPremiumLibraryOnConsole(bool $enabled): bool
    {
        $this->show_premium_library_on_console = $enabled;
        $this->save();

        return $this->show_premium_library_on_console;
    }

    public function referredBy()
    {
        return $this->belongsTo(self::class, 'referred_by_user_id');
    }

    public function referrals()
    {
        return $this->hasMany(self::class, 'referred_by_user_id');
    }

    public function hasManualPremiumAccess(): bool
    {
        if ((bool)($this->premium_grant_lifetime ?? false)) {
            return true;
        }

        $hasFrom = !empty($this->premium_granted_from);
        $hasUntil = !empty($this->premium_granted_until);

        if (!$hasFrom && !$hasUntil) {
            return false;
        }

        if ($hasFrom) {
            try {
                if (Carbon::parse($this->premium_granted_from)->startOfDay()->isFuture()) {
                    return false;
                }
            } catch (\Throwable) {
                return false;
            }
        }

        if ($hasUntil) {
            try {
                return Carbon::parse($this->premium_granted_until)->endOfDay()->isFuture();
            } catch (\Throwable) {
                return false;
            }
        }

        // Active manual grant (from in the past, no until date set)
        return true;
    }

    public function hasReferralPremiumAccess(): bool
    {
        if (!(bool)config('referrals.enabled', true)) {
            return false;
        }

        $requiredSales = max(1, (int)config('referrals.premium_unlock_sales', 3));
        $sales = Donation::query()
            ->where('referral_user_id', $this->id)
            ->where('status', 'approved')
            ->whereNotNull('paid_at')
            ->count();

        return $sales >= $requiredSales;
    }

    public static function generateUniqueReferralCode(): string
    {
        $prefix = strtoupper(trim((string)config('referrals.code_prefix', 'NP')));
        $prefix = preg_replace('/[^A-Z0-9]/', '', $prefix) ?: 'NP';

        do {
            $code = $prefix . strtoupper(Str::random(8));
        } while (self::query()->where('referral_code', $code)->exists());

        return $code;
    }
}
