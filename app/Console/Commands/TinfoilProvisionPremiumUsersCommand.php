<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TinfoilProvisioningService;
use Illuminate\Console\Command;

class TinfoilProvisionPremiumUsersCommand extends Command
{
    protected $signature = 'tinfoil:provision-premium-users
                            {--user= : Provisiona apenas um user_id específico}
                            {--dry-run : Apenas simula sem gravar}';

    protected $description = 'Cria credenciais Tinfoil automáticas para usuários premium sem usuário Tinfoil ativo.';

    public function handle(TinfoilProvisioningService $provisioning): int
    {
        $userId = (int) ($this->option('user') ?? 0);
        $dryRun = (bool) $this->option('dry-run');

        $query = User::query()
            ->whereNull('deleted_at')
            ->orderBy('id');

        if ($userId > 0) {
            $query->whereKey($userId);
        }

        $processed = 0;
        $eligible = 0;
        $created = 0;
        $skipped = 0;

        $this->info('Iniciando provisionamento Tinfoil para usuários premium...');
        $this->line('');
        $this->line('user_id | username | tinfoil_username | password | resultado');

        $query->chunkById(200, function ($users) use ($provisioning, $dryRun, &$processed, &$eligible, &$created, &$skipped) {
            foreach ($users as $user) {
                $processed++;

                if (!$user->hasReachedAnnualSupport()) {
                    $skipped++;
                    continue;
                }

                $eligible++;

                if ($dryRun) {
                    $hasActive = $user->tinfoilUsers()->where('active', true)->exists();
                    $result = $hasActive ? 'ja_tem_ativo' : 'criaria';
                    $this->line(sprintf(
                        '%d | %s | - | - | %s',
                        (int) $user->id,
                        (string) $user->username,
                        $result
                    ));
                    continue;
                }

                $provisioned = $provisioning->ensureForUser($user);
                if ($provisioned === null) {
                    $skipped++;
                    continue;
                }

                $created++;
                $this->line(sprintf(
                    '%d | %s | %s | %s | criado',
                    (int) $user->id,
                    (string) $user->username,
                    (string) ($provisioned['username'] ?? ''),
                    (string) ($provisioned['password'] ?? '')
                ));
            }
        });

        $this->line('');
        $this->info(sprintf(
            'Fim. processados=%d premium=%d criados=%d ignorados=%d dry_run=%s',
            $processed,
            $eligible,
            $created,
            $skipped,
            $dryRun ? 'sim' : 'nao'
        ));

        return self::SUCCESS;
    }
}

