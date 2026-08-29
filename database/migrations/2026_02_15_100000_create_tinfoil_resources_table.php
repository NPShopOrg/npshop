<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tinfoil_resources', function (Blueprint $table) {
            $table->id();
            $table->string('title_id')->unique();
            $table->string('banner_url')->nullable();
            $table->string('banner_path')->nullable();
            $table->string('icon_url')->nullable();
            $table->string('icon_path')->nullable();
            $table->text('description')->nullable();
            $table->json('fields')->nullable();
            $table->timestamp('scraped_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tinfoil_resources');
    }
};
