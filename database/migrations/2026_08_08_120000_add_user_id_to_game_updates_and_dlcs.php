<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_updates', function (Blueprint $table) {
            if (!Schema::hasColumn('game_updates', 'user_id')) {
                $table->unsignedBigInteger('user_id')->nullable()->after('id');
                $table->index(['user_id', 'base_title_id', 'storage_provider'], 'game_updates_user_base_provider_idx');
            }
        });

        Schema::table('game_dlcs', function (Blueprint $table) {
            if (!Schema::hasColumn('game_dlcs', 'user_id')) {
                $table->unsignedBigInteger('user_id')->nullable()->after('id');
                $table->index(['user_id', 'base_title_id', 'storage_provider'], 'game_dlcs_user_base_provider_idx');
            }
        });

        DB::statement("
            UPDATE game_updates gu
            INNER JOIN games g
                ON UPPER(TRIM(g.titleid)) = UPPER(TRIM(gu.base_title_id))
               AND LOWER(TRIM(COALESCE(g.storage_provider, ''))) = LOWER(TRIM(COALESCE(gu.storage_provider, '')))
            SET gu.user_id = g.user_id
            WHERE gu.user_id IS NULL
              AND g.user_id IS NOT NULL
              AND LOWER(TRIM(COALESCE(gu.storage_provider, ''))) IN ('google', 'onedrive')
        ");

        DB::statement("
            UPDATE game_dlcs gd
            INNER JOIN games g
                ON UPPER(TRIM(g.titleid)) = UPPER(TRIM(gd.base_title_id))
               AND LOWER(TRIM(COALESCE(g.storage_provider, ''))) = LOWER(TRIM(COALESCE(gd.storage_provider, '')))
            SET gd.user_id = g.user_id
            WHERE gd.user_id IS NULL
              AND g.user_id IS NOT NULL
              AND LOWER(TRIM(COALESCE(gd.storage_provider, ''))) IN ('google', 'onedrive')
        ");
    }

    public function down(): void
    {
        Schema::table('game_updates', function (Blueprint $table) {
            if (Schema::hasColumn('game_updates', 'user_id')) {
                $table->dropIndex('game_updates_user_base_provider_idx');
                $table->dropColumn('user_id');
            }
        });

        Schema::table('game_dlcs', function (Blueprint $table) {
            if (Schema::hasColumn('game_dlcs', 'user_id')) {
                $table->dropIndex('game_dlcs_user_base_provider_idx');
                $table->dropColumn('user_id');
            }
        });
    }
};
