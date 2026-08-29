<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            if (!Schema::hasColumn('games', 'age_rating')) {
                $table->string('age_rating', 8)->nullable()->index()->after('description');
            }
        });

        Schema::table('gamedata', function (Blueprint $table) {
            if (!Schema::hasColumn('gamedata', 'age_rating')) {
                $table->string('age_rating', 8)->nullable()->index()->after('rating');
            }
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            if (Schema::hasColumn('games', 'age_rating')) {
                $table->dropColumn('age_rating');
            }
        });

        Schema::table('gamedata', function (Blueprint $table) {
            if (Schema::hasColumn('gamedata', 'age_rating')) {
                $table->dropColumn('age_rating');
            }
        });
    }
};
