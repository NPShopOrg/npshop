<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flags de conversão v3 pra update e dlc, além do base (games.chunked_at):
 * - games.update_chunked_at: manifest de update do base existe
 *   (games/<titleid>/update/manifest.json — latest por base)
 * - game_dlcs.chunked_at: manifest da DLC existe
 *   (games/<program_id>/dlc/manifest.json)
 * Permite o status "parcialmente convertido" (base ok, mas update/dlc não).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->timestamp('update_chunked_at')->nullable()->after('chunked_at');
        });
        Schema::table('game_dlcs', function (Blueprint $table) {
            $table->timestamp('chunked_at')->nullable()->index()->after('program_id');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('update_chunked_at');
        });
        Schema::table('game_dlcs', function (Blueprint $table) {
            $table->dropColumn('chunked_at');
        });
    }
};
