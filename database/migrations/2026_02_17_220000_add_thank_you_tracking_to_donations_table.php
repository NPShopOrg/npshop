<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            if (!Schema::hasColumn('donations', 'thank_you_sent_at')) {
                $table->timestamp('thank_you_sent_at')->nullable()->after('paid_at');
            }
            if (!Schema::hasColumn('donations', 'thank_you_sent_to')) {
                $table->string('thank_you_sent_to')->nullable()->after('thank_you_sent_at');
            }
            if (!Schema::hasColumn('donations', 'thank_you_send_error')) {
                $table->text('thank_you_send_error')->nullable()->after('thank_you_sent_to');
            }
        });
    }

    public function down(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $drops = [];
            foreach (['thank_you_sent_at', 'thank_you_sent_to', 'thank_you_send_error'] as $col) {
                if (Schema::hasColumn('donations', $col)) {
                    $drops[] = $col;
                }
            }
            if (!empty($drops)) {
                $table->dropColumn($drops);
            }
        });
    }
};

