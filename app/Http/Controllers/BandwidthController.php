<?php

namespace App\Http\Controllers;

use App\Models\DownloadGrant;
use App\Models\Game;
use App\Models\GameDlc;
use App\Models\GameUpdate;
use App\Models\UsageWindow;
use App\Support\StorageProviderCatalog;
use App\Services\BandwidthQuotaService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

class BandwidthController extends Controller
{
    public function __construct(private BandwidthQuotaService $bandwidthQuotaService)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user, 403);
        $canUsePremiumDownloads = $user->hasAnnualPremiumAccess();

        $defaultWindowKey = now()->format('Y-m');
        $windowKey = trim((string) $request->query('window', $defaultWindowKey));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $windowKey)) {
            $windowKey = $defaultWindowKey;
        }

        $monthStart = Carbon::createFromFormat('Y-m', $windowKey)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $usageWindow = $this->resolveUsageWindowSummary((int) $user->id, $windowKey, $monthStart);
        if (!$canUsePremiumDownloads) {
            $usageWindow->bytes_limit = 0;
            $usageWindow->bytes_used = 0;
            $usageWindow->bytes_total_available = (int) ($usageWindow->bonus_bytes ?? 0);
        }

        $grants = DownloadGrant::query()
            ->where('user_id', $user->id)
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        $resolvedMap = $this->resolveGrantGames($grants);
        $grants->setCollection($grants->getCollection()->map(function (DownloadGrant $grant) use ($resolvedMap) {
            $grant->resolved_game = $resolvedMap[$grant->file_id] ?? null;
            return $grant;
        }));

        $monthTotals = DownloadGrant::query()
            ->where('user_id', $user->id)
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->selectRaw('COUNT(*) as count_all')
            ->selectRaw('COALESCE(SUM(bytes_expected), 0) as bytes_expected')
            ->selectRaw('COALESCE(SUM(bytes_accounted), 0) as bytes_accounted')
            ->selectRaw("SUM(CASE WHEN accounting_source='bunny' THEN 1 ELSE 0 END) as bunny_count")
            ->selectRaw("SUM(CASE WHEN accounting_source='client_report' THEN 1 ELSE 0 END) as client_report_count")
            ->selectRaw("SUM(CASE WHEN accounting_source IN ('fallback_expected', 'fallback_plausible') THEN 1 ELSE 0 END) as fallback_count")
            ->selectRaw("SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as completed_count")
            ->selectRaw("SUM(CASE WHEN status='active' THEN 1 ELSE 0 END) as active_count")
            ->selectRaw("SUM(CASE WHEN status='issued' THEN 1 ELSE 0 END) as issued_count")
            ->selectRaw("SUM(CASE WHEN status='expired' THEN 1 ELSE 0 END) as expired_count")
            ->first();

        $lifetimeTotals = DownloadGrant::query()
            ->where('user_id', $user->id)
            ->selectRaw('COUNT(*) as count_all')
            ->selectRaw('COALESCE(SUM(bytes_accounted), 0) as bytes_accounted')
            ->first();

        $windowOptions = collect(range(0, 11))->mapWithKeys(function (int $offset) {
            $date = now()->subMonths($offset);
            $key = $date->format('Y-m');
            $label = sprintf(
                'Mês %s (%s - %s)',
                $date->format('m/Y'),
                $date->copy()->startOfMonth()->format('d/m'),
                $date->copy()->endOfMonth()->format('d/m')
            );

            return [$key => $label];
        });

        $fairUse = $this->bandwidthQuotaService->fairUsePolicy();
        $monthDownloadedBytes = (int) ($monthTotals->bytes_accounted ?? 0);
        $monthDebitByPolicy = $canUsePremiumDownloads
            ? $this->bandwidthQuotaService->quotaDebitForDownloadedBytes($monthDownloadedBytes)
            : 0;

        return view('bandwidth.index', [
            'windowKey' => $windowKey,
            'monthStart' => $monthStart,
            'monthEnd' => $monthEnd,
            'windowOptions' => $windowOptions,
            'canUsePremiumDownloads' => $canUsePremiumDownloads,
            'usageWindow' => $usageWindow,
            'grants' => $grants,
            'monthTotals' => $monthTotals,
            'lifetimeTotals' => $lifetimeTotals,
            'fairUse' => $fairUse,
            'monthDownloadedBytes' => $monthDownloadedBytes,
            'monthDebitByPolicy' => $monthDebitByPolicy,
        ]);
    }

    private function resolveUsageWindowSummary(int $userId, string $windowKey, Carbon $monthStart): object
    {
        $monthlyWindow = UsageWindow::query()
            ->where('user_id', $userId)
            ->where('window_key', $windowKey)
            ->first();

        if ($monthlyWindow) {
            $bonusBytes = $this->bandwidthQuotaService->activeCreditBytes($userId, $monthStart->copy()->endOfMonth());

            return (object) [
                'bytes_limit' => (int) $monthlyWindow->bytes_limit,
                'bytes_used' => (int) $monthlyWindow->bytes_used,
                'bonus_bytes' => $bonusBytes,
                'bytes_total_available' => max(0, ((int) $monthlyWindow->bytes_limit - (int) $monthlyWindow->bytes_used)) + $bonusBytes,
            ];
        }

        $weekKeys = $this->legacyWeekWindowKeysForMonth($monthStart);
        $legacy = UsageWindow::query()
            ->where('user_id', $userId)
            ->whereIn('window_key', $weekKeys)
            ->selectRaw('COALESCE(SUM(bytes_limit),0) as bytes_limit')
            ->selectRaw('COALESCE(SUM(bytes_used),0) as bytes_used')
            ->first();

        $bonusBytes = $this->bandwidthQuotaService->activeCreditBytes($userId, $monthStart->copy()->endOfMonth());

        return (object) [
            'bytes_limit' => (int) ($legacy->bytes_limit ?? 0),
            'bytes_used' => (int) ($legacy->bytes_used ?? 0),
            'bonus_bytes' => $bonusBytes,
            'bytes_total_available' => max(0, ((int) ($legacy->bytes_limit ?? 0) - (int) ($legacy->bytes_used ?? 0))) + $bonusBytes,
        ];
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function resolveGrantGames(LengthAwarePaginator $grants): array
    {
        $fileIds = $grants->getCollection()
            ->pluck('file_id')
            ->filter(fn($v) => trim((string) $v) !== '')
            ->unique()
            ->values();

        if ($fileIds->isEmpty()) {
            return [];
        }

        $map = [];

        $games = Game::query()
            ->select(['id', 'title', 'titleid', 'filename', 'url', 'storage_provider'])
            ->whereIn('url', $fileIds->all())
            ->get();
        foreach ($games as $game) {
            $provider = strtolower((string) ($game->storage_provider ?? ''));
            $map[(string) $game->url] = [
                'kind' => 'base',
                'game_id' => $game->id,
                'title' => (string) ($game->title ?: $game->filename ?: 'Jogo base'),
                'titleid' => (string) ($game->titleid ?? ''),
                'is_premium' => in_array($provider, StorageProviderCatalog::premium(), true),
            ];
        }

        $updates = GameUpdate::query()
            ->with('baseGame:id,title,titleid')
            ->select(['id', 'base_title_id', 'filename', 'version', 'program_id', 'url', 'storage_provider'])
            ->whereIn('url', $fileIds->all())
            ->get();
        foreach ($updates as $update) {
            $gameTitle = $update->baseGame?->title ?: $update->filename ?: 'Update';
            $suffix = $update->version ? " ({$update->version})" : '';
            $provider = strtolower((string) ($update->storage_provider ?? ''));
            $map[(string) $update->url] = [
                'kind' => 'update',
                'game_id' => $update->baseGame?->id,
                'title' => (string) ($gameTitle . $suffix),
                'titleid' => (string) ($update->baseGame?->titleid ?? $update->program_id ?? ''),
                'is_premium' => in_array($provider, StorageProviderCatalog::premium(), true),
            ];
        }

        $dlcs = GameDlc::query()
            ->with('baseGame:id,title,titleid')
            ->select(['id', 'base_title_id', 'filename', 'name', 'program_id', 'url', 'storage_provider'])
            ->whereIn('url', $fileIds->all())
            ->get();
        foreach ($dlcs as $dlc) {
            $base = $dlc->baseGame?->title ?: 'DLC';
            $name = $dlc->name ?: $dlc->filename ?: 'Conteudo adicional';
            $provider = strtolower((string) ($dlc->storage_provider ?? ''));
            $map[(string) $dlc->url] = [
                'kind' => 'dlc',
                'game_id' => $dlc->baseGame?->id,
                'title' => (string) ($base . ' - ' . $name),
                'titleid' => (string) ($dlc->baseGame?->titleid ?? $dlc->program_id ?? ''),
                'is_premium' => in_array($provider, StorageProviderCatalog::premium(), true),
            ];
        }

        return $map;
    }

    /**
     * @return array<int,string>
     */
    private function legacyWeekWindowKeysForMonth(Carbon $monthStart): array
    {
        $cursor = $monthStart->copy()->startOfMonth()->startOfWeek();
        $end = $monthStart->copy()->endOfMonth()->endOfWeek();
        $keys = [];

        while ($cursor <= $end) {
            $keys[] = $cursor->format('o-\\WW');
            $cursor->addWeek();
        }

        return array_values(array_unique($keys));
    }
}
