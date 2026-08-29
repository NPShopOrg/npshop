<?php

namespace App\Http\Controllers;

use App\Models\LdnRelayNode;
use App\Models\LdnRelayPacket;
use App\Models\LdnRelaySession;
use App\Services\LdnRelay\RelayConsoleAccessService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LdnRelayApiController extends Controller
{
    public function __construct(private readonly RelayConsoleAccessService $accessService)
    {
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'console_id' => ['required', 'string', 'max:96'],
            'nickname' => ['nullable', 'string', 'max:80'],
            'udp_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'metadata' => ['nullable', 'array'],
        ]);

        $access = $this->accessService->authorizePremiumConsole((string) $data['console_id']);
        if (!$access['ok']) {
            return response()->json([
                'message' => (string) $access['reason'],
            ], (int) $access['code']);
        }

        $node = $this->touchNode(
            (string) $access['console_id'],
            $request,
            (string) ($data['nickname'] ?? ''),
            (int) ($data['udp_port'] ?? 0),
            (array) ($data['metadata'] ?? [])
        );

        return response()->json([
            'node_id' => (int) $node->id,
            'server_time' => now()->toIso8601String(),
            'heartbeat_interval_seconds' => (int) config('ldn-relay.heartbeat_interval_seconds', 15),
            'packet_ttl_seconds' => (int) config('ldn-relay.packet_ttl_seconds', 20),
        ]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'console_id' => ['required', 'string', 'max:96'],
            'game_id' => ['nullable', 'string', 'max:32'],
            'region' => ['nullable', 'string', 'max:12'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $access = $this->accessService->authorizePremiumConsole((string) $data['console_id']);
        if (!$access['ok']) {
            return response()->json([
                'message' => (string) $access['reason'],
            ], (int) $access['code']);
        }

        $limit = (int) ($data['limit'] ?? 30);

        $query = LdnRelaySession::query()
            ->open()
            ->with('hostNode:id,console_id,nickname')
            ->withCount('members')
            ->latest('id');

        if (!empty($data['game_id'])) {
            $query->where('game_id', $data['game_id']);
        }

        if (!empty($data['region'])) {
            $query->where('region', $data['region']);
        }

        $sessions = $query->limit($limit)->get();

        return response()->json([
            'items' => $sessions->map(function (LdnRelaySession $session) {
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
            })->values(),
        ]);
    }

    public function createSession(Request $request): JsonResponse
    {
        $data = $request->validate([
            'console_id' => ['required', 'string', 'max:96'],
            'game_id' => ['required', 'string', 'max:32'],
            'region' => ['nullable', 'string', 'max:12'],
            'max_peers' => ['nullable', 'integer', 'min:2', 'max:16'],
            'room_code' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9_-]+$/'],
            'metadata' => ['nullable', 'array'],
        ]);

        $access = $this->accessService->authorizePremiumConsole((string) $data['console_id']);
        if (!$access['ok']) {
            return response()->json([
                'message' => (string) $access['reason'],
            ], (int) $access['code']);
        }

        $node = $this->touchNode((string) $access['console_id'], $request);
        $maxPeers = (int) ($data['max_peers'] ?? 8);
        $requestedRoomCode = $this->normalizeRoomCode((string) ($data['room_code'] ?? ''));
        $normalizedGameId = Str::upper(trim((string) $data['game_id']));

        $session = DB::transaction(function () use ($node, $data, $maxPeers, $requestedRoomCode, $normalizedGameId) {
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

                    throw new HttpResponseException(response()->json([
                        'message' => 'Room code is already in use.',
                    ], 409));
                }

                if ($existingSession) {
                    LdnRelayPacket::query()->where('session_id', (int) $existingSession->id)->delete();
                    $existingSession->members()->detach();

                    $existingSession->fill([
                        'game_id' => $normalizedGameId,
                        'host_node_id' => (int) $node->id,
                        'status' => LdnRelaySession::STATUS_OPEN,
                        'max_peers' => $maxPeers,
                        'region' => $data['region'] ?? null,
                        'last_seen_at' => now(),
                        'closed_at' => null,
                        'metadata' => (array) ($data['metadata'] ?? []),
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
                'region' => $data['region'] ?? null,
                'last_seen_at' => now(),
                'metadata' => (array) ($data['metadata'] ?? []),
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

        return response()->json([
            'id' => (int) $session->id,
            'room_code' => (string) $session->room_code,
            'status' => (string) $session->status,
            'created_at' => optional($session->created_at)?->toIso8601String(),
        ], 201);
    }

    public function joinSession(Request $request, LdnRelaySession $session): JsonResponse
    {
        $data = $request->validate([
            'console_id' => ['required', 'string', 'max:96'],
        ]);

        if ($session->status !== LdnRelaySession::STATUS_OPEN) {
            return response()->json([
                'message' => 'Relay session is closed.',
            ], 409);
        }

        $access = $this->accessService->authorizePremiumConsole((string) $data['console_id']);
        if (!$access['ok']) {
            return response()->json([
                'message' => (string) $access['reason'],
            ], (int) $access['code']);
        }

        $node = $this->touchNode((string) $access['console_id'], $request);

        $memberCount = (int) $session->members()->count();
        $alreadyInSession = $session->members()->where('ldn_relay_nodes.id', $node->id)->exists();
        if (!$alreadyInSession && $memberCount >= (int) $session->max_peers) {
            return response()->json([
                'message' => 'Relay session is full.',
            ], 409);
        }

        $session->members()->syncWithoutDetaching([
            (int) $node->id => [
                'last_poll_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $session->update(['last_seen_at' => now()]);

        return response()->json([
            'joined' => true,
            'session_id' => (int) $session->id,
        ]);
    }

    public function leaveSession(Request $request, LdnRelaySession $session): JsonResponse
    {
        $data = $request->validate([
            'console_id' => ['required', 'string', 'max:96'],
        ]);

        $access = $this->accessService->authorizePremiumConsole((string) $data['console_id']);
        if (!$access['ok']) {
            return response()->json([
                'message' => (string) $access['reason'],
            ], (int) $access['code']);
        }

        $node = LdnRelayNode::query()->where('console_id', (string) $access['console_id'])->first();
        if (!$node) {
            return response()->json([
                'left' => true,
                'session_id' => (int) $session->id,
            ]);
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

        return response()->json([
            'left' => true,
            'session_id' => (int) $session->id,
        ]);
    }

    public function relay(Request $request, LdnRelaySession $session): JsonResponse
    {
        $data = $request->validate([
            'console_id' => ['required', 'string', 'max:96'],
            'to_console_id' => ['nullable', 'string', 'max:96'],
            'payload' => ['required', 'string', 'max:262144'],
        ]);

        if ($session->status !== LdnRelaySession::STATUS_OPEN) {
            return response()->json([
            'message' => 'Relay session is closed.',
            ], 409);
        }

        $access = $this->accessService->authorizePremiumConsole((string) $data['console_id']);
        if (!$access['ok']) {
            return response()->json([
                'message' => (string) $access['reason'],
            ], (int) $access['code']);
        }

        $sender = $this->touchNode((string) $access['console_id'], $request);
        $isSenderMember = $session->members()->where('ldn_relay_nodes.id', (int) $sender->id)->exists();
        if (!$isSenderMember) {
            return response()->json([
                'message' => 'Sender is not in this session.',
            ], 403);
        }

        $toConsoleId = trim((string) ($data['to_console_id'] ?? ''));
        $recipientNodeIds = $this->resolveRecipientNodeIds($session, (int) $sender->id, $toConsoleId);
        if ($recipientNodeIds === []) {
            return response()->json([
                'enqueued' => 0,
            ]);
        }

        $expiresAt = now()->addSeconds((int) config('ldn-relay.packet_ttl_seconds', 20));
        $now = now();
        $rows = [];
        foreach ($recipientNodeIds as $recipientNodeId) {
            $rows[] = [
                'session_id' => (int) $session->id,
                'from_node_id' => (int) $sender->id,
                'to_node_id' => (int) $recipientNodeId,
                'payload' => (string) $data['payload'],
                'expires_at' => $expiresAt,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        LdnRelayPacket::query()->insert($rows);
        $session->update(['last_seen_at' => now()]);

        return response()->json([
            'enqueued' => count($rows),
        ], 202);
    }

    public function poll(Request $request, LdnRelaySession $session): JsonResponse
    {
        $data = $request->validate([
            'console_id' => ['required', 'string', 'max:96'],
            'after_packet_id' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $access = $this->accessService->authorizePremiumConsole((string) $data['console_id']);
        if (!$access['ok']) {
            return response()->json([
                'message' => (string) $access['reason'],
            ], (int) $access['code']);
        }

        $node = $this->touchNode((string) $access['console_id'], $request);
        $isMember = $session->members()->where('ldn_relay_nodes.id', (int) $node->id)->exists();
        if (!$isMember) {
            return response()->json([
                'message' => 'Node is not in this session.',
            ], 403);
        }

        $afterPacketId = (int) ($data['after_packet_id'] ?? 0);
        $maxPoll = (int) config('ldn-relay.max_poll_packets', 64);
        $limit = min((int) ($data['limit'] ?? $maxPoll), $maxPoll);

        LdnRelayPacket::query()->where('expires_at', '<=', now())->delete();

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

        return response()->json([
            'items' => $packets->map(function (LdnRelayPacket $packet) {
                return [
                    'packet_id' => (int) $packet->id,
                    'from_node_id' => (int) $packet->from_node_id,
                    'payload' => (string) $packet->payload,
                    'created_at' => optional($packet->created_at)?->toIso8601String(),
                ];
            })->values(),
            'next_after_packet_id' => $lastPacketId,
        ]);
    }

    private function touchNode(
        string $consoleId,
        Request $request,
        string $nickname = '',
        int $udpPort = 0,
        array $metadata = []
    ): LdnRelayNode {
        $node = LdnRelayNode::query()->firstOrNew(['console_id' => $consoleId]);
        $node->nickname = $nickname !== '' ? $nickname : $node->nickname;
        $node->last_ip = (string) ($request->ip() ?? '');
        $node->last_port = $udpPort > 0 ? $udpPort : $node->last_port;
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

    private function generateRoomCode(): string
    {
        do {
            $code = Str::upper(Str::random(10));
        } while (LdnRelaySession::query()->where('room_code', $code)->exists());

        return $code;
    }

    private function normalizeRoomCode(string $roomCode): string
    {
        return Str::upper(trim($roomCode));
    }
}
