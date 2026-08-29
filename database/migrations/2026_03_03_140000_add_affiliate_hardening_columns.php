<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('affiliate_clicks', function (Blueprint $table) {
            $table->text('redirect_url')->nullable()->after('destination_url');
            $table->unsignedInteger('provider_response_time_ms')->nullable()->after('redirect_url');
        });

        Schema::table('game_purchase_links', function (Blueprint $table) {
            $table->unsignedSmallInteger('last_http_status')->nullable()->after('last_checked_at');
        });

        Schema::table('marketplace_offers', function (Blueprint $table) {
            $table->timestamp('last_checked_at')->nullable()->after('ends_at');
            $table->unsignedSmallInteger('last_http_status')->nullable()->after('last_checked_at');
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_offers', function (Blueprint $table) {
            $table->dropColumn(['last_checked_at', 'last_http_status']);
        });

        Schema::table('game_purchase_links', function (Blueprint $table) {
            $table->dropColumn('last_http_status');
        });

        Schema::table('affiliate_clicks', function (Blueprint $table) {
            $table->dropColumn(['redirect_url', 'provider_response_time_ms']);
        });
    }
};
