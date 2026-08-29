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
        Schema::create('game_purchase_links', function (Blueprint $table) {
            $table->id();
            $table->string('titleid', 16)->index();
            $table->string('region', 8)->nullable()->index();
            $table->string('provider', 32)->index();
            $table->string('label', 120);
            $table->string('url', 2048);
            $table->boolean('is_affiliate')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(100);
            $table->string('currency', 8)->nullable();
            $table->decimal('price_amount', 10, 2)->nullable();
            $table->decimal('compare_at_amount', 10, 2)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['titleid', 'provider', 'region'], 'game_purchase_links_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_purchase_links');
    }
};
