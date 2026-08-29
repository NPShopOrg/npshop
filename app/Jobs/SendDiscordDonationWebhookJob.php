<?php

namespace App\Jobs;

use App\Models\Donation;
use App\Services\DiscordService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendDiscordDonationWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 10;

    public function __construct(public int $donationId) {}

    public function handle(DiscordService $discord): void
    {
        $donation = Donation::with('user')->find($this->donationId);
        if (!$donation || strtolower((string) $donation->status) !== 'approved') {
            return;
        }

        if (!is_null($donation->discord_notification_sent_at)) {
            return;
        }

        $embed = $this->buildEmbed($donation);
        $sent = false;

        // Canal via bot (preferencial)
        $channelId = trim((string) config('services.discord.donation_channel_id', ''));
        if ($channelId !== '' && $discord->isConfigured()) {
            $discord->sendChannelMessage($channelId, ['embeds' => [$embed]]);
            $sent = true;
        }

        // Fallback: webhook legado
        $webhook = trim((string) config('services.discord.webhook_donations', ''));
        if (!$sent && $webhook === '') {
            $this->markFailed($donation, 'Discord donation target is not configured.');
            return;
        }

        if (!$sent) {
            $response = Http::timeout(5)->retry(2, 1000)->post($webhook, [
                'embeds'           => [$embed],
                'allowed_mentions' => ['parse' => []],
            ]);

            if (!$response->successful()) {
                throw new \Exception('Discord donation webhook failed: ' . $response->status());
            }
        }

        $donation->forceFill([
            'discord_notification_sent_at' => now(),
            'discord_notification_error' => null,
        ])->saveQuietly();
    }

    public function failed(Throwable $exception): void
    {
        $donation = Donation::find($this->donationId);
        if ($donation) {
            $this->markFailed($donation, $exception->getMessage());
        }
    }

    private function markFailed(Donation $donation, string $message): void
    {
        $donation->forceFill([
            'discord_notification_queued_at' => null,
            'discord_notification_error' => mb_substr($message, 0, 2000),
        ])->saveQuietly();
    }

    private function buildEmbed(Donation $donation): array
    {
        $user        = $donation->user;
        $userName    = $user?->name ?? 'Anônimo';
        $amount      = number_format((float) ($donation->amount ?? 0), 2, ',', '.');
        $isPremium   = $user?->hasReachedAnnualSupport() ?? false;
        $discordMention = $user && !empty($user->discord_id) ? "<@{$user->discord_id}>" : null;

        $description = $discordMention
            ? "{$discordMention} ({$userName}) apoiou a NPShop!"
            : "**{$userName}** apoiou a NPShop!";

        $fields = [
            ['name' => '💰 Valor',  'value' => "R$ {$amount}", 'inline' => true],
            ['name' => '👤 Usuário', 'value' => $user ? "#{$user->id} {$userName}" : $userName, 'inline' => true],
        ];

        if ($isPremium) {
            $fields[] = ['name' => '⭐ Status', 'value' => 'Premium ativo', 'inline' => true];
        }

        $method = match (strtolower((string) ($donation->payment_method ?? ''))) {
            'credit_card', 'cartao'  => '💳 Cartão',
            'pix'                    => 'PIX',
            'boleto'                 => '🎫 Boleto',
            default                  => ucfirst((string) ($donation->payment_method ?? 'Outro')),
        };

        if ($method !== '') {
            $fields[] = ['name' => '💳 Método', 'value' => $method, 'inline' => true];
        }

        return [
            'title'       => '❤️ Nova doação recebida!',
            'description' => $description,
            'color'       => 0xE91E63,
            'fields'      => $fields,
            'footer'      => ['text' => 'NPShop • Apoio à plataforma'],
            'timestamp'   => now()->toIso8601String(),
        ];
    }
}
