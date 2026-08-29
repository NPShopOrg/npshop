<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('games')) {
            return;
        }

        Schema::table('games', function (Blueprint $table) {
            if (!Schema::hasColumn('games', 'image')) {
                $table->string('image', 1024)->nullable()->after('titleid');
            }

            if (!Schema::hasColumn('games', 'banner')) {
                $table->string('banner', 1024)->nullable()->after('image');
            }

            if (!Schema::hasColumn('games', 'console')) {
                $table->string('console', 64)->nullable()->after('banner');
            }

            if (!Schema::hasColumn('games', 'description')) {
                $table->text('description')->nullable()->after('storage_provider');
            }

            if (!Schema::hasColumn('games', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('status');
            }

            if (!Schema::hasColumn('games', 'eshop_nsuid')) {
                $table->string('eshop_nsuid', 32)->nullable()->after('description');
            }

            if (!Schema::hasColumn('games', 'eshop_region')) {
                $table->string('eshop_region', 8)->nullable()->after('eshop_nsuid');
            }
        });

        Schema::table('games', function (Blueprint $table) {
            if (Schema::hasColumn('games', 'console')) {
                try {
                    $table->index('console', 'games_console_idx');
                } catch (\Throwable $e) {
                }
            }

            if (Schema::hasColumn('games', 'eshop_nsuid')) {
                try {
                    $table->index('eshop_nsuid', 'games_eshop_nsuid_idx');
                } catch (\Throwable $e) {
                }
            }
        });

        if (Schema::hasColumn('games', 'console')) {
            DB::table('games')
                ->whereNull('console')
                ->update(['console' => 'Switch']);
        }

        if (Schema::hasColumn('games', 'version_str')) {
            DB::table('games')
                ->whereNull('version_str')
                ->whereNotNull('version')
                ->update(['version_str' => DB::raw('version')]);
        }

        if (Schema::hasColumn('games', 'is_active')) {
            DB::table('games')
                ->whereNull('is_active')
                ->update(['is_active' => true]);
        }
    }

    public function down(): void
    {
    }
};
