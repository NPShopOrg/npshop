<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class SendDiscordGameBatchJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(): void
    {
        $webhook = config('services.discord.webhook_games');
        if (!$webhook) return;

        // pega até 10 jogos não enviados
        $games = DB::table('discord_game_batches')
            ->whereNull('sent_at')
            ->orderBy('queued_at')
            ->limit(10)
            ->get();

        if ($games->isEmpty()) return;

        $embeds = [];

        foreach ($games as $game) {
            $embeds[] = [
                'title' => $game->title,
                'description' => "Console: {$game->console}",
                'color' => 0x57F287,
                'footer' => [
                    'text' => $this->formatSize($game->fileSize)
                ],
            ];
        }

        $payload = [
            'username' => 'NPShop',
            'content' => '🎮 **Novos jogos adicionados à biblioteca!**',
            'embeds' => $embeds,
        ];

        $response = Http::timeout(5)
            ->retry(3, 1000)
            ->post($webhook, $payload);

        if (!$response->successful()) {
            throw new \Exception('Discord batch failed');
        }

        // marca como enviados
        DB::table('discord_game_batches')
            ->whereIn('id', $games->pluck('id'))
            ->update(['sent_at' => now()]);
    }

    private function formatSize(?int $bytes): string
    {
        if (!$bytes || $bytes <= 0) return 'N/A';

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = floor(log($bytes, 1024));

        return round($bytes / pow(1024, $i), 2) . ' ' . $units[$i];
    }
}