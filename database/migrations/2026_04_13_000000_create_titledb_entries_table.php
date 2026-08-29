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
        Schema::create('titledb_entries', function (Blueprint $table) {
            $table->id();
            $table->string('titleid', 16)->unique();
            $table->string('title')->nullable();
            $table->boolean('has_updates')->default(false);
            $table->json('versions')->nullable();
            $table->json('cheats')->nullable();
            $table->json('cnmts')->nullable();
            $table->json('ncas')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('titledb_entries');
    }
};
