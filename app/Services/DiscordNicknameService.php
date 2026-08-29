<?php

namespace App\Services;

use App\Models\User;

/**
 * Resolve o nickname do usuário no Discord baseado no status e badge principal.
 *
 * Formato: "[emoji] NomeLimpo"
 * Ex: "[⭐] Arthur", "[🏅] Arthur", "[🧪] Arthur"
 */
class DiscordNicknameService
{
    /**
     * Mapeamento badge slug → emoji para prefixo no nickname.
     */
    private const BADGE_EMOJIS = [
        'supporter'        => '❤️',
        'doador_12m'       => '💎',
        'community_legend' => '🏆',
        'community_pro'    => '🌟',
        'library_curator'  => '📚',
        'save_guardian'    => '🛡️',
        'social_voice'     => '📢',
        'people_choice'    => '👑',
        'device_master'    => '🎮',
        'veteran'          => '⚔️',
        'discord_membro'   => '🎮',
    ];

    /**
     * Resolve o nickname final para exibir no Discord.
     * Retorna null se nenhum prefixo aplicável (não alterar nick).
     */
    public function resolve(User $user): ?string
    {
        if (!config('services.discord.nickname_sync_enabled', false)) {
            return null;
        }

        $prefix    = $this->resolvePrefix($user);
        $idSuffix  = ' [#' . $user->id . ']';
        $prefixPart = $prefix !== null ? "[{$prefix}] " : '';

        // Calcula o espaço disponível para o nome base
        $maxNameLen = 32 - mb_strlen($prefixPart) - mb_strlen($idSuffix);
        $baseName   = $this->resolveBaseName($user, max(1, $maxNameLen));

        return mb_substr($prefixPart . $baseName . $idSuffix, 0, 32);
    }

    /**
     * Remove qualquer prefixo existente no formato [X] do nome,
     * retornando o nome "limpo" do usuário.
     */
    public function stripPrefix(string $name): string
    {
        // Remove padrões como "[⭐] ", "[🏆] ", etc.
        $cleaned = preg_replace('/^\[.{1,4}\]\s*/', '', $name);

        return trim((string) $cleaned);
    }

    private function resolvePrefix(User $user): ?string
    {
        // Prioridade 1: Premium
        if ($user->hasReachedAnnualSupport()) {
            return '⭐';
        }

        // Prioridade 2: Badge principal do usuário
        $primaryBadge = $user->primaryBadge;
        if ($primaryBadge && isset(self::BADGE_EMOJIS[$primaryBadge->slug])) {
            return self::BADGE_EMOJIS[$primaryBadge->slug];
        }

        // Prioridade 3: Primeira badge disponível (pela prioridade mais alta)
        $firstBadge = $user->badges()
            ->where('badges.is_active', true)
            ->orderByDesc('badges.priority')
            ->first();

        if ($firstBadge && isset(self::BADGE_EMOJIS[$firstBadge->slug])) {
            return self::BADGE_EMOJIS[$firstBadge->slug];
        }

        // Prioridade 4: Beta tester
        if ((bool) data_get($user, 'is_beta', false)) {
            return '🧪';
        }

        // Sem prefixo aplicável
        return null;
    }

    private function resolveBaseName(User $user, int $maxLength = 26): string
    {
        $name = trim((string) ($user->name ?? ''));
        if ($name === '') {
            $name = trim((string) ($user->username ?? 'User'));
        }

        $name = $this->stripPrefix($name);

        return mb_substr($name, 0, $maxLength);
    }
}
