<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico perfil <-> console.
 *
 * profiles.device_id guarda o console ATUAL (lookup rápido). Esta tabela guarda TODOS os
 * consoles em que o perfil já apareceu, permitindo rastrear migração de perfil entre
 * consoles (conta -> perfil -> console, incluindo consoles passados).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('console_profile_links', function (Blueprint $table) {
            $table->id();

            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->string('device_id', 64)->index(); // 16/32/40-hex

            $table->boolean('is_active')->default(true); // console atual do perfil
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();

            $table->timestamps();

            $table->unique(['profile_id', 'device_id']);
            $table->index(['device_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('console_profile_links');
    }
};
