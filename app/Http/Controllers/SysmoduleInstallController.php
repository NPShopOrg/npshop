<?php

namespace App\Http\Controllers;

use App\Models\SysmoduleInstallJob;
use App\Services\LdnRelay\RelayConsoleAccessService;
use App\Services\SysmoduleInstallService;
use App\Support\AdminGovernance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SysmoduleInstallController extends Controller
{
    public function __construct(
        private readonly SysmoduleInstallService $installService,
        private readonly RelayConsoleAccessService $accessService
    ) {
    }

    public function enqueue(Request $request): JsonResponse
    {
        // Kill-switch: fila de install desligada => não aceita novos jobs.
        if (!config('homebrew.install_queue_enabled', true)) {
            return response()->json(['ok' => false, 'code' => 'install_queue_disabled', 'message' => 'Fila de instalação temporariamente desativada.'], 200);
        }

        Log::info('sysmodule_install_enqueue_in', [
            'device_id' => (string) $request->input('device_id', ''),
            'action' => (string) $request->input('action', ''),
            'game_id' => (string) $request->input('game_id', ''),
            'title_id' => (string) $request->input('title_id', ''),
            'has_download_url' => trim((string) $request->input('download_url', '')) !== '',
            'has_manifest_url' => trim((string) $request->input('manifest_url', '')) !== '',
            'has_install_manifest' => !empty((array) data_get($request->all(), 'install_manifest.files', [])),
            'ua' => substr((string) $request->userAgent(), 0, 180),
        ]);

        $actor = $request->user();
        if (!$actor) {
            Log::warning('sysmodule_install_enqueue_reject', ['reason' => 'unauthorized']);
            return response()->json(['ok' => false, 'code' => 'unauthorized', 'message' => 'Unauthorized.'], 401);
        }

        $allowed = AdminGovernance::canAccessDomain($actor, 'infra')
            || (method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin());
        if (!$allowed) {
            Log::warning('sysmodule_install_enqueue_reject', [
                'reason' => 'forbidden',
                'actor_id' => (int) $actor->id,
            ]);
            return response()->json(['ok' => false, 'code' => 'forbidden', 'message' => 'Forbidden.'], 403);
        }

        $payload = $request->validate([
            'device_id' => ['required', 'string', 'max:96'],
            'game_id' => ['nullable', 'string', 'max:64'],
            'title_id' => ['nullable', 'string', 'size:16', 'regex:/^[0-9A-Fa-f]{16}$/'],
            'delete_mode' => ['nullable', 'string', 'max:32'],
            'action' => ['nullable', 'string', 'in:install_stream,download_install,install,delete_title'],
            'task_id' => ['nullable', 'string', 'max:96', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'download_url' => ['nullable', 'string', 'max:4096'],
            'manifest_url' => ['nullable', 'string', 'max:4096'],
            'resolved_url' => ['nullable', 'string', 'max:4096'],
            'content_name' => ['nullable', 'string', 'max:255'],
            'storage' => ['nullable', 'string', 'in:sd,nand'],
            'expected_size' => ['nullable', 'integer', 'min:0'],
            'authorization_token' => ['nullable', 'string', 'max:255'],
            'install_manifest' => ['nullable', 'array'],
            'install_manifest.files' => ['nullable', 'array', 'min:1'],
            'install_manifest.files.*.name' => ['required_with:install_manifest.files', 'string', 'max:255'],
            'install_manifest.files.*.url' => ['required_with:install_manifest.files', 'string', 'max:4096'],
            'install_manifest.files.*.kind' => ['nullable', 'string', 'max:16'],
            'install_manifest.files.*.size' => ['nullable', 'integer', 'min:0'],
            'install_manifest.files.*.sha256' => ['nullable', 'string', 'max:128'],
            'install_manifest.files.*.order' => ['nullable', 'integer', 'min:0'],
            'metadata' => ['nullable', 'array'],
        ]);

        $action = strtolower(trim((string) ($payload['action'] ?? SysmoduleInstallJob::ACTION_INSTALL_STREAM)));
        $payload['action'] = $action;

        if ($action === SysmoduleInstallJob::ACTION_DELETE_TITLE) {
            if (empty($payload['title_id'])) {
                return response()->json(['ok' => false, 'code' => 'title_id_required', 'message' => 'title_id_required'], 422);
            }
            $payload['title_id'] = strtoupper(trim((string) $payload['title_id']));
            $payload['delete_mode'] = trim((string) ($payload['delete_mode'] ?? 'all')) ?: 'all';
            $payload['storage'] = (string) ($payload['storage'] ?? 'sd');
        } else {
            $hasDownloadUrl = !empty($payload['download_url']);
            $hasManifestUrl = !empty($payload['manifest_url']);
            $hasInlineManifest = !empty($payload['install_manifest']['files']) && is_array($payload['install_manifest']['files']);
            if (!$hasDownloadUrl && !$hasManifestUrl && !$hasInlineManifest) {
                return response()->json([
                    'ok' => false,
                    'code' => 'download_or_manifest_required',
                    'message' => 'download_or_manifest_required',
                ], 422);
            }
            if (empty($payload['storage'])) {
                return response()->json(['ok' => false, 'code' => 'storage_required', 'message' => 'storage_required'], 422);
            }
        }

        $access = $this->accessService->authorizePremiumConsole((string) $payload['device_id']);
        if (!$access['ok']) {
            Log::warning('sysmodule_install_enqueue_reject', [
                'reason' => (string) $access['reason'],
                'code' => (int) $access['code'],
                'device_id' => (string) $payload['device_id'],
            ]);
            return response()->json([
                'ok' => false,
                'code' => (string) $access['reason'],
                'message' => (string) $access['reason'],
            ], (int) $access['code']);
        }

        $payload['device_id'] = (string) $access['console_id'];
        $correlationId = $this->resolveCorrelationId($request);

        try {
            $result = $this->installService->enqueue($payload, $correlationId);
        } catch (\RuntimeException $e) {
            $code = $e->getCode();
            $http = $code >= 400 && $code < 600 ? $code : 500;
            Log::warning('sysmodule_install_enqueue_failed', [
                'device_id' => (string) ($payload['device_id'] ?? ''),
                'action' => (string) ($payload['action'] ?? ''),
                'game_id' => (string) ($payload['game_id'] ?? ''),
                'title_id' => (string) ($payload['title_id'] ?? ''),
                'reason' => $e->getMessage(),
                'http' => $http,
                'correlation_id' => $correlationId,
            ]);

            return response()->json([
                'ok' => false,
                'code' => $e->getMessage() ?: 'enqueue_failed',
                'message' => $e->getMessage() ?: 'enqueue_failed',
                'correlation_id' => $correlationId,
            ], $http);
        }

        $job = $result['job'];

        Log::info('sysmodule_install_enqueue_ok', [
            'device_id' => (string) $job->device_id,
            'task_id' => (string) $job->task_id,
            'status' => (string) $job->status,
            'action' => (string) $job->action,
            'correlation_id' => $correlationId,
        ]);

        return response()->json([
            'ok' => true,
            'code' => 'ok',
            'message' => 'queued',
            'correlation_id' => $correlationId,
            'task_id' => (string) $job->task_id,
            'version' => (int) $job->version,
            'status' => (string) $job->status,
            'stage' => (string) ($job->stage ?? ''),
            'created' => (bool) $result['created'],
        ]);
    }

    public function pull(Request $request): JsonResponse
    {
        // Kill-switch: fila de install desligada => nunca serve job (app não crasha).
        if (!config('homebrew.install_queue_enabled', true)) {
            return response()->json([], 200);
        }

        $payload = $request->validate([
            'device_id' => ['required', 'string', 'max:96'],
        ]);

        $deviceId = strtoupper(preg_replace('/[^A-F0-9]/i', '', (string) $payload['device_id']));
        if ($deviceId === '') {
            return response()->json([], 200);
        }

        $access = $this->accessService->authorizePremiumConsole($deviceId);
        if (!($access['ok'] ?? false)) {
            return response()->json([], 200);
        }

        $deviceId = (string) $access['console_id'];

        $consumer = strtolower(trim((string) $request->header('X-App-Queue-Consumer', 'sysmodule')));
        $isAppConsumer = $consumer === 'app' || $consumer === 'nro';
        $recoverStaleRunning = now()->subMinutes(10);
        // Carência para RUNNING+queued: usa started_at (NÃO é bumpado pelos
        // reports de "queued", diferente de updated_at). Só re-serve se o job
        // está preso em queued há >30s — assim um download que acabou de dar
        // pull e está inicializando NÃO é re-servido (evita churn/lentidão);
        // um download ativo (stage=downloading) nunca casa aqui.
        $queuedGrace = now()->subSeconds(30);

        $jobs = SysmoduleInstallJob::query()
            ->forDevice($deviceId)
            ->where(function ($query) use ($recoverStaleRunning, $queuedGrace) {
                $query->where('status', SysmoduleInstallJob::STATUS_QUEUED)
                    // RUNNING + stage 'queued' preso há >30s = pulled mas não
                    // iniciou → re-serve pra quebrar o deadlock.
                    ->orWhere(function ($stalled) use ($queuedGrace) {
                        $stalled->where('status', SysmoduleInstallJob::STATUS_RUNNING)
                            ->where('stage', 'queued')
                            ->where(function ($w) use ($queuedGrace) {
                                $w->whereNull('started_at')->orWhere('started_at', '<=', $queuedGrace);
                            });
                    })
                    ->orWhere(function ($running) use ($recoverStaleRunning) {
                        $running->where('status', SysmoduleInstallJob::STATUS_RUNNING)
                            ->whereIn('stage', ['pulled_by_app', 'pulled_by_sysmodule', 'app_queue_paused'])
                            ->where('updated_at', '<=', $recoverStaleRunning);
                    });
            })
            // Defense-in-depth: NUNCA servir pro app um job de título comprovadamente NÃO-Switch.
            // Retro (Nintendo DS/PlayStation/N64/etc.) não é NSP -> o app manda o nim
            // (0100000000000025) instalar e o console CRASHA. O enqueue já bloqueia na entrada;
            // aqui garantimos no CONSUMO (jobs legados/manuais nunca chegam ao app). Job sem game
            // correspondente (console desconhecido) segue servível (comportamento inalterado).
            ->whereNotExists(function ($q) {
                $q->select(\Illuminate\Support\Facades\DB::raw(1))->from('games')
                    ->whereColumn(\Illuminate\Support\Facades\DB::raw('UPPER(TRIM(games.titleid))'), \Illuminate\Support\Facades\DB::raw('UPPER(TRIM(sysmodule_install_jobs.title_id))'))
                    ->whereNotNull('games.console')
                    ->whereRaw("LOWER(games.console) NOT LIKE '%switch%'");
            })
            ->orderBy('created_at')
            ->limit(1)
            ->get();

        if ($jobs->isEmpty()) {
            return response()->json([], 200);
        }

        $items = [];
        foreach ($jobs as $job) {
            if ((string) $job->action === SysmoduleInstallJob::ACTION_DELETE_TITLE) {
                $items[] = [
                    'type' => 'delete',
                    'action' => SysmoduleInstallJob::ACTION_DELETE_TITLE,
                    'task_id' => (string) $job->task_id,
                    'title_id' => (string) ($job->title_id ?: $job->game_id ?: ''),
                    'delete_mode' => (string) ($job->delete_mode ?: 'all'),
                    'game_id' => (string) ($job->game_id ?? ''),
                    'content_name' => (string) ($job->content_name ?: $job->title_id ?: $job->game_id ?: $job->task_id),
                    'storage' => (string) ($job->storage ?: 'sd'),
                    'version' => (int) $job->version,
                ];

                if (count($items) === 1) {
                    $job->update([
                        'status' => SysmoduleInstallJob::STATUS_RUNNING,
                        'stage' => $isAppConsumer ? 'pulled_by_app' : 'pulled_by_sysmodule',
                        'started_at' => $job->started_at ?? now(),
                    ]);
                }

                continue;
            }

            $url = (string) ($job->resolved_url ?: $job->download_url);
            if ($url === '') {
                $job->update([
                    'status' => SysmoduleInstallJob::STATUS_FAILED,
                    'stage' => 'failed',
                    'message' => 'download_url_missing',
                    'finished_at' => $job->finished_at ?? now(),
                ]);
                continue;
            }

            $url = $this->appendDeviceIdToDownloadUrl($url, $deviceId);

            $items[] = [
                'type' => 'install',
                'action' => (string) ($job->action ?: SysmoduleInstallJob::ACTION_INSTALL_STREAM),
                'file' => $url,
                'download_url' => $url,
                'install_url' => $url,
                'task_id' => (string) $job->task_id,
                'size' => (string) ($job->expected_size ?? 0),
                'expected_size' => (int) ($job->expected_size ?? 0),
                'game_id' => (string) ($job->game_id ?? ''),
                'title_id' => (string) ($job->title_id ?: $job->game_id ?: ''),
                'content_name' => (string) ($job->content_name ?: $job->game_id ?: $job->task_id),
                'storage' => (string) ($job->storage ?: 'sd'),
                'version' => (int) $job->version,
            ];

            // Mark first job as running
            if (count($items) === 1) {
                $job->update([
                    'status' => SysmoduleInstallJob::STATUS_RUNNING,
                    'stage' => $isAppConsumer ? 'pulled_by_app' : 'pulled_by_sysmodule',
                    'started_at' => $job->started_at ?? now(),
                ]);
            }
        }

        return response()->json($items, 200);
    }

    public function progress(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'device_id' => ['required', 'string', 'max:96'],
            'task_id' => ['required', 'string', 'max:96'],
            'status' => ['nullable', 'string', 'max:32'],
            'state' => ['nullable', 'string', 'max:32'],
            'stage' => ['nullable', 'string', 'max:32'],
            'action' => ['nullable', 'string', 'in:install_stream,download_install,install,delete_title'],
            'game_id' => ['nullable', 'string', 'max:64'],
            'title_id' => ['nullable', 'string', 'size:16', 'regex:/^[0-9A-Fa-f]{16}$/'],
            'content_name' => ['nullable', 'string', 'max:255'],
            'storage' => ['nullable', 'string', 'in:sd,nand'],
            'download_url' => ['nullable', 'string', 'max:4096'],
            'expected_size' => ['nullable', 'integer', 'min:0'],
            'downloaded_bytes' => ['nullable', 'integer', 'min:0'],
            'percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'http_code' => ['nullable', 'integer', 'min:100', 'max:599'],
            'message' => ['nullable', 'string', 'max:512'],
            'resolved_url' => ['nullable', 'string', 'max:4096'],
            'authorization_token' => ['nullable', 'string', 'max:255'],
            'metadata' => ['nullable', 'array'],
        ]);

        $headerDevice = strtoupper(preg_replace('/[^A-F0-9]/i', '', (string) $request->header('X-Device-ID', '')));
        $payloadDevice = strtoupper(preg_replace('/[^A-F0-9]/i', '', (string) $payload['device_id']));
        if ($headerDevice !== '' && $headerDevice !== $payloadDevice) {
            return response()->json([
                'ok' => false,
                'code' => 'device_id_mismatch',
                'message' => 'device_id_mismatch',
            ], 422);
        }

        $access = $this->accessService->authorizePremiumConsole((string) $payload['device_id']);
        if (!$access['ok']) {
            return response()->json([
                'ok' => false,
                'code' => (string) $access['reason'],
                'message' => (string) $access['reason'],
            ], (int) $access['code']);
        }

        $payload['device_id'] = (string) $access['console_id'];
        $correlationId = $this->resolveCorrelationId($request);

        try {
            $result = $this->installService->reportProgress($payload, $correlationId);
        } catch (\RuntimeException $e) {
            $code = $e->getCode();
            $http = $code >= 400 && $code < 600 ? $code : 500;

            return response()->json([
                'ok' => false,
                'code' => $e->getMessage() ?: 'progress_failed',
                'message' => $e->getMessage() ?: 'progress_failed',
                'correlation_id' => $correlationId,
            ], $http);
        }

        $job = $result['job'];

        return response()->json([
            'ok' => true,
            'code' => 'ok',
            'message' => 'progress_accepted',
            'correlation_id' => $correlationId,
            'task_id' => (string) $job->task_id,
            'version' => (int) $job->version,
            'status' => (string) $job->status,
            'stage' => (string) ($job->stage ?? ''),
            'percent' => (int) $job->percent,
            'downloaded_bytes' => (int) $job->downloaded_bytes,
            'expected_size' => (int) $job->expected_size,
            'finished_at' => optional($job->finished_at)?->toIso8601String(),
        ]);
    }

    private function resolveCorrelationId(Request $request): string
    {
        $incoming = trim((string) $request->header('X-Correlation-ID', ''));
        if ($incoming !== '') {
            return Str::limit($incoming, 64, '');
        }

        return (string) Str::uuid();
    }

    private function appendDeviceIdToDownloadUrl(string $url, string $deviceId): string
    {
        $trimmed = trim($url);
        if ($trimmed === '' || str_contains($trimmed, 'device_id=')) {
            return $trimmed;
        }

        $host = strtolower((string) parse_url($trimmed, PHP_URL_HOST));
        if ($host === '' || !nps_host_matches_public_base($trimmed)) {
            return $trimmed;
        }

        return $trimmed . (str_contains($trimmed, '?') ? '&' : '?') . 'device_id=' . $deviceId;
    }
}
