<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'discord_id')) {
                $table->string('discord_id')->nullable()->index();
            }

            if (!Schema::hasColumn('users', 'discord_access_token')) {
                $table->text('discord_access_token')->nullable();
            }

            if (!Schema::hasColumn('users', 'discord_refresh_token')) {
                $table->text('discord_refresh_token')->nullable();
            }

            if (!Schema::hasColumn('users', 'is_beta')) {
                $table->boolean('is_beta')->default(false)->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'discord_id')) {
                $table->dropColumn('discord_id');
            }

            if (Schema::hasColumn('users', 'discord_access_token')) {
                $table->dropColumn('discord_access_token');
            }

            if (Schema::hasColumn('users', 'discord_refresh_token')) {
                $table->dropColumn('discord_refresh_token');
            }

            if (Schema::hasColumn('users', 'is_beta')) {
                $table->dropColumn('is_beta');
            }
        });
    }
};
