<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ldn_relay_nodes', function (Blueprint $table) {
            $table->id();
            $table->string('console_id', 96)->unique();
            $table->string('nickname', 80)->nullable();
            $table->string('last_ip', 64)->nullable();
            $table->unsignedSmallInteger('last_port')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('ldn_relay_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('room_code', 32)->unique();
            $table->string('game_id', 32)->index();
            $table->foreignId('host_node_id')->constrained('ldn_relay_nodes')->cascadeOnDelete();
            $table->string('status', 16)->default('open')->index();
            $table->unsignedSmallInteger('max_peers')->default(8);
            $table->string('region', 12)->nullable()->index();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamp('closed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('ldn_relay_session_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('ldn_relay_sessions')->cascadeOnDelete();
            $table->foreignId('node_id')->constrained('ldn_relay_nodes')->cascadeOnDelete();
            $table->timestamp('last_poll_at')->nullable();
            $table->unsignedBigInteger('last_ack_packet_id')->default(0);
            $table->timestamps();

            $table->unique(['session_id', 'node_id']);
        });

        Schema::create('ldn_relay_packets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('ldn_relay_sessions')->cascadeOnDelete();
            $table->foreignId('from_node_id')->constrained('ldn_relay_nodes')->cascadeOnDelete();
            $table->foreignId('to_node_id')->constrained('ldn_relay_nodes')->cascadeOnDelete();
            $table->mediumText('payload');
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->index(['session_id', 'to_node_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ldn_relay_packets');
        Schema::dropIfExists('ldn_relay_session_members');
        Schema::dropIfExists('ldn_relay_sessions');
        Schema::dropIfExists('ldn_relay_nodes');
    }
};

