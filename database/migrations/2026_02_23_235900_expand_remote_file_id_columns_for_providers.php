<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE games MODIFY url VARCHAR(1024) NOT NULL');
            DB::statement('ALTER TABLE game_updates MODIFY drive_file_id VARCHAR(1024) NOT NULL');
            DB::statement('ALTER TABLE game_dlcs MODIFY drive_file_id VARCHAR(1024) NOT NULL');
            return;
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE games ALTER COLUMN url TYPE VARCHAR(1024)');
            DB::statement('ALTER TABLE game_updates ALTER COLUMN drive_file_id TYPE VARCHAR(1024)');
            DB::statement('ALTER TABLE game_dlcs ALTER COLUMN drive_file_id TYPE VARCHAR(1024)');
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE games MODIFY url VARCHAR(128) NOT NULL');
            DB::statement('ALTER TABLE game_updates MODIFY drive_file_id VARCHAR(128) NOT NULL');
            DB::statement('ALTER TABLE game_dlcs MODIFY drive_file_id VARCHAR(128) NOT NULL');
            return;
        }

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE games ALTER COLUMN url TYPE VARCHAR(128)');
            DB::statement('ALTER TABLE game_updates ALTER COLUMN drive_file_id TYPE VARCHAR(128)');
            DB::statement('ALTER TABLE game_dlcs ALTER COLUMN drive_file_id TYPE VARCHAR(128)');
        }
    }
};
