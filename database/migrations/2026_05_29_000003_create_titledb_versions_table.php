<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('titledb_versions', function (Blueprint $table) {
            $table->string('titleid', 16)->primary();
            // 'base' → suffix 000, 'update' → suffix 800
            $table->enum('type', ['base', 'update'])->index();
            // For base games this is always 0; for updates it's the latest known version.
            $table->unsignedBigInteger('version_int')->default(0)->index();
            // Derived base titleid (suffix 000) for quick joins.
            $table->string('base_titleid', 16)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('titledb_versions');
    }
};
