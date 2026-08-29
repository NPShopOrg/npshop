<?php

namespace App\Services;

use App\Models\Donation;
use App\Models\User;
use App\Jobs\SyncDiscordRolesJob;
use App\Services\Billing\ReferralBenefitService;
use App\Services\Billing\SubscriptionBenefitService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class DonationReconciliationService
{
    public function __construct(
        private readonly SubscriptionBenefitService $subscriptionBenefitService,
        private readonly ReferralBenefitService $referralBenefitService,
        private readonly DonationThankYouService $donationThankYouService,
        private readonly UserProfileBadgeService $userProfileBadgeService,
    ) {
    }

    public function reconcileConfirmedDonation(Donation $donation, ?int $resolvedUserId = null): Donation
    {
        $donation = Donation::query()->findOrFail($donation->id);

        $currentUserId = (int) ($donation->user_id ?? 0);
        $currentUserExists = $currentUserId > 0 && User::query()->whereKey($currentUserId)->exists();
        $needsSave = false;

        if ($resolvedUserId && User::query()->whereKey($resolvedUserId)->exists() && $currentUserId !== $resolvedUserId) {
            $donation->user_id = $resolvedUserId;
            $needsSave = true;
        }

        if (strtolower((string) $donation->status) === 'approved' && $donation->paid_at === null) {
            $donation->paid_at = now();
            $needsSave = true;
        }

        if ($needsSave) {
            $donation->save();
            $donation->refresh();
        }

        $this->refreshDonationCachesAndBadges($donation);

        if (strtolower((string) $donation->status) === 'approved' && $donation->paid_at !== null) {
            $this->subscriptionBenefitService->applyApprovedDonation($donation);
            $this->referralBenefitService->applyCommissionIfNeeded($donation);
            $this->donationThankYouService->sendIfNeeded($donation->fresh());
            $donation->fresh()?->queueDiscordNotificationIfNeeded();
        }

        $this->ensureBandwidthQuotaForUsers([
            (int) ($donation->user_id ?? 0),
            (int) ($donation->referral_user_id ?? 0),
        ]);

        $this->dispatchDiscordRoleSync([
            (int) ($donation->user_id ?? 0),
            (int) ($donation->referral_user_id ?? 0),
        ]);

        return $donation->fresh();
    }

    private function refreshDonationCachesAndBadges(Donation $donation): void
    {
        foreach ([(int) ($donation->user_id ?? 0), (int) ($donation->referral_user_id ?? 0)] as $userId) {
            if ($userId <= 0) {
                continue;
            }

            Cache::forget("user:{$userId}:supporter_until");
            Cache::forget("user:{$userId}:supporter_status");

            $user = User::query()->find($userId);
            if ($user) {
                $this->userProfileBadgeService->sync($user);
            }
        }
    }

    private function ensureBandwidthQuotaForUsers(array $userIds): void
    {
        foreach (collect($userIds)->filter(fn ($id) => (int) $id > 0)->unique()->values() as $userId) {
            try {
                Artisan::call('bandwidth:ensure', [
                    '--user' => (int) $userId,
                    '--allow-downgrade' => true,
                ]);
            } catch (\Throwable $e) {
                Log::error('Failed to run bandwidth ensure after manual donation reconciliation', [
                    'user_id' => (int) $userId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function dispatchDiscordRoleSync(array $userIds): void
    {
        foreach (collect($userIds)->filter(fn ($id) => (int) $id > 0)->unique()->values() as $userId) {
            $user = User::query()->find($userId);
            if ($user && trim((string) data_get($user, 'discord_id')) !== '') {
                SyncDiscordRolesJob::dispatch((int) $userId);
            }
        }
    }
}
