<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Presença online do usuário (quem está online / em qual jogo / em qual sala).
 * Peça nova do social; o grafo de amigos REUSA user_follows (mútuo-aprovado = amigo)
 * e a ponte pro NEX é nintendo_accounts (user_id <-> nsa/PID). Uma linha por user,
 * heartbeat com TTL (expires_at) — sem heartbeat recente = offline.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_presence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('online')->default(false);
            $table->unsignedTinyInteger('presence_status')->default(0); // 0=offline,1=online,2=in-game,3=in-lobby
            $table->string('title_id', 16)->nullable();   // jogo atual (ex MK8D)
            $table->string('game_key', 32)->nullable();   // chave interna do jogo no nex-server
            $table->unsignedBigInteger('gathering_id')->nullable(); // sala/gathering NEX joinável
            $table->string('message', 120)->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index(); // TTL do heartbeat
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_presence');
    }
};
