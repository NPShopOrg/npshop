<?php

namespace App\Services;

use App\Exceptions\DiscordRateLimitedException;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class DiscordService
{
    private const API_BASE_URL = 'https://discord.com/api/v10';

    /**
     * @var array<string, array<string, mixed>|null>
     */
    private array $memberCache = [];

    public function isConfigured(): bool
    {
        $botToken = trim((string) config('services.discord.bot_token'));
        $guildId = trim((string) config('services.discord.guild_id'));

        return $botToken !== '' && $guildId !== '';
    }

    public function assignRoleToUser(User $user, string $roleId): void
    {
        $roleId = trim($roleId);
        $discordUserId = $this->resolveDiscordUserId($user);

        if (!$this->isConfigured() || $discordUserId === null || $roleId === '') {
            return;
        }

        if ($this->userHasRole($user, $roleId)) {
            return;
        }

        $guildId = (string) config('services.discord.guild_id');

        $response = $this->discordRequest('put', "/guilds/{$guildId}/members/{$discordUserId}/roles/{$roleId}");
        $this->throwIfNotSuccessful($response, 'assign_role', [
            'user_id' => $user->id,
            'discord_id' => $discordUserId,
            'role_id' => $roleId,
        ]);
    }

    public function removeRoleFromUser(User $user, string $roleId): void
    {
        $roleId = trim($roleId);
        $discordUserId = $this->resolveDiscordUserId($user);

        if (!$this->isConfigured() || $discordUserId === null || $roleId === '') {
            return;
        }

        if (!$this->userHasRole($user, $roleId)) {
            return;
        }

        $guildId = (string) config('services.discord.guild_id');

        $response = $this->discordRequest('delete', "/guilds/{$guildId}/members/{$discordUserId}/roles/{$roleId}");
        $this->throwIfNotSuccessful($response, 'remove_role', [
            'user_id' => $user->id,
            'discord_id' => $discordUserId,
            'role_id' => $roleId,
        ]);
    }

    public function userHasRole(User $user, string $roleId): bool
    {
        $roleId = trim($roleId);
        if ($roleId === '') {
            return false;
        }

        $roles = $this->fetchMemberRoleIds($user);

        return in_array($roleId, $roles, true);
    }

    public function isUserInGuild(User $user): bool
    {
        return $this->fetchMember($user) !== null;
    }

    /**
     * @return array<int, string>
     */
    public function fetchMemberRoleIds(User $user): array
    {
        $member = $this->fetchMember($user);
        if (!is_array($member)) {
            return [];
        }

        $roles = data_get($member, 'roles');
        if (!is_array($roles)) {
            return [];
        }

        return array_values(array_unique(array_map('strval', $roles)));
    }

    public function fetchMember(User $user): ?array
    {
        $discordUserId = $this->resolveDiscordUserId($user);
        if (!$this->isConfigured() || $discordUserId === null) {
            return null;
        }

        if (array_key_exists($discordUserId, $this->memberCache)) {
            return $this->memberCache[$discordUserId];
        }

        $guildId = (string) config('services.discord.guild_id');
        $response = $this->discordRequest('get', "/guilds/{$guildId}/members/{$discordUserId}");
        if ($response->status() === 404) {
            $this->memberCache[$discordUserId] = null;
            return null;
        }

        $this->throwIfNotSuccessful($response, 'fetch_member', [
            'user_id' => $user->id,
            'discord_id' => $discordUserId,
        ]);

        $member = $response->json();

        $this->memberCache[$discordUserId] = is_array($member) ? $member : null;

        return $this->memberCache[$discordUserId];
    }

    /**
     * Define o nickname de um membro no servidor Discord.
     * Retorna true se foi alterado, false se não (ex: dono do servidor, sem permissão).
     */
    public function sendChannelMessage(string $channelId, array $payload): ?array
    {
        $channelId = trim($channelId);
        if (!$this->isConfigured() || $channelId === '') {
            return null;
        }

        $response = $this->discordRequestWithBody('post', "/channels/{$channelId}/messages", $payload);
        if ($response->status() === 429) {
            $retryAfter = (int) ceil((float) ($response->json('retry_after') ?? 5));
            throw new DiscordRateLimitedException(max(1, $retryAfter), 'rate limited on sendChannelMessage');
        }
        if (!$response->successful()) {
            Log::error('Discord sendChannelMessage failed', [
                'channel_id' => $channelId,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return null;
        }

        return $response->json();
    }

    public function createThreadFromMessage(string $channelId, string $messageId, string $name): ?array
    {
        $channelId = trim($channelId);
        $messageId = trim($messageId);
        if (!$this->isConfigured() || $channelId === '' || $messageId === '') {
            return null;
        }

        $response = $this->discordRequestWithBody(
            'post',
            "/channels/{$channelId}/messages/{$messageId}/threads",
            ['name' => mb_substr($name, 0, 100), 'auto_archive_duration' => 10080]
        );

        if (!$response->successful()) {
            Log::error('Discord createThreadFromMessage failed', [
                'channel_id' => $channelId,
                'message_id' => $messageId,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return null;
        }

        return $response->json();
    }

    public function sendThreadMessage(string $threadId, array $payload): ?array
    {
        return $this->sendChannelMessage($threadId, $payload);
    }

    /**
     * Retorna dados do canal (incluindo type e available_tags para forum channels).
     * type 15 = GUILD_FORUM
     */
    public function fetchChannel(string $channelId): ?array
    {
        $channelId = trim($channelId);
        if (!$this->isConfigured() || $channelId === '') {
            return null;
        }

        $response = $this->discordRequest('get', "/channels/{$channelId}");
        if (!$response->successful()) {
            return null;
        }

        return $response->json();
    }

    /**
     * Cria um post em um Forum Channel (type 15).
     * Retorna o objeto thread criado.
     */
    public function createForumThread(string $forumChannelId, string $name, array $messagePayload, array $tagIds = []): ?array
    {
        $forumChannelId = trim($forumChannelId);
        if (!$this->isConfigured() || $forumChannelId === '') {
            return null;
        }

        $body = [
            'name' => mb_substr($name, 0, 100),
            'auto_archive_duration' => 10080,
            'message' => $messagePayload,
        ];

        if (!empty($tagIds)) {
            $body['applied_tags'] = array_values(array_slice($tagIds, 0, 5));
        }

        $response = $this->discordRequestWithBody('post', "/channels/{$forumChannelId}/threads", $body);

        if (!$response->successful()) {
            Log::error('Discord createForumThread failed', [
                'channel_id' => $forumChannelId,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return null;
        }

        return $response->json();
    }

    /**
     * Atualiza as tags de um thread (usado para mudar status no forum channel).
     */
    public function updateThreadTags(string $threadId, array $tagIds): bool
    {
        $threadId = trim($threadId);
        if (!$this->isConfigured() || $threadId === '') {
            return false;
        }

        $response = $this->discordRequestWithBody('patch', "/channels/{$threadId}", [
            'applied_tags' => array_values(array_slice($tagIds, 0, 5)),
        ]);

        return $response->successful();
    }

    /**
     * Arquiva ou reabre um thread.
     */
    public function archiveThread(string $threadId, bool $archived = true): bool
    {
        $threadId = trim($threadId);
        if (!$this->isConfigured() || $threadId === '') {
            return false;
        }

        $response = $this->discordRequestWithBody('patch', "/channels/{$threadId}", [
            'archived' => $archived,
            'locked'   => $archived,
        ]);

        return $response->successful();
    }

    public function setMemberNickname(User $user, string $nickname): bool
    {
        $discordUserId = $this->resolveDiscordUserId($user);
        if (!$this->isConfigured() || $discordUserId === null) {
            return false;
        }

        $guildId = (string) config('services.discord.guild_id');

        try {
            $response = $this->discordRequestWithBody(
                'patch',
                "/guilds/{$guildId}/members/{$discordUserId}",
                ['nick' => mb_substr($nickname, 0, 32)]
            );

            // 403 = bot não tem permissão ou é o dono do servidor
            if ($response->status() === 403) {
                return false;
            }

            // 200/204 = sucesso
            return $response->successful();
        } catch (DiscordRateLimitedException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('Failed to set Discord nickname', [
                'user_id'    => $user->id,
                'discord_id' => $discordUserId,
                'nickname'   => $nickname,
                'message'    => $e->getMessage(),
            ]);
            return false;
        }
    }

    private function resolveDiscordUserId(User $user): ?string
    {
        $discordId = trim((string) data_get($user, 'discord_id'));

        return $discordId !== '' ? $discordId : null;
    }

    private function discordRequest(string $method, string $endpoint): Response
    {
        $botToken = (string) config('services.discord.bot_token');

        $request = Http::baseUrl(self::API_BASE_URL)
            ->timeout(12)
            ->acceptJson()
            ->withHeaders([
                'Authorization' => 'Bot ' . $botToken,
            ]);

        return match (strtolower($method)) {
            'put' => $request->put($endpoint),
            'delete' => $request->delete($endpoint),
            default => $request->get($endpoint),
        };
    }

    private function discordRequestWithBody(string $method, string $endpoint, array $body): Response
    {
        $botToken = (string) config('services.discord.bot_token');

        $request = Http::baseUrl(self::API_BASE_URL)
            ->timeout(12)
            ->acceptJson()
            ->asJson()
            ->withHeaders([
                'Authorization' => 'Bot ' . $botToken,
            ]);

        return match (strtolower($method)) {
            'patch' => $request->patch($endpoint, $body),
            'post'  => $request->post($endpoint, $body),
            'put'   => $request->put($endpoint, $body),
            default => $request->get($endpoint),
        };
    }

    private function throwIfNotSuccessful(Response $response, string $operation, array $context = []): void
    {
        if ($response->successful()) {
            return;
        }

        if (in_array($operation, ['assign_role', 'remove_role'], true) && $response->status() === 404) {
            Log::info('Discord API returned 404 for role sync operation; skipping', array_merge($context, [
                'operation' => $operation,
                'status' => 404,
            ]));
            return;
        }

        if ($response->status() === 429) {
            $retryAfter = (int) ceil((float) ($response->json('retry_after') ?? 5));
            if ($retryAfter <= 0) {
                $retryAfter = (int) ($response->header('Retry-After') ?? 5);
            }

            throw new DiscordRateLimitedException(max(1, $retryAfter), 'Discord API rate limited during ' . $operation);
        }

        Log::error('Discord API call failed', array_merge($context, [
            'operation' => $operation,
            'status' => $response->status(),
            'body' => $response->body(),
        ]));

        throw new RuntimeException('Discord API call failed: ' . $operation . ' (' . $response->status() . ')');
    }
}
