<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bunny_archive_sync_cursors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pull_zone_id');
            $table->date('log_date');
            $table->unsignedBigInteger('last_line_index')->default(0);
            $table->timestamps();

            $table->unique(['pull_zone_id', 'log_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bunny_archive_sync_cursors');
    }
};

