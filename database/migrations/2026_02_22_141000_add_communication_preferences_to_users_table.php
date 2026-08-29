<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'notify_email_system')) {
                $table->boolean('notify_email_system')->default(true)->after('save_storage_provider');
            }
            if (!Schema::hasColumn('users', 'notify_email_news')) {
                $table->boolean('notify_email_news')->default(true)->after('notify_email_system');
            }
            if (!Schema::hasColumn('users', 'notify_push_enabled')) {
                $table->boolean('notify_push_enabled')->default(true)->after('notify_email_news');
            }
            if (!Schema::hasColumn('users', 'notify_push_system')) {
                $table->boolean('notify_push_system')->default(true)->after('notify_push_enabled');
            }
            if (!Schema::hasColumn('users', 'notify_push_news')) {
                $table->boolean('notify_push_news')->default(true)->after('notify_push_system');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['notify_email_system','notify_email_news','notify_push_enabled','notify_push_system','notify_push_news'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
