<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait BandwidthSchema
{
    protected function rebuildBandwidthTables(): void
    {
        Schema::dropIfExists('download_grants');
        Schema::dropIfExists('usage_windows');
        Schema::dropIfExists('bandwidth_credits');
        Schema::dropIfExists('bunny_log_cursors');
        Schema::dropIfExists('donations');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('username')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->integer('plan')->nullable();
            $table->string('type', 20)->nullable();
            $table->string('subscription_plan_code')->nullable();
            $table->date('plan_expire_date')->nullable();
            $table->boolean('premium_grant_lifetime')->default(false);
            $table->date('premium_granted_from')->nullable();
            $table->date('premium_granted_until')->nullable();
            $table->string('premium_grant_plan_code')->nullable();
            $table->timestamps();
        });

        Schema::create('donations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('referral_user_id')->nullable();
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('status')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('usage_windows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('window_key', 16);
            $table->unsignedBigInteger('bytes_used')->default(0);
            $table->unsignedBigInteger('bytes_limit');
            $table->timestamps();
            $table->unique(['user_id', 'window_key']);
        });

        Schema::create('download_grants', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 36)->unique();
            $table->unsignedBigInteger('user_id');
            $table->string('device_id', 64);
            $table->string('file_id', 128);
            $table->unsignedBigInteger('bytes_expected');
            $table->unsignedBigInteger('bytes_accounted')->default(0);
            $table->unsignedBigInteger('bytes_reported')->default(0);
            $table->string('accounting_source', 32)->default('none');
            $table->timestamp('accounted_at')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->string('status', 20)->default('issued');
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index('user_id');
            $table->index('created_at');
            $table->index('status');
        });

        Schema::create('bandwidth_credits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('donation_id')->nullable();
            $table->string('source_type', 32)->default('topup');
            $table->string('source_code')->nullable();
            $table->unsignedBigInteger('granted_bytes');
            $table->unsignedBigInteger('remaining_bytes');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bunny_log_cursors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pull_zone_id');
            $table->date('log_date');
            $table->unsignedBigInteger('last_line_index')->default(0);
            $table->timestamps();
            $table->unique(['pull_zone_id', 'log_date']);
        });
    }
}
