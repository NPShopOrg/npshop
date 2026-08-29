<?php

use App\Models\DiscordRoleSyncRule;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        DiscordRoleSyncRule::upsert([
            [
                'key'              => 'beta_testers',
                'name'             => 'Beta Testers',
                'role_id'          => null,
                'role_config_path' => 'services.discord.roles.beta_testers',
                'eligibility_type' => 'user_is_beta',
                'enabled'          => true,
                'priority'         => 10,
            ],
            [
                'key'              => 'premium',
                'name'             => 'Premium',
                'role_id'          => null,
                'role_config_path' => 'services.discord.roles.premium',
                'eligibility_type' => 'user_is_premium',
                'enabled'          => true,
                'priority'         => 20,
            ],
        ], ['key'], ['name', 'role_config_path', 'eligibility_type', 'enabled', 'priority']);
    }

    public function down(): void
    {
        DiscordRoleSyncRule::whereIn('key', ['beta_testers', 'premium'])->delete();
    }
};
