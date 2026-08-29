<?php

namespace App\Services\LdnRelay;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Services\LdnRelay\RelayDockerService;

class RelayLifecycleService
{
    public function __construct(
        private RelayDockerService $dockerService
    ) {}

    /**
     * Verifica e destrói relays ociosos (vazios por X minutos)
     */
    public function cleanupIdleRelays()
    {
        $cleanupMinutes = config('ldn-relay.relay_cleanup_minutes', 5);
        $threshold = Carbon::now()->subMinutes($cleanupMinutes);

        $idleRelays = DB::table('ldn_relay_instances')
            ->where('status', 'running')
            ->where('current_players', 0)
            ->where('last_seen_at', '<', $threshold)
            ->get();

        foreach ($idleRelays as $relay) {
            Log::info("Cleaning up idle relay {$relay->room_code} (Port: {$relay->public_port})");

            $this->dockerService->destroyContainer($relay->docker_container_name);

            DB::table('ldn_relay_instances')
                ->where('id', $relay->id)
                ->update([
                    'status' => 'stopped',
                    'stopped_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);
        }
    }
}
