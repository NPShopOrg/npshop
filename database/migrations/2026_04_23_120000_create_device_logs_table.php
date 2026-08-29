<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_logs', function (Blueprint $table) {
            $table->id();
            $table->string('device_id', 64)->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('session_id', 120)->nullable()->index();
            $table->string('source', 64)->default('app')->index();
            $table->string('level', 16)->default('info')->index();
            $table->longText('message');
            $table->json('context')->nullable();
            $table->unsignedSmallInteger('telemetry_version')->nullable();
            $table->string('app_version', 64)->nullable()->index();
            $table->integer('sysmodule_version')->nullable();
            $table->string('program_id', 32)->nullable();
            $table->string('hos_version', 32)->nullable();
            $table->string('firmware_version', 64)->nullable();
            $table->string('cfw', 64)->nullable();
            $table->string('cfw_version', 64)->nullable();
            $table->string('atmosphere_version', 64)->nullable();
            $table->string('console_model', 64)->nullable();
            $table->string('current_ip', 64)->nullable();
            $table->string('network_type', 32)->nullable();
            $table->boolean('network_connected')->nullable();
            $table->unsignedTinyInteger('wifi_percent')->nullable();
            $table->boolean('applet_mode')->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('occurred_at')->nullable()->index();
            $table->timestamps();

            $table->index(['created_at', 'session_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_logs');
    }
};
