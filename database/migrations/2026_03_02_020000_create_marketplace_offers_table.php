<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_offers', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32)->index();
            $table->string('category', 64)->nullable()->index();
            $table->string('platform', 64)->nullable()->index();
            $table->string('title');
            $table->string('slug')->nullable()->index();
            $table->text('url');
            $table->text('image_url')->nullable();
            $table->decimal('price_amount', 10, 2)->nullable();
            $table->decimal('compare_at_amount', 10, 2)->nullable();
            $table->string('currency', 8)->nullable();
            $table->boolean('is_affiliate')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(100);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_offers');
    }
};
