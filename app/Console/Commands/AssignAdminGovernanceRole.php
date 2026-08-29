<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Role;

class AssignAdminGovernanceRole extends Command
{
    protected $signature = 'admin:assign-governance-role
        {user : ID ou e-mail do usuário}
        {role : Nome da role administrativa}
        {--replace : Remove outras roles admin.* antes de atribuir a nova role}';

    protected $description = 'Atribui uma role administrativa de governança para um usuário específico.';

    public function handle(): int
    {
        $userInput = trim((string) $this->argument('user'));
        $roleName = trim((string) $this->argument('role'));

        $role = Role::query()->where('name', $roleName)->first();
        if (!$role || !str_starts_with($roleName, 'admin.')) {
            $this->error('Role administrativa inválida.');

            return self::FAILURE;
        }

        $user = is_numeric($userInput)
            ? User::query()->find((int) $userInput)
            : User::query()->where('email', $userInput)->first();

        if (!$user) {
            $this->error('Usuário não encontrado.');

            return self::FAILURE;
        }

        if ($this->option('replace')) {
            $adminRoles = $user->roles->pluck('name')
                ->filter(fn (string $name) => str_starts_with($name, 'admin.'))
                ->values()
                ->all();

            foreach ($adminRoles as $adminRole) {
                if ($adminRole !== $roleName) {
                    $user->removeRole($adminRole);
                }
            }
        }

        if (!$user->hasRole($roleName)) {
            $user->assignRole($roleName);
        }

        app('cache')->forget('spatie.permission.cache');

        if ($user->unsetRelation('roles')->syncContributorFromAdminRoles()) {
            $this->line("Contribuição liberada para {$user->email}.");
        }

        $this->info("Role {$roleName} atribuída para {$user->email}.");

        return self::SUCCESS;
    }
}
