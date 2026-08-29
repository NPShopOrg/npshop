<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feed de atividade do hub social: cada linha é um evento (post, adição à
 * biblioteca, conquista, progresso) com um dedupe_key estável para idempotência.
 * As reações se ligam a esses eventos por id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_events', function (Blueprint $table) {
            $table->id();
            $table->string('dedupe_key', 191)->unique();
            $table->unsignedBigInteger('user_id')->index(); // ator
            $table->string('type', 20)->index();            // post|library|achievement|progress
            $table->string('title_id', 32)->nullable();
            $table->unsignedBigInteger('ref_id')->nullable(); // ex.: post id
            $table->string('headline', 255);
            $table->string('icon', 40)->default('bi-dot');
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('activity_reactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('activity_event_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('reaction', 20)->default('like');
            $table->timestamps();

            $table->unique(['activity_event_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_reactions');
        Schema::dropIfExists('activity_events');
    }
};
