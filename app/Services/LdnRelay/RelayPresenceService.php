<?php

namespace App\Services\LdnRelay;

use Illuminate\Support\Facades\Redis;
use Carbon\Carbon;

class RelayPresenceService
{
    private const PRESENCE_TIMEOUT_SECONDS = 30; // Tempo até considerar o console offline
    private const KEY_HEARTBEATS = 'ldn:presence:heartbeats';
    private const KEY_USER_DATA = 'ldn:presence:users:';
    private const KEY_ROOM_MEMBERS = 'ldn:presence:room:';
    
    /**
     * Registra o heartbeat de um console via Redis.
     * Operação O(1) e O(log(N)) no ZADD, extremamente escalável.
     */
    public function heartbeat(string $consoleId, array $metadata = [])
    {
        $now = Carbon::now()->timestamp;
        
        // Atualiza o timestamp do último heartbeat
        Redis::zadd(self::KEY_HEARTBEATS, $now, $consoleId);
        
        // Atualiza os dados do usuário (ex: nickname, jogo atual)
        if (!empty($metadata)) {
            Redis::hmset(self::KEY_USER_DATA . $consoleId, $metadata);
            // Define expiração nos dados para não poluir o Redis indefinidamente
            Redis::expire(self::KEY_USER_DATA . $consoleId, self::PRESENCE_TIMEOUT_SECONDS * 2);
        }
    }

    /**
     * Adiciona um console a uma sala.
     */
    public function joinRoom(string $consoleId, string $roomId)
    {
        // Remove de salas antigas primeiro, se houver lógica prévia (simplificado aqui)
        
        // Adiciona ao Set da sala
        Redis::sadd(self::KEY_ROOM_MEMBERS . $roomId, $consoleId);
        // Atualiza a sala atual no hash do usuário
        Redis::hset(self::KEY_USER_DATA . $consoleId, 'current_room', $roomId);
    }

    /**
     * Remove um console da sala.
     */
    public function leaveRoom(string $consoleId, string $roomId)
    {
        Redis::srem(self::KEY_ROOM_MEMBERS . $roomId, $consoleId);
        Redis::hdel(self::KEY_USER_DATA . $consoleId, 'current_room');
    }

    /**
     * Retorna o número de jogadores ativos numa sala em O(1).
     */
    public function getRoomPlayerCount(string $roomId): int
    {
        $this->cleanupStaleUsers(); // Limpa inativos antes de contar
        return Redis::scard(self::KEY_ROOM_MEMBERS . $roomId);
    }

    /**
     * Retorna a lista de console_ids numa sala.
     */
    public function getRoomPlayers(string $roomId): array
    {
        $this->cleanupStaleUsers();
        return Redis::smembers(self::KEY_ROOM_MEMBERS . $roomId);
    }

    /**
     * Limpa usuários inativos ("Stale Users") que não enviam heartbeat.
     * Idealmente, isso rodaria via Job/Cron ou antes de requisições de contagem.
     */
    public function cleanupStaleUsers()
    {
        $cutoff = Carbon::now()->timestamp - self::PRESENCE_TIMEOUT_SECONDS;
        
        // Busca todos que não enviaram heartbeat desde o $cutoff
        $staleConsoles = Redis::zrangebyscore(self::KEY_HEARTBEATS, '-inf', $cutoff);
        
        if (!empty($staleConsoles)) {
            foreach ($staleConsoles as $consoleId) {
                // Remove da sala que estava
                $roomId = Redis::hget(self::KEY_USER_DATA . $consoleId, 'current_room');
                if ($roomId) {
                    Redis::srem(self::KEY_ROOM_MEMBERS . $roomId, $consoleId);
                }
                
                // Remove os dados do usuário e do heartbeat
                Redis::del(self::KEY_USER_DATA . $consoleId);
                Redis::zrem(self::KEY_HEARTBEATS, $consoleId);
            }
        }
    }
}
