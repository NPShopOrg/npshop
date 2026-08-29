<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('games')->where('storage_provider', 'b2')->update(['storage_provider' => 'mm']);
        DB::table('game_updates')->where('storage_provider', 'b2')->update(['storage_provider' => 'mm']);
        DB::table('game_dlcs')->where('storage_provider', 'b2')->update(['storage_provider' => 'mm']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('games')->where('storage_provider', 'mm')->update(['storage_provider' => 'b2']);
        DB::table('game_updates')->where('storage_provider', 'mm')->update(['storage_provider' => 'b2']);
        DB::table('game_dlcs')->where('storage_provider', 'mm')->update(['storage_provider' => 'b2']);
    }
};
