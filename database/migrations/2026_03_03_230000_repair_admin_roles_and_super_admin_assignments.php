<?php

use App\Models\User;
use App\Support\AdminGovernance;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions')) {
            return;
        }

        foreach (AdminGovernance::allPermissions() as $permissionName) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permissionName, 'guard_name' => 'web'],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }

        foreach (AdminGovernance::roleDefinitions() as $definition) {
            DB::table('roles')->updateOrInsert(
                ['name' => $definition['name'], 'guard_name' => 'web'],
                ['created_by' => 0, 'created_at' => now(), 'updated_at' => now()]
            );
        }

        DB::table('roles')->updateOrInsert(
            ['name' => 'super admin', 'guard_name' => 'web'],
            ['created_by' => 0, 'created_at' => now(), 'updated_at' => now()]
        );

        DB::table('roles')->updateOrInsert(
            ['name' => 'Usuario', 'guard_name' => 'web'],
            ['created_by' => 0, 'created_at' => now(), 'updated_at' => now()]
        );

        $roleIdByName = DB::table('roles')->pluck('id', 'name');
        $permissionIdByName = DB::table('permissions')->pluck('id', 'name');

        foreach (AdminGovernance::roleDefinitions() as $definition) {
            $roleId = $roleIdByName[$definition['name']] ?? null;
            if (!$roleId) {
                continue;
            }

            foreach ((array) ($definition['permissions'] ?? []) as $permissionName) {
                $permissionId = $permissionIdByName[$permissionName] ?? null;
                if (!$permissionId) {
                    continue;
                }

                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ], []);
            }
        }

        $legacySuperAdminRoleId = $roleIdByName['super admin'] ?? null;
        if ($legacySuperAdminRoleId) {
            foreach (AdminGovernance::allPermissions() as $permissionName) {
                $permissionId = $permissionIdByName[$permissionName] ?? null;
                if (!$permissionId) {
                    continue;
                }

                DB::table('role_has_permissions')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $legacySuperAdminRoleId,
                ], []);
            }
        }

        $adminSuperRoleId = $roleIdByName['admin.super'] ?? null;
        $baseUserRoleId = $roleIdByName['Usuario'] ?? null;

        if ($adminSuperRoleId) {
            User::query()
                ->whereRaw("LOWER(TRIM(COALESCE(type, ''))) = 'super admin'")
                ->pluck('id')
                ->each(function ($userId) use ($adminSuperRoleId, $legacySuperAdminRoleId) {
                    DB::table('model_has_roles')->updateOrInsert([
                        'role_id' => $adminSuperRoleId,
                        'model_type' => User::class,
                        'model_id' => $userId,
                    ], []);

                    if ($legacySuperAdminRoleId) {
                        DB::table('model_has_roles')->updateOrInsert([
                            'role_id' => $legacySuperAdminRoleId,
                            'model_type' => User::class,
                            'model_id' => $userId,
                        ], []);
                    }
                });
        }

        if ($baseUserRoleId) {
            User::query()
                ->whereRaw("LOWER(TRIM(COALESCE(type, ''))) <> 'super admin'")
                ->pluck('id')
                ->each(function ($userId) use ($baseUserRoleId) {
                    DB::table('model_has_roles')->updateOrInsert([
                        'role_id' => $baseUserRoleId,
                        'model_type' => User::class,
                        'model_id' => $userId,
                    ], []);
                });
        }

        app('cache')->forget('spatie.permission.cache');
    }

    public function down(): void
    {
    }
};
