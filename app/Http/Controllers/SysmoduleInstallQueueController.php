<?php

namespace App\Http\Controllers;

use App\Models\DeviceCode;
use App\Models\Game;
use App\Models\GameShare;
use App\Models\SysmoduleInstallJob;
use App\Services\DeviceAuth;
use App\Services\LdnRelay\RelayConsoleAccessService;
use App\Services\SysmoduleInstallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SysmoduleInstallQueueController extends Controller
{
    private const APPROVED_DEVICE_STATUSES = ['approved', 'active', 'enabled', 'ok'];

    public function __construct(
        private readonly SysmoduleInstallService $installService,
        private readonly RelayConsoleAccessService $accessService
    ) {
    }

    public function enqueue(Request $request): JsonResponse|RedirectResponse
    {
        // Kill-switch: fila de install desligada => não aceita novos jobs.
        if (!config('homebrew.install_queue_enabled', true)) {
            return $this->errorResponse($request, 200, 'install_queue_disabled', __('Fila de instalação temporariamente desativada.'));
        }

        $user = $request->user();
        abort_unless($user, 401);
        if (!$this->canUseQueue($user->id)) {
            return $this->errorResponse($request, 403, 'forbidden', __('A fila não está disponível para este usuário.'));
        }

        if (!$user->hasReachedAnnualSupport()) {
            return $this->errorResponse($request, 403, 'premium_required', __('A fila para sysmodule está disponível apenas para usuários premium.'));
        }

        $payload = $request->validate([
            'device_id' => ['required', 'string', 'max:96'],
            'game_id' => ['required', 'integer', 'exists:games,id'],
            'storage' => ['nullable', 'string', 'in:sd,nand'],
            'expected_size' => ['nullable', 'integer', 'min:0'],
        ]);

        $normalizedDeviceId = DeviceAuth::normalizeDeviceId((string) $payload['device_id']);
        if ($normalizedDeviceId === '') {
            return $this->errorResponse($request, 422, 'invalid_device_id', __('Device inválido.'));
        }

        $device = $this->findAuthorizedDeviceForUser((int) $user->id, $normalizedDeviceId);

        if (!$device) {
            return $this->errorResponse($request, 403, 'device_not_allowed', __('Este console não pertence à sua conta ou não está autorizado.'));
        }

        $game = Game::query()->findOrFail((int) $payload['game_id']);
        $isOwner = (int) $game->user_id === (int) $user->id;
        // game_shares deixou de ser requisito: qualquer jogo PUBLICADO (visível =
        // status active + is_active) pode ser instalado, não só o do dono ou com
        // share (jogos via pipeline/contrib não criam share).
        $isPublished = strtolower(trim((string) ($game->status ?? ''))) === 'active'
            && (int) ($game->is_active ?? 0) === 1;

        if (!$isOwner && !$isPublished) {
            return $this->errorResponse($request, 403, 'game_not_allowed', __('Você não pode adicionar este jogo à fila de instalação.'));
        }

        // Só jogos de SWITCH podem ser instalados no console via nim/sysmodule. Jogos retro
        // (Nintendo DS/PlayStation/N64/etc.) NÃO são NSP: se enfileirados, o app manda o nim
        // instalar um titleid inválido / conteúdo não-NCA e o nim (0100000000000025) CRASHA,
        // derrubando o console. Retro usa o RetroArch, não a fila. Guard por console (não titleid:
        // homebrew Switch usa IDs fora do range 0100).
        if (stripos((string) ($game->console ?? 'Switch'), 'switch') === false) {
            return $this->errorResponse($request, 422, 'not_switch_title', __('Apenas jogos de Switch podem ser instalados no console. Jogos retro rodam pelo RetroArch.'));
        }

        $access = $this->accessService->authorizePremiumConsole($normalizedDeviceId);
        if (!($access['ok'] ?? false)) {
            return $this->errorResponse(
                $request,
                (int) ($access['code'] ?? 403),
                (string) ($access['reason'] ?? 'console_not_allowed'),
                __('Console sem autorização premium para receber fila.')
            );
        }

        $downloadUrl = route('download.game', ['id' => (int) $game->id]);
        $storage = (string) ($payload['storage'] ?? 'sd');
        $expectedSize = max(0, (int) ($game->fileSize ?? 0));
        if ($expectedSize <= 0) {
            $expectedSize = max(0, (int) ($payload['expected_size'] ?? 0));
        }

        try {
            $result = $this->installService->enqueue([
                'device_id' => $normalizedDeviceId,
                'game_id' => strtoupper(trim((string) ($game->titleid ?? ''))) ?: (string) $game->id,
                'action' => 'install_stream',
                'download_url' => $downloadUrl,
                'storage' => $storage,
                'expected_size' => $expectedSize,
                'content_name' => (string) ($game->title ?? $game->filename ?? ('GAME-' . $game->id)),
                'metadata' => [
                    'source' => 'web_queue',
                    'owner_user_id' => (int) $user->id,
                    'game_db_id' => (int) $game->id,
                ],
            ], (string) $request->header('X-Correlation-ID', ''));
        } catch (\RuntimeException $e) {
            $http = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;

            return $this->errorResponse(
                $request,
                $http,
                $e->getMessage() ?: 'queue_enqueue_failed',
                __('Não foi possível adicionar este item à fila agora.')
            );
        }

        $job = $result['job'];
        $message = __('Jogo adicionado à fila do sysmodule para o console :device.', ['device' => $normalizedDeviceId]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'code' => 'ok',
                'message' => $message,
                'task_id' => (string) $job->task_id,
                'version' => (int) $job->version,
                'status' => (string) $job->status,
                'created' => (bool) ($result['created'] ?? false),
            ]);
        }

        return back()->with('success', $message);
    }

    public function cancel(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        if (!$this->canUseQueue($user->id)) {
            return $this->errorResponse($request, 403, 'forbidden', __('A fila não está disponível para este usuário.'));
        }

        if (!$user->hasReachedAnnualSupport()) {
            return $this->errorResponse($request, 403, 'premium_required', __('A fila para sysmodule está disponível apenas para usuários premium.'));
        }

        $payload = $request->validate([
            'device_id' => ['required', 'string', 'max:96'],
            'task_id' => ['required', 'string', 'max:96'],
        ]);

        $normalizedDeviceId = DeviceAuth::normalizeDeviceId((string) $payload['device_id']);
        if ($normalizedDeviceId === '') {
            return $this->errorResponse($request, 422, 'invalid_device_id', __('Device inválido.'));
        }

        $device = DeviceCode::query()
            ->where('user_id', (int) $user->id)
            ->where('device_id', $normalizedDeviceId)
            ->whereNull('deleted_at')
            ->whereIn('status', self::APPROVED_DEVICE_STATUSES)
            ->first();

        if (!$device) {
            return $this->errorResponse($request, 403, 'device_not_allowed', __('Este console não pertence à sua conta ou não está autorizado.'));
        }

        try {
            $job = $this->installService->cancelByTaskForDevice(
                (string) $payload['task_id'],
                $normalizedDeviceId,
                (string) $request->header('X-Correlation-ID', '')
            );
        } catch (\RuntimeException $e) {
            $http = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;

            return $this->errorResponse(
                $request,
                $http,
                $e->getMessage() ?: 'queue_cancel_failed',
                __('Não foi possível cancelar este item da fila agora.')
            );
        }

        $message = __('Download cancelado na fila do sysmodule.');
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'code' => 'ok',
                'message' => $message,
                'task_id' => (string) $job->task_id,
                'status' => (string) $job->status,
                'stage' => (string) ($job->stage ?? ''),
            ]);
        }

        return back()->with('success', $message);
    }

    public function clearFinished(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        if (!$this->canUseQueue($user->id)) {
            return $this->errorResponse($request, 403, 'forbidden', __('A fila não está disponível para este usuário.'));
        }

        if (!$user->hasReachedAnnualSupport()) {
            return $this->errorResponse($request, 403, 'premium_required', __('A fila para sysmodule está disponível apenas para usuários premium.'));
        }

        $payload = $request->validate([
            'device_id' => ['required', 'string', 'max:96'],
        ]);

        $normalizedDeviceId = DeviceAuth::normalizeDeviceId((string) $payload['device_id']);
        if ($normalizedDeviceId === '') {
            return $this->errorResponse($request, 422, 'invalid_device_id', __('Device inválido.'));
        }

        $device = $this->findAuthorizedDeviceForUser((int) $user->id, $normalizedDeviceId);

        if (!$device) {
            return $this->errorResponse($request, 403, 'device_not_allowed', __('Este console não pertence à sua conta ou não está autorizado.'));
        }

        $deleted = SysmoduleInstallJob::query()
            ->where('device_id', $normalizedDeviceId)
            ->whereIn('status', ['installed', 'canceled', 'cancelled', 'failed', 'error', 'falhou'])
            ->delete();

        $message = __('Itens concluídos, cancelados e com falha removidos da fila.');
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'code' => 'ok',
                'message' => $message,
                'deleted' => (int) $deleted,
            ]);
        }

        return back()->with('success', $message);
    }

    public function enqueueDelete(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        if (!$this->canUseQueue($user->id)) {
            return $this->errorResponse($request, 403, 'forbidden', __('A fila não está disponível para este usuário.'));
        }

        if (!$user->hasReachedAnnualSupport()) {
            return $this->errorResponse($request, 403, 'premium_required', __('A fila para sysmodule está disponível apenas para usuários premium.'));
        }

        $payload = $request->validate([
            'device_id' => ['required', 'string', 'max:96'],
            'title_ids' => ['required', 'array', 'min:1', 'max:20'],
            'title_ids.*' => ['required', 'string', 'size:16', 'regex:/^[0-9A-Fa-f]{16}$/'],
            'delete_mode' => ['required', 'string', 'max:32'],
        ]);

        $normalizedDeviceId = DeviceAuth::normalizeDeviceId((string) $payload['device_id']);
        if ($normalizedDeviceId === '') {
            return $this->errorResponse($request, 422, 'invalid_device_id', __('Device inválido.'));
        }

        $device = $this->findAuthorizedDeviceForUser((int) $user->id, $normalizedDeviceId);
        if (!$device) {
            return $this->errorResponse($request, 403, 'device_not_allowed', __('Este console não pertence à sua conta ou não está autorizado.'));
        }

        $access = $this->accessService->authorizePremiumConsole($normalizedDeviceId);
        if (!($access['ok'] ?? false)) {
            return $this->errorResponse(
                $request,
                (int) ($access['code'] ?? 403),
                (string) ($access['reason'] ?? 'console_not_allowed'),
                __('Console sem autorização premium para receber fila.')
            );
        }

        $deleteMode = trim((string) $payload['delete_mode']);
        if ($deleteMode === '') {
            return $this->errorResponse($request, 422, 'invalid_delete_mode', __('Modo de exclusão inválido.'));
        }

        $titleIds = collect($payload['title_ids'])
            ->map(fn ($value) => strtoupper(trim((string) $value)))
            ->filter(fn ($value) => preg_match('/^[A-F0-9]{16}$/', $value) === 1)
            ->unique()
            ->values()
            ->all();

        $created = [];
        $skipped = [];
        foreach ($titleIds as $titleId) {
            $idempotencyKey = hash('sha256', implode('|', [
                strtoupper($normalizedDeviceId),
                $titleId,
                SysmoduleInstallJob::ACTION_DELETE_TITLE,
                strtolower($deleteMode),
            ]));

            try {
                $result = $this->installService->enqueue([
                    'device_id' => $normalizedDeviceId,
                    'action' => SysmoduleInstallJob::ACTION_DELETE_TITLE,
                    'title_id' => $titleId,
                    'game_id' => $titleId,
                    'delete_mode' => $deleteMode,
                    'storage' => 'sd',
                    'expected_size' => 0,
                    'content_name' => __('Remoção :id', ['id' => $titleId]),
                    'idempotency_key' => $idempotencyKey,
                    'metadata' => [
                        'source' => 'web_delete_queue',
                        'owner_user_id' => (int) $user->id,
                        'title_id' => $titleId,
                        'delete_mode' => $deleteMode,
                    ],
                ], (string) $request->header('X-Correlation-ID', ''));
            } catch (\RuntimeException $e) {
                $skipped[] = [
                    'title_id' => $titleId,
                    'reason' => $e->getMessage() !== '' ? $e->getMessage() : 'enqueue_failed',
                ];
                continue;
            }

            $job = $result['job'];
            if ((bool) ($result['created'] ?? false)) {
                $created[] = [
                    'title_id' => $titleId,
                    'task_id' => (string) $job->task_id,
                    'version' => (int) $job->version,
                ];
                continue;
            }

            $skipped[] = [
                'title_id' => $titleId,
                'reason' => 'already_queued',
                'task_id' => (string) $job->task_id,
            ];
        }

        $message = __('Solicitações de exclusão processadas: :created criadas, :skipped ignoradas.', [
            'created' => count($created),
            'skipped' => count($skipped),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'code' => 'ok',
                'message' => $message,
                'created' => $created,
                'skipped' => $skipped,
                'delete_mode' => $deleteMode,
            ]);
        }

        return back()->with('success', $message);
    }

    private function errorResponse(Request $request, int $status, string $code, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => false,
                'code' => $code,
                'message' => $message,
            ], $status);
        }

        return back()->with('error', $message);
    }

    private function findAuthorizedDeviceForUser(int $userId, string $deviceId): ?DeviceCode
    {
        return DeviceCode::query()
            ->where('user_id', $userId)
            ->where('device_id', strtoupper(trim($deviceId)))
            ->whereNull('deleted_at')
            ->whereIn('status', self::APPROVED_DEVICE_STATUSES)
            ->first();
    }

    private function canUseQueue(?int $userId): bool
    {
        return (int) ($userId ?? 0) > 0;
    }
}
