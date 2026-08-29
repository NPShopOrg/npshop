<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('discord_game_batches', function (Blueprint $table) {
            $table->id();
            $table->string('titleid', 16)->unique();
            $table->string('title')->nullable();
            $table->string('console')->nullable();
            $table->bigInteger('fileSize')->nullable();
            $table->timestamp('queued_at');
            $table->timestamp('sent_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('discord_game_batches');
    }
};
