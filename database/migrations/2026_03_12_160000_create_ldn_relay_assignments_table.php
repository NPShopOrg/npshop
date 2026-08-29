<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ldn_relay_assignments', function (Blueprint $table) {
            $table->id();
            $table->string('console_id', 96)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 24)->default('idle')->index();
            $table->string('game_id', 32)->nullable()->index();
            $table->string('room_code', 32)->nullable()->index();
            $table->unsignedBigInteger('session_id')->nullable()->index();
            $table->json('policy')->nullable();
            $table->unsignedBigInteger('version')->default(1);
            $table->boolean('enabled')->default(true)->index();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ldn_relay_assignments');
    }
};
