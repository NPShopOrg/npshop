<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('ldn_relay_instances', function (Blueprint $table) {
            $table->id();
            $table->uuid('relay_uuid')->unique();
            $table->string('room_code')->index();
            $table->string('game_id')->nullable();
            $table->string('docker_container_id')->nullable();
            $table->string('docker_container_name')->nullable();
            $table->string('public_host');
            $table->integer('public_port');
            $table->integer('internal_port')->nullable();
            $table->string('status')->default('creating'); // creating, running, unhealthy, stopped
            $table->string('health_status')->default('unknown');
            $table->integer('current_players')->default(0);
            $table->integer('max_players')->default(8);
            $table->string('region')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ldn_relay_presence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('relay_instance_id')->constrained('ldn_relay_instances')->onDelete('cascade');
            $table->string('console_id')->index();
            $table->string('nickname')->nullable();
            $table->string('game_id')->nullable();
            $table->string('room_code')->index();
            $table->timestamp('last_seen_at');
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('ldn_relay_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('relay_instance_id')->constrained('ldn_relay_instances')->onDelete('cascade');
            $table->float('cpu_usage')->default(0);
            $table->float('ram_usage')->default(0);
            $table->integer('player_count')->default(0);
            $table->integer('packets_per_second')->default(0);
            $table->integer('uptime_seconds')->default(0);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('ldn_relay_metrics');
        Schema::dropIfExists('ldn_relay_presence');
        Schema::dropIfExists('ldn_relay_instances');
    }
};
