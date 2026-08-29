<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('gamedata')) {
            return;
        }

        Schema::table('gamedata', function (Blueprint $table) {
            if (!Schema::hasColumn('gamedata', 'screenshots_json')) {
                $table->json('screenshots_json')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('gamedata')) {
            return;
        }

        Schema::table('gamedata', function (Blueprint $table) {
            if (Schema::hasColumn('gamedata', 'screenshots_json')) {
                $table->dropColumn('screenshots_json');
            }
        });
    }
};

