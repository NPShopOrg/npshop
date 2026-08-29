<?php
// database/migrations/2025_09_25_000003_migrate_updates_dlcs_from_games.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        if (DB::getDriverName() === 'sqlite') {
            $this->migrateWithQueryBuilder();
            return;
        }

        // 1) UPDATES: base é "games b" (type='base'), update é "games u" (type='update') com titleid igual
        DB::statement("
      INSERT INTO game_updates (game_id, program_id, version_int, version, size_bytes, md5, drive_file_id, filename, created_at, updated_at)
      SELECT b.id as game_id,
             u.titleid as program_id,
             CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(u.version,'v',-1),']',1) AS UNSIGNED) as version_int,
             u.version,
             CAST(u.fileSize AS UNSIGNED) as size_bytes,
             u.md5Checksum as md5,
             u.url as drive_file_id,
             u.filename,
             NOW(), NOW()
      FROM games u
      JOIN games b
        ON b.user_id = u.user_id
       AND b.titleid = u.titleid
       AND b.type = 'base'
      WHERE u.type = 'update' AND u.titleid IS NOT NULL
    ");

        // 2) DLCS
        DB::statement("
      INSERT INTO game_dlcs (game_id, program_id, name, size_bytes, md5, drive_file_id, filename, created_at, updated_at)
      SELECT b.id as game_id,
             d.titleid as program_id,
             d.title as name,
             CAST(d.fileSize AS UNSIGNED) as size_bytes,
             d.md5Checksum as md5,
             d.url as drive_file_id,
             d.filename,
             NOW(), NOW()
      FROM games d
      JOIN games b
        ON b.user_id = d.user_id
       AND b.titleid = d.titleid
       AND b.type = 'base'
      WHERE d.type = 'dlc' AND d.titleid IS NOT NULL
    ");
    }

    public function down(): void {
        DB::statement('DELETE FROM game_updates');
        DB::statement('DELETE FROM game_dlcs');
    }

    private function migrateWithQueryBuilder(): void
    {
        $now = now();

        $updates = DB::table('games as u')
            ->join('games as b', function ($join) {
                $join->on('b.user_id', '=', 'u.user_id')
                    ->on('b.titleid', '=', 'u.titleid')
                    ->where('b.type', '=', 'base');
            })
            ->where('u.type', 'update')
            ->whereNotNull('u.titleid')
            ->get([
                'b.id as game_id',
                'u.titleid as program_id',
                'u.version',
                'u.fileSize as size_bytes',
                'u.md5Checksum as md5',
                'u.url as drive_file_id',
                'u.filename',
            ]);

        foreach ($updates as $row) {
            DB::table('game_updates')->insert([
                'game_id' => $row->game_id,
                'program_id' => $row->program_id,
                'version_int' => $this->extractVersionInt((string) $row->version),
                'version' => $row->version,
                'size_bytes' => (int) $row->size_bytes,
                'md5' => $row->md5,
                'drive_file_id' => $row->drive_file_id,
                'filename' => $row->filename,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $dlcs = DB::table('games as d')
            ->join('games as b', function ($join) {
                $join->on('b.user_id', '=', 'd.user_id')
                    ->on('b.titleid', '=', 'd.titleid')
                    ->where('b.type', '=', 'base');
            })
            ->where('d.type', 'dlc')
            ->whereNotNull('d.titleid')
            ->get([
                'b.id as game_id',
                'd.titleid as program_id',
                'd.title as name',
                'd.fileSize as size_bytes',
                'd.md5Checksum as md5',
                'd.url as drive_file_id',
                'd.filename',
            ]);

        foreach ($dlcs as $row) {
            DB::table('game_dlcs')->insert([
                'game_id' => $row->game_id,
                'program_id' => $row->program_id,
                'name' => $row->name,
                'size_bytes' => (int) $row->size_bytes,
                'md5' => $row->md5,
                'drive_file_id' => $row->drive_file_id,
                'filename' => $row->filename,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function extractVersionInt(string $version): int
    {
        if (preg_match('/v(\d+)/i', $version, $matches) === 1) {
            return (int) $matches[1];
        }

        return 0;
    }
};
