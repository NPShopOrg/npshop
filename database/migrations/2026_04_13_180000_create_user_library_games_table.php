<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('user_library_games')) {
            Schema::create('user_library_games', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('game_id');
                $table->unsignedBigInteger('source_share_id')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'game_id'], 'user_library_games_user_game_unique');
                $table->index('user_id', 'user_library_games_user_idx');
                $table->index('game_id', 'user_library_games_game_idx');
                $table->index('source_share_id', 'user_library_games_share_idx');

                $table->foreign('user_id')
                    ->references('id')
                    ->on('users')
                    ->onDelete('cascade');

                $table->foreign('game_id')
                    ->references('id')
                    ->on('games')
                    ->onDelete('cascade');

                $table->foreign('source_share_id')
                    ->references('id')
                    ->on('game_shares')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_library_games')) {
            Schema::dropIfExists('user_library_games');
        }
    }
};
