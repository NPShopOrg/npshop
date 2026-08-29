<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('game_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('matched_game_id')->nullable()->constrained('games')->nullOnDelete();
            $table->string('requested_title', 180);
            $table->string('search_query', 180)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 24)->default('open');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('game_request_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_request_id')->constrained('game_requests')->cascadeOnDelete();
            $table->string('path', 255);
            $table->string('original_name', 255)->nullable();
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamps();
        });

        Schema::create('broken_report_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('broken_report_id')->constrained('broken_reports')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('path', 255);
            $table->string('original_name', 255)->nullable();
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamps();

            $table->index(['broken_report_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broken_report_attachments');
        Schema::dropIfExists('game_request_attachments');
        Schema::dropIfExists('game_requests');
    }
};
