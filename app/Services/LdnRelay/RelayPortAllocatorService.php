<?php

namespace App\Services\LdnRelay;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RelayPortAllocatorService
{
    /**
     * Aloca uma porta livre para um novo relay.
     */
    public function allocatePort(): ?int
    {
        $start = config('ldn-relay.relay_port_range_start', 12000);
        $end = config('ldn-relay.relay_port_range_end', 13000);

        // Bloqueia a tabela para evitar race conditions
        return DB::transaction(function () use ($start, $end) {
            $usedPorts = DB::table('ldn_relay_instances')
                ->whereIn('status', ['creating', 'running', 'unhealthy'])
                ->pluck('public_port')
                ->toArray();

            for ($port = $start; $port <= $end; $port++) {
                if (!in_array($port, $usedPorts)) {
                    return $port;
                }
            }

            Log::error("No free ports available for LDN relay allocation.");
            return null;
        });
    }
}
