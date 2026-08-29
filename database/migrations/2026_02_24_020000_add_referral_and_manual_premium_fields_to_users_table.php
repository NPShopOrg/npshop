<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'referral_code')) {
                $table->string('referral_code', 32)->nullable()->unique()->after('username');
            }
            if (!Schema::hasColumn('users', 'referred_by_user_id')) {
                $table->unsignedBigInteger('referred_by_user_id')->nullable()->after('referral_code');
                $table->index('referred_by_user_id');
            }
            if (!Schema::hasColumn('users', 'referral_commission_balance')) {
                $table->decimal('referral_commission_balance', 10, 2)->default(0)->after('referred_by_user_id');
            }

            if (!Schema::hasColumn('users', 'premium_grant_lifetime')) {
                $table->boolean('premium_grant_lifetime')->default(false)->after('plan_expire_date');
                $table->index('premium_grant_lifetime');
            }
            if (!Schema::hasColumn('users', 'premium_granted_until')) {
                $table->date('premium_granted_until')->nullable()->after('premium_grant_lifetime');
                $table->index('premium_granted_until');
            }
            if (!Schema::hasColumn('users', 'premium_grant_plan_code')) {
                $table->string('premium_grant_plan_code', 64)->nullable()->after('premium_granted_until');
            }
            if (!Schema::hasColumn('users', 'premium_grant_source')) {
                $table->string('premium_grant_source', 64)->nullable()->after('premium_grant_plan_code');
            }
            if (!Schema::hasColumn('users', 'premium_grant_note')) {
                $table->string('premium_grant_note', 255)->nullable()->after('premium_grant_source');
            }
            if (!Schema::hasColumn('users', 'premium_granted_by')) {
                $table->unsignedBigInteger('premium_granted_by')->nullable()->after('premium_grant_note');
                $table->index('premium_granted_by');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'referred_by_user_id')) {
                $table->foreign('referred_by_user_id')->references('id')->on('users')->nullOnDelete();
            }
            if (Schema::hasColumn('users', 'premium_granted_by')) {
                $table->foreign('premium_granted_by')->references('id')->on('users')->nullOnDelete();
            }
        });

        if (Schema::hasColumn('users', 'referral_code')) {
            $existingIds = DB::table('users')->select('id')->whereNull('referral_code')->pluck('id');
            foreach ($existingIds as $id) {
                DB::table('users')
                    ->where('id', $id)
                    ->update(['referral_code' => 'NP' . strtoupper(base_convert((string) $id, 10, 36))]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['referred_by_user_id']);
            $table->dropForeign(['premium_granted_by']);
            $table->dropIndex(['referred_by_user_id']);
            $table->dropIndex(['premium_granted_until']);
            $table->dropIndex(['premium_grant_lifetime']);
            $table->dropIndex(['premium_granted_by']);

            $table->dropColumn([
                'referral_code',
                'referred_by_user_id',
                'referral_commission_balance',
                'premium_grant_lifetime',
                'premium_granted_until',
                'premium_grant_plan_code',
                'premium_grant_source',
                'premium_grant_note',
                'premium_granted_by',
            ]);
        });
    }
};
