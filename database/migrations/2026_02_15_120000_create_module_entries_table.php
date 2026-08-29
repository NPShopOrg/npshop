<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('module_build_id')->constrained('module_builds')->cascadeOnDelete();
            $table->enum('module_type', ['translation', 'cheat']);
            $table->string('key')->nullable();
            $table->string('label')->nullable();
            $table->text('description')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_entries');
    }
};
