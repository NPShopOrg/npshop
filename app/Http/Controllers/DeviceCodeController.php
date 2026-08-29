<?php

namespace App\Http\Controllers;

use App\Models\ConsoleState;
use App\Models\DeviceCode;
use App\Models\Game;
use App\Models\Save;
use App\Models\SysmoduleInstallJob;
use App\Models\User;
use App\Services\ConsoleStateIngestor;
use App\Services\DeviceAuth;
use App\Services\FirstDeviceTrialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class DeviceCodeController extends Controller
{
    public function __construct(
        private readonly FirstDeviceTrialService $firstDeviceTrialService
    ) {
    }

    public function userCodeStatus(Request $request)
    {
        return app(DeviceWebController::class)->userCodeStatus($request);
    }

    public function index(Request $req)
    {
        $userId = $req->user()->id;

        // pega dispositivos autorizados / vinculados ao usuário
        $items = DeviceCode::where('user_id', $userId)
            ->whereNull('deleted_at')
            ->whereIn('status', ['pending', 'approved', 'active', 'enabled', 'ok', 'denied', 'revoked'])
            ->orderByRaw("COALESCE(created_at) DESC")
            ->paginate(18);

        $deviceIds = $items->getCollection()
            ->pluck('device_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $statsByDevice = [];
        $consoleStatesByDevice = [];
        $installJobsByDevice = [];

        if (!empty($deviceIds)) {
            $statsByDevice = Save::query()
                ->where('user_id', $userId)
                ->whereIn('device_id', $deviceIds)
                ->selectRaw('device_id, COUNT(*) as saves, COUNT(DISTINCT title_id) as titles, COALESCE(SUM(size_bytes), 0) as size_bytes')
                ->groupBy('device_id')
                ->get()
                ->mapWithKeys(function ($row) {
                    return [
                        (string) $row->device_id => [
                            'saves' => (int) $row->saves,
                            'titles' => (int) $row->titles,
                            'size_bytes' => (int) $row->size_bytes,
                        ],
                    ];
                })
                ->toArray();

            $consoleStateRows = ConsoleState::query()
                ->whereIn('device_id', $deviceIds)
                ->get([
                    'device_id',
                    'firmware_version',
                    'installed_games',
                    'installed_saves',
                    'accounts',
                    'storage_stats',
                    'software_versions',
                    'controller_colors',
                    'system_metadata',
                    'last_seen_at',
                    'report_at',
                ]);

            $installedGameTitleMap = $this->buildInstalledGameTitleMap(
                $this->extractInstalledGameTitleIds($consoleStateRows->pluck('installed_games')->all())
            );

            $consoleStatesByDevice = $consoleStateRows
                ->mapWithKeys(function ($state) use ($installedGameTitleMap) {
                    $installedGames = $this->hydrateInstalledGames(
                        is_array($state->installed_games) ? $state->installed_games : [],
                        $installedGameTitleMap
                    );

                    return [
                        (string) $state->device_id => [
                            'firmware_version' => $state->firmware_version,
                            'installed_games' => $installedGames,
                            'installed_saves' => is_array($state->installed_saves) ? $state->installed_saves : [],
                            'accounts' => is_array($state->accounts) ? $state->accounts : [],
                            'storage_stats' => is_array($state->storage_stats) ? $state->storage_stats : [],
                            'software_versions' => is_array($state->software_versions) ? $state->software_versions : [],
                            'controller_colors' => is_array($state->controller_colors) ? $state->controller_colors : [],
                            'system_metadata' => is_array($state->system_metadata) ? $state->system_metadata : [],
                            'last_seen_at' => optional($state->last_seen_at)?->toIso8601String(),
                            'report_at' => optional($state->report_at)?->toIso8601String(),
                        ],
                    ];
                })
                ->toArray();

            $installJobsByDevice = $this->loadInstallJobsByDevice($deviceIds, 8);
        }

        return view('devices.index', [
            'items' => $items,
            'statsByDevice' => $statsByDevice,
            'consoleStatesByDevice' => $consoleStatesByDevice,
            'installJobsByDevice' => $installJobsByDevice,
            'isPremiumDonor' => $req->user()->hasReachedAnnualSupport(),
            'canViewConsoleAdvancedSections' => (int) ($req->user()->id ?? 0) === 4809,
        ]);
    }

    public function addConsoleForm(Request $req)
    {
        return view('devices.add_console');
    }

    public function installQueueStatus(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['ok' => false, 'message' => 'unauthorized'], 401);
        }

        if (!$user->hasReachedAnnualSupport()) {
            return response()->json([
                'ok' => true,
                'jobs_by_device' => [],
                'premium' => false,
            ]);
        }

        $deviceIds = DeviceCode::query()
            ->where('user_id', (int) $user->id)
            ->whereNull('deleted_at')
            ->whereIn('status', ['pending', 'approved', 'active', 'enabled', 'ok', 'denied', 'revoked'])
            ->pluck('device_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        return response()->json([
            'ok' => true,
            'jobs_by_device' => $this->loadInstallJobsByDevice($deviceIds, 8),
            'premium' => true,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function installedGames(Request $request, string $deviceId): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['ok' => false, 'message' => 'unauthorized'], 401);
        }

        $normalizedDeviceId = DeviceAuth::normalizeDeviceId($deviceId);
        if ($normalizedDeviceId === '') {
            return response()->json(['ok' => false, 'message' => 'invalid_device_id'], 422);
        }

        $authorizedDevice = DeviceCode::query()
            ->where('user_id', (int) $user->id)
            ->where('device_id', $normalizedDeviceId)
            ->whereNull('deleted_at')
            ->whereIn('status', ['approved', 'active', 'enabled', 'ok'])
            ->first();

        if (!$authorizedDevice) {
            return response()->json(['ok' => false, 'message' => 'device_not_allowed'], 403);
        }

        $state = ConsoleState::query()
            ->where('device_id', $normalizedDeviceId)
            ->latest('report_at')
            ->latest('updated_at')
            ->first(['installed_games', 'report_at', 'updated_at']);

        $lastReportAt = optional($state?->report_at ?: $state?->updated_at)?->toIso8601String();
        $rawInstalledGames = is_array($state?->installed_games) ? $state->installed_games : [];
        $titleMap = $this->buildInstalledGameTitleMap($this->extractInstalledGameTitleIds([$rawInstalledGames]));

        $installedGames = collect($this->hydrateInstalledGames($rawInstalledGames, $titleMap))
            ->filter(fn ($row) => is_array($row))
            ->map(function (array $row) use ($lastReportAt) {
                $titleId = strtoupper(trim((string) ($row['title_id'] ?? '')));
                if (preg_match('/^[A-F0-9]{16}$/', $titleId) !== 1) {
                    return null;
                }

                return [
                    'title_id' => $titleId,
                    'title' => trim((string) ($row['title'] ?? '')),
                    'version' => trim((string) ($row['version'] ?? '')),
                    'size_bytes' => isset($row['size_bytes']) && is_numeric($row['size_bytes'])
                        ? max(0, (int) $row['size_bytes'])
                        : 0,
                    'last_report_at' => $lastReportAt,
                ];
            })
            ->filter()
            ->values()
            ->all();

        return response()->json([
            'ok' => true,
            'device_id' => $normalizedDeviceId,
            'count' => count($installedGames),
            'installed_games' => $installedGames,
        ]);
    }

    public function deauthorize(Request $req, $id)
    {
        $user = $req->user();

        $device = DeviceCode::where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (!$device) {
            return redirect()->back()->with('error', 'Dispositivo não encontrado.');
        }

        $device->status = 'denied';
        $device->save();

        analytics()->track('device_deauthorized', ['device_id' => $device->device_id]);

        return redirect()->back()->with('success', 'Dispositivo desautorizado.');
    }

    // Self-service deauthorize: the console unbinds ITSELF from whatever account
    // it is currently linked to. Authorization is physical possession of the
    // device_id (the only credential the app has) — the impact is low (it just
    // forces re-pairing). Intended for used-console resale, where the new owner
    // has no access to the previous owner's account.
    public function selfDeauthorize(Request $req)
    {
        $deviceId = $this->normalizeDeviceId(
            (string) ($req->input('device_id') ?: $req->header('X-Device-ID', ''))
        );
        if ($deviceId === null || $deviceId === '') {
            return response()->json(['ok' => false, 'error' => 'invalid_device_id'], 400);
        }

        // Remove every account binding for this physical device (clean slate so it
        // can be re-paired to the new owner's account).
        $unbound = DeviceCode::where('device_id', $deviceId)->delete();

        // Drop the telemetry/console binding too, so the old owner's console list
        // no longer shows this device.
        try {
            \App\Models\ConsoleState::where('device_id', $deviceId)
                ->update(['user_id' => null]);
        } catch (\Throwable $e) {
            // best effort
        }

        Log::notice('device_self_deauthorized', [
            'device_id' => $deviceId,
            'unbound' => $unbound,
        ]);
        analytics()->track('device_deauthorized', ['device_id' => $deviceId, 'self' => true]);

        return response()->json(['ok' => true, 'unbound' => (int) $unbound]);
    }

    public function start(Request $r)
    {
        $data = $r->validate([
            'device_id' => 'required|string|min:16|max:64',
            'serial'    => 'nullable|string|max:64',
        ]);

        $deviceId = $this->normalizeDeviceId($data['device_id']);
        if ($deviceId === null) {
            return response()->json(['error' => 'invalid_device_id'], 400);
        }

        $interval = 5;
        $serial   = $data['serial'] ?? null;

        // 🔒 sempre 1 registro por device_id
        $dev = DeviceCode::withTrashed()
            ->where('device_id', $deviceId)
            ->first();

        if ($dev) {
            $wasTrashed = $dev->trashed();
            $previousStatus = strtolower((string) ($dev->status ?? ''));
            $previousUserId = (int) ($dev->user_id ?? 0);
            $dev->restore();

            // Proteção contra "sumiço":
            // se o device já está aprovado/ativo para um usuário, não resetamos para pending.
            if (!$wasTrashed && $previousUserId > 0 && in_array($previousStatus, ['approved', 'active', 'enabled', 'ok'], true)) {
                if ($serial && trim((string) $serial) !== '') {
                    $normalizedSerial = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) $serial));
                    if ($normalizedSerial !== '' && (string) $dev->serial !== $normalizedSerial) {
                        $dev->serial = $normalizedSerial;
                        $dev->save();
                    }
                }

                Log::info('device_start_preserved_existing_approved_binding', [
                    'device_id' => $deviceId,
                    'user_id' => $previousUserId,
                    'status' => $previousStatus,
                ]);
                $existingUser = User::find($previousUserId);
                if ($existingUser instanceof User) {
                    $this->firstDeviceTrialService->grantIfEligible($existingUser, $deviceId);
                }

                return response()->json([
                    'activated' => true,
                    'status' => $previousStatus,
                    'device_id' => $deviceId,
                    'verification_uri' => url('/device'),
                    'user_code' => $dev->user_code,
                    'device_code' => $dev->device_code,
                    'interval' => $interval,
                    'qr_url' => url('/api/auth/device/qrcode/' . $dev->user_code),
                ], 200);
            }

            // 🔄 RESET TOTAL DO DEVICE (reautorização)
            $dev->update([
                'serial'       => $serial,
                'status'       => 'pending',
                'user_id'      => null,
                'approved_at'  => null,
                'revoked_at'   => null,
                'user_code'    => sprintf('%s-%s', strtoupper(Str::random(4)), strtoupper(Str::random(4))),
                'device_code'  => 'dev_' . Str::random(40),
                'interval_sec' => $interval,
            ]);
            Cache::forget("devstat:{$deviceId}");
            Log::info('device_start_reset_to_pending', [
                'device_id' => $deviceId,
                'previous_user_id' => $previousUserId > 0 ? $previousUserId : null,
                'previous_status' => $previousStatus,
                'restored_from_trash' => $wasTrashed,
            ]);
        } else {
            // 🆕 primeira vez que o console aparece
            $dev = DeviceCode::create([
                'device_id'    => $deviceId,
                'serial'       => $serial,
                'status'       => 'pending',
                'user_code'    => sprintf('%s-%s', strtoupper(Str::random(4)), strtoupper(Str::random(4))),
                'device_code'  => 'dev_' . Str::random(40),
                'interval_sec' => $interval,
            ]);
        }

        return response()->json([
            'activated'        => false,
            'status'           => 'pending',
            'device_id'        => $deviceId,
            'verification_uri' => url('/device'),
            'user_code'        => $dev->user_code,
            'device_code'      => $dev->device_code,
            'interval'         => $interval,
            'qr_url'           => url('/api/auth/device/qrcode/' . $dev->user_code),
        ], 200);
    }

    public function poll(Request $r)
    {
        $data = $r->validate([
            'device_code' => 'required|string',
            'device_id' => 'required|string|min:16|max:64',
        ]);

        $deviceId = $this->normalizeDeviceId($data['device_id']);

        if ($deviceId === null) {
            return response()->json([
                'error' => 'invalid_device_id',
            ], 400);
        }

        $deviceCode = $data['device_code'];

        $rec = DeviceCode::where('device_code', $deviceCode)
            ->where('device_id', $deviceId)
            ->first();

        if (!$rec) {
            return response()->json(['error' => 'invalid_device'], 400);
        }

        // ✨ UPDATE SERIAL IF PROVIDED
        $serial = $r->header('X-Serial');
        if ($serial && trim($serial) !== '') {
            $normalizedSerial = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $serial));
            
            if ($normalizedSerial !== '' && $rec->serial !== $normalizedSerial) {
                $rec->serial = $normalizedSerial;
                $rec->save();
                Cache::forget("devstat:{$deviceId}");
            }
        }

        $status = strtolower((string)$rec->status);

        if ($rec->status === 'revoked' || $rec->status === 'denied') {
            return response()->json(['error' => 'access_denied'], 403);
        }

        if ($rec->status !== 'approved' || is_null($rec->user_id)) {
            return response()->json([
                'error' => 'authorization_pending',
                'interval' => $rec->interval_sec ?? 5,
            ], 200);
        }

        $approvedAt = optional($rec->approved_at)->getTimestamp() ?: time();
        $cacheKey = "analytics:device_auth:{$deviceId}";
        if (Cache::get($cacheKey) !== $approvedAt) {
            analytics()->track('device_auth', ['device_id' => $deviceId]);
            Cache::put($cacheKey, $approvedAt, now()->addMinutes(15));
            telemetry()->touchUser("device:{$deviceId}");
        }

        return response()->json([
            'approved' => true,
            'user_id' => $rec->user_id,
            'status' => $status,
        ], 200);
    }

    /**
     * @param array<int,string> $deviceIds
     * @return array<string,array<int,array<string,mixed>>>
     */
    private function loadInstallJobsByDevice(array $deviceIds, int $takePerDevice = 8): array
    {
        $normalizedDeviceIds = collect($deviceIds)
            ->map(fn ($id) => strtoupper(trim((string) $id)))
            ->filter(fn ($id) => $id !== '')
            ->unique()
            ->values();

        if ($normalizedDeviceIds->isEmpty()) {
            return [];
        }

        $jobsByDevice = SysmoduleInstallJob::query()
            ->whereIn('device_id', $normalizedDeviceIds->all())
            ->orderByDesc('id')
            ->get([
                'device_id',
                'task_id',
                'game_id',
                'title_id',
                'delete_mode',
                'action',
                'status',
                'stage',
                'percent',
                'downloaded_bytes',
                'expected_size',
                'content_name',
                'metadata',
                'message',
                'updated_at',
            ])
            ->groupBy('device_id')
            ->map(fn ($jobs) => $jobs->take($takePerDevice)->values());

        $gameDbIds = [];
        foreach ($jobsByDevice as $jobs) {
            foreach ($jobs as $job) {
                $metadata = is_array($job->metadata) ? $job->metadata : [];
                $gameDbId = isset($metadata['game_db_id']) ? (int) $metadata['game_db_id'] : 0;
                if ($gameDbId > 0) {
                    $gameDbIds[] = $gameDbId;
                }
            }
        }

        $gamesById = Game::query()
            ->whereIn('id', array_values(array_unique($gameDbIds)))
            ->get(['id', 'titleid', 'title', 'filename', 'image', 'banner', 'console', 'eshop_nsuid', 'eshop_region'])
            ->keyBy('id');

        return $jobsByDevice
            ->map(function ($jobs) use ($gamesById) {
                return $jobs->map(function (SysmoduleInstallJob $job) use ($gamesById) {
                    $metadata = is_array($job->metadata) ? $job->metadata : [];
                    $gameDbId = isset($metadata['game_db_id']) ? (int) $metadata['game_db_id'] : 0;
                    $game = $gameDbId > 0 ? $gamesById->get($gameDbId) : null;

                    $status = strtolower(trim((string) ($job->status ?? 'queued')));
                    $action = strtolower(trim((string) ($job->action ?? SysmoduleInstallJob::ACTION_INSTALL_STREAM)));
                    $stage = strtolower(trim((string) ($job->stage ?? '')));
                    $statusLabel = $this->labelForInstallStatus($status, $action);
                    $stageLabel = $this->labelForInstallStage($stage);
                    if ($stage === 'app_queue_paused') {
                        $statusLabel = __('Aguardando no app');
                    }
                    $stageCanonical = $stage !== '' ? ($this->stageToCanonicalStatus($stage) ?? $stage) : '';
                    $showStage = $stage !== '' && $stageCanonical !== $status;
                    $percent = max(0, min(100, (int) ($job->percent ?? 0)));
                    $showPercent = !($status === 'queued' && $percent === 0);

                    $titleId = $this->normalizeTitleId((string) ($game?->titleid ?? $job->title_id ?? $job->game_id ?? ''));

                    $iconUrl = $this->resolveInstallJobIconUrl($game, $titleId);
                    $displayName = $this->resolveInstallJobName($job, $game, $titleId);

                    return [
                        'device_id' => (string) $job->device_id,
                        'task_id' => (string) $job->task_id,
                        'action' => $action,
                        'game_id' => (string) ($job->game_id ?? ''),
                        'title_id' => $titleId,
                        'delete_mode' => trim((string) ($job->delete_mode ?? '')),
                        'game_name' => $displayName,
                        'game_icon' => $iconUrl,
                        'status' => $status,
                        'status_label' => $statusLabel,
                        'stage' => $stage,
                        'stage_label' => $stageLabel,
                        'show_stage' => $showStage,
                        'percent' => $percent,
                        'show_percent' => $showPercent,
                        'message' => trim((string) ($job->message ?? '')),
                        'downloaded_bytes' => (int) ($job->downloaded_bytes ?? 0),
                        'expected_size' => (int) ($job->expected_size ?? 0),
                        'updated_at' => optional($job->updated_at)?->toIso8601String(),
                        'updated_at_human' => optional($job->updated_at)?->diffForHumans(),
                    ];
                })->values()->all();
            })
            ->toArray();
    }

    private function normalizeTitleId(?string $value): ?string
    {
        $raw = strtoupper(trim((string) $value));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/([A-F0-9]{16})/', $raw, $match)) {
            return $match[1];
        }

        return null;
    }

    /**
     * @param array<int,mixed> $installedGamesPerState
     * @return array<int,string>
     */
    private function extractInstalledGameTitleIds(array $installedGamesPerState): array
    {
        return collect($installedGamesPerState)
            ->flatMap(function ($rows) {
                if (!is_array($rows)) {
                    return [];
                }

                return collect($rows)
                    ->filter(fn ($row) => is_array($row))
                    ->map(fn ($row) => $this->normalizeTitleId((string) ($row['title_id'] ?? '')))
                    ->filter()
                    ->values();
            })
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param array<int,array<string,mixed>> $installedGames
     * @param array<string,string> $titleMap
     * @return array<int,array<string,mixed>>
     */
    private function hydrateInstalledGames(array $installedGames, array $titleMap): array
    {
        return collect($installedGames)
            ->filter(fn ($row) => is_array($row))
            ->map(function (array $row) use ($titleMap) {
                $titleId = $this->normalizeTitleId((string) ($row['title_id'] ?? ''));
                if ($titleId === null) {
                    return $row;
                }

                $title = trim((string) ($row['title'] ?? ''));
                if ($title === '' || strtoupper($title) === $titleId) {
                    $resolved = $titleMap[$titleId] ?? null;
                    if (!$resolved && function_exists('deriveBaseTitleId')) {
                        $baseTitleId = strtoupper(trim((string) deriveBaseTitleId($titleId)));
                        if ($baseTitleId !== '' && $baseTitleId !== $titleId) {
                            $resolved = $titleMap[$baseTitleId] ?? null;
                        }
                    }
                    if ($resolved) {
                        $row['title'] = $resolved;
                    }
                }

                return $row;
            })
            ->values()
            ->all();
    }

    /**
     * @param array<int,string> $titleIds
     * @return array<string,string>
     */
    private function buildInstalledGameTitleMap(array $titleIds): array
    {
        $normalizedTitleIds = collect($titleIds)
            ->map(fn ($titleId) => $this->normalizeTitleId((string) $titleId))
            ->filter()
            ->unique()
            ->values();

        if ($normalizedTitleIds->isEmpty()) {
            return [];
        }

        $map = [];

        $games = Game::query()
            ->whereIn(DB::raw('UPPER(TRIM(titleid))'), $normalizedTitleIds->all())
            ->get(['titleid', 'title']);

        foreach ($games as $game) {
            $titleId = $this->normalizeTitleId((string) ($game->titleid ?? ''));
            $title = trim((string) ($game->title ?? ''));
            if ($titleId !== null && $title !== '' && !isset($map[$titleId])) {
                $map[$titleId] = $title;
            }
        }

        if (Schema::hasTable('forwarders')) {
            $forwarders = DB::table('forwarders')
                ->whereIn(DB::raw('UPPER(TRIM(id))'), $normalizedTitleIds->all())
                ->get(['id', 'name']);

            foreach ($forwarders as $forwarder) {
                $titleId = $this->normalizeTitleId((string) ($forwarder->id ?? ''));
                $name = trim((string) ($forwarder->name ?? ''));
                if ($titleId !== null && $name !== '' && !isset($map[$titleId])) {
                    $map[$titleId] = $name;
                }
            }
        }

        return $map;
    }

    private function resolveInstallJobName(SysmoduleInstallJob $job, ?Game $game, ?string $titleId): string
    {
        $candidates = [
            trim((string) ($job->content_name ?? '')),
            trim((string) ($game?->title ?? '')),
            trim((string) ($game?->filename ?? '')),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate !== '') {
                return $candidate;
            }
        }

        if ($titleId) {
            return __('Jogo :id', ['id' => $titleId]);
        }

        return __('Jogo não identificado');
    }

    private function resolveInstallJobIconUrl(?Game $game, ?string $titleId): ?string
    {
        $assets = nps_resolve_game_assets(
            titleId: $titleId ?: (string) ($game?->titleid ?? ''),
            console: (string) (($game?->console ?? 'Switch') ?: 'Switch'),
            image: (string) ($game?->image ?? ''),
            banner: (string) ($game?->banner ?? '')
        );

        $image = trim((string) ($assets['image'] ?? ''));
        if ($image !== '') {
            return $image;
        }

        $banner = trim((string) ($assets['banner'] ?? ''));
        if ($banner !== '') {
            return $banner;
        }

        return null;
    }

    private function labelForInstallStatus(string $status, string $action): string
    {
        if ($action === SysmoduleInstallJob::ACTION_DELETE_TITLE) {
            return match ($status) {
                'queued', 'running', 'downloaded' => __('Exclusão pendente'),
                'installed' => __('Excluído'),
                'canceled', 'cancelled' => __('Exclusão cancelada'),
                'failed' => __('Falha na exclusão'),
                default => ucfirst($status),
            };
        }

        return match ($status) {
            'queued' => __('Na fila'),
            'running' => __('Baixando'),
            'downloaded' => __('Baixado'),
            'installed' => __('Instalado'),
            'canceled', 'cancelled' => __('Cancelado'),
            'failed' => __('Falhou'),
            default => ucfirst($status),
        };
    }

    private function labelForInstallStage(string $stage): string
    {
        return match ($stage) {
            'queued' => __('Na fila'),
            'app_queue_paused' => __('Aguardando confirmação no app'),
            'download', 'downloading' => __('Baixando'),
            'stage_ready' => __('Pronto para instalar'),
            'installed' => __('Instalado'),
            'already_removed' => __('Já removido'),
            'canceled', 'cancelled' => __('Cancelado'),
            'failed' => __('Falhou'),
            default => str_replace('_', ' ', $stage),
        };
    }

    private function stageToCanonicalStatus(string $stage): ?string
    {
        return match ($stage) {
            'download', 'downloading' => 'running',
            'stage_ready' => 'downloaded',
            'done', 'completed' => 'installed',
            'canceled', 'cancelled' => 'canceled',
            'error' => 'failed',
            default => null,
        };
    }

    public function qrcode(Request $r, string $user_code)
    {
        $code = strtoupper(preg_replace('/[^A-Z0-9\-]/i', '', $user_code));
        if ($code === '') {
            return response()->json(['error' => 'invalid_user_code'], 400);
        }

        $payload = url('/device/qrauth') . '?code=' . urlencode($code);

        try {
            $png = QrCode::format('png')
                ->size(320)
                ->margin(1)
                ->errorCorrection('H')
                ->generate($payload);

            return response($png, 200)->header('Content-Type', 'image/png');
        } catch (\Throwable $e) {
            Log::warning('QR code PNG generation failed, trying fallback.', [
                'code' => $code,
                'error' => $e->getMessage(),
            ]);

            $fallback = $this->renderFallbackPng($code);
            if ($fallback !== null) {
                return response($fallback, 200, [
                    'Content-Type' => 'image/png',
                    'X-QR-Fallback' => 'gd',
                ]);
            }

            return response()->json([
                'error' => 'qrcode_renderer_unavailable',
                'message' => 'QR rendering backend unavailable (Imagick/GD missing).',
            ], 503);
        }
    }

    private function renderFallbackPng(string $code): ?string
    {
        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }

        $im = imagecreatetruecolor(720, 180);
        if ($im === false) {
            return null;
        }

        $bg = imagecolorallocate($im, 255, 255, 255);
        $fg = imagecolorallocate($im, 32, 32, 32);
        $accent = imagecolorallocate($im, 230, 0, 18);

        imagefilledrectangle($im, 0, 0, 719, 179, $bg);
        imageline($im, 20, 40, 700, 40, $accent);
        imagestring($im, 5, 24, 60, 'QR unavailable: use this code on /device', $fg);
        imagestring($im, 5, 24, 96, $code, $accent);

        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        imagedestroy($im);

        return is_string($png) && $png !== '' ? $png : null;
    }

    private function makeUserCode(): string
    {
        // ABCD-EFGH sem caracteres confusos
        $alphabet = str_split('ABCDEFGHJKLMNPQRSTUVWXYZ23456789');
        $pick = function (int $n) use ($alphabet) {
            $s = '';
            for ($i = 0; $i < $n; $i++) $s .= $alphabet[array_rand($alphabet)];
            return $s;
        };
        return $pick(4) . '-' . $pick(4);
    }

    public function status(Request $request)
    {
        $deviceId = $this->normalizeDeviceId(
            (string) $request->header('X-Device-ID', '')
        );

        if ($deviceId === null) {
            return response()->json([
                'activated' => false,
                'error' => 'invalid_device_id',
            ], 400);
        }

        if ($deviceId === '') {
            return response()->json([
                'activated' => false,
                'error' => 'missing_device_id',
            ], 400);
        }

        $rec = DeviceCode::where('device_id', $deviceId)->first();

        if (!$rec) {
            return response()->json([
                'activated' => false,
                'status' => 'not_found',
            ], 200);
        }

        app(ConsoleStateIngestor::class)->ingestFromHeaders(
            $request,
            $rec->user,
            $deviceId
        );

        // ✨ UPDATE SERIAL IF PROVIDED
        $serial = $request->header('X-Serial');
        if ($serial && trim($serial) !== '') {
            $normalizedSerial = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $serial));
            
            // Only update if different to avoid unnecessary DB writes
            if ($normalizedSerial !== '' && $rec->serial !== $normalizedSerial) {
                $rec->serial = $normalizedSerial;
                $rec->save();
                
                // Clear cache to reflect new serial
                Cache::forget("devstat:{$deviceId}");
            }
        }

        $status = strtolower((string)$rec->status);
        $isApproved = in_array($status, ['approved', 'active', 'enabled', 'ok'], true);
        $activated = $isApproved && !is_null($rec->user_id);

        if (!$activated) {
            return response()->json([
                'activated' => false,
                'status' => $status,
                'device_id' => $deviceId,
                'user_id' => null,
                'updated_at' => optional($rec->updated_at)->getTimestamp(),
                'expires_at' => null,

                'user_code' => $rec->user_code,
                'device_code' => $rec->device_code,
                'verification_uri' => url('/device'),
                'qrcode_url' => url('/api/auth/device/qrcode/' . $rec->user_code),

                'interval' => $rec->interval_sec ?? 5,
            ], 200);
        }

        return response()->json([
            'activated' => true,
            'status' => $status,
            'device_id' => $deviceId,
            'user_id' => $rec->user_id,
            'updated_at' => optional($rec->updated_at)->getTimestamp(),
            'expires_at' => null,
        ], 200);
    }

    public function validateDevice(Request $request)
    {
        $versionGate = DeviceAuth::validateMinimumAppVersion($request);
        $updateRequired = (bool) ($versionGate && !($versionGate['ok'] ?? false));
        $versionError = $updateRequired ? (string) ($versionGate['error'] ?? 'app_version_not_supported') : null;
        $currentAppVersion = $versionGate['app_version'] ?? DeviceAuth::normalizeAppVersion(DeviceAuth::rawAppVersion($request));
        $minimumAppVersion = $versionGate['min_app_version'] ?? DeviceAuth::minimumSupportedAppVersion();

        $rawDeviceId = (string)($request->input('device_id') ?: $request->header('X-Device-ID', ''));
        $deviceId = $this->normalizeDeviceId($rawDeviceId);

        if ($deviceId === null) {
            return response()->json([
                'activated' => false,
                'error' => 'invalid_device_id',
            ], 400);
        }

        $rec = DeviceCode::where('device_id', $deviceId)->first();
        if (!$rec) {
            return response()->json([
                'activated' => false,
                'status' => 'not_found',
                'device_id' => $deviceId,
                'update_required' => $updateRequired,
                'error' => $versionError,
                'app_version' => $currentAppVersion,
                'min_app_version' => $minimumAppVersion,
            ], 200);
        }

        $status = strtolower((string)$rec->status);
        $isApproved = in_array($status, ['approved', 'active', 'enabled', 'ok'], true);
        $activated = $isApproved && !is_null($rec->user_id);

        return response()->json([
            'activated' => $activated,
            'approved' => $activated,
            'status' => $status,
            'device_id' => $deviceId,
            'user_id' => $activated ? $rec->user_id : null,
            'update_required' => $updateRequired,
            'error' => $versionError,
            'app_version' => $currentAppVersion,
            'min_app_version' => $minimumAppVersion,
        ], 200);
    }

    private function normalizeDeviceId(string $raw): ?string
    {
        $deviceId = strtoupper(preg_replace('/[^A-F0-9]/i', '', $raw));

        if (strlen($deviceId) < 16) {
            return null;
        }

        return $deviceId;
    }


    public function authorizeDevice(Request $req, $id)
    {
        $user = $req->user();
        $device = DeviceCode::where('id', $id)
            ->whereNull('user_id')
            ->first();

        if (!$device) {
            return back()->with('error', 'Dispositivo não encontrado.');
        }

        // Política: manter consistência com o seu fluxo (aprovado = válido pro app)
        $device->user_id = $user->id;
        $device->status = 'approved';
        $device->approved_at = now();
        $device->revoked_at = null;
        $device->save();
        $this->firstDeviceTrialService->grantIfEligible($user, (string) $device->device_id);

        // Se mantém regra "um device por usuário", revoga outros:
        $this->revokeOtherApprovedDevices($user->id, $device->device_id);

        Cache::forget("devstat:{$device->device_id}");

        analytics()->track('device_authorized', ['device_id' => $device->device_id]);

        return back()->with('success', 'Dispositivo reautorizado.');
    }

    public function destroy(Request $req, $id)
    {
        $user = $req->user();

        $device = DeviceCode::where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (!$device) {
            return back()->with('error', 'Dispositivo não encontrado.');
        }

        DB::transaction(function () use ($device, $req) {
            // marca revogado para que apps antigos não aceitem “status antigo”
            $device->status = 'revoked';
            $device->revoked_at = now();
            $device->save();

            Cache::forget("devstat:{$device->device_id}");

            if ($req->boolean('force')) {
                // exclusão permanente
                $device->forceDelete();
            } else {
                // exclusão lógica (soft)
                $device->delete();
            }
        });

        Log::notice('device_deleted_by_owner', [
            'actor_user_id' => (int) $user->id,
            'device_id' => (string) $device->device_id,
            'device_row_id' => (int) $device->id,
            'force' => (bool) $req->boolean('force'),
        ]);

        analytics()->track('device_deauthorized', ['device_id' => $device->device_id]);

        return back()->with(
            'success',
            $req->boolean('force') ? 'Dispositivo excluído permanentemente.' : 'Dispositivo excluído (histórico mantido).'
        );
    }

    public function updateProfile(Request $req, $id)
    {
        $user = $req->user();

        $device = DeviceCode::where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (!$device) {
            return back()->with('error', 'Dispositivo não encontrado.');
        }

        $joyConOptions = $this->officialJoyConColorOptions();
        $liteOptions = $this->liteColorOptions();
        $colorRule = 'nullable|string|in:' . implode(',', array_merge($joyConOptions, $liteOptions));

        $data = $req->validate([
            'console_name' => 'nullable|string|max:80',
            'switch_model' => 'nullable|string|in:Padrão,Lite,OLED',
            'age_rating_max' => 'nullable|string|in:L,10+,12+,14+,16+,18+',
            'joycon_left_color' => $colorRule,
            'joycon_right_color' => $colorRule,
            'lite_color' => 'nullable|string|in:' . implode(',', $liteOptions),
        ]);

        $consoleName = trim((string)($data['console_name'] ?? ''));
        $switchModel = trim((string)($data['switch_model'] ?? ''));
        $joyConLeftColor = trim((string)($data['joycon_left_color'] ?? ''));
        $joyConRightColor = trim((string)($data['joycon_right_color'] ?? ''));
        $liteColor = trim((string)($data['lite_color'] ?? ''));
        $ageRatingMax = strtoupper(trim((string)($data['age_rating_max'] ?? '')));

        if ($switchModel === 'Lite' && $liteColor !== '') {
            $joyConLeftColor = $liteColor;
            $joyConRightColor = $liteColor;
        }

        $device->console_name = $consoleName !== '' ? $consoleName : null;
        $device->switch_model = $switchModel !== '' ? $switchModel : null;
        $device->age_rating_max = $ageRatingMax !== '' ? $ageRatingMax : null;
        $device->joycon_left_color = $joyConLeftColor !== '' ? $joyConLeftColor : null;
        $device->joycon_right_color = $joyConRightColor !== '' ? $joyConRightColor : null;
        if ($joyConLeftColor !== '' || $joyConRightColor !== '') {
            $device->joycon_color = $joyConLeftColor === $joyConRightColor
                ? ($joyConLeftColor !== '' ? $joyConLeftColor : $joyConRightColor)
                : trim($joyConLeftColor . ' / ' . $joyConRightColor, ' /');
        } else {
            $device->joycon_color = null;
        }
        $device->is_switch_lite = $switchModel === 'Lite';
        $device->is_switch_oled = $switchModel === 'OLED';
        $device->profile_locked_at = now();
        $device->save();

        return back()->with('success', 'Perfil do console atualizado.');
    }

    public function editProfile(Request $req, $id)
    {
        $device = DeviceCode::query()
            ->where('id', $id)
            ->where('user_id', $req->user()->id)
            ->whereNull('deleted_at')
            ->first();

        if (!$device) {
            return redirect()
                ->route('devices.index')
                ->with('error', 'Dispositivo não encontrado.');
        }

        return view('devices.edit', [
            'device' => $device,
            'ageRatingOptions' => ['L', '10+', '12+', '14+', '16+', '18+'],
            'officialLeftJoyConOptions' => $this->officialLeftJoyConOptions(),
            'officialRightJoyConOptions' => $this->officialRightJoyConOptions(),
            'liteColorOptions' => $this->liteColorOptions(),
            'consoleColorProfiles' => $this->consoleColorProfiles(),
            'officialNintendoIconDefaults' => $this->officialNintendoIconDefaults(),
        ]);
    }

    public function updateProfileFallback(Request $req)
    {
        $id = (int)$req->input('device_id', 0);
        if ($id <= 0) {
            return back()->with('error', 'Dispositivo não encontrado.');
        }

        return $this->updateProfile($req, $id);
    }

    private function revokeOtherApprovedDevices(int $userId, string $keepDeviceId): void
    {
        $affected = \App\Models\DeviceCode::where('user_id', $userId)
            ->where('device_id', '<>', $keepDeviceId)
            ->whereIn('status', ['approved', 'active', 'enabled', 'ok'])
            ->pluck('device_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        \App\Models\DeviceCode::where('user_id', $userId)
            ->where('device_id', '<>', $keepDeviceId)
            ->whereIn('status', ['approved', 'active', 'enabled', 'ok'])
            ->update([
                'status' => 'denied',
                'revoked_at' => now(),
            ]);

        foreach ($affected as $deviceId) {
            Cache::forget("devstat:{$deviceId}");
        }
    }

    private function officialJoyConColorOptions(): array
    {
        return [
            'White',
            'Gray',
            'Neon Blue',
            'Blue',
            'Neon Red',
            'Neon Pink',
            'Neon Green',
            'Neon Yellow',
            'Neon Orange',
            'Neon Purple',
            'Pastel Purple',
            'Pastel Green',
            'Pastel Pink',
            'Pastel Yellow',
        ];
    }

    private function officialLeftJoyConOptions(): array
    {
        return [
            'White',
            'Neon Blue',
            'Blue',
            'Pastel Purple',
            'Neon Pink',
            'Neon Orange',
            'Neon Green',
            'Gray',
            'Pastel Yellow',
            'Pastel Pink',
            'Pastel Green',
            'Neon Red',
            'Neon Purple',
            'Neon Yellow',
        ];
    }

    private function officialRightJoyConOptions(): array
    {
        return [
            'White',
            'Neon Pink',
            'Neon Green',
            'Neon Purple',
            'Pastel Yellow',
            'Pastel Green',
            'Neon Yellow',
            'Pastel Pink',
            'Gray',
            'Neon Orange',
            'Pastel Purple',
            'Neon Red',
            'Neon Blue',
            'Blue',
        ];
    }

    private function liteColorOptions(): array
    {
        return [
            'Gray',
            'Lite Yellow',
            'Lite Turquoise',
            'Lite Blue',
            'Lite Coral',
        ];
    }

    private function officialNintendoIconDefaults(): array
    {
        return [
            'pc' => 'HAC',
            'size' => 'm',
            'hmsDisplay' => '555555',
            'hmsMain' => '323232',
            'hmsSub' => 'ffffff',
            'hmsBezel' => '000000',
            'lcMain' => '0ab9e6',
            'lcSub' => '001e1e',
            'rcMain' => 'ff3c28',
            'rcSub' => '1e0a0a',
        ];
    }

    private function consoleColorProfiles(): array
    {
        return [
            'Gray' => ['main' => '7c818e', 'sub' => '2a2e36'],
            'Neon Blue' => ['main' => '0ab9e6', 'sub' => '001e1e'],
            'Neon Red' => ['main' => 'ff3c28', 'sub' => '1e0a0a'],
            'Neon Yellow' => ['main' => 'f5e31b', 'sub' => '302a00'],
            'Neon Pink' => ['main' => 'ff3278', 'sub' => '28001e'],
            'Neon Green' => ['main' => '1edc00', 'sub' => '002800'],
            'Blue' => ['main' => '4655f5', 'sub' => '0f174d'],
            'Neon Purple' => ['main' => 'b04bff', 'sub' => '22003e'],
            'Neon Orange' => ['main' => 'ff8c32', 'sub' => '3b1700'],
            'Pastel Purple' => ['main' => 'c8b6ff', 'sub' => '3b3454'],
            'Pastel Green' => ['main' => 'b8f2d6', 'sub' => '25453a'],
            'Pastel Pink' => ['main' => 'ffd6e8', 'sub' => '5a3044'],
            'Pastel Yellow' => ['main' => 'fff1a8', 'sub' => '5e5324'],
            'White' => ['main' => 'f5f5f5', 'sub' => 'b8bec8'],
            'Lite Coral' => ['main' => 'ff7a7a', 'sub' => '7a2f2f'],
            'Lite Turquoise' => ['main' => '39d0c8', 'sub' => '124f4b'],
            'Lite Yellow' => ['main' => 'ffd447', 'sub' => '4b3608'],
            'Lite Blue' => ['main' => '4b76ff', 'sub' => '111d4d'],
        ];
    }
}
