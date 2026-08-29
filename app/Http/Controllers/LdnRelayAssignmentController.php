<?php

namespace App\Http\Controllers;

use App\Models\DeviceCode;
use App\Models\LdnRelayAssignment;
use App\Services\LdnRelay\RelayConsoleAccessService;
use App\Services\SysmoduleInstallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;
use App\Services\LdnRelay\RelayRoomService;
use App\Services\LdnRelay\RelayPresenceService;

class LdnRelayAssignmentController extends Controller
{
    public function __construct(
        private readonly RelayConsoleAccessService $accessService,
        private readonly SysmoduleInstallService $sysmoduleInstallService,
        private readonly RelayRoomService $roomService,
        private readonly RelayPresenceService $presenceService
    )
    {
    }

    public function pull(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:96'],
            'client_version' => ['nullable', 'string', 'max:64'],
        ]);
        $correlationId = $this->resolveCorrelationId($request);
        $clientVersion = trim((string) ($data['client_version'] ?? $request->header('X-App-Version', '')));

        $access = $this->accessService->authorizePremiumConsole((string) $data['device_id']);
        if (!$access['ok']) {
            return response()->json([
                'ok' => false,
                'code' => (string) $access['reason'],
                'message' => (string) $access['reason'],
                'correlation_id' => $correlationId,
            ], (int) $access['code']);
        }

        $consoleId = (string) $access['console_id'];
        
        // Registra presença ultra-rápida no Redis (Heartbeat)
        $this->presenceService->heartbeat($consoleId);

        try {
            $installAssignment = $this->sysmoduleInstallService->pullAssignment($consoleId, $clientVersion, $correlationId);
            if ($installAssignment !== null) {
                return response()->json(array_merge(
                    [
                        'ok' => true,
                        'code' => 'ok',
                        'message' => 'ok',
                        'correlation_id' => $correlationId,
                    ],
                    $this->relayBootstrapPayload(),
                    $installAssignment
                ));
            }
        } catch (Throwable $e) {
            Log::warning('ldn.assignment.pull.install_failed', [
                'console_id' => $consoleId,
                'device_id' => $consoleId,
                'task_id' => (string) $request->input('task_id', ''),
                'title_id' => (string) $request->input('title_id', ''),
                'client_version' => $clientVersion !== '' ? $clientVersion : null,
                'correlation_id' => $correlationId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'code' => 'install_assignment_unavailable',
                'message' => 'install_assignment_unavailable',
                'correlation_id' => $correlationId,
                'action' => LdnRelayAssignment::ACTION_IDLE,
                'version' => 0,
            ] + $this->relayBootstrapPayload(), 409);
        }

        $assignment = LdnRelayAssignment::query()
            ->where('console_id', $consoleId)
            ->active()
            ->first();

        if (!$assignment) {
            return response()->json([
                'ok' => true,
                'code' => 'ok',
                'message' => 'idle',
                'correlation_id' => $correlationId,
                'action' => LdnRelayAssignment::ACTION_IDLE,
                'version' => 0,
            ] + $this->relayBootstrapPayload());
        }

        $assignment->last_seen_at = now();
        $assignment->save();

        return response()->json($this->serializeAssignment($assignment) + [
            'code' => 'ok',
            'message' => 'ok',
            'correlation_id' => $correlationId,
        ]);
    }

    public function upsert(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:96'],
            'action' => ['required', 'string', 'in:' . implode(',', LdnRelayAssignment::ACTIONS)],
            'game_id' => ['nullable', 'string', 'max:32'],
            'room_code' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9_-]+$/'],
            'session_id' => ['nullable', 'integer', 'min:1'],
            'policy' => ['nullable', 'array'],
            'enabled' => ['nullable', 'boolean'],
            'ttl_seconds' => ['nullable', 'integer', 'min:1', 'max:604800'],
        ]);

        $access = $this->accessService->authorizePremiumConsole((string) $data['device_id']);
        if (!$access['ok']) {
            return response()->json([
                'message' => (string) $access['reason'],
            ], (int) $access['code']);
        }

        $consoleId = (string) $access['console_id'];
        $device = DeviceCode::query()->where('device_id', $consoleId)->first();
        $ownerId = (int) ($device?->user_id ?? 0);
        $actor = $request->user();

        if (!$actor) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $isAllowed = (int) $actor->id === $ownerId || (method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin());
        if (!$isAllowed) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $assignment = DB::transaction(function () use ($data, $consoleId, $ownerId, $actor) {
            $assignment = LdnRelayAssignment::query()->lockForUpdate()->firstOrNew([
                'console_id' => $consoleId,
            ]);

            $isNew = !$assignment->exists;
            $assignment->user_id = $ownerId > 0 ? $ownerId : null;
            $assignment->action = (string) $data['action'];
            $assignment->game_id = isset($data['game_id']) && trim((string) $data['game_id']) !== ''
                ? Str::upper(trim((string) $data['game_id']))
                : null;
            $assignment->room_code = isset($data['room_code']) && trim((string) $data['room_code']) !== ''
                ? Str::upper(trim((string) $data['room_code']))
                : null;
            $assignment->session_id = isset($data['session_id']) ? (int) $data['session_id'] : null;
            $assignment->policy = $data['policy'] ?? null;
            $assignment->enabled = (bool) ($data['enabled'] ?? true);
            $assignment->expires_at = isset($data['ttl_seconds'])
                ? now()->addSeconds((int) $data['ttl_seconds'])
                : null;
            $assignment->updated_by = (int) $actor->id;

            if ($isNew) {
                $assignment->created_by = (int) $actor->id;
                $assignment->version = 1;
            } else {
                $assignment->version = (int) $assignment->version + 1;
            }

            $assignment->save();

            return $assignment;
        });

        return response()->json($this->serializeAssignment($assignment));
    }

    public function clear(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'max:96'],
        ]);

        $access = $this->accessService->authorizePremiumConsole((string) $data['device_id']);
        if (!$access['ok']) {
            return response()->json([
                'message' => (string) $access['reason'],
            ], (int) $access['code']);
        }

        $consoleId = (string) $access['console_id'];
        $device = DeviceCode::query()->where('device_id', $consoleId)->first();
        $ownerId = (int) ($device?->user_id ?? 0);
        $actor = $request->user();

        if (!$actor) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $isAllowed = (int) $actor->id === $ownerId || (method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin());
        if (!$isAllowed) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $assignment = DB::transaction(function () use ($consoleId, $ownerId, $actor) {
            $assignment = LdnRelayAssignment::query()->lockForUpdate()->firstOrNew([
                'console_id' => $consoleId,
            ]);

            $isNew = !$assignment->exists;
            $assignment->user_id = $ownerId > 0 ? $ownerId : null;
            $assignment->action = LdnRelayAssignment::ACTION_IDLE;
            $assignment->game_id = null;
            $assignment->room_code = null;
            $assignment->session_id = null;
            $assignment->policy = null;
            $assignment->enabled = true;
            $assignment->expires_at = null;
            $assignment->updated_by = (int) $actor->id;

            if ($isNew) {
                $assignment->created_by = (int) $actor->id;
                $assignment->version = 1;
            } else {
                $assignment->version = (int) $assignment->version + 1;
            }

            $assignment->save();

            return $assignment;
        });

        return response()->json($this->serializeAssignment($assignment));
    }

    private function serializeAssignment(LdnRelayAssignment $assignment): array
    {
        return [
            'ok' => true,
            'action' => (string) $assignment->action,
            'game_id' => $assignment->game_id,
            'room_code' => $assignment->room_code,
            'session_id' => $assignment->session_id,
            'policy' => $assignment->policy,
            'version' => (int) $assignment->version,
            'enabled' => (bool) $assignment->enabled,
            'expires_at' => optional($assignment->expires_at)?->toIso8601String(),
            'last_seen_at' => optional($assignment->last_seen_at)?->toIso8601String(),
        ] + $this->relayBootstrapPayload();
    }

    private function relayBootstrapPayload(): array
    {
        return [
            'relay_host' => (string) config('ldn-relay.public_host', nps_public_host_label()),
            'relay_port' => (int) config('ldn-relay.public_udp_port', (int) config('ldn-relay.udp_port', 39000)),
            'relay_api_base_url' => (string) config('ldn-relay.api_base_url', nps_public_base_url() . '/api/consoles/ldn-relay'),
        ];
    }

    private function resolveCorrelationId(Request $request): string
    {
        $incoming = trim((string) $request->header('X-Correlation-ID', ''));
        if ($incoming !== '') {
            return Str::limit($incoming, 64, '');
        }

        return (string) Str::uuid();
    }
}
