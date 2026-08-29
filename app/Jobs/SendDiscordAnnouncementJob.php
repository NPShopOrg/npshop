<?php

namespace App\Jobs;

use App\Models\Post;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SendDiscordAnnouncementJob implements ShouldQueue
{
    use Dispatchable, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 10;

    public function __construct(public Post $post, public bool $force = false) {}

    public function handle(): void
    {
        $webhook = config('services.discord.webhook_announcements');

        if (!$webhook || !$this->post->title || !$this->post->body) {
            return;
        }

        $previousSentAt = $this->post->discord_sent_at;

        if ($this->force) {
            Post::where('id', $this->post->id)->update(['discord_sent_at' => now()]);
        } else {
            $updated = Post::where('id', $this->post->id)
                ->whereNull('discord_sent_at')
                ->update(['discord_sent_at' => now()]);

            if (!$updated) {
                return;
            }
        }

        $post = Post::query()->with('user')->find($this->post->id);

        if (!$post || !$post->title || !$post->body) {
            return;
        }

        $url = route('posts.show', $post);

        $payload = [
            'username' => 'NPShop',
            'avatar_url' => url('assets/logo.png'),
            'embeds' => [[
                'title' => $post->title,
                'description' => Str::limit(strip_tags($post->body), 200),
                'url' => $url,
                'color' => $post->is_admin_broadcast ? 0x5865F2 : 0xe60012,
                'author' => [
                    'name' => $post->user?->name ?? 'Equipe NPShop',
                ],
                'footer' => [
                    'text' => $post->is_admin_broadcast
                        ? 'Sistema NPShop'
                        : 'Mural NPShop'
                ],
                'timestamp' => now()->toIso8601String(),
            ]],
            'allowed_mentions' => [
                'parse' => []
            ]
        ];

        $response = Http::timeout(5)
            ->retry(3, 1000)
            ->post($webhook, $payload);

        if (!$response->successful()) {
            Post::where('id', $this->post->id)
                ->update(['discord_sent_at' => $this->force ? $previousSentAt : null]);

            throw new \Exception('Discord webhook failed: '.$response->status());
        }
    }
}
