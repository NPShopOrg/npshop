<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'avatar_source')) {
                $table->string('avatar_source', 20)->default('auto')->after('use_social_avatar');
            }
            if (!Schema::hasColumn('users', 'google_avatar')) {
                $table->string('google_avatar')->nullable()->after('avatar_source');
            }
            if (!Schema::hasColumn('users', 'github_avatar')) {
                $table->string('github_avatar')->nullable()->after('google_avatar');
            }
            if (!Schema::hasColumn('users', 'microsoft_avatar')) {
                $table->string('microsoft_avatar')->nullable()->after('github_avatar');
            }
            if (!Schema::hasColumn('users', 'twitch_avatar')) {
                $table->string('twitch_avatar')->nullable()->after('microsoft_avatar');
            }
        });

        DB::table('users')
            ->where('use_social_avatar', true)
            ->where(function ($q) {
                $q->whereNull('avatar_source')->orWhere('avatar_source', '');
            })
            ->update(['avatar_source' => 'auto']);

        DB::table('users')
            ->where(function ($q) {
                $q->whereNull('avatar_source')->orWhere('avatar_source', '');
            })
            ->update(['avatar_source' => 'local']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['google_avatar', 'github_avatar', 'microsoft_avatar', 'twitch_avatar', 'avatar_source'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
