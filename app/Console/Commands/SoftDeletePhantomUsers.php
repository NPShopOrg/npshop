<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class SoftDeletePhantomUsers extends Command
{
    protected $signature = 'users:soft-delete-phantoms {--dry-run : Apenas lista a quantidade elegível sem apagar}';

    protected $description = 'Aplica soft delete em usuários phantom sem login há pelo menos 6 meses e sem ativos operacionais.';

    public function handle(): int
    {
        $days = (int) config('phantom-users.inactive_days', 180);
        $threshold = now()->subDays($days);

        $query = User::query()->phantomCandidates($threshold);
        $count = (clone $query)->count();

        if ($count === 0) {
            $this->info('Nenhum usuário phantom elegível para soft delete.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->info("Dry run: {$count} usuário(s) phantom seriam marcados com soft delete.");

            return self::SUCCESS;
        }

        $deleted = 0;

        $query->orderBy('id')->chunkById(250, function ($users) use (&$deleted) {
            foreach ($users as $user) {
                $user->delete();
                $deleted++;
            }
        });

        $this->info("Soft delete aplicado em {$deleted} usuário(s) phantom.");

        return self::SUCCESS;
    }
}
