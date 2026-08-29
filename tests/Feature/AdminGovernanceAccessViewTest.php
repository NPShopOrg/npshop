<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AdminGovernance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminGovernanceAccessViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_governance_access_view_shows_effective_access_for_admin_roles(): void
    {
        $this->withoutMiddleware();

        $this->seedAdminGovernanceRoles();

        $viewer = $this->makeUser([
            'type' => 'super admin',
            'email' => 'viewer@example.com',
        ]);

        $target = $this->makeUser([
            'name' => 'Gabriel Ualtter Test',
            'email' => 'gabriel-ualtter-test@example.com',
            'username' => 'ualtter755_test',
        ]);

        $target->assignRole([
            'admin.governance',
            'admin.finance',
            'admin.support',
            'admin.catalog',
            'admin.infra',
            'admin.user_ops',
            'admin.commercial',
        ]);

        $response = $this->actingAs($viewer)->get(route('admin.governance.access', [
            'q' => 'gabriel-ualtter-test@example.com',
        ]));

        $response->assertOk();
        $response->assertSee('Gabriel Ualtter Test');
        $response->assertSee('admin.finance');
        $response->assertSee('Financeiro Executivo');
        $response->assertSee('Storage & Imports');
    }

    private function seedAdminGovernanceRoles(): void
    {
        $guardName = config('auth.defaults.guard', 'web');

        foreach (AdminGovernance::allPermissions() as $permissionName) {
            Permission::findOrCreate($permissionName, $guardName);
        }

        foreach (AdminGovernance::roleDefinitions() as $definition) {
            $role = Role::findOrCreate($definition['name'], $guardName);
            $role->syncPermissions((array) ($definition['permissions'] ?? []));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function makeUser(array $overrides = []): User
    {
        static $sequence = 1;

        $user = User::create(array_merge([
            'username' => 'user' . $sequence,
            'name' => 'User ' . $sequence,
            'email' => 'user' . $sequence . '@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'type' => 'user',
            'lang' => 'pt',
            'remember_token' => Str::random(10),
        ], $overrides));

        $sequence++;

        return $user;
    }
}
