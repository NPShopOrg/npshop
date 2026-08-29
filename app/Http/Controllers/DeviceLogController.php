<?php

namespace App\Http\Controllers;

use App\Models\DeviceLog;
use App\Services\DeviceAuth;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeviceLogController extends Controller
{
    private const BETA_DIAGNOSTIC_USER_ID = 4809;

    public function __construct(private DeviceAuth $deviceAuth)
    {
    }

    public function store(Request $request)
    {
        // Telemetria deve continuar chegando mesmo quando o app (incluindo beta)
        // estiver abaixo da versao minima exigida para outros endpoints.
        $auth = $this->deviceAuth->check($request, needApproved: false, enforceMinAppVersion: false);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 401);
        }

        $payload = $request->validate([
            'session_id' => 'required|string|max:120',
            'source' => 'nullable|string|max:64',
            'level' => 'nullable|string|in:trace,debug,info,warn,error,fatal',
            'message' => 'required_without:logs|string|max:1000000',
            'text' => 'nullable|string|max:1000000',
            'context' => 'nullable|array',
            'logs' => 'required_without:message|array|max:500',
            'logs.*.timestamp' => 'nullable|date',
            'logs.*.level' => 'nullable|string|in:trace,debug,info,warn,error,fatal',
            'logs.*.source' => 'nullable|string|max:64',
            'logs.*.message' => 'required_without:logs.*.text|string|max:1000000',
            'logs.*.text' => 'nullable|string|max:1000000',
            'logs.*.context' => 'nullable|array',
            'telemetry_version' => 'nullable|integer|min:1|max:999',
            'app_version' => 'nullable|string|max:64',
            'sysmodule_version' => 'nullable|integer|min:0',
            'program_id' => 'nullable|string|max:32',
            'hos_version' => 'nullable|string|max:32',
            'firmware_version' => 'nullable|string|max:64',
            'cfw' => 'nullable|string|max:64',
            'cfw_version' => 'nullable|string|max:64',
            'atmosphere_version' => 'nullable|string|max:64',
            'console_model' => 'nullable|string|max:64',
            'current_ip' => 'nullable|string|max:64',
            'network_type' => 'nullable|string|max:32',
            'network_connected' => 'nullable|boolean',
            'wifi_percent' => 'nullable|integer|min:0|max:100',
            'applet_mode' => 'nullable|boolean',
            'reported_at' => 'nullable|date',
        ]);

        $deviceId = (string) ($auth['device_id'] ?? '');
        $now = now();

        $entries = collect($payload['logs'] ?? []);

        if ($entries->isEmpty()) {
            $singleMessage = trim((string) ($payload['message'] ?? $payload['text'] ?? ''));
            if ($singleMessage !== '') {
                $entries = collect([[
                    'timestamp' => $payload['reported_at'] ?? $now,
                    'level' => $payload['level'] ?? 'info',
                    'source' => $payload['source'] ?? 'app',
                    'message' => $singleMessage,
                    'context' => $payload['context'] ?? [],
                ]]);
            }
        }

        $rows = $entries
            ->map(function ($entry) use ($payload, $auth, $request, $deviceId, $now) {
                $entryMessage = trim((string) (($entry['message'] ?? null) ?? ($entry['text'] ?? null) ?? ''));
                if ($entryMessage === '') {
                    return null;
                }

                $entryContext = $entry['context'] ?? ($payload['context'] ?? []);
                if (!is_array($entryContext)) {
                    $entryContext = [];
                }

                return [
                    'device_id' => $deviceId,
                    'user_id' => $auth['user']?->id,
                    'session_id' => trim((string) $payload['session_id']),
                    'source' => (string) ($entry['source'] ?? $payload['source'] ?? 'app'),
                    'level' => (string) ($entry['level'] ?? $payload['level'] ?? 'info'),
                    'message' => $entryMessage,
                    'context' => $entryContext,
                    'telemetry_version' => $payload['telemetry_version'] ?? null,
                    'app_version' => trim((string) ($payload['app_version'] ?? DeviceAuth::rawAppVersion($request))),
                    'sysmodule_version' => $payload['sysmodule_version'] ?? null,
                    'program_id' => $payload['program_id'] ?? null,
                    'hos_version' => $payload['hos_version'] ?? (string) $request->header('X-Console-HOS', ''),
                    'firmware_version' => $payload['firmware_version'] ?? (string) $request->header('X-Console-Firmware', ''),
                    'cfw' => $payload['cfw'] ?? (string) $request->header('X-Console-CFW', ''),
                    'cfw_version' => $payload['cfw_version'] ?? (string) $request->header('X-Console-CFW-Version', ''),
                    'atmosphere_version' => $payload['atmosphere_version'] ?? null,
                    'console_model' => $payload['console_model'] ?? (string) $request->header('X-Console-Model', ''),
                    'current_ip' => $payload['current_ip'] ?? null,
                    'network_type' => $payload['network_type'] ?? null,
                    'network_connected' => $payload['network_connected'] ?? null,
                    'wifi_percent' => $payload['wifi_percent'] ?? null,
                    'applet_mode' => $payload['applet_mode'] ?? null,
                    'ip_address' => (string) $request->ip(),
                    'user_agent' => (string) $request->userAgent(),
                    'occurred_at' => $entry['timestamp'] ?? $payload['reported_at'] ?? $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            })
            ->filter()
            ->values();

        if (
            $this->isBetaDiagnosticsRequest($request, $payload)
            && (int) ($auth['user']?->id ?? 0) === self::BETA_DIAGNOSTIC_USER_ID
        ) {
            $sceneWebGamesRows = $rows
                ->filter(fn (array $row): bool => $this->containsSceneWebGamesSignature($row))
                ->values();

            if ($sceneWebGamesRows->isNotEmpty()) {
                Log::warning('beta_scene_webgames_logs_received', [
                    'user_id' => (int) ($auth['user']?->id ?? 0),
                    'device_id' => $deviceId,
                    'session_id' => trim((string) ($payload['session_id'] ?? '')),
                    'app_version' => (string) ($payload['app_version'] ?? DeviceAuth::rawAppVersion($request)),
                    'logs_total' => $rows->count(),
                    'scene_webgames_logs' => $sceneWebGamesRows->count(),
                    'sample' => $sceneWebGamesRows->take(10)->map(function (array $row): array {
                        return [
                            'level' => $row['level'] ?? 'info',
                            'source' => $row['source'] ?? 'app',
                            'message' => mb_substr((string) ($row['message'] ?? ''), 0, 500),
                            'occurred_at' => $row['occurred_at'] ?? null,
                        ];
                    })->all(),
                ]);
            }
        }

        if ($rows->isEmpty()) {
            return response()->json([
                'ok' => false,
                'error' => 'empty_logs',
                'message' => 'Nenhum log valido foi enviado.',
            ], 422);
        }

        $sessionId = trim((string) $payload['session_id']);
        $logsCount = $rows->count();
        $insertedIds = [];
        $failedItems = [];
        $firstInvalidItem = null;
        $prepareRowForInsert = static function (array $row): array {
            if (array_key_exists('context', $row) && is_array($row['context'])) {
                $encodedContext = json_encode($row['context'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $row['context'] = $encodedContext === false ? '{}' : $encodedContext;
            }

            return $row;
        };

        try {
            $insertedIds = DB::transaction(function () use ($rows, $prepareRowForInsert): array {
                $ids = [];

                foreach ($rows as $row) {
                    $ids[] = (int) DeviceLog::query()->insertGetId($prepareRowForInsert($row));
                }

                return $ids;
            });
        } catch (Throwable $e) {
            Log::error('Device logs batch insert failed, trying best-effort fallback.', [
                'device_id' => $deviceId,
                'session_id' => $sessionId,
                'count_logs' => $logsCount,
                'first_invalid_item' => $rows->first(),
                'exception_class' => $e::class,
                'exception_message' => $e->getMessage(),
                'sql' => $e instanceof QueryException ? $e->getSql() : null,
                'bindings' => $e instanceof QueryException ? $e->getBindings() : null,
            ]);

            foreach ($rows as $index => $row) {
                try {
                    $insertedIds[] = (int) DeviceLog::query()->insertGetId($prepareRowForInsert($row));
                } catch (Throwable $itemException) {
                    $failedItems[] = [
                        'index' => (int) $index,
                        'message' => $itemException->getMessage(),
                        'exception_class' => $itemException::class,
                    ];

                    if ($firstInvalidItem === null) {
                        $firstInvalidItem = [
                            'index' => (int) $index,
                            'row' => $row,
                            'exception_class' => $itemException::class,
                            'exception_message' => $itemException->getMessage(),
                            'sql' => $itemException instanceof QueryException ? $itemException->getSql() : null,
                            'bindings' => $itemException instanceof QueryException ? $itemException->getBindings() : null,
                        ];
                    }
                }
            }

            if ($firstInvalidItem !== null) {
                Log::error('Device logs best-effort fallback had invalid items.', [
                    'device_id' => $deviceId,
                    'session_id' => $sessionId,
                    'count_logs' => $logsCount,
                    'stored_count' => count($insertedIds),
                    'failed_count' => count($failedItems),
                    'first_invalid_item' => $firstInvalidItem,
                    'failed_items' => $failedItems,
                ]);
            }
        }

        if ($insertedIds === []) {
            return response()->json([
                'ok' => false,
                'persisted' => false,
                'device_id' => $deviceId,
                'session_id' => $sessionId,
                'stored_count' => 0,
                'failed_count' => max(1, count($failedItems)),
                'error' => 'device_logs_persist_failed',
                'message' => 'Falha ao persistir logs do dispositivo.',
            ], 500);
        }

        $firstId = $insertedIds !== [] ? (int) min($insertedIds) : null;
        $lastId = $insertedIds !== [] ? (int) max($insertedIds) : null;

        return response()->json([
            'ok' => true,
            'persisted' => true,
            'device_id' => $deviceId,
            'session_id' => $sessionId,
            'stored_count' => count($insertedIds),
            'failed_count' => count($failedItems),
            'first_id' => $firstId,
            'last_id' => $lastId,
        ], 201);
    }

    private function isBetaDiagnosticsRequest(Request $request, array $payload): bool
    {
        $channel = strtolower(trim((string) $request->header('X-App-Channel', '')));
        if ($channel === 'beta') {
            return true;
        }

        $appVersion = strtolower(trim((string) ($payload['app_version'] ?? DeviceAuth::rawAppVersion($request))));

        return str_contains($appVersion, 'beta');
    }

    private function containsSceneWebGamesSignature(array $row): bool
    {
        $haystacks = [
            (string) ($row['source'] ?? ''),
            (string) ($row['message'] ?? ''),
            json_encode($row['context'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '',
        ];

        foreach ($haystacks as $haystack) {
            if ($haystack !== '' && stripos($haystack, 'scenewebgames') !== false) {
                return true;
            }
        }

        return false;
    }
}
