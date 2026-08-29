<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('donations')) {
            return;
        }

        Schema::table('donations', function (Blueprint $table) {
            if (!Schema::hasColumn('donations', 'discord_notification_queued_at')) {
                $table->timestamp('discord_notification_queued_at')->nullable()->after('thank_you_send_error');
            }

            if (!Schema::hasColumn('donations', 'discord_notification_sent_at')) {
                $table->timestamp('discord_notification_sent_at')->nullable()->after('discord_notification_queued_at');
            }

            if (!Schema::hasColumn('donations', 'discord_notification_error')) {
                $table->text('discord_notification_error')->nullable()->after('discord_notification_sent_at');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('donations')) {
            return;
        }

        Schema::table('donations', function (Blueprint $table) {
            $columns = array_filter([
                Schema::hasColumn('donations', 'discord_notification_error') ? 'discord_notification_error' : null,
                Schema::hasColumn('donations', 'discord_notification_sent_at') ? 'discord_notification_sent_at' : null,
                Schema::hasColumn('donations', 'discord_notification_queued_at') ? 'discord_notification_queued_at' : null,
            ]);

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
