<?php

namespace Tests\Feature;

use App\Jobs\SendDiscordDonationWebhookJob;
use App\Models\Donation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class DonationAutomationTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_paid_donation_queues_discord_notification_once(): void
    {
        Queue::fake();

        $user = $this->makeUser();

        $donation = Donation::query()->create([
            'user_id' => $user->id,
            'amount' => 10,
            'currency' => 'BRL',
            'status' => 'approved',
            'product_type' => 'donation',
            'provider' => 'mercadopago',
            'transaction_id' => 'mp-test-discord-queue',
            'paid_at' => now(),
        ]);

        Queue::assertPushed(SendDiscordDonationWebhookJob::class, 1);
        Queue::assertPushed(SendDiscordDonationWebhookJob::class, function ($job) use ($donation) {
            return (int) $job->donationId === (int) $donation->id;
        });

        $this->assertNotNull($donation->fresh()->discord_notification_queued_at);

        $donation->fresh()->save();

        Queue::assertPushed(SendDiscordDonationWebhookJob::class, 1);
    }

    public function test_discord_donation_job_marks_notification_as_sent(): void
    {
        Http::fake([
            'discord.test/*' => Http::response('', 204),
        ]);

        config()->set('services.discord.donation_channel_id', '');
        config()->set('services.discord.webhook_donations', 'https://discord.test/webhook');

        $user = $this->makeUser(['email' => 'discord-sent@example.com']);

        $donation = Donation::withoutEvents(function () use ($user) {
            return Donation::query()->create([
                'user_id' => $user->id,
                'amount' => 10,
                'currency' => 'BRL',
                'status' => 'approved',
                'product_type' => 'donation',
                'provider' => 'mercadopago',
                'transaction_id' => 'mp-test-discord-sent',
                'paid_at' => now(),
            ]);
        });

        app()->call([new SendDiscordDonationWebhookJob((int) $donation->id), 'handle']);

        Http::assertSentCount(1);
        $this->assertNotNull($donation->fresh()->discord_notification_sent_at);
        $this->assertNull($donation->fresh()->discord_notification_error);
    }

    private function makeUser(array $overrides = []): User
    {
        static $sequence = 1;

        $user = User::query()->create(array_merge([
            'username' => 'donation_auto_' . $sequence,
            'name' => 'Donation Auto ' . $sequence,
            'email' => 'donation-auto-' . $sequence . '@example.com',
            'password' => bcrypt('secret'),
            'email_verified_at' => now(),
            'type' => 'padrao',
            'lang' => 'pt',
            'remember_token' => Str::random(10),
        ], $overrides));

        $sequence++;

        return $user;
    }
}
