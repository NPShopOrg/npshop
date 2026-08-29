<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $isSqlite = DB::getDriverName() === 'sqlite';

        // 1. Add fields to games
        Schema::table('games', function (Blueprint $table) {
            if (!Schema::hasColumn('games', 'bunny_url')) {
                $table->string('bunny_url', 1024)->nullable();
            }
            if (!Schema::hasColumn('games', 'is_valid_pfs0')) {
                $table->boolean('is_valid_pfs0')->default(true);
            }
            if (!Schema::hasColumn('games', 'is_truncated')) {
                $table->boolean('is_truncated')->default(false);
            }
        });

        // 2. Add base_title_id and bunny_url to Updates
        Schema::table('game_updates', function (Blueprint $table) {
            if (!Schema::hasColumn('game_updates', 'base_title_id')) {
                $table->string('base_title_id', 16)->nullable()->index();
            }
            if (!Schema::hasColumn('game_updates', 'bunny_url')) {
                $table->string('bunny_url', 1024)->nullable();
            }
            if (!Schema::hasColumn('game_updates', 'storage_provider')) {
                $table->string('storage_provider')->nullable();
            }
        });

        // Populate base_title_id from games before removing game_id
        if ($isSqlite) {
            $this->populateBaseTitleId('game_updates');
        } else {
            DB::statement("UPDATE game_updates u JOIN games g ON u.game_id = g.id SET u.base_title_id = UPPER(TRIM(g.titleid)) WHERE u.base_title_id IS NULL");
        }

        if (!$isSqlite) {
            Schema::table('game_updates', function (Blueprint $table) {
                if (Schema::hasColumn('game_updates', 'base_title_id')) {
                    $table->string('base_title_id', 16)->nullable(false)->change();
                }
            });
        }

        // 3. Add base_title_id and bunny_url to DLCs
        Schema::table('game_dlcs', function (Blueprint $table) {
            if (!Schema::hasColumn('game_dlcs', 'base_title_id')) {
                $table->string('base_title_id', 16)->nullable()->index();
            }
            if (!Schema::hasColumn('game_dlcs', 'bunny_url')) {
                $table->string('bunny_url', 1024)->nullable();
            }
            if (!Schema::hasColumn('game_dlcs', 'storage_provider')) {
                $table->string('storage_provider')->nullable();
            }
        });

        if ($isSqlite) {
            $this->populateBaseTitleId('game_dlcs');
        } else {
            DB::statement("UPDATE game_dlcs d JOIN games g ON d.game_id = g.id SET d.base_title_id = UPPER(TRIM(g.titleid)) WHERE d.base_title_id IS NULL");
        }

        if (!$isSqlite) {
            Schema::table('game_dlcs', function (Blueprint $table) {
                if (Schema::hasColumn('game_dlcs', 'base_title_id')) {
                    $table->string('base_title_id', 16)->nullable(false)->change();
                }
            });
        }

        // 4. Drop game_id constraints for Updates
        if (Schema::hasColumn('game_updates', 'game_id')) {
            try { DB::statement('ALTER TABLE game_updates DROP FOREIGN KEY game_updates_game_id_foreign'); } catch (\Throwable $e) {}
            try { DB::statement('ALTER TABLE game_updates DROP INDEX game_updates_game_id_version_int_unique'); } catch (\Throwable $e) {}

            Schema::table('game_updates', function (Blueprint $table) {
                $table->dropColumn('game_id');
            });
        }

        // 5. Drop game_id constraints for DLCs
        if (Schema::hasColumn('game_dlcs', 'game_id')) {
            try { DB::statement('ALTER TABLE game_dlcs DROP FOREIGN KEY game_dlcs_game_id_foreign'); } catch (\Throwable $e) {}
            try { DB::statement('ALTER TABLE game_dlcs DROP INDEX game_dlcs_game_id_program_id_unique'); } catch (\Throwable $e) {}

            Schema::table('game_dlcs', function (Blueprint $table) {
                $table->dropColumn('game_id');
            });
        }
    }

    public function down(): void
    {
        // Basic revert
        Schema::table('game_updates', function (Blueprint $table) {
            if (!Schema::hasColumn('game_updates', 'game_id')) {
                $table->foreignId('game_id')->nullable()->constrained('games')->cascadeOnDelete();
            }
        });

        Schema::table('game_dlcs', function (Blueprint $table) {
            if (!Schema::hasColumn('game_dlcs', 'game_id')) {
                $table->foreignId('game_id')->nullable()->constrained('games')->cascadeOnDelete();
            }
        });
    }

    private function populateBaseTitleId(string $table): void
    {
        $rows = DB::table($table . ' as rel')
            ->join('games as g', 'rel.game_id', '=', 'g.id')
            ->whereNull('rel.base_title_id')
            ->get(['rel.id', 'g.titleid']);

        foreach ($rows as $row) {
            DB::table($table)
                ->where('id', $row->id)
                ->update([
                    'base_title_id' => strtoupper(trim((string) $row->titleid)),
                ]);
        }
    }
};
