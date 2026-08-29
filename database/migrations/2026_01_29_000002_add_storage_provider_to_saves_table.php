<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('saves', function (Blueprint $table) {
            $table->string('storage_provider')->nullable()->after('gdrive_path');
        });

        Schema::table('games', function (Blueprint $table) {
            $table->string('storage_provider')->default('google')->after('url');
        });

        Schema::table('game_updates', function (Blueprint $table) {
            $table->string('storage_provider')->default('google')->after('drive_file_id');
        });

        Schema::table('game_dlcs', function (Blueprint $table) {
            $table->string('storage_provider')->default('google')->after('drive_file_id');
        });

        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'onedrive_token')) {
                $table->text('onedrive_token')->nullable();
            }
            if (!Schema::hasColumn('users', 'save_storage_provider')) {
                $table->string('save_storage_provider')->default('google');
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('saves', function (Blueprint $table) {
            $table->dropColumn('storage_provider');
        });
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('storage_provider');
        });
        Schema::table('game_updates', function (Blueprint $table) {
            $table->dropColumn('storage_provider');
        });
        Schema::table('game_dlcs', function (Blueprint $table) {
            $table->dropColumn('storage_provider');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['onedrive_token', 'save_storage_provider']);
        });
    }
};
