<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('console_states', function (Blueprint $table) {
            $table->id();
            $table->string('device_id', 64)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('alias')->nullable();
            $table->string('firmware_version')->nullable();
            $table->json('installed_games')->nullable(); // list of titleIDs with metadata
            $table->json('controller_colors')->nullable();
            $table->json('system_metadata')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('report_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('console_states');
    }
};
