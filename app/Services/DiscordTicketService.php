<?php

namespace App\Services;

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class DiscordTicketService
{
    private const CHANNEL_TYPE_TEXT  = 0;
    private const CHANNEL_TYPE_FORUM = 15;
    private const CHANNEL_CACHE_TTL  = 3600;

    public function __construct(private DiscordService $discord) {}

    // ─── Public API ───────────────────────────────────────────────────────────

    public function isConfigured(): bool
    {
        $channelId = trim((string) config('services.discord.support_channel_id', ''));
        return $this->discord->isConfigured() && $channelId !== '';
    }

    public function createThread(SupportTicket $ticket): void
    {
        if (!$this->isConfigured() || !empty($ticket->discord_thread_id)) {
            return;
        }

        $channelId   = $this->supportChannelId();
        $channelMeta = $this->fetchChannelMeta($channelId);

        $threadId = $channelMeta['type'] === self::CHANNEL_TYPE_FORUM
            ? $this->createForumPost($ticket, $channelId, $channelMeta)
            : $this->createTextChannelThread($ticket, $channelId);

        if ($threadId === null) {
            return;
        }

        $ticket->discord_thread_id = $threadId;
        $ticket->save();

        $firstMessage = $ticket->messages()->with('user')->orderBy('id')->first();
        if ($firstMessage) {
            $this->sendMessageToThread($ticket, $firstMessage);
        }

        Log::info('DiscordTicketService: thread created', [
            'ticket'       => $ticket->ticket_number,
            'thread_id'    => $threadId,
            'channel_type' => $channelMeta['type'],
        ]);
    }

    public function sendMessageToThread(SupportTicket $ticket, SupportTicketMessage $message): void
    {
        $threadId = trim((string) ($ticket->discord_thread_id ?? ''));
        if ($threadId === '' || !$this->isConfigured()) {
            return;
        }

        $author  = $message->user;
        $isAdmin = (bool) $message->is_admin;
        $color   = $isAdmin ? 0x6366F1 : 0x3B82F6;

        $embed = [
            'description' => mb_substr(trim($message->body), 0, 2048),
            'color'       => $color,
            'author'      => ['name' => $isAdmin ? '🛠️ Suporte NPShop' : ('👤 ' . ($author?->name ?? 'Usuário'))],
            'footer'      => ['text' => $ticket->ticket_number],
            'timestamp'   => ($message->created_at ?? now())->toIso8601String(),
        ];

        if (!empty($message->attachment['url'])) {
            $embed['image'] = ['url' => $message->attachment['url']];
        }

        $this->discord->sendThreadMessage($threadId, ['embeds' => [$embed]]);
    }

    public function notifyStatusChange(SupportTicket $ticket): void
    {
        $threadId = trim((string) ($ticket->discord_thread_id ?? ''));
        if ($threadId === '' || !$this->isConfigured()) {
            return;
        }

        $emoji = match ($ticket->status) {
            SupportTicket::STATUS_RESOLVED        => '✅',
            SupportTicket::STATUS_CLOSED          => '🔒',
            SupportTicket::STATUS_PENDING_USER    => '⏳',
            SupportTicket::STATUS_PENDING_SUPPORT => '📬',
            default                               => 'ℹ️',
        };

        $this->discord->sendThreadMessage($threadId, [
            'content' => "{$emoji} Status alterado para **{$ticket->statusLabel()}**",
        ]);

        $channelId   = $this->supportChannelId();
        $channelMeta = $this->fetchChannelMeta($channelId);

        if ($channelMeta['type'] === self::CHANNEL_TYPE_FORUM) {
            $tagId = $this->resolveStatusTagId($ticket->status, $channelMeta['tags']);
            if ($tagId !== null) {
                $this->discord->updateThreadTags($threadId, [$tagId]);
            }

            if (in_array($ticket->status, [SupportTicket::STATUS_RESOLVED, SupportTicket::STATUS_CLOSED], true)) {
                $this->discord->archiveThread($threadId, archived: true);
            }
        }
    }

    // ─── Private: channel meta ────────────────────────────────────────────────

    private function supportChannelId(): string
    {
        return trim((string) config('services.discord.support_channel_id', ''));
    }

    private function fetchChannelMeta(string $channelId): array
    {
        return Cache::remember("discord_channel_meta:{$channelId}", self::CHANNEL_CACHE_TTL, function () use ($channelId) {
            $channel = $this->discord->fetchChannel($channelId);
            $type    = (int) ($channel['type'] ?? self::CHANNEL_TYPE_TEXT);
            $tags    = [];

            if ($type === self::CHANNEL_TYPE_FORUM && !empty($channel['available_tags'])) {
                foreach ($channel['available_tags'] as $tag) {
                    $key        = strtolower(trim((string) ($tag['name'] ?? '')));
                    $tags[$key] = (string) ($tag['id'] ?? '');
                }
            }

            return ['type' => $type, 'tags' => $tags];
        });
    }

    // ─── Private: creation strategies ────────────────────────────────────────

    private function createForumPost(SupportTicket $ticket, string $channelId, array $channelMeta): ?string
    {
        $embed  = $this->buildTicketEmbed($ticket);
        $tagIds = [];

        $statusTagId = $this->resolveStatusTagId($ticket->status, $channelMeta['tags']);
        if ($statusTagId !== null) {
            $tagIds[] = $statusTagId;
        }

        $priorityTagId = $this->resolveStatusTagId("priority_{$ticket->priority}", $channelMeta['tags']);
        if ($priorityTagId !== null) {
            $tagIds[] = $priorityTagId;
        }

        $name   = "#{$ticket->ticket_number} — " . mb_substr($ticket->subject, 0, 80);
        $thread = $this->discord->createForumThread($channelId, $name, ['embeds' => [$embed]], $tagIds);

        return is_array($thread) && !empty($thread['id']) ? (string) $thread['id'] : null;
    }

    private function createTextChannelThread(SupportTicket $ticket, string $channelId): ?string
    {
        $embed   = $this->buildTicketEmbed($ticket);
        $message = $this->discord->sendChannelMessage($channelId, ['embeds' => [$embed]]);

        if (!$message || empty($message['id'])) {
            Log::warning('DiscordTicketService: failed to send initial message', ['ticket' => $ticket->ticket_number]);
            return null;
        }

        $name   = "#{$ticket->ticket_number} — " . mb_substr($ticket->subject, 0, 80);
        $thread = $this->discord->createThreadFromMessage($channelId, (string) $message['id'], $name);

        return is_array($thread) && !empty($thread['id']) ? (string) $thread['id'] : null;
    }

    // ─── Private: tag resolution ──────────────────────────────────────────────

    private function resolveStatusTagId(string $status, array $availableTags): ?string
    {
        $map = [
            SupportTicket::STATUS_PENDING_SUPPORT => ['aberto', 'open', 'aguardando suporte', 'novo'],
            SupportTicket::STATUS_PENDING_USER    => ['aguardando usuário', 'aguardando usuario', 'em andamento', 'pending'],
            SupportTicket::STATUS_RESOLVED        => ['resolvido', 'resolved', 'done'],
            SupportTicket::STATUS_CLOSED          => ['fechado', 'closed', 'resolvido', 'resolved'],
            'priority_urgent'                     => ['urgente', 'urgent', '🔴'],
            'priority_high'                       => ['alta', 'high', '🟠'],
            'priority_normal'                     => ['normal', '🟡'],
            'priority_low'                        => ['baixa', 'low', '⚪'],
        ];

        foreach ($map[$status] ?? [] as $candidate) {
            if (isset($availableTags[$candidate])) {
                return $availableTags[$candidate];
            }
        }

        return null;
    }

    // ─── Private: embed ───────────────────────────────────────────────────────

    private function buildTicketEmbed(SupportTicket $ticket): array
    {
        $user            = $ticket->user;
        $discordMention  = '';
        if ($user && trim((string) ($user->discord_id ?? '')) !== '') {
            $discordMention = "<@{$user->discord_id}>";
        }

        $priorityEmoji = match ($ticket->priority) {
            'urgent' => '🔴',
            'high'   => '🟠',
            'normal' => '🟡',
            default  => '⚪',
        };

        $fields = [
            ['name' => 'Categoria',  'value' => $ticket->categoryLabel(),                     'inline' => true],
            ['name' => 'Prioridade', 'value' => "{$priorityEmoji} {$ticket->priorityLabel()}", 'inline' => true],
            ['name' => 'Usuário',    'value' => ($user ? "#{$user->id} {$user->name}" : '—'),  'inline' => true],
        ];

        if ($discordMention !== '') {
            $fields[] = ['name' => 'Discord', 'value' => $discordMention, 'inline' => true];
        }

        $fields[] = [
            'name'   => 'Responder via Discord',
            'value'  => "`/ticket responder {$ticket->ticket_number} <mensagem>`",
            'inline' => false,
        ];

        return [
            'title'     => "🎫 {$ticket->ticket_number} — {$ticket->subject}",
            'color'     => 0x6366F1,
            'fields'    => $fields,
            'footer'    => ['text' => 'NPShop Support'],
            'timestamp' => ($ticket->created_at ?? now())->toIso8601String(),
        ];
    }
}
