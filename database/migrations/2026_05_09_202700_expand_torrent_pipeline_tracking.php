<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE torrents MODIFY COLUMN status ENUM('queued','downloading','completed','processing','uploading','library_sync','uploaded','failed') NOT NULL DEFAULT 'queued'");
        }

        Schema::table('torrents', function (Blueprint $table) {
            $table->float('download_progress')->default(0)->after('progress');
            $table->float('upload_progress')->default(0)->after('download_progress');
            $table->enum('library_status', ['pending', 'syncing', 'synced', 'failed'])
                ->default('pending')
                ->after('upload_progress')
                ->index();
        });

        DB::statement('UPDATE torrents SET download_progress = progress WHERE download_progress = 0');
        DB::statement("UPDATE torrents SET upload_progress = CASE WHEN status IN ('uploaded') THEN 1 ELSE 0 END");
        DB::statement("UPDATE torrents SET library_status = CASE WHEN status IN ('uploaded') THEN 'synced' WHEN status IN ('failed') THEN 'failed' ELSE 'pending' END");
    }

    public function down(): void
    {
        Schema::table('torrents', function (Blueprint $table) {
            $table->dropColumn(['download_progress', 'upload_progress', 'library_status']);
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE torrents MODIFY COLUMN status ENUM('queued','downloading','completed','processing','uploaded','failed') NOT NULL DEFAULT 'queued'");
        }
    }
};
