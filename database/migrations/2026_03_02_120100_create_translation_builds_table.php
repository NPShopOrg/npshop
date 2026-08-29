<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('translation_builds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('translation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_build_id')->nullable()->constrained('module_builds')->nullOnDelete();
            $table->string('build_id', 32)->index();
            $table->string('build_label')->nullable();
            $table->text('compatibility_notes')->nullable();
            $table->timestamps();

            $table->unique(['translation_id', 'build_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_builds');
    }
};
