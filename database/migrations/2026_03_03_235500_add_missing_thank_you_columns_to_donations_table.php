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
            if (!Schema::hasColumn('donations', 'thank_you_sent_at')) {
                $table->timestamp('thank_you_sent_at')->nullable()->after('benefits_apply_error');
            }

            if (!Schema::hasColumn('donations', 'thank_you_sent_to')) {
                $table->string('thank_you_sent_to', 191)->nullable()->after('thank_you_sent_at');
            }

            if (!Schema::hasColumn('donations', 'thank_you_send_error')) {
                $table->text('thank_you_send_error')->nullable()->after('thank_you_sent_to');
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
                Schema::hasColumn('donations', 'thank_you_sent_at') ? 'thank_you_sent_at' : null,
                Schema::hasColumn('donations', 'thank_you_sent_to') ? 'thank_you_sent_to' : null,
                Schema::hasColumn('donations', 'thank_you_send_error') ? 'thank_you_send_error' : null,
            ]);

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
