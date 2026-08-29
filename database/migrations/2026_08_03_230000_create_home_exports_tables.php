<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico de exports do NPHome. Cada export gera um save NOVO no Drive do user
 * (convenção NPShop, listável/restaurável pelo console). A descrição do save
 * (game_name "… · NPHome #<id>") aponta pra a linha aqui, consultável na NPHome.
 * Header + items desde já (multi-seleção de Pokémon é Fase 3.2 — sem remigração).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_exports', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('target_titleid', 16);
            $t->string('format', 8)->default('pk8');
            $t->uuid('save_id')->nullable();          // saves.id (uuid) do save gerado
            $t->string('gdrive_file_id')->nullable();
            $t->unsignedInteger('count')->default(1);
            $t->string('summary')->nullable();        // resumo humano (ex.: "+Diggersby → Box 32/Slot 30")
            $t->string('status', 16)->default('done'); // pending|done|failed
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
        });

        Schema::create('home_export_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('export_id')->index();
            $t->unsignedBigInteger('home_pokemon_id')->nullable();
            $t->unsignedInteger('dex_num')->default(0);
            $t->unsignedInteger('forme_num')->default(0);
            $t->string('nickname')->nullable();
            $t->unsignedSmallInteger('level')->nullable();
            $t->boolean('is_shiny')->default(false);
            $t->unsignedInteger('box')->default(0);
            $t->unsignedInteger('slot')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_export_items');
        Schema::dropIfExists('home_exports');
    }
};
