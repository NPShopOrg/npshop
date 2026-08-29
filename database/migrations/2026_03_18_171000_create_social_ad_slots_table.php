<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_ad_slots', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('headline', 120);
            $table->string('cta_label', 40)->default('Saiba mais');
            $table->text('body')->nullable();
            $table->string('image_url', 2048)->nullable();
            $table->string('target_url', 2048);
            $table->unsignedSmallInteger('frequency')->default(6);
            $table->unsignedInteger('impression_count')->default(0);
            $table->unsignedInteger('click_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'starts_at', 'ends_at'], 'social_ad_slots_active_window_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_ad_slots');
    }
};
