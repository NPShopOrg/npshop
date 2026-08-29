<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_badges', function (Blueprint $table) {
            if (!Schema::hasColumn('user_badges', 'is_manual')) {
                $table->boolean('is_manual')->default(false)->after('earned_at');
                $table->index(['user_id', 'is_manual']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_badges', function (Blueprint $table) {
            if (Schema::hasColumn('user_badges', 'is_manual')) {
                $table->dropIndex(['user_id', 'is_manual']);
                $table->dropColumn('is_manual');
            }
        });
    }
};
