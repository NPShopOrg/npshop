<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hb_app_beta_accesses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('device_id', 64)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_active'], 'hb_app_beta_access_user_idx');
            $table->index(['device_id', 'is_active'], 'hb_app_beta_access_device_idx');
            $table->index('expires_at', 'hb_app_beta_access_expires_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hb_app_beta_accesses');
    }
};
