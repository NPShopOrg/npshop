<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'primary_badge_id')) {
                $table->unsignedBigInteger('primary_badge_id')->nullable()->after('two_factor_enabled');
                $table->index('primary_badge_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'primary_badge_id')) {
                $table->dropIndex(['primary_badge_id']);
                $table->dropColumn('primary_badge_id');
            }
        });
    }
};

