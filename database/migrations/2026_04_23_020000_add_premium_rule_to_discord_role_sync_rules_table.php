<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('discord_role_sync_rules')) {
            return;
        }

        $now = now();
        $existing = DB::table('discord_role_sync_rules')
            ->where('key', 'premium_users')
            ->first();

        if ($existing) {
            DB::table('discord_role_sync_rules')
                ->where('key', 'premium_users')
                ->update([
                    'name' => 'Premium Users',
                    'role_config_path' => 'services.discord.roles.premium',
                    'eligibility_type' => 'user_is_premium',
                    'enabled' => true,
                    'priority' => 110,
                    'updated_at' => $now,
                ]);

            return;
        }

        DB::table('discord_role_sync_rules')->insert([
            'key' => 'premium_users',
            'name' => 'Premium Users',
            'role_id' => null,
            'role_config_path' => 'services.discord.roles.premium',
            'eligibility_type' => 'user_is_premium',
            'enabled' => true,
            'priority' => 110,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        if (!Schema::hasTable('discord_role_sync_rules')) {
            return;
        }

        DB::table('discord_role_sync_rules')
            ->where('key', 'premium_users')
            ->delete();
    }
};

