<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('download_grants', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 36)->unique();
            $table->unsignedBigInteger('user_id');
            $table->string('device_id', 64);
            $table->string('file_id', 128);
            $table->unsignedBigInteger('bytes_expected');
            $table->unsignedBigInteger('bytes_accounted')->default(0);
            $table->enum('status', ['issued', 'active', 'completed', 'expired'])->default('issued');
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->index('user_id');
            $table->index('created_at');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('download_grants');
    }
};
