<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('broken_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('game_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->enum('library', ['community', 'premium']);
            $table->string('reason')->nullable();
            $table->unsignedSmallInteger('http_code')->nullable();
            $table->boolean('auto_detected')->default(false);
            $table->timestamp('tested_at')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->boolean('is_valid')->nullable();
            $table->timestamps();

            $table->foreign('game_id')->references('id')->on('games')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();

            $table->index('game_id');
            $table->index('user_id');
            $table->index('library');
            $table->index(['game_id', 'validated_at']);
            $table->index(['library', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broken_reports');
    }
};
