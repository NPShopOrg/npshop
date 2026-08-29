<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            if (!Schema::hasColumn('donations', 'product_type')) {
                $table->string('product_type', 20)->default('donation')->after('status');
            }
            if (!Schema::hasColumn('donations', 'product_code')) {
                $table->string('product_code', 64)->nullable()->after('product_type');
            }
            if (!Schema::hasColumn('donations', 'product_name')) {
                $table->string('product_name', 120)->nullable()->after('product_code');
            }
            if (!Schema::hasColumn('donations', 'bytes_granted')) {
                $table->unsignedBigInteger('bytes_granted')->default(0)->after('product_name');
            }
            if (!Schema::hasColumn('donations', 'credits_applied')) {
                $table->decimal('credits_applied', 10, 2)->default(0)->after('bytes_granted');
            }
            if (!Schema::hasColumn('donations', 'benefits_applied_at')) {
                $table->timestamp('benefits_applied_at')->nullable()->after('paid_at');
            }
            if (!Schema::hasColumn('donations', 'benefits_apply_error')) {
                $table->text('benefits_apply_error')->nullable()->after('benefits_applied_at');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'subscription_plan_code')) {
                $table->string('subscription_plan_code', 64)->nullable()->after('plan');
            }
            if (!Schema::hasColumn('users', 'subscription_started_at')) {
                $table->timestamp('subscription_started_at')->nullable()->after('subscription_plan_code');
            }
        });
    }

    public function down(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $columns = [
                'product_type',
                'product_code',
                'product_name',
                'bytes_granted',
                'credits_applied',
                'benefits_applied_at',
                'benefits_apply_error',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('donations', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('users', function (Blueprint $table) {
            foreach (['subscription_plan_code', 'subscription_started_at'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

