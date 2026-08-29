<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sysmodule_install_jobs', function (Blueprint $table) {
            $table->string('title_id', 16)->nullable()->after('game_id')->index();
            $table->string('delete_mode', 32)->nullable()->after('title_id');
            $table->string('idempotency_key', 64)->nullable()->after('action')->index();
            $table->index(['device_id', 'action', 'title_id', 'status'], 'sysmod_jobs_device_action_title_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('sysmodule_install_jobs', function (Blueprint $table) {
            $table->dropIndex('sysmod_jobs_device_action_title_status_idx');
            $table->dropColumn(['title_id', 'delete_mode', 'idempotency_key']);
        });
    }
};
