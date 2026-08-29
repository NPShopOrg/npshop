<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('console_states')) {
            return;
        }

        Schema::table('console_states', function (Blueprint $table) {
            $table->index(['user_id', 'last_seen_at'], 'console_states_user_last_seen_idx');
            $table->index('report_at', 'console_states_report_at_idx');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('console_states')) {
            return;
        }

        Schema::table('console_states', function (Blueprint $table) {
            $table->dropIndex('console_states_user_last_seen_idx');
            $table->dropIndex('console_states_report_at_idx');
        });
    }
};

