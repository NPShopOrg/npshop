<?php

use App\Models\User;
use App\Support\AdminGovernance;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $oldRoleNames = Schema::hasTable('roles')
            ? DB::table('roles')
                ->select('name', 'guard_name', 'created_by', 'created_at', 'updated_at')
                ->distinct()
                ->orderBy('name')
                ->get()
            : collect();

        $oldPermissionNames = Schema::hasTable('permissions')
            ? DB::table('permissions')
                ->select('name', 'guard_name', 'created_at', 'updated_at')
                ->distinct()
                ->orderBy('name')
                ->get()
            : collect();

        $usersWithAnyRole = Schema::hasTable('model_has_roles')
            ? DB::table('model_has_roles')
                ->where('model_type', User::class)
                ->pluck('model_id')
                ->unique()
                ->values()
            : collect();

        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');

        Schema::create('roles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name');
            $table->integer('created_by')->default(0);
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');

            $table->index(['model_id', 'model_type'], 'model_has_permissions_model_id_model_type_index');
            $table->primary(['permission_id', 'model_id', 'model_type'], 'model_has_permissions_permission_model_primary');
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');

            $table->index(['model_id', 'model_type'], 'model_has_roles_model_id_model_type_index');
            $table->primary(['role_id', 'model_id', 'model_type'], 'model_has_roles_role_model_primary');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');

            $table->primary(['permission_id', 'role_id'], 'role_has_permissions_permission_role_primary');
        });

        foreach ($oldRoleNames as $role) {
            DB::table('roles')->updateOrInsert(
                [
                    'name' => $role->name,
                    'guard_name' => $role->guard_name ?: 'web',
                ],
                [
                    'created_by' => (int) ($role->created_by ?? 0),
                    'created_at' => $role->created_at,
                    'updated_at' => $role->updated_at,
                ]
            );
        }

        foreach ($oldPermissionNames as $permission) {
            DB::table('permissions')->insert([
                'name' => $permission->name,
                'guard_name' => $permission->guard_name ?: 'web',
                'created_at' => $permission->created_at,
                'updated_at' => $permission->updated_at,
            ]);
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
                [
                    'created_by' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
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

        $baseUserRoleId = $roleIdByName['Usuario'] ?? null;
        $superAdminRoleId = $roleIdByName['admin.super'] ?? null;

        if ($baseUserRoleId) {
            foreach ($usersWithAnyRole as $userId) {
                $user = User::query()->find($userId);
                if (!$user || $user->normalized_type === 'super admin') {
                    continue;
                }

                DB::table('model_has_roles')->updateOrInsert([
                    'role_id' => $baseUserRoleId,
                    'model_type' => User::class,
                    'model_id' => $userId,
                ], []);
            }
        }

        if ($superAdminRoleId) {
            User::query()
                ->whereRaw("LOWER(TRIM(COALESCE(type, ''))) = 'super admin'")
                ->pluck('id')
                ->each(function ($userId) use ($superAdminRoleId, $legacySuperAdminRoleId) {
                    DB::table('model_has_roles')->updateOrInsert([
                        'role_id' => $superAdminRoleId,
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

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        //
    }
};
