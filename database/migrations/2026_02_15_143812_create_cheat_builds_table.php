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
        Schema::create('cheat_builds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cheat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_build_id')->nullable()->constrained('module_builds')->nullOnDelete();
            $table->string('build_label')->nullable();
            $table->text('compatibility_notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cheat_builds');
    }
};
