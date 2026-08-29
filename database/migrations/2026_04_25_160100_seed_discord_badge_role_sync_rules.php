<?php

use App\Models\DiscordRoleSyncRule;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Regras por badge — usam role_id direto (preencher no .env ou admin).
        // Ficam desabilitadas por padrão: habilitar após criar os cargos no Discord.
        $rules = [
            [
                'key'              => 'badge_supporter',
                'name'             => 'Supporter',
                'role_id'          => null,
                'role_config_path' => '',
                'eligibility_type' => 'user_is_supporter',
                'enabled'          => false,
                'priority'         => 30,
            ],
            [
                'key'              => 'badge_community_legend',
                'name'             => 'Community Legend',
                'role_id'          => null,
                'role_config_path' => '',
                'eligibility_type' => 'user_has_badge:community_legend',
                'enabled'          => false,
                'priority'         => 40,
            ],
            [
                'key'              => 'badge_community_pro',
                'name'             => 'Community Pro',
                'role_id'          => null,
                'role_config_path' => '',
                'eligibility_type' => 'user_has_badge:community_pro',
                'enabled'          => false,
                'priority'         => 41,
            ],
            [
                'key'              => 'badge_veteran',
                'name'             => 'Veterano',
                'role_id'          => null,
                'role_config_path' => '',
                'eligibility_type' => 'user_has_badge:veteran',
                'enabled'          => false,
                'priority'         => 50,
            ],
            [
                'key'              => 'badge_save_guardian',
                'name'             => 'Save Guardian',
                'role_id'          => null,
                'role_config_path' => '',
                'eligibility_type' => 'user_has_badge:save_guardian',
                'enabled'          => false,
                'priority'         => 60,
            ],
            [
                'key'              => 'badge_library_curator',
                'name'             => 'Library Curator',
                'role_id'          => null,
                'role_config_path' => '',
                'eligibility_type' => 'user_has_badge:library_curator',
                'enabled'          => false,
                'priority'         => 61,
            ],
            [
                'key'              => 'badge_device_master',
                'name'             => 'Device Master',
                'role_id'          => null,
                'role_config_path' => '',
                'eligibility_type' => 'user_has_badge:device_master',
                'enabled'          => false,
                'priority'         => 70,
            ],
            [
                'key'              => 'divulgador',
                'name'             => 'Divulgador',
                'role_id'          => null,
                'role_config_path' => '',
                'eligibility_type' => 'user_is_divulgador',
                'enabled'          => false,
                'priority'         => 25,
            ],
        ];

        DiscordRoleSyncRule::upsert(
            $rules,
            ['key'],
            ['name', 'role_config_path', 'eligibility_type', 'priority']
        );
    }

    public function down(): void
    {
        DiscordRoleSyncRule::whereIn('key', [
            'badge_supporter',
            'badge_community_legend',
            'badge_community_pro',
            'badge_veteran',
            'badge_save_guardian',
            'badge_library_curator',
            'badge_device_master',
            'divulgador',
        ])->delete();
    }
};
