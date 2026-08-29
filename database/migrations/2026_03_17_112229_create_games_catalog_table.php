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
        Schema::create('games_catalog', function (Blueprint $table) {
            $table->id();
            $table->string('titleid', 16)->unique();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('announced_at')->nullable();
            $table->timestamps();

            $table->index('titleid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('games_catalog');
    }
};
