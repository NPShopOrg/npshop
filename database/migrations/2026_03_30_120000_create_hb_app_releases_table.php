<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hb_app_releases', function (Blueprint $table) {
            $table->id();
            $table->string('version', 64);
            $table->string('channel', 16)->default('stable');
            $table->text('download_url');
            $table->longText('changelog')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_forced')->default(false);
            $table->string('min_supported_version', 64)->nullable();
            $table->string('asset_name', 255)->nullable();
            $table->string('source', 64)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['channel', 'is_active', 'published_at'], 'hb_app_releases_lookup_idx');
            $table->index('version', 'hb_app_releases_version_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hb_app_releases');
    }
};
