<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ldn_relay_runtime_stats', function (Blueprint $table) {
            $table->id();
            $table->string('name', 48)->unique();
            $table->string('bind_host', 64)->nullable();
            $table->unsignedInteger('bind_port')->nullable();
            $table->unsignedInteger('pid')->nullable();
            $table->string('status', 16)->default('stopped')->index();
            $table->unsignedBigInteger('packets_in')->default(0);
            $table->unsignedBigInteger('packets_out')->default(0);
            $table->unsignedBigInteger('errors')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('last_packet_at')->nullable();
            $table->timestamp('last_heartbeat_at')->nullable()->index();
            $table->timestamp('stopped_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ldn_relay_runtime_stats');
    }
};

