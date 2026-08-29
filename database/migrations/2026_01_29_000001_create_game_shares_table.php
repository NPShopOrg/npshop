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
        Schema::create('game_shares', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_id'); // Quem está compartilhando
            $table->unsignedBigInteger('game_id'); // Jogo base sendo compartilhado
            $table->string('share_token', 64)->unique(); // Token único para acesso
            $table->boolean('is_active')->default(true); // Se o compartilhamento está ativo
            $table->text('description')->nullable(); // Descrição opcional do compartilhamento
            $table->timestamps();

            $table->foreign('owner_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('game_id')->references('id')->on('games')->onDelete('cascade');
            
            // Índices para performance
            $table->index('share_token');
            $table->index(['owner_id', 'is_active']);
        });

        // Tabela para rastrear acessos aos compartilhamentos
        Schema::create('game_share_accesses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('share_id');
            $table->unsignedBigInteger('user_id')->nullable(); // Usuário que acessou (null se não autenticado)
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('accessed_at');

            $table->foreign('share_id')->references('id')->on('game_shares')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
            
            $table->index('share_id');
            $table->index('accessed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_share_accesses');
        Schema::dropIfExists('game_shares');
    }
};
