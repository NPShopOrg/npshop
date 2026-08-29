<?php

namespace App\Console\Commands;

use App\Exceptions\DiscordRateLimitedException;
use App\Models\DiscordRoleSyncRule;
use App\Models\User;
use App\Services\DiscordRoleSyncService;
use App\Services\DiscordService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class DiscordAuditRoleSyncCommand extends Command
{
    protected $signature = 'discord:audit-role-sync
        {--rule= : Chave da regra (ex: beta_testers). Se vazio, audita todas as regras ativas}
        {--limit=500 : Limite de usuarios com Discord vinculados}
        {--fix : Corrige divergencias (assign/remove) para usuarios que estao no servidor}';

    protected $description = 'Audita (e opcionalmente corrige) divergencias entre regras internas e cargos no Discord.';

    public function __construct(
        protected DiscordService $discordService,
        protected DiscordRoleSyncService $discordRoleSyncService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if (!$this->discordService->isConfigured()) {
            $this->error('Discord nao configurado (DISCORD_BOT_TOKEN / DISCORD_GUILD_ID).');
            return self::INVALID;
        }

        if (!Schema::hasTable('discord_role_sync_rules')) {
            $this->error('Tabela discord_role_sync_rules ainda nao existe. Rode as migrations.');
            return self::INVALID;
        }

        $ruleFilter = trim((string) $this->option('rule'));
        $limit = max(1, min(10000, (int) $this->option('limit')));
        $fix = (bool) $this->option('fix');

        $rules = DiscordRoleSyncRule::query()
            ->where('enabled', true)
            ->when($ruleFilter !== '', fn ($query) => $query->where('key', $ruleFilter))
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        if ($rules->isEmpty()) {
            $this->warn('Nenhuma regra ativa encontrada.');
            return self::SUCCESS;
        }

        $users = User::query()
            ->select(['id', 'email', 'discord_id', 'is_beta'])
            ->whereNotNull('discord_id')
            ->whereRaw("TRIM(discord_id) <> ''")
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($users->isEmpty()) {
            $this->warn('Nenhum usuario com Discord vinculado para auditar.');
            return self::SUCCESS;
        }

        $summary = [
            'users_checked' => 0,
            'users_not_in_guild' => 0,
            'rules_checked' => 0,
            'missing_role' => 0,
            'unexpected_role' => 0,
            'fixed' => 0,
            'rule_without_role_id' => 0,
            'errors' => 0,
        ];

        $rows = [];

        foreach ($users as $user) {
            $summary['users_checked']++;

            try {
                $member = $this->discordService->fetchMember($user);
            } catch (DiscordRateLimitedException $e) {
                $this->warn("Rate limit atingido: aguarde {$e->retryAfterSeconds()}s.");
                break;
            } catch (\Throwable $e) {
                $summary['errors']++;
                $rows[] = [
                    'user' => (string) $user->id,
                    'rule' => '-',
                    'status' => 'error_fetch_member',
                    'detail' => substr($e->getMessage(), 0, 70),
                ];
                continue;
            }

            if (!is_array($member)) {
                $summary['users_not_in_guild']++;
                continue;
            }

            $memberRoles = array_values(array_unique(array_map('strval', (array) data_get($member, 'roles', []))));

            foreach ($rules as $rule) {
                $summary['rules_checked']++;
                $roleId = $this->discordRoleSyncService->resolveRoleId($rule);
                if ($roleId === '') {
                    $summary['rule_without_role_id']++;
                    continue;
                }

                $shouldHave = $this->discordRoleSyncService->shouldHaveRole($user, $rule);
                $hasRole = in_array($roleId, $memberRoles, true);

                if ($shouldHave && !$hasRole) {
                    $summary['missing_role']++;
                    $rows[] = [
                        'user' => (string) $user->id,
                        'rule' => (string) $rule->key,
                        'status' => 'missing_role',
                        'detail' => 'should_have=1 has_role=0',
                    ];

                    if ($fix) {
                        try {
                            $this->discordService->assignRoleToUser($user, $roleId);
                            $summary['fixed']++;
                        } catch (\Throwable $e) {
                            $summary['errors']++;
                        }
                    }

                    continue;
                }

                if (!$shouldHave && $hasRole) {
                    $summary['unexpected_role']++;
                    $rows[] = [
                        'user' => (string) $user->id,
                        'rule' => (string) $rule->key,
                        'status' => 'unexpected_role',
                        'detail' => 'should_have=0 has_role=1',
                    ];

                    if ($fix) {
                        try {
                            $this->discordService->removeRoleFromUser($user, $roleId);
                            $summary['fixed']++;
                        } catch (\Throwable $e) {
                            $summary['errors']++;
                        }
                    }
                }
            }
        }

        $this->table(
            ['users_checked', 'users_not_in_guild', 'rules_checked', 'missing_role', 'unexpected_role', 'fixed', 'rule_without_role_id', 'errors'],
            [[
                $summary['users_checked'],
                $summary['users_not_in_guild'],
                $summary['rules_checked'],
                $summary['missing_role'],
                $summary['unexpected_role'],
                $summary['fixed'],
                $summary['rule_without_role_id'],
                $summary['errors'],
            ]]
        );

        if (!empty($rows)) {
            $this->line('');
            $this->info('Exemplos de divergencias (max 50):');
            $this->table(['user', 'rule', 'status', 'detail'], array_slice($rows, 0, 50));
        }

        return self::SUCCESS;
    }
}
