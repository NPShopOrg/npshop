<?php

namespace App\Console\Commands;

use App\Support\AdminGovernance;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Permission;

class SyncAdminGovernancePermissions extends Command
{
    protected $signature = 'admin:sync-governance-permissions';

    protected $description = 'Sincroniza as permissoes administrativas por dominio usadas pela governanca do painel.';

    public function handle(): int
    {
        $created = 0;

        foreach (AdminGovernance::allPermissions() as $permissionName) {
            $permission = Permission::query()->firstOrCreate(['name' => $permissionName]);
            if ($permission->wasRecentlyCreated) {
                $created++;
                $this->line("Criada: {$permissionName}");
            }
        }

        app('cache')->forget('spatie.permission.cache');

        $this->info("Permissoes administrativas sincronizadas. Novas: {$created}. Total definido: " . count(AdminGovernance::allPermissions()));

        return self::SUCCESS;
    }
}
