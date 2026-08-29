<?php

namespace App\Jobs;

use App\Models\Game;
use App\Models\GameCatalog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;

class SendDiscordGameJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;
    public int $timeout = 10;

    public function __construct(public Game $game)
    {
    }

    public function handle(): void
    {
        $webhook = config('services.discord.webhook_games');

        if (!$webhook) return;

        // 🔒 Lock atômico via catalog
        $updated = GameCatalog::where('titleid', $this->game->titleid)
            ->whereNull('announced_at')
            ->update(['announced_at' => now()]);

        if (!$updated) {
            return; // já foi anunciado por outro worker
        }

        // 🔄 Reload (evita stale)
        $game = Game::find($this->game->id);

        if (!$game || !$game->title) {
            return;
        }

        $payload = [
            'username' => 'NPShop',
            'embeds' => [[
                'title' => '🎮 Novo jogo disponível!',
                'description' => $game->title,
                'color' => 0x57F287,

                'fields' => [
                    [
                        'name' => 'Console',
                        'value' => $game->console ?? 'N/A',
                        'inline' => true,
                    ],
                    [
                        'name' => 'Tamanho',
                        'value' => $this->formatSize((int)$game->fileSize),
                        'inline' => true,
                    ],
                ],

                'footer' => [
                    'text' => 'NPShop Library'
                ],

                'timestamp' => now()->toIso8601String(),
            ]]
        ];

        $response = Http::timeout(5)
            ->retry(3, 1000)
            ->post($webhook, $payload);

        // ❌ falhou → rollback do lock
        if (!$response->successful()) {
            GameCatalog::where('titleid', $this->game->titleid)
                ->update(['announced_at' => null]);

            throw new \Exception('Discord webhook failed: ' . $response->status());
        }
    }

    private function formatSize(int $bytes): string
    {
        if ($bytes <= 0) return 'N/A';

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = floor(log($bytes, 1024));

        return round($bytes / pow(1024, $i), 2) . ' ' . $units[$i];
    }
}
