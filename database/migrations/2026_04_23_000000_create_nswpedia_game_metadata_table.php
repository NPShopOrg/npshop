<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nswpedia_game_metadata', function (Blueprint $table) {
            $table->id();
            $table->string('titleid', 16)->index();
            $table->unsignedBigInteger('game_id')->nullable()->index();

            $table->string('source_url', 1024)->nullable();
            $table->string('source_slug', 255)->nullable();
            $table->unsignedBigInteger('source_post_id')->nullable();
            $table->string('source_title', 255)->nullable();
            $table->string('source_search_query', 255)->nullable();
            $table->unsignedTinyInteger('match_score')->nullable();
            $table->timestamp('source_published_at')->nullable();
            $table->timestamp('source_updated_at')->nullable();

            $table->string('version', 64)->nullable();
            $table->string('required_firmware', 255)->nullable();
            $table->string('language', 255)->nullable();
            $table->string('file_size', 128)->nullable();

            $table->text('description')->nullable();
            $table->text('installation_instruction')->nullable();
            $table->text('mod_notes')->nullable();
            $table->text('cheats_usage')->nullable();

            $table->json('useful_links_json')->nullable();
            $table->json('extra_fields')->nullable();
            $table->json('screenshots_json')->nullable();
            $table->json('raw_json')->nullable();
            $table->timestamp('last_synced_at')->nullable()->index();
            $table->timestamps();

            $table->unique('titleid', 'nswpedia_game_metadata_titleid_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nswpedia_game_metadata');
    }
};
