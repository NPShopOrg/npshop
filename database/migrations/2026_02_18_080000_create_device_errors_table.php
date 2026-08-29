<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_errors', function (Blueprint $table) {
            $table->id();
            $table->string('device_id', 64)->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 64)->default('app')->index();
            $table->string('severity', 16)->default('error')->index();
            $table->string('code', 64)->nullable()->index();
            $table->string('message', 255);
            $table->json('context')->nullable();
            $table->string('app_version', 32)->nullable();
            $table->integer('sysmodule_version')->nullable();
            $table->string('hos_version', 32)->nullable();
            $table->string('firmware_version', 64)->nullable();
            $table->string('cfw', 64)->nullable();
            $table->string('cfw_version', 64)->nullable();
            $table->string('console_model', 64)->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_errors');
    }
};

