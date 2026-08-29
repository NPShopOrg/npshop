<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->string('billing_interval', 16)->default('annual')->after('product_code');
            $table->decimal('coins_value', 10, 4)->nullable()->after('billing_interval');
            $table->char('country_code', 2)->nullable()->after('coins_value');
            $table->string('stripe_subscription_id', 255)->nullable()->after('country_code');
            $table->string('mp_preapproval_id', 255)->nullable()->after('stripe_subscription_id');

            $table->index('stripe_subscription_id', 'donations_stripe_sub_idx');
            $table->index('mp_preapproval_id', 'donations_mp_preapproval_idx');
        });
    }

    public function down(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->dropIndex('donations_stripe_sub_idx');
            $table->dropIndex('donations_mp_preapproval_idx');
            $table->dropColumn([
                'billing_interval',
                'coins_value',
                'country_code',
                'stripe_subscription_id',
                'mp_preapproval_id',
            ]);
        });
    }
};
