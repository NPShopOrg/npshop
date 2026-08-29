<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'premium_granted_until_at')) {
                $table->timestamp('premium_granted_until_at')->nullable()->after('premium_granted_until');
                $table->index('premium_granted_until_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'premium_granted_until_at')) {
                $table->dropIndex(['premium_granted_until_at']);
                $table->dropColumn('premium_granted_until_at');
            }
        });
    }
};

