<?php

namespace App\Jobs;

use App\Exceptions\DiscordRateLimitedException;
use App\Models\DiscordRoleSyncRule;
use App\Models\User;
use App\Services\DiscordNicknameService;
use App\Services\DiscordRoleSyncService;
use App\Services\DiscordService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sincroniza TODOS os cargos Discord de um usuário conforme regras ativas
 * em `discord_role_sync_rules`. Substitui o antigo SyncDiscordBetaRoleJob
 * que só cobria o cargo beta.
 */
class SyncDiscordRolesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 50;
    public int $timeout = 60;

    public function __construct(
        public int $userId,
        public ?string $discordId = null,
        public ?bool $isBeta = null,
        public ?bool $isPremium = null,
    )
    {
    }

    public function backoff(): array
    {
        return [60, 120, 300, 600, 900];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(6);
    }

    public function handle(
        DiscordService $discordService,
        DiscordRoleSyncService $roleSyncService,
        DiscordNicknameService $nicknameService,
    ): void
    {
        $user = User::withTrashed()->find($this->userId);
        if (!$user) {
            return;
        }

        if (!$discordService->isConfigured()) {
            return;
        }

        $discordId = trim((string) ($this->discordId ?? data_get($user, 'discord_id')));
        if ($discordId === '') {
            return;
        }

        Log::debug('Starting Discord role sync', [
            'user_id' => $user->id,
            'discord_id' => $discordId,
            'is_beta' => $this->isBeta ?? (bool) data_get($user, 'is_beta', false),
            'is_premium' => $this->isPremium ?? $this->resolvePremiumFlag($user),
        ]);

        // Reverse sync primeiro: se o usuário tem cargo beta no Discord,
        // concede is_beta no Laravel ANTES de sincronizar roles (evita que o
        // forward sync remova o cargo por is_beta=false).
        $this->syncDiscordUsername($user, $discordService);
        $this->grantBetaFromDiscordRole($user, $discordService);
        $user = User::withTrashed()->find($this->userId); // recarrega para pegar is_beta atualizado

        $rules = DiscordRoleSyncRule::query()
            ->where('enabled', true)
            ->orderBy('priority')
            ->get();

        if ($rules->isNotEmpty()) {
            $this->syncByRules($user, $discordId, $rules, $discordService, $roleSyncService);
        } else {
            $this->syncByConfigMap($user, $discordService, $discordId);
        }

        $this->syncNickname($user, $discordService, $nicknameService);

        Log::debug('Discord role sync finished', [
            'user_id' => $user->id,
            'discord_id' => $discordId,
        ]);
    }

    private function syncByRules(
        User $user,
        string $discordId,
        \Illuminate\Support\Collection $rules,
        DiscordService $discordService,
        DiscordRoleSyncService $roleSyncService,
    ): void {
        foreach ($rules as $rule) {
            $roleId = $roleSyncService->resolveRoleId($rule);
            if ($roleId === '') {
                continue;
            }

            $shouldHave = $roleSyncService->shouldHaveRole($user, $rule);

            try {
                if ($shouldHave) {
                    $this->addRole($discordService, $user, $roleId, (string) $rule->key);
                } else {
                    $this->removeRole($discordService, $user, $roleId, (string) $rule->key);
                }
            } catch (DiscordRateLimitedException $e) {
                $this->releaseAfterRateLimit($e);
                return;
            } catch (\Throwable $e) {
                Log::error('Failed to sync Discord role by rule', [
                    'user_id' => $user->id,
                    'discord_id' => $discordId,
                    'rule_key' => $rule->key,
                    'role_id' => $roleId,
                    'should_have' => $shouldHave,
                    'message' => $e->getMessage(),
                ]);
            }
        }
    }

    private function syncByConfigMap(User $user, DiscordService $discordService, string $discordId): void
    {
        $roles = (array) config('discord_roles', []);

        $betaRole = trim((string) ($roles['beta'] ?? ''));
        $premiumRole = trim((string) ($roles['premium'] ?? ''));

        $hasBeta = $this->isBeta ?? (bool) data_get($user, 'is_beta', false);
        $hasPremium = $this->isPremium ?? $this->resolvePremiumFlag($user);

        if ($betaRole !== '') {
            try {
                $hasBeta
                    ? $this->addRole($discordService, $user, $betaRole, 'beta')
                    : $this->removeRole($discordService, $user, $betaRole, 'beta');
            } catch (DiscordRateLimitedException $e) {
                $this->releaseAfterRateLimit($e);
                return;
            } catch (\Throwable $e) {
                Log::error('Failed to sync beta role', [
                    'user_id' => $user->id,
                    'discord_id' => $discordId,
                    'role_id' => $betaRole,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        if ($premiumRole !== '') {
            try {
                $hasPremium
                    ? $this->addRole($discordService, $user, $premiumRole, 'premium')
                    : $this->removeRole($discordService, $user, $premiumRole, 'premium');
            } catch (DiscordRateLimitedException $e) {
                $this->releaseAfterRateLimit($e);
                return;
            } catch (\Throwable $e) {
                Log::error('Failed to sync premium role', [
                    'user_id' => $user->id,
                    'discord_id' => $discordId,
                    'role_id' => $premiumRole,
                    'message' => $e->getMessage(),
                ]);
            }
        }
    }

    private function addRole(DiscordService $discordService, User $user, string $roleId, string $intent): void
    {
        Log::debug('Discord role sync add attempt', [
            'user_id' => $user->id,
            'discord_id' => $user->discord_id,
            'role_id' => $roleId,
            'intent' => $intent,
        ]);

        $discordService->assignRoleToUser($user, $roleId);

        Log::debug('Discord role sync add success', [
            'user_id' => $user->id,
            'discord_id' => $user->discord_id,
            'role_id' => $roleId,
            'intent' => $intent,
        ]);
    }

    private function removeRole(DiscordService $discordService, User $user, string $roleId, string $intent): void
    {
        Log::debug('Discord role sync remove attempt', [
            'user_id' => $user->id,
            'discord_id' => $user->discord_id,
            'role_id' => $roleId,
            'intent' => $intent,
        ]);

        $discordService->removeRoleFromUser($user, $roleId);

        Log::debug('Discord role sync remove success', [
            'user_id' => $user->id,
            'discord_id' => $user->discord_id,
            'role_id' => $roleId,
            'intent' => $intent,
        ]);
    }

    private function resolvePremiumFlag(User $user): bool
    {
        $explicitPremium = data_get($user, 'is_premium');
        if ($explicitPremium !== null) {
            return (bool) $explicitPremium;
        }

        return (bool) $user->hasReachedAnnualSupport();
    }

    private function syncDiscordUsername(User $user, DiscordService $discordService): void
    {
        try {
            $member = $discordService->fetchMember($user);
            if (!is_array($member)) {
                return;
            }

            $username = trim((string) data_get($member, 'user.username', ''));
            if ($username === '' || $user->discord_username === $username) {
                return;
            }

            $user->discord_username = $username;
            $user->save();

            Log::info('Synced discord_username from member data', [
                'user_id' => $user->id,
                'discord_username' => $username,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to sync discord_username', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function grantBetaFromDiscordRole(User $user, DiscordService $discordService): void
    {
        if ((bool) data_get($user, 'is_beta', false)) {
            return;
        }

        $betaRoleId = trim((string) (
            config('services.discord.roles.beta_testers')
            ?: config('services.discord.roles.beta')
            ?: config('discord_roles.beta')
        ));

        if ($betaRoleId === '') {
            return;
        }

        try {
            if ($discordService->userHasRole($user, $betaRoleId)) {
                $user->is_beta = true;
                $user->save();
                Log::info('Granted is_beta via Discord role reverse sync', [
                    'user_id' => $user->id,
                    'discord_id' => $user->discord_id,
                    'beta_role_id' => $betaRoleId,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to reverse sync beta role from Discord', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function syncNickname(User $user, DiscordService $discordService, DiscordNicknameService $nicknameService): void
    {
        $nickname = $nicknameService->resolve($user);
        if ($nickname === null) {
            return;
        }

        try {
            $discordService->setMemberNickname($user, $nickname);
        } catch (DiscordRateLimitedException $e) {
            // Não re-release o job inteiro por causa do nick — será pego no próximo ciclo
            Log::info('Discord nickname sync rate limited, will retry next cycle', [
                'user_id' => $user->id,
                'retry_after' => $e->retryAfterSeconds(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to sync Discord nickname', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function releaseAfterRateLimit(DiscordRateLimitedException $e): void
    {
        $delay = max(30, min(900, $e->retryAfterSeconds()));

        Log::info('Discord role sync rate limited, releasing job', [
            'user_id' => $this->userId,
            'retry_after' => $delay,
        ]);

        $this->release($delay);
    }
}
