<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hb_mod_packs', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('name', 160);
            $table->string('base_title_id', 16);
            $table->string('version', 64);
            $table->text('description')->nullable();
            $table->json('target_build_ids')->nullable();
            $table->json('files');
            $table->json('install_instructions')->nullable();
            $table->json('rollback_instructions')->nullable();
            $table->string('manifest_sha256', 64)->nullable();
            $table->string('min_app_version', 32)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['base_title_id', 'is_active', 'published_at'], 'hb_mod_packs_lookup_idx');
            $table->index('published_at', 'hb_mod_packs_published_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hb_mod_packs');
    }
};
