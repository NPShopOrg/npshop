<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereNull('type')
            ->update(['type' => 'padrao']);
    }

    public function down(): void
    {
        DB::table('users')
            ->where('type', 'padrao')
            ->whereNull('created_by')
            ->update(['type' => null]);
    }
};
