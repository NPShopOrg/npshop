<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bandwidth_credits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('donation_id')->nullable();
            $table->string('source_type', 32)->default('topup');
            $table->string('source_code', 64)->nullable();
            $table->unsignedBigInteger('granted_bytes');
            $table->unsignedBigInteger('remaining_bytes');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('donation_id')->references('id')->on('donations')->nullOnDelete();
            $table->index(['user_id', 'expires_at']);
            $table->index(['user_id', 'remaining_bytes']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bandwidth_credits');
    }
};
