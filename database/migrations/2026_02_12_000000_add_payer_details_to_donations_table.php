<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->string('payer_id', 64)->nullable()->after('transaction_id');
            $table->string('payer_email')->nullable()->after('payer_id');
            $table->string('payer_name')->nullable()->after('payer_email');
        });
    }

    public function down(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->dropColumn(['payer_id', 'payer_email', 'payer_name']);
        });
    }
};
