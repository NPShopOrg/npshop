<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('torrents', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('hash')->nullable()->unique();
            $table->enum('source_type', ['file', 'magnet']);
            $table->enum('status', ['queued', 'downloading', 'completed', 'processing', 'uploaded', 'failed'])
                ->default('queued')
                ->index();
            $table->float('progress')->default(0);
            $table->string('save_path')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['source_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('torrents');
    }
};
