<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->string('referral_code_used', 32)->nullable()->after('credits_applied');
            $table->unsignedBigInteger('referral_user_id')->nullable()->after('referral_code_used');
            $table->decimal('referral_discount_applied', 10, 2)->default(0)->after('referral_user_id');
            $table->unsignedBigInteger('referral_bonus_bytes')->default(0)->after('referral_discount_applied');
            $table->decimal('referral_commission_amount', 10, 2)->default(0)->after('referral_bonus_bytes');
            $table->timestamp('referral_commission_credited_at')->nullable()->after('referral_commission_amount');

            $table->index('referral_user_id');
            $table->index('referral_code_used');
        });

        Schema::table('donations', function (Blueprint $table) {
            $table->foreign('referral_user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->dropForeign(['referral_user_id']);
            $table->dropIndex(['referral_user_id']);
            $table->dropIndex(['referral_code_used']);
            $table->dropColumn([
                'referral_code_used',
                'referral_user_id',
                'referral_discount_applied',
                'referral_bonus_bytes',
                'referral_commission_amount',
                'referral_commission_credited_at',
            ]);
        });
    }
};

