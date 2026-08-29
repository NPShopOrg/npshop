<?php

namespace App\Console\Commands;

use App\Models\Donation;
use App\Services\Billing\ReferralBenefitService;
use App\Services\Billing\SubscriptionBenefitService;
use App\Services\DonationThankYouService;
use Illuminate\Console\Command;

class ReconcileDonationsCommand extends Command
{
    protected $signature = 'donations:reconcile
        {--limit=200 : Maximum donations to inspect}
        {--since-minutes=120 : Only inspect recently created donations unless --all is used}
        {--all : Inspect all approved paid donations}
        {--retry-discord-errors : Requeue Discord notifications that already have an error}
        {--dry-run : Report what would be reconciled without writing}';

    protected $description = 'Reconcile approved donations so benefits, thank-you mail, and Discord notifications are applied autonomously.';

    public function handle(
        SubscriptionBenefitService $subscriptionBenefitService,
        ReferralBenefitService $referralBenefitService,
        DonationThankYouService $donationThankYouService
    ): int {
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $retryDiscordErrors = (bool) $this->option('retry-discord-errors');
        $dryRun = (bool) $this->option('dry-run');

        $query = Donation::query()
            ->with('user')
            ->where('status', 'approved')
            ->whereNotNull('paid_at')
            ->where(function ($query) use ($retryDiscordErrors) {
                $query->whereNull('benefits_applied_at')
                    ->orWhereNull('thank_you_sent_at')
                    ->orWhere(function ($query) use ($retryDiscordErrors) {
                        $query->whereNull('discord_notification_sent_at');

                        if (!$retryDiscordErrors) {
                            $query->whereNull('discord_notification_error');
                        }
                    });
            })
            ->orderByDesc('id')
            ->limit($limit);

        if (!(bool) $this->option('all')) {
            $minutes = max(1, min(60 * 24 * 30, (int) $this->option('since-minutes')));
            $query->where('created_at', '>=', now()->subMinutes($minutes));
        }

        $stats = [
            'inspected' => 0,
            'benefits' => 0,
            'thank_you' => 0,
            'discord_queued' => 0,
        ];

        $query->get()->each(function (Donation $donation) use (
            &$stats,
            $dryRun,
            $retryDiscordErrors,
            $subscriptionBenefitService,
            $referralBenefitService,
            $donationThankYouService
        ): void {
            $stats['inspected']++;

            if ($dryRun) {
                $this->line(sprintf(
                    '[dry-run] donation_id=%d transaction=%s benefits=%s thank_you=%s discord_sent=%s',
                    (int) $donation->id,
                    (string) $donation->transaction_id,
                    $donation->benefits_applied_at ? 'yes' : 'no',
                    $donation->thank_you_sent_at ? 'yes' : 'no',
                    $donation->discord_notification_sent_at ? 'yes' : 'no'
                ));
                return;
            }

            if (is_null($donation->benefits_applied_at)) {
                $subscriptionBenefitService->applyApprovedDonation($donation->fresh());
                $referralBenefitService->applyCommissionIfNeeded($donation->fresh());
                $stats['benefits']++;
            }

            $fresh = $donation->fresh('user');
            if ($fresh && is_null($fresh->thank_you_sent_at)) {
                if ($donationThankYouService->sendIfNeeded($fresh)) {
                    $stats['thank_you']++;
                }
            }

            $fresh = $donation->fresh();
            if ($fresh && $fresh->queueDiscordNotificationIfNeeded($retryDiscordErrors)) {
                $stats['discord_queued']++;
            }
        });

        $this->info(sprintf(
            'Donation reconcile complete. inspected=%d benefits=%d thank_you=%d discord_queued=%d',
            $stats['inspected'],
            $stats['benefits'],
            $stats['thank_you'],
            $stats['discord_queued']
        ));

        return self::SUCCESS;
    }
}
