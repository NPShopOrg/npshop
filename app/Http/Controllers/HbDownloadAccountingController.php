<?php

namespace App\Http\Controllers;

use App\Jobs\SendTargetedPushNotificationJob;
use App\Models\DownloadGrant;
use App\Models\Game;
use App\Models\GameDlc;
use App\Models\GameUpdate;
use App\Models\UsageWindow;
use App\Services\BandwidthQuotaService;
use App\Services\DeviceAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HbDownloadAccountingController extends Controller
{
    public function __construct(private DeviceAuth $deviceAuth, private BandwidthQuotaService $bandwidthQuotaService)
    {
    }

    public function report(Request $request): JsonResponse
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 401);
        }

        $user = $auth['user'] ?? null;
        $deviceId = (string) ($auth['device_id'] ?? '');
        if (!$user || $deviceId === '') {
            return response()->json(['error' => 'user_not_found'], 404);
        }

        $payload = $request->validate([
            'grant_id' => ['required', 'string', 'size:36'],
            'bytes_downloaded' => ['required', 'integer', 'min:0'],
            'completed' => ['sometimes', 'boolean'],
        ]);

        $grantUuid = (string) $payload['grant_id'];
        $reportedDownloaded = max(0, (int) $payload['bytes_downloaded']);
        $completed = (bool) ($payload['completed'] ?? false);

        $result = DB::transaction(function () use ($user, $deviceId, $grantUuid, $reportedDownloaded, $completed) {
            $grant = DownloadGrant::query()
                ->where('uuid', $grantUuid)
                ->where('user_id', (int) $user->id)
                ->where('device_id', $deviceId)
                ->lockForUpdate()
                ->first();

            if (!$grant) {
                return null;
            }

            $currentAccounted = max(0, (int) $grant->bytes_accounted);
            $currentReported = max(0, (int) ($grant->bytes_reported ?? 0));
            $expected = max(0, (int) $grant->bytes_expected);
            $wasCompleted = (string) $grant->status === 'completed';
            // Conservative accounting: never debit above expected file size on completed reports.
            $hardCap = $expected > 0 ? $expected : PHP_INT_MAX;
            $targetReported = min($reportedDownloaded, $hardCap);
            if ($targetReported < $currentReported) {
                $targetReported = $currentReported;
            }

            $targetAccounted = $targetReported;
            if ($targetAccounted < $currentAccounted) {
                $targetAccounted = $currentAccounted;
            }

            if ($targetReported > $currentReported) {
                $grant->bytes_reported = $targetReported;
                $grant->reported_at = now();
            }

            // Only completed downloads can consume quota.
            $deltaDownloaded = 0;
            $quotaDelta = 0;
            if ($completed) {
                $deltaDownloaded = max(0, $targetAccounted - $currentAccounted);
                $quotaDelta = $this->bandwidthQuotaService->quotaDeltaFromDownloadedTotals($currentAccounted, $targetAccounted);

                if ($deltaDownloaded > 0) {
                    $grant->bytes_accounted = $targetAccounted;
                    $grant->accounting_source = 'client_report';
                    $grant->accounted_at = now();
                }

                $grant->status = 'completed';

                $grant->save();
            } elseif ((string) $grant->status === 'issued' && $targetReported > 0) {
                $grant->status = 'active';
                $grant->save();
            } elseif ($grant->isDirty(['bytes_reported', 'reported_at'])) {
                $grant->save();
            }

            $windowKey = now()->format('Y-m');
            $usageWindow = UsageWindow::query()
                ->where('user_id', (int) $user->id)
                ->where('window_key', $windowKey)
                ->lockForUpdate()
                ->first();

            if (!$usageWindow) {
                $usageWindow = UsageWindow::create([
                    'user_id' => (int) $user->id,
                    'window_key' => $windowKey,
                    'bytes_used' => 0,
                    'bytes_limit' => 0,
                ]);
            }

            if ($quotaDelta > 0) {
                $consumption = $this->bandwidthQuotaService->applyUsage(
                    (int) $user->id,
                    now(),
                    $quotaDelta,
                    (int) $usageWindow->bytes_limit
                );
                $usageWindow = $consumption['usage_window'];
            }

            $limit = max(0, (int) $usageWindow->bytes_limit);
            $used = max(0, (int) $usageWindow->bytes_used);
            $remaining = $this->bandwidthQuotaService->totalRemainingQuota((int) $user->id, $usageWindow);
            $fairUse = $this->bandwidthQuotaService->fairUsePolicy();
            $quotaDebitedTotal = $this->bandwidthQuotaService->quotaDebitForDownloadedBytes((int) $grant->bytes_accounted);

            return [
                'grant_id' => (string) $grant->uuid,
                'bytes_downloaded_total' => (int) ($grant->bytes_reported ?? $grant->bytes_accounted),
                'bytes_downloaded_delta' => $deltaDownloaded,
                'bytes_quota_debited_total' => $quotaDebitedTotal,
                'bytes_quota_debited_delta' => $quotaDelta,
                'fair_use' => [
                    'enabled' => (bool) ($fairUse['enabled'] ?? true),
                    'numerator' => (int) ($fairUse['numerator'] ?? 1),
                    'denominator' => (int) ($fairUse['denominator'] ?? 10),
                ],
                'bytes_accounted_total' => (int) $grant->bytes_accounted,
                'bytes_accounted_delta' => $deltaDownloaded,
                'bytes_reported_total' => (int) ($grant->bytes_reported ?? $grant->bytes_accounted),
                'grant_status' => (string) $grant->status,
                'accounting_source' => (string) ($grant->accounting_source ?? 'client_report'),
                'completed_accounting_applied' => $completed,
                'should_notify_completed' => $completed && !$wasCompleted,
                'file_id' => (string) $grant->file_id,
                'quota_monthly_limit' => $limit,
                'quota_monthly_used' => $used,
                'quota_monthly_remaining' => max(0, $limit - $used),
                'quota_total_remaining' => $remaining,
            ];
        });

        if ($result === null) {
            return response()->json(['error' => 'grant_not_found'], 404);
        }

        if ((bool) ($result['should_notify_completed'] ?? false)) {
            $this->queueDownloadCompletedPush(
                userId: (int) $user->id,
                grantUuid: $grantUuid,
                fileId: (string) ($result['file_id'] ?? ''),
                bytesDownloaded: (int) ($result['bytes_downloaded_total'] ?? 0)
            );
        }

        unset($result['should_notify_completed'], $result['file_id']);

        return response()->json([
            'ok' => true,
            'report' => $result,
        ]);
    }

    private function queueDownloadCompletedPush(int $userId, string $grantUuid, string $fileId, int $bytesDownloaded): void
    {
        if ($userId <= 0 || $grantUuid === '') {
            return;
        }

        $dedupeKey = 'hb:download-complete-push:' . $grantUuid;
        if (!Cache::add($dedupeKey, true, now()->addDays(7))) {
            return;
        }

        $content = $this->resolveDownloadContentLabel($fileId);
        $message = $content !== ''
            ? "Seu jogo {$content} esta instalado!"
            : 'Seu jogo esta instalado!';

        if ($bytesDownloaded > 0) {
            $message .= ' ' . $this->formatBytes($bytesDownloaded) . ' baixados.';
        }

        $payload = [
            'type' => 'system',
            'title' => 'Jogo instalado',
            'message' => $message,
            'action_url' => route('bandwidth.index', [], false),
            'route' => 'bandwidth.index',
            'route_params' => [],
            'expires_at' => now()->addDays(7)->toDateTimeString(),
        ];

        if (config('queue.default') === 'sync') {
            SendTargetedPushNotificationJob::dispatchAfterResponse(0, [$userId], $payload);
        } else {
            SendTargetedPushNotificationJob::dispatch(0, [$userId], $payload)->onQueue('default');
        }
    }

    private function resolveDownloadContentLabel(string $fileId): string
    {
        $fileId = trim($fileId);
        if ($fileId === '') {
            return '';
        }

        $game = Game::query()
            ->where(function ($query) use ($fileId) {
                $query->where('url', $fileId)
                    ->orWhere('drive_file_id', $fileId)
                    ->orWhereRaw('UPPER(TRIM(titleid)) = ?', [strtoupper($fileId)]);
            })
            ->first(['title', 'titleid', 'filename']);
        if ($game) {
            return $this->cleanContentLabel((string) ($game->title ?: $game->filename ?: $game->titleid));
        }

        $update = GameUpdate::query()
            ->where('url', $fileId)
            ->orWhere('drive_file_id', $fileId)
            ->first(['base_title_id', 'version', 'filename']);
        if ($update) {
            $title = Game::resolveTitleByTitleId((string) $update->base_title_id, (string) $update->base_title_id);
            $version = trim((string) ($update->version ?: $update->filename));
            return $this->cleanContentLabel(trim($title . ' update ' . $version));
        }

        $dlc = GameDlc::query()
            ->where('url', $fileId)
            ->orWhere('drive_file_id', $fileId)
            ->first(['base_title_id', 'name', 'filename']);
        if ($dlc) {
            $title = Game::resolveTitleByTitleId((string) $dlc->base_title_id, (string) $dlc->base_title_id);
            $name = trim((string) ($dlc->name ?: $dlc->filename));
            return $this->cleanContentLabel(trim($title . ' DLC ' . $name));
        }

        $path = parse_url($fileId, PHP_URL_PATH);
        $basename = basename((string) ($path ?: $fileId));
        return $this->cleanContentLabel($basename);
    }

    private function cleanContentLabel(string $label): string
    {
        $label = trim(Str::replace(['_', '-'], ' ', $label));
        $label = preg_replace('/\s+/', ' ', $label) ?: $label;

        return mb_strimwidth($label, 0, 90, '...');
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024 * 1024) {
            return number_format($bytes / (1024 * 1024 * 1024), 2, ',', '.') . ' GB';
        }

        if ($bytes >= 1024 * 1024) {
            return number_format($bytes / (1024 * 1024), 1, ',', '.') . ' MB';
        }

        return number_format(max(0, $bytes / 1024), 0, ',', '.') . ' KB';
    }

    public function quota(Request $request): JsonResponse
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 401);
        }

        $user = $auth['user'] ?? null;
        if (!$user) {
            return response()->json(['error' => 'user_not_found'], 404);
        }

        $windowKey = now()->format('Y-m');
        $window = UsageWindow::query()
            ->where('user_id', (int) $user->id)
            ->where('window_key', $windowKey)
            ->first();

        $limit = max(0, (int) ($window->bytes_limit ?? 0));
        $used = max(0, (int) ($window->bytes_used ?? 0));
        $remaining = max(0, $limit - $used);
        $bonusRemaining = $this->bandwidthQuotaService->activeCreditBytes((int) $user->id);
        $pct = $limit > 0 ? round(($used / $limit) * 100, 2) : 0.0;
        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();
        $downloadedMonth = (int) DownloadGrant::query()
            ->where('user_id', (int) $user->id)
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->sum('bytes_accounted');
        $fairUse = $this->bandwidthQuotaService->fairUsePolicy();
        $fairUseDebitByPolicy = $this->bandwidthQuotaService->quotaDebitForDownloadedBytes($downloadedMonth);

        return response()->json([
            'ok' => true,
            'quota' => [
                'window_key' => $windowKey,
                'fair_use' => [
                    'enabled' => (bool) ($fairUse['enabled'] ?? true),
                    'numerator' => (int) ($fairUse['numerator'] ?? 1),
                    'denominator' => (int) ($fairUse['denominator'] ?? 10),
                ],
                'monthly_downloaded_bytes' => $downloadedMonth,
                'monthly_quota_debit_by_policy_bytes' => $fairUseDebitByPolicy,
                'monthly_limit_bytes' => $limit,
                'monthly_used_bytes' => $used,
                'monthly_remaining_bytes' => $remaining,
                'bonus_remaining_bytes' => $bonusRemaining,
                'total_remaining_bytes' => $remaining + $bonusRemaining,
                'monthly_used_pct' => $pct,
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }
}
