<?php

namespace App\Models;

use App\Jobs\SendDiscordDonationWebhookJob;
use App\Services\Billing\SubscriptionBenefitService;
use App\Services\Billing\ReferralBenefitService;
use App\Services\TinfoilProvisioningService;
use App\Services\UserProfileBadgeService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class Donation extends Model
{
    use HasFactory;

    private const DISCORD_NOTIFICATION_STALE_MINUTES = 30;

    protected static function booted()
    {
        static::saved(function ($donation) {
            if ($donation->user_id) {
                Cache::forget("user:{$donation->user_id}:supporter_until");
                Cache::forget("user:{$donation->user_id}:supporter_status");
                Cache::forget(sprintf('user:%d:supporter_progress:%d:%d', (int) $donation->user_id, 4990, 12));
                $user = User::find($donation->user_id);
                if ($user) {
                    app(UserProfileBadgeService::class)->sync($user);
                }
            }
            if ($donation->referral_user_id) {
                Cache::forget("user:{$donation->referral_user_id}:supporter_until");
                Cache::forget("user:{$donation->referral_user_id}:supporter_status");
                Cache::forget(sprintf('user:%d:supporter_progress:%d:%d', (int) $donation->referral_user_id, 4990, 12));
                $refUser = User::find($donation->referral_user_id);
                if ($refUser) {
                    app(UserProfileBadgeService::class)->sync($refUser);
                }
            }

            if (
                strtolower((string) $donation->status) === 'approved'
                && !is_null($donation->paid_at)
                && is_null($donation->benefits_applied_at)
                && !$donation->wasChanged('benefits_applied_at')
            ) {
                try {
                    app(SubscriptionBenefitService::class)->applyApprovedDonation($donation);
                } catch (\Throwable $e) {
                    Log::error('Failed to apply subscription benefits', [
                        'donation_id' => $donation->id,
                        'transaction_id' => $donation->transaction_id,
                        'error' => $e->getMessage(),
                    ]);
                }

                try {
                    app(ReferralBenefitService::class)->applyCommissionIfNeeded($donation);
                } catch (\Throwable $e) {
                    Log::error('Failed to apply referral commission', [
                        'donation_id' => $donation->id,
                        'transaction_id' => $donation->transaction_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            if (self::isApprovedAndPaid($donation)) {
                $donation->queueDiscordNotificationIfNeeded();
            }

            self::ensureBandwidthQuotaForUsers([
                (int) ($donation->user_id ?? 0),
                (int) ($donation->referral_user_id ?? 0),
            ]);

            if ($donation->user_id) {
                try {
                    app(TinfoilProvisioningService::class)->ensureForUserId((int) $donation->user_id);
                } catch (\Throwable $e) {
                    Log::error('Failed to auto-provision Tinfoil user after donation save', [
                        'donation_id' => $donation->id,
                        'user_id' => (int) $donation->user_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        });

        static::deleted(function ($donation) {
            if ($donation->user_id) {
                Cache::forget("user:{$donation->user_id}:supporter_until");
                Cache::forget("user:{$donation->user_id}:supporter_status");
                Cache::forget(sprintf('user:%d:supporter_progress:%d:%d', (int) $donation->user_id, 4990, 12));
                $user = User::find($donation->user_id);
                if ($user) {
                    app(UserProfileBadgeService::class)->sync($user);
                }
            }
            if ($donation->referral_user_id) {
                Cache::forget("user:{$donation->referral_user_id}:supporter_until");
                Cache::forget("user:{$donation->referral_user_id}:supporter_status");
                Cache::forget(sprintf('user:%d:supporter_progress:%d:%d', (int) $donation->referral_user_id, 4990, 12));
                $refUser = User::find($donation->referral_user_id);
                if ($refUser) {
                    app(UserProfileBadgeService::class)->sync($refUser);
                }
            }

            self::ensureBandwidthQuotaForUsers([
                (int) ($donation->user_id ?? 0),
                (int) ($donation->referral_user_id ?? 0),
            ]);
        });
    }

    private static function isApprovedAndPaid(self $donation): bool
    {
        return strtolower((string) $donation->status) === 'approved'
            && !is_null($donation->paid_at);
    }

    public function queueDiscordNotificationIfNeeded(bool $retryErrors = false): bool
    {
        if (!self::isApprovedAndPaid($this)) {
            return false;
        }

        if (!is_null($this->discord_notification_sent_at)) {
            return false;
        }

        $staleQueuedAt = now()->subMinutes(self::DISCORD_NOTIFICATION_STALE_MINUTES);
        $hasFreshQueuedMarker = !is_null($this->discord_notification_queued_at)
            && $this->discord_notification_queued_at->greaterThanOrEqualTo($staleQueuedAt);

        if (!$retryErrors && $hasFreshQueuedMarker) {
            return false;
        }

        if (!$retryErrors && trim((string) ($this->discord_notification_error ?? '')) !== '') {
            return false;
        }

        try {
            $queuedAt = now();

            $query = self::query()
                ->whereKey($this->getKey())
                ->whereRaw('LOWER(status) = ?', ['approved'])
                ->whereNotNull('paid_at')
                ->whereNull('discord_notification_sent_at');

            if (!$retryErrors) {
                $query->where(function ($query) use ($staleQueuedAt) {
                    $query->whereNull('discord_notification_queued_at')
                        ->orWhere('discord_notification_queued_at', '<', $staleQueuedAt);
                })
                    ->where(function ($query) {
                        $query->whereNull('discord_notification_error')
                            ->orWhere('discord_notification_error', '');
                    });
            }

            $updated = $query->update([
                'discord_notification_queued_at' => $queuedAt,
                'discord_notification_error' => null,
                'updated_at' => now(),
            ]);

            if ($updated !== 1) {
                $this->refresh();

                return false;
            }

            $this->forceFill([
                'discord_notification_queued_at' => $queuedAt,
                'discord_notification_error' => null,
            ]);

            SendDiscordDonationWebhookJob::dispatch((int) $this->id)
                ->onQueue('default')
                ->afterCommit();

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to queue Discord donation notification', [
                'donation_id' => $this->id,
                'transaction_id' => $this->transaction_id,
                'error' => $e->getMessage(),
            ]);

            $this->forceFill([
                'discord_notification_queued_at' => null,
                'discord_notification_error' => mb_substr($e->getMessage(), 0, 2000),
            ])->saveQuietly();

            return false;
        }
    }

    private static function ensureBandwidthQuotaForUsers(array $userIds): void
    {
        $ids = collect($userIds)
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->unique()
            ->values();

        foreach ($ids as $id) {
            try {
                Artisan::call('bandwidth:ensure', [
                    '--user' => $id,
                    '--allow-downgrade' => true,
                ]);
            } catch (\Throwable $e) {
                Log::error('Failed to run bandwidth ensure after donation change', [
                    'user_id' => $id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    protected $fillable = [
        'user_id',
        'amount',
        'currency',
        'status',
        'product_type',
        'product_code',
        'product_name',
        'billing_interval',
        'coins_value',
        'country_code',
        'stripe_subscription_id',
        'mp_preapproval_id',
        'renewal_canceled_at',
        'bytes_granted',
        'credits_applied',
        'referral_code_used',
        'referral_user_id',
        'referral_discount_applied',
        'referral_bonus_bytes',
        'referral_commission_amount',
        'referral_commission_credited_at',
        'provider',
        'transaction_id',
        'payer_id',
        'payer_email',
        'payer_name',
        'paid_at',
        'benefits_applied_at',
        'benefits_apply_error',
        'thank_you_sent_at',
        'thank_you_sent_to',
        'thank_you_send_error',
        'discord_notification_queued_at',
        'discord_notification_sent_at',
        'discord_notification_error',
    ];

    protected $casts = [
        'paid_at'                         => 'datetime',
        'benefits_applied_at'             => 'datetime',
        'renewal_canceled_at'             => 'datetime',
        'bytes_granted'                   => 'integer',
        'coins_value'                     => 'decimal:4',
        'credits_applied'                 => 'decimal:2',
        'referral_discount_applied'       => 'decimal:2',
        'referral_bonus_bytes'            => 'integer',
        'referral_commission_amount'      => 'decimal:2',
        'referral_commission_credited_at' => 'datetime',
        'thank_you_sent_at'               => 'datetime',
        'discord_notification_queued_at'  => 'datetime',
        'discord_notification_sent_at'    => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
