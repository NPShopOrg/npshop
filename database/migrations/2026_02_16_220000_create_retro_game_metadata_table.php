<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retro_game_metadata', function (Blueprint $table) {
            $table->string('titleid', 16)->primary();
            $table->string('normalized_name', 255)->nullable();
            $table->string('console_code', 32)->nullable();
            $table->string('console_name', 64)->nullable();
            $table->string('region', 32)->nullable();

            $table->text('summary')->nullable();
            $table->string('genre', 255)->nullable();
            $table->string('developer', 255)->nullable();
            $table->string('publisher', 255)->nullable();
            $table->unsignedSmallInteger('release_year')->nullable();

            $table->string('cover_url', 1024)->nullable();
            $table->json('screenshots_json')->nullable();

            $table->string('source', 64)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->unsignedTinyInteger('match_score')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->json('raw_json')->nullable();

            $table->timestamps();

            $table->index(['console_code', 'normalized_name'], 'retro_meta_console_name_idx');
            $table->index(['source', 'source_id'], 'retro_meta_source_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retro_game_metadata');
    }
};

