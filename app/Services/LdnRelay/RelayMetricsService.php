<?php

namespace App\Services\LdnRelay;

use Illuminate\Support\Facades\DB;
use App\Services\LdnRelay\RelayPresenceService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class RelayMetricsService
{
    public function __construct(
        private RelayPresenceService $presenceService
    ) {}

    /**
     * Agrega as métricas do Redis para consolidá-las no MySQL de forma assíncrona.
     * Idealmente executado via Job a cada minuto.
     */
    public function flushMetricsToSql()
    {
        Log::info("Starting to flush Redis presence metrics to SQL DB.");

        // Força limpeza de inativos no Redis antes de registrar
        $this->presenceService->cleanupStaleUsers();

        $activeRooms = DB::table('ldn_relay_instances')
            ->where('status', 'running')
            ->get();

        $metricsToInsert = [];

        foreach ($activeRooms as $room) {
            // Em O(1), pegamos a contagem atualizada do Redis
            $playerCount = $this->presenceService->getRoomPlayerCount($room->room_code);
            
            // TODO: Consultar uso de CPU/RAM via Docker Stats se integrado.
            $cpuUsage = 0.0;
            $ramUsage = 0.0;

            $metricsToInsert[] = [
                'relay_instance_id' => $room->id,
                'cpu_usage' => $cpuUsage,
                'ram_usage' => $ramUsage,
                'player_count' => $playerCount,
                'packets_per_second' => 0, // Poderia ser obtido via API de admin do relay
                'uptime_seconds' => Carbon::parse($room->started_at)->diffInSeconds(Carbon::now()),
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ];

            // Atualizamos de leve também o current_players da instância
            DB::table('ldn_relay_instances')
                ->where('id', $room->id)
                ->update(['current_players' => $playerCount]);
        }

        if (!empty($metricsToInsert)) {
            // Bulk insert para poupar queries no SQL
            DB::table('ldn_relay_metrics')->insert($metricsToInsert);
        }

        Log::info("Flushed metrics to SQL successfully.", ['rooms_processed' => count($activeRooms)]);
    }
}
