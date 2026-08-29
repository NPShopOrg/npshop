<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereRaw("LOWER(TRIM(COALESCE(type, ''))) = 'client'")
            ->update(['type' => 'padrao']);
    }

    public function down(): void
    {
        DB::table('users')
            ->where('type', 'padrao')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('model_has_roles')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->whereColumn('model_has_roles.model_id', 'users.id')
                    ->where('model_has_roles.model_type', \App\Models\User::class)
                    ->where('roles.name', 'Usuario');
            })
            ->update(['type' => 'client']);
    }
};
