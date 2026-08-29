<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'premium_granted_from')) {
                $table->date('premium_granted_from')
                    ->nullable()
                    ->after('premium_grant_lifetime');
                $table->index('premium_granted_from');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'premium_granted_from')) {
                $table->dropIndex(['premium_granted_from']);
                $table->dropColumn('premium_granted_from');
            }
        });
    }
};

