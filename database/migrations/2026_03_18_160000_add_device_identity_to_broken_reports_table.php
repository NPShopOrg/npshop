<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('broken_reports', function (Blueprint $table) {
            if (!Schema::hasColumn('broken_reports', 'device_id')) {
                $table->string('device_id', 64)->nullable()->after('user_id');
            }

            if (!Schema::hasColumn('broken_reports', 'device_fingerprint')) {
                $table->string('device_fingerprint', 64)->nullable()->after('device_id');
            }

            $table->index(['reason', 'auto_detected', 'device_fingerprint'], 'broken_reports_reason_auto_device_fp_idx');
            $table->index(['game_id', 'reason', 'auto_detected', 'device_fingerprint'], 'broken_reports_game_reason_auto_device_fp_idx');
        });
    }

    public function down(): void
    {
        Schema::table('broken_reports', function (Blueprint $table) {
            $table->dropIndex('broken_reports_reason_auto_device_fp_idx');
            $table->dropIndex('broken_reports_game_reason_auto_device_fp_idx');

            if (Schema::hasColumn('broken_reports', 'device_fingerprint')) {
                $table->dropColumn('device_fingerprint');
            }

            if (Schema::hasColumn('broken_reports', 'device_id')) {
                $table->dropColumn('device_id');
            }
        });
    }
};
