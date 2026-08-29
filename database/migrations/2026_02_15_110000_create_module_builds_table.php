<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_builds', function (Blueprint $table) {
            $table->id();
            $table->string('title_id', 16);
            $table->string('build_id')->nullable();
            $table->string('name')->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['title_id', 'build_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_builds');
    }
};
