<?php

namespace App\Console\Commands;

use App\Models\LdnRelayNode;
use App\Models\LdnRelayPacket;
use App\Models\LdnRelayRuntimeStat;
use App\Models\LdnRelaySession;
use App\Services\LdnRelay\RelayConsoleAccessService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LdnRelayServeCommand extends Command
{
    public function __construct(private readonly RelayConsoleAccessService $accessService)
    {
        parent::__construct();
    }

    protected $signature = 'ldn-relay:serve
        {--host= : UDP bind host}
        {--port= : UDP bind port}
        {--name=udp-main : Runtime stat name}
        {--max-packet=65507 : Max UDP packet bytes}
        {--gc-seconds=5 : Interval to purge expired packets}';

    protected $description = 'Run real UDP server for Switch LDN relay.';

    private bool $running = true;
    private int $packetsIn = 0;
    private int $packetsOut = 0;
    private int $errorCount = 0;
    private ?string $lastError = null;

    public function handle(): int
    {
        $host = trim((string) ($this->option('host') ?: config('ldn-relay.udp_host', '0.0.0.0')));
        $port = max(1, (int) ($this->option('port') ?: config('ldn-relay.udp_port', 39000)));
        $name = trim((string) $this->option('name'));
        $maxPacket = max(256, min(65507, (int) $this->option('max-packet')));
        $gcSeconds = max(1, (int) $this->option('gc-seconds'));
        $runtimeHeartbeatSeconds = max(1, (int) config('ldn-relay.runtime_heartbeat_seconds', 2));
        $configuredApiKey = trim((string) config('ldn-relay.api_key'));

        $address = "udp://{$host}:{$port}";
        $socket = @stream_socket_server($address, $errno, $errstr, STREAM_SERVER_BIND);
        if ($socket === false) {
            $this->error("Unable to bind UDP socket {$address}: {$errstr} ({$errno}).");
            return self::FAILURE;
        }

        stream_set_blocking($socket, false);
        $this->registerSignalHandlers();
        $this->info("LDN relay UDP listening on {$address}");

        $runtime = LdnRelayRuntimeStat::query()->updateOrCreate(
            ['name' => $name],
            [
                'bind_host' => $host,
                'bind_port' => $port,
                'pid' => $this->resolvePid(),
                'status' => 'running',
                'started_at' => now(),
                'last_heartbeat_at' => now(),
                'stopped_at' => null,
                'last_error' => null,
            ]
        );

        $lastRuntimeBeat = microtime(true);
        $lastGcAt = microtime(true);

        try {
            while ($this->running) {
                $peer = null;
                $raw = @stream_socket_recvfrom($socket, $maxPacket, 0, $peer);
                if ($raw !== false && $raw !== '' && is_string($peer)) {
                    $this->packetsIn++;
                    $response = $this->handleDatagram($raw, $peer, $configuredApiKey);
                    $encoded = json_encode($response, JSON_UNESCAPED_UNICODE);
                    if ($encoded === false) {
                        $encoded = '{"ok":false,"error":"encode_failed"}';
                    }
                    $sent = @stream_socket_sendto($socket, $encoded, 0, $peer);
                    if ($sent !== false) {
                        $this->packetsOut++;
                    }
                } else {
                    usleep(20000);
                }

                $now = microtime(true);
                if (($now - $lastGcAt) >= $gcSeconds) {
                    LdnRelayPacket::query()->where('expires_at', '<=', now())->delete();
                    $lastGcAt = $now;
                }

                if (($now - $lastRuntimeBeat) >= $runtimeHeartbeatSeconds) {
                    $runtimeUpdate = [
                        'status' => 'running',
                        'pid' => $this->resolvePid(),
                        'packets_in' => DB::raw('packets_in + ' . $this->packetsIn),
                        'packets_out' => DB::raw('packets_out + ' . $this->packetsOut),
                        'errors' => DB::raw('errors + ' . $this->errorCount),
                        'last_error' => $this->lastError,
                        'last_heartbeat_at' => now(),
                        'updated_at' => now(),
                    ];
                    if ($this->packetsIn > 0 || $this->packetsOut > 0) {
                        $runtimeUpdate['last_packet_at'] = now();
                    }

                    LdnRelayRuntimeStat::query()
                        ->whereKey($runtime->id)
                        ->update($runtimeUpdate);

                    $runtime->refresh();
                    $this->packetsIn = 0;
                    $this->packetsOut = 0;
                    $this->errorCount = 0;
                    $lastRuntimeBeat = $now;
                }
            }
        } catch (\Throwable $e) {
            $this->recordError($e->getMessage());
            $this->error('LDN relay worker crashed: ' . $e->getMessage());
            return self::FAILURE;
        } finally {
            LdnRelayRuntimeStat::query()
                ->whereKey($runtime->id)
                ->update([
                    'status' => 'stopped',
                    'pid' => null,
                    'last_heartbeat_at' => now(),
                    'stopped_at' => now(),
                    'last_error' => $this->lastError,
                    'packets_in' => DB::raw('packets_in + ' . $this->packetsIn),
                    'packets_out' => DB::raw('packets_out + ' . $this->packetsOut),
                    'errors' => DB::raw('errors + ' . $this->errorCount),
                    'updated_at' => now(),
                ]);

            fclose($socket);
        }

        return self::SUCCESS;
    }

    private function handleDatagram(string $raw, string $peer, string $configuredApiKey): array
    {
        try {
            $payload = json_decode(trim($raw), true);
            if (!is_array($payload)) {
                return ['ok' => false, 'error' => 'invalid_json'];
            }

            if ($configuredApiKey !== '') {
                $apiKey = trim((string) ($payload['api_key'] ?? ''));
                if ($apiKey !== '' && !hash_equals($configuredApiKey, $apiKey)) {
                    return ['ok' => false, 'error' => 'unauthorized'];
                }
            }

            $op = trim((string) ($payload['op'] ?? ''));
            if ($op === '') {
                return ['ok' => false, 'error' => 'missing_op'];
            }

            return match ($op) {
                'heartbeat' => $this->opHeartbeat($payload, $peer),
                'sessions' => $this->opSessions($payload),
                'create_session' => $this->opCreateSession($payload, $peer),
                'join_session' => $this->opJoinSession($payload, $peer),
                'leave_session' => $this->opLeaveSession($payload),
                'relay' => $this->opRelay($payload, $peer),
                'poll' => $this->opPoll($payload, $peer),
                default => ['ok' => false, 'error' => 'unsupported_op'],
            };
        } catch (\Throwable $e) {
            $this->recordError($e->getMessage());
            return ['ok' => false, 'error' => 'server_error', 'message' => Str::limit($e->getMessage(), 220)];
        }
    }

    private function opHeartbeat(array $payload, string $peer): array
    {
        $rawConsoleId = $this->extractConsoleId($payload);
        if ($rawConsoleId === '') {
            return ['ok' => false, 'error' => 'console_id_required'];
        }
        $access = $this->accessService->authorizePremiumConsole($rawConsoleId);
        if (!$access['ok']) {
            return ['ok' => false, 'error' => (string) $access['reason']];
        }
        $consoleId = (string) $access['console_id'];

        $nickname = trim((string) ($payload['nickname'] ?? ''));
        $port = (int) ($payload['udp_port'] ?? 0);
        $metadata = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];

        $node = $this->touchNode($consoleId, $peer, $nickname, $port, $metadata);

        return [
            'ok' => true,
            'node_id' => (int) $node->id,
            'server_time' => now()->toIso8601String(),
            'heartbeat_interval_seconds' => (int) config('ldn-relay.heartbeat_interval_seconds', 15),
            'packet_ttl_seconds' => (int) config('ldn-relay.packet_ttl_seconds', 20),
        ];
    }

    private function opSessions(array $payload): array
    {
        $rawConsoleId = $this->extractConsoleId($payload);
        if ($rawConsoleId === '') {
            return ['ok' => false, 'error' => 'console_id_required'];
        }
        $access = $this->accessService->authorizePremiumConsole($rawConsoleId);
        if (!$access['ok']) {
            return ['ok' => false, 'error' => (string) $access['reason']];
        }

        $limit = max(1, min(100, (int) ($payload['limit'] ?? 30)));
        $gameId = trim((string) ($payload['game_id'] ?? ''));
        $region = trim((string) ($payload['region'] ?? ''));

        $query = LdnRelaySession::query()
            ->open()
            ->with('hostNode:id,console_id,nickname')
            ->withCount('members')
            ->latest('id');

        if ($gameId !== '') {
            $query->where('game_id', $gameId);
        }

        if ($region !== '') {
            $query->where('region', $region);
        }

        $items = $query->limit($limit)->get()->map(function (LdnRelaySession $session) {
            return [
                'id' => (int) $session->id,
                'room_code' => (string) $session->room_code,
                'game_id' => (string) $session->game_id,
                'region' => $session->region,
                'status' => (string) $session->status,
                'max_peers' => (int) $session->max_peers,
                'members_count' => (int) $session->members_count,
                'host' => [
                    'console_id' => (string) ($session->hostNode?->console_id ?? ''),
                    'nickname' => $session->hostNode?->nickname,
                ],
                'last_seen_at' => optional($session->last_seen_at)?->toIso8601String(),
            ];
        })->values()->all();

        return ['ok' => true, 'items' => $items];
    }

    private function opCreateSession(array $payload, string $peer): array
    {
        $rawConsoleId = $this->extractConsoleId($payload);
        $gameId = trim((string) ($payload['game_id'] ?? ''));
        if ($rawConsoleId === '' || $gameId === '') {
            return ['ok' => false, 'error' => 'console_id_and_game_id_required'];
        }
        $access = $this->accessService->authorizePremiumConsole($rawConsoleId);
        if (!$access['ok']) {
            return ['ok' => false, 'error' => (string) $access['reason']];
        }
        $consoleId = (string) $access['console_id'];

        $node = $this->touchNode($consoleId, $peer);
        $maxPeers = max(2, min(16, (int) ($payload['max_peers'] ?? 8)));
        $region = trim((string) ($payload['region'] ?? ''));
        $requestedRoomCode = Str::upper(trim((string) ($payload['room_code'] ?? '')));
        if ($requestedRoomCode !== '' && !preg_match('/^[A-Z0-9_-]{1,32}$/', $requestedRoomCode)) {
            return ['ok' => false, 'error' => 'invalid_room_code'];
        }
        $normalizedGameId = Str::upper(trim($gameId));
        $metadata = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];

        $session = DB::transaction(function () use ($node, $gameId, $normalizedGameId, $maxPeers, $region, $metadata, $requestedRoomCode) {
            if ($requestedRoomCode !== '') {
                $existingSession = LdnRelaySession::query()
                    ->where('room_code', $requestedRoomCode)
                    ->lockForUpdate()
                    ->first();

                if ($existingSession && $existingSession->status === LdnRelaySession::STATUS_OPEN) {
                    $existingGameId = Str::upper(trim((string) $existingSession->game_id));
                    if ($existingGameId === $normalizedGameId) {
                        $existingSession->members()->syncWithoutDetaching([
                            (int) $node->id => [
                                'last_poll_at' => now(),
                                'last_ack_packet_id' => 0,
                                'updated_at' => now(),
                            ],
                        ]);
                        $existingSession->update(['last_seen_at' => now()]);

                        return $existingSession;
                    }

                    return null;
                }

                if ($existingSession) {
                    LdnRelayPacket::query()->where('session_id', (int) $existingSession->id)->delete();
                    $existingSession->members()->detach();

                    $existingSession->fill([
                        'game_id' => $normalizedGameId,
                        'host_node_id' => (int) $node->id,
                        'status' => LdnRelaySession::STATUS_OPEN,
                        'max_peers' => $maxPeers,
                        'region' => $region !== '' ? $region : null,
                        'last_seen_at' => now(),
                        'closed_at' => null,
                        'metadata' => $metadata,
                    ]);
                    $existingSession->save();

                    $existingSession->members()->syncWithoutDetaching([
                        (int) $node->id => [
                            'last_poll_at' => now(),
                            'last_ack_packet_id' => 0,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ],
                    ]);

                    return $existingSession;
                }
            }

            $session = LdnRelaySession::create([
                'room_code' => $requestedRoomCode !== '' ? $requestedRoomCode : $this->generateRoomCode(),
                'game_id' => $normalizedGameId,
                'host_node_id' => (int) $node->id,
                'status' => LdnRelaySession::STATUS_OPEN,
                'max_peers' => $maxPeers,
                'region' => $region !== '' ? $region : null,
                'last_seen_at' => now(),
                'metadata' => $metadata,
            ]);

            $session->members()->syncWithoutDetaching([
                (int) $node->id => [
                    'last_poll_at' => now(),
                    'last_ack_packet_id' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

            return $session;
        });

        if (!$session) {
            return ['ok' => false, 'error' => 'room_code_taken'];
        }

        return [
            'ok' => true,
            'id' => (int) $session->id,
            'room_code' => (string) $session->room_code,
            'status' => (string) $session->status,
        ];
    }

    private function opJoinSession(array $payload, string $peer): array
    {
        $rawConsoleId = $this->extractConsoleId($payload);
        if ($rawConsoleId === '') {
            return ['ok' => false, 'error' => 'console_id_required'];
        }
        $access = $this->accessService->authorizePremiumConsole($rawConsoleId);
        if (!$access['ok']) {
            return ['ok' => false, 'error' => (string) $access['reason']];
        }
        $consoleId = (string) $access['console_id'];

        $session = $this->resolveSessionFromPayload($payload);
        if (!$session) {
            return ['ok' => false, 'error' => 'session_not_found'];
        }

        if ($session->status !== LdnRelaySession::STATUS_OPEN) {
            return ['ok' => false, 'error' => 'session_closed'];
        }

        $node = $this->touchNode($consoleId, $peer);
        $alreadyInSession = $session->members()->where('ldn_relay_nodes.id', $node->id)->exists();
        $memberCount = (int) $session->members()->count();
        if (!$alreadyInSession && $memberCount >= (int) $session->max_peers) {
            return ['ok' => false, 'error' => 'session_full'];
        }

        $session->members()->syncWithoutDetaching([
            (int) $node->id => [
                'last_poll_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $session->update(['last_seen_at' => now()]);

        return ['ok' => true, 'session_id' => (int) $session->id];
    }

    private function opLeaveSession(array $payload): array
    {
        $rawConsoleId = $this->extractConsoleId($payload);
        if ($rawConsoleId === '') {
            return ['ok' => false, 'error' => 'console_id_required'];
        }
        $access = $this->accessService->authorizePremiumConsole($rawConsoleId);
        if (!$access['ok']) {
            return ['ok' => false, 'error' => (string) $access['reason']];
        }
        $consoleId = (string) $access['console_id'];

        $session = $this->resolveSessionFromPayload($payload);
        if (!$session) {
            return ['ok' => false, 'error' => 'session_not_found'];
        }

        $node = LdnRelayNode::query()->where('console_id', $consoleId)->first();
        if (!$node) {
            return ['ok' => true, 'session_id' => (int) $session->id];
        }

        $session->members()->detach((int) $node->id);
        $remaining = (int) $session->members()->count();
        if ($remaining === 0 || (int) $session->host_node_id === (int) $node->id) {
            $session->update([
                'status' => LdnRelaySession::STATUS_CLOSED,
                'closed_at' => now(),
                'last_seen_at' => now(),
            ]);
        } else {
            $session->update(['last_seen_at' => now()]);
        }

        return ['ok' => true, 'session_id' => (int) $session->id];
    }

    private function opRelay(array $payload, string $peer): array
    {
        $rawConsoleId = $this->extractConsoleId($payload);
        $packetPayload = trim((string) ($payload['payload'] ?? ''));
        if ($rawConsoleId === '' || $packetPayload === '') {
            return ['ok' => false, 'error' => 'console_id_and_payload_required'];
        }
        $access = $this->accessService->authorizePremiumConsole($rawConsoleId);
        if (!$access['ok']) {
            return ['ok' => false, 'error' => (string) $access['reason']];
        }
        $consoleId = (string) $access['console_id'];

        $session = $this->resolveSessionFromPayload($payload);
        if (!$session) {
            return ['ok' => false, 'error' => 'session_not_found'];
        }

        if ($session->status !== LdnRelaySession::STATUS_OPEN) {
            return ['ok' => false, 'error' => 'session_closed'];
        }

        $sender = $this->touchNode($consoleId, $peer);
        $isSenderMember = $session->members()->where('ldn_relay_nodes.id', (int) $sender->id)->exists();
        if (!$isSenderMember) {
            return ['ok' => false, 'error' => 'sender_not_in_session'];
        }

        $toConsoleId = trim((string) ($payload['to_console_id'] ?? ''));
        $recipientNodeIds = $this->resolveRecipientNodeIds($session, (int) $sender->id, $toConsoleId);
        if ($recipientNodeIds === []) {
            return ['ok' => true, 'enqueued' => 0];
        }

        $expiresAt = now()->addSeconds((int) config('ldn-relay.packet_ttl_seconds', 20));
        $now = now();
        $rows = [];
        foreach ($recipientNodeIds as $recipientNodeId) {
            $rows[] = [
                'session_id' => (int) $session->id,
                'from_node_id' => (int) $sender->id,
                'to_node_id' => (int) $recipientNodeId,
                'payload' => $packetPayload,
                'expires_at' => $expiresAt,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        LdnRelayPacket::query()->insert($rows);
        $session->update(['last_seen_at' => now()]);

        return ['ok' => true, 'enqueued' => count($rows)];
    }

    private function opPoll(array $payload, string $peer): array
    {
        $rawConsoleId = $this->extractConsoleId($payload);
        if ($rawConsoleId === '') {
            return ['ok' => false, 'error' => 'console_id_required'];
        }
        $access = $this->accessService->authorizePremiumConsole($rawConsoleId);
        if (!$access['ok']) {
            return ['ok' => false, 'error' => (string) $access['reason']];
        }
        $consoleId = (string) $access['console_id'];

        $session = $this->resolveSessionFromPayload($payload);
        if (!$session) {
            return ['ok' => false, 'error' => 'session_not_found'];
        }

        $node = $this->touchNode($consoleId, $peer);
        $isMember = $session->members()->where('ldn_relay_nodes.id', (int) $node->id)->exists();
        if (!$isMember) {
            return ['ok' => false, 'error' => 'node_not_in_session'];
        }

        $afterPacketId = max(0, (int) ($payload['after_packet_id'] ?? 0));
        $maxPoll = (int) config('ldn-relay.max_poll_packets', 64);
        $limit = max(1, min($maxPoll, (int) ($payload['limit'] ?? $maxPoll)));

        $packets = LdnRelayPacket::query()
            ->where('session_id', (int) $session->id)
            ->where('to_node_id', (int) $node->id)
            ->where('id', '>', $afterPacketId)
            ->where('expires_at', '>', now())
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $lastPacketId = $afterPacketId;
        if ($packets->isNotEmpty()) {
            $lastPacketId = (int) $packets->last()->id;
        }

        $session->members()->updateExistingPivot((int) $node->id, [
            'last_poll_at' => now(),
            'last_ack_packet_id' => $lastPacketId,
            'updated_at' => now(),
        ]);
        $session->update(['last_seen_at' => now()]);

        return [
            'ok' => true,
            'items' => $packets->map(function (LdnRelayPacket $packet) {
                return [
                    'packet_id' => (int) $packet->id,
                    'from_node_id' => (int) $packet->from_node_id,
                    'payload' => (string) $packet->payload,
                    'created_at' => optional($packet->created_at)?->toIso8601String(),
                ];
            })->values()->all(),
            'next_after_packet_id' => $lastPacketId,
        ];
    }

    private function resolveSessionFromPayload(array $payload): ?LdnRelaySession
    {
        $sessionId = (int) ($payload['session_id'] ?? 0);
        if ($sessionId > 0) {
            return LdnRelaySession::query()->find($sessionId);
        }

        $roomCode = trim((string) ($payload['room_code'] ?? ''));
        if ($roomCode !== '') {
            return LdnRelaySession::query()->where('room_code', Str::upper($roomCode))->first();
        }

        return null;
    }

    private function extractConsoleId(array $payload): string
    {
        $consoleId = trim((string) ($payload['console_id'] ?? ''));
        if ($consoleId !== '') {
            return $consoleId;
        }

        return trim((string) ($payload['device_id'] ?? ''));
    }

    private function touchNode(
        string $consoleId,
        string $peer,
        string $nickname = '',
        int $udpPort = 0,
        array $metadata = []
    ): LdnRelayNode {
        [$ip, $peerPort] = $this->parsePeer($peer);

        $node = LdnRelayNode::query()->firstOrNew(['console_id' => $consoleId]);
        if ($nickname !== '') {
            $node->nickname = Str::limit($nickname, 80, '');
        }
        $node->last_ip = Str::limit($ip, 64, '');
        $node->last_port = $udpPort > 0 ? $udpPort : $peerPort;
        $node->last_seen_at = now();
        if ($metadata !== []) {
            $node->metadata = array_merge((array) ($node->metadata ?? []), $metadata);
        }
        $node->save();

        return $node;
    }

    private function resolveRecipientNodeIds(LdnRelaySession $session, int $senderNodeId, string $toConsoleId): array
    {
        if ($toConsoleId !== '') {
            $target = LdnRelayNode::query()->where('console_id', $toConsoleId)->first();
            if (!$target) {
                return [];
            }

            $isMember = $session->members()->where('ldn_relay_nodes.id', (int) $target->id)->exists();
            if (!$isMember || (int) $target->id === $senderNodeId) {
                return [];
            }

            return [(int) $target->id];
        }

        $recipients = $session->members()
            ->where('ldn_relay_nodes.id', '!=', $senderNodeId)
            ->pluck('ldn_relay_nodes.id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if (
            $recipients === []
            && (bool) config('ldn-relay.echo_sender_when_solo', false)
            && (int) $session->members()->count() <= 1
        ) {
            return [$senderNodeId];
        }

        return $recipients;
    }

    private function parsePeer(string $peer): array
    {
        $peer = trim($peer);
        if ($peer === '') {
            return ['', null];
        }

        if (preg_match('/^\[(.*)\]:(\d+)$/', $peer, $matches)) {
            return [(string) $matches[1], (int) $matches[2]];
        }

        $position = strrpos($peer, ':');
        if ($position === false) {
            return [$peer, null];
        }

        $ip = substr($peer, 0, $position);
        $port = (int) substr($peer, $position + 1);

        return [$ip, $port > 0 ? $port : null];
    }

    private function registerSignalHandlers(): void
    {
        if (!function_exists('pcntl_async_signals') || !function_exists('pcntl_signal')) {
            return;
        }

        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, function (): void {
            $this->running = false;
        });
        pcntl_signal(SIGINT, function (): void {
            $this->running = false;
        });
    }

    private function resolvePid(): ?int
    {
        return function_exists('getmypid') ? (int) getmypid() : null;
    }

    private function recordError(string $message): void
    {
        $this->errorCount++;
        $this->lastError = Str::limit($message, 1000, '');
    }

    private function generateRoomCode(): string
    {
        do {
            $code = Str::upper(Str::random(10));
        } while (LdnRelaySession::query()->where('room_code', $code)->exists());

        return $code;
    }
}
