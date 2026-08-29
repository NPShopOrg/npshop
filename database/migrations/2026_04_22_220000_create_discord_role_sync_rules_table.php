<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discord_role_sync_rules', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('name', 120);
            $table->string('role_id', 64)->nullable();
            $table->string('role_config_path', 160)->nullable();
            $table->string('eligibility_type', 80)->default('user_is_beta');
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('priority')->default(100);
            $table->timestamps();
        });

        DB::table('discord_role_sync_rules')->insert([
            'key' => 'beta_testers',
            'name' => 'Beta Testers',
            'role_id' => null,
            'role_config_path' => 'services.discord.roles.beta_testers',
            'eligibility_type' => 'user_is_beta',
            'enabled' => true,
            'priority' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('discord_role_sync_rules');
    }
};
