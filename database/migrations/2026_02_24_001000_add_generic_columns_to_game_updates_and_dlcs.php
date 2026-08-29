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
            if (!Schema::hasColumn('game_updates', 'url')) {
                $table->string('url', 1024)->nullable()->after('drive_file_id');
            }
            if (!Schema::hasColumn('game_updates', 'fileSize')) {
                $table->string('fileSize', 128)->nullable()->default('0')->after('size_bytes');
            }
            if (!Schema::hasColumn('game_updates', 'md5Checksum')) {
                $table->string('md5Checksum', 64)->nullable()->after('md5');
            }
        });

        Schema::table('game_dlcs', function (Blueprint $table) {
            if (!Schema::hasColumn('game_dlcs', 'url')) {
                $table->string('url', 1024)->nullable()->after('drive_file_id');
            }
            if (!Schema::hasColumn('game_dlcs', 'fileSize')) {
                $table->string('fileSize', 128)->nullable()->default('0')->after('size_bytes');
            }
            if (!Schema::hasColumn('game_dlcs', 'md5Checksum')) {
                $table->string('md5Checksum', 64)->nullable()->after('md5');
            }
        });

        $this->backfillGenericColumns('game_updates');
        $this->backfillGenericColumns('game_dlcs');
    }

    public function down(): void
    {
        Schema::table('game_updates', function (Blueprint $table) {
            if (Schema::hasColumn('game_updates', 'md5Checksum')) {
                $table->dropColumn('md5Checksum');
            }
            if (Schema::hasColumn('game_updates', 'fileSize')) {
                $table->dropColumn('fileSize');
            }
            if (Schema::hasColumn('game_updates', 'url')) {
                $table->dropColumn('url');
            }
        });

        Schema::table('game_dlcs', function (Blueprint $table) {
            if (Schema::hasColumn('game_dlcs', 'md5Checksum')) {
                $table->dropColumn('md5Checksum');
            }
            if (Schema::hasColumn('game_dlcs', 'fileSize')) {
                $table->dropColumn('fileSize');
            }
            if (Schema::hasColumn('game_dlcs', 'url')) {
                $table->dropColumn('url');
            }
        });
    }

    private function backfillGenericColumns(string $table): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("
                UPDATE {$table}
                SET
                    url = COALESCE(NULLIF(url, ''), drive_file_id),
                    fileSize = COALESCE(NULLIF(NULLIF(fileSize, ''), '0'), CAST(size_bytes AS CHAR)),
                    md5Checksum = COALESCE(NULLIF(md5Checksum, ''), md5)
            ");
            return;
        }

        if ($driver === 'pgsql') {
            DB::statement("
                UPDATE {$table}
                SET
                    url = COALESCE(NULLIF(url, ''), drive_file_id),
                    \"fileSize\" = COALESCE(NULLIF(NULLIF(\"fileSize\", ''), '0'), size_bytes::text),
                    \"md5Checksum\" = COALESCE(NULLIF(\"md5Checksum\", ''), md5)
            ");
            return;
        }

        DB::statement("
            UPDATE {$table}
            SET
                url = COALESCE(NULLIF(url, ''), drive_file_id),
                fileSize = COALESCE(NULLIF(NULLIF(fileSize, ''), '0'), CAST(size_bytes AS TEXT)),
                md5Checksum = COALESCE(NULLIF(md5Checksum, ''), md5)
        ");
    }
};
