<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_watches', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('query');
            $table->string('category', 64)->nullable()->index();
            $table->string('provider', 32)->nullable()->index();
            $table->unsignedInteger('sort_order')->default(100);
            $table->boolean('is_active')->default(true)->index();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_watches');
    }
};
