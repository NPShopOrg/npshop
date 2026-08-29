<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('games')) {
            $this->dropGamesColumns([
                'folder',
                'bunny_url',
                'base_titleid',
                'build_id',
                'version_str',
                'header_size',
                'is_truncated',
                'is_valid_pfs0',
            ]);
        }

        if (Schema::hasTable('game_updates') && Schema::hasColumn('game_updates', 'bunny_url')) {
            Schema::table('game_updates', function (Blueprint $table) {
                $table->dropColumn('bunny_url');
            });
        }

        if (Schema::hasTable('game_dlcs') && Schema::hasColumn('game_dlcs', 'bunny_url')) {
            Schema::table('game_dlcs', function (Blueprint $table) {
                $table->dropColumn('bunny_url');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('games')) {
            Schema::table('games', function (Blueprint $table) {
                if (!Schema::hasColumn('games', 'folder')) {
                    $table->string('folder', 32)->nullable();
                }
                if (!Schema::hasColumn('games', 'bunny_url')) {
                    $table->string('bunny_url', 1024)->nullable();
                }
                if (!Schema::hasColumn('games', 'base_titleid')) {
                    $table->string('base_titleid', 16)->nullable()->index();
                }
                if (!Schema::hasColumn('games', 'build_id')) {
                    $table->string('build_id', 32)->nullable()->index();
                }
                if (!Schema::hasColumn('games', 'version_str')) {
                    $table->string('version_str', 64)->nullable();
                }
                if (!Schema::hasColumn('games', 'header_size')) {
                    $table->unsignedBigInteger('header_size')->nullable();
                }
                if (!Schema::hasColumn('games', 'is_truncated')) {
                    $table->boolean('is_truncated')->default(false)->index();
                }
                if (!Schema::hasColumn('games', 'is_valid_pfs0')) {
                    $table->boolean('is_valid_pfs0')->default(false)->index();
                }
            });
        }

        if (Schema::hasTable('game_updates') && !Schema::hasColumn('game_updates', 'bunny_url')) {
            Schema::table('game_updates', function (Blueprint $table) {
                $table->string('bunny_url', 1024)->nullable();
            });
        }

        if (Schema::hasTable('game_dlcs') && !Schema::hasColumn('game_dlcs', 'bunny_url')) {
            Schema::table('game_dlcs', function (Blueprint $table) {
                $table->string('bunny_url', 1024)->nullable();
            });
        }
    }

    private function dropGamesColumns(array $columns): void
    {
        foreach ($columns as $column) {
            if (!Schema::hasColumn('games', $column)) {
                continue;
            }

            Schema::table('games', function (Blueprint $table) use ($column) {
                $table->dropColumn($column);
            });
        }
    }
};
