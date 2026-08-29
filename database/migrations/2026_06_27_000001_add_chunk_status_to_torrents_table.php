<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('torrents', function (Blueprint $table) {
            // Estado do chunking v3 (auto-chunk pós-upload):
            // { state, total, done, failed, current, updated_at }
            $table->json('chunk_status')->nullable()->after('uploaded_files');
        });
    }

    public function down(): void
    {
        Schema::table('torrents', function (Blueprint $table) {
            $table->dropColumn('chunk_status');
        });
    }
};
