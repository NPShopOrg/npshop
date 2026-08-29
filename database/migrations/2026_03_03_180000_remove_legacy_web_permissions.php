<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $legacyPermissions = [
            'Manage Games',
            'Create Games',
            'Edit Games',
            'Delete Games',
            'Show Games',
            'Manage GameData',
            'Create GameData',
            'Edit GameData',
            'Delete GameData',
            'Show GameData',
            'Manage User',
            'Create User',
            'Edit User',
            'Delete User',
            'Show User',
        ];

        $tableNames = config('permission.table_names');
        $permissionsTable = $tableNames['permissions'] ?? 'permissions';
        $roleHasPermissionsTable = $tableNames['role_has_permissions'] ?? 'role_has_permissions';
        $modelHasPermissionsTable = $tableNames['model_has_permissions'] ?? 'model_has_permissions';

        if (!Schema::hasTable($permissionsTable)) {
            return;
        }

        $permissionIds = DB::table($permissionsTable)
            ->whereIn('name', $legacyPermissions)
            ->pluck('id');

        if ($permissionIds->isNotEmpty()) {
            if (Schema::hasTable($roleHasPermissionsTable)) {
                DB::table($roleHasPermissionsTable)->whereIn('permission_id', $permissionIds)->delete();
            }
            if (Schema::hasTable($modelHasPermissionsTable)) {
                DB::table($modelHasPermissionsTable)->whereIn('permission_id', $permissionIds)->delete();
            }
            DB::table($permissionsTable)->whereIn('id', $permissionIds)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        //
    }
};
