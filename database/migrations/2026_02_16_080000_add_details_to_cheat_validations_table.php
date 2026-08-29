<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cheat_validations', function (Blueprint $table) {
            $table->foreignId('cheat_id')->after('id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->after('cheat_id')->constrained()->cascadeOnDelete();
            $table->enum('result', ['works', 'fails'])->default('works');
            $table->text('notes')->nullable();
            $table->unique(['cheat_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('cheat_validations', function (Blueprint $table) {
            $table->dropUnique(['cheat_id', 'user_id']);
            $table->dropColumn(['result', 'notes']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropConstrainedForeignId('cheat_id');
        });
    }
};
