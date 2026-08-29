<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Decouple games from a mandatory owner. With a single storage provider the
 * games table holds one canonical record per titleid; user_id is now optional
 * bookkeeping, not an identity key.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE games MODIFY user_id BIGINT NULL');
    }

    public function down(): void
    {
        // Backfill any nulls before restoring NOT NULL so the revert is safe.
        DB::statement('UPDATE games SET user_id = 15906 WHERE user_id IS NULL');
        DB::statement('ALTER TABLE games MODIFY user_id BIGINT NOT NULL');
    }
};
