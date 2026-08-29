<?php

namespace App\Services\LdnRelay;

use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use App\Services\LdnRelay\RelayPortAllocatorService;
use App\Services\LdnRelay\RelayDockerService;
use Carbon\Carbon;
use Exception;

class RelayRoomService
{
    public function __construct(
        private RelayPortAllocatorService $portAllocator,
        private RelayDockerService $dockerService
    ) {}

    /**
     * Cria uma nova sala e sobe o relay dinamicamente.
     */
    public function createRoom(string $gameId = null): ?array
    {
        $roomCode = strtoupper(Str::random(6));
        $port = $this->portAllocator->allocatePort();

        if (!$port) {
            throw new Exception("Não foi possível alocar uma porta para o relay.");
        }

        $containerId = $this->dockerService->createContainer($roomCode, $port);

        if (!$containerId) {
            throw new Exception("Falha ao criar o container do relay.");
        }

        $uuid = Str::uuid()->toString();

        DB::table('ldn_relay_instances')->insert([
            'relay_uuid' => $uuid,
            'room_code' => $roomCode,
            'game_id' => $gameId,
            'docker_container_id' => $containerId,
            'docker_container_name' => "npshop-relay-{$roomCode}",
            'public_host' => config('ldn-relay.relay_public_host'),
            'public_port' => $port,
            'internal_port' => 11451,
            'status' => 'running',
            'health_status' => 'healthy',
            'region' => config('ldn-relay.relay_region'),
            'started_at' => Carbon::now(),
            'last_seen_at' => Carbon::now(),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        return [
            'room_code' => $roomCode,
            'relay_host' => config('ldn-relay.relay_public_host'),
            'relay_port' => $port,
        ];
    }
}
