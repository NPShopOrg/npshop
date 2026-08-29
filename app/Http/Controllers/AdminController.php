<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use Spatie\Permission\Models\Role;
use App\Models\Game;
use App\Models\GameData;
use App\Models\DeviceCode;
use App\Models\Save;
use App\Models\Badge;
use App\Models\AdminActionLog;
use App\Models\Setting;
use App\Models\Donation;
use App\Models\DonationMonthlyCost;
use App\Models\DownloadGrant;
use App\Models\BandwidthCredit;
use App\Models\BrokenReport;
use App\Models\Cheat;
use App\Models\CheatBuild;
use App\Models\GameShare;
use App\Models\DeviceError;
use App\Models\DeviceLog;
use App\Models\ConsoleState;
use App\Models\GameDlc;
use App\Models\GameUpdate;
use App\Models\MarketplaceOffer;
use App\Models\MarketplaceWatch;
use App\Models\ModuleBuild;
use App\Models\Post;
use App\Models\UsageWindow;
use App\Jobs\AnalyzeTinfoilTitlesJob;
use App\Jobs\SyncNintendoEshopProgressJob;
use App\Jobs\ScanBrokenGamesJob;
use App\Jobs\ValidateUserReportedBrokenGamesJob;
use App\Jobs\CacheGameImagesProgressJob;
use App\Jobs\CacheSwitchGameImagesJob;
use App\Jobs\SyncForwardersProgressJob;
use App\Jobs\ScanB2StorageJob;
use App\Jobs\EnrichRetroMetadataBatchJob;
use App\Jobs\EnrichSwitchIgdbBatchJob;
use App\Jobs\SendManualTemplateMailJob;
use App\Jobs\SendBroadcastPushNotificationJob;
use App\Jobs\SendTargetedPushNotificationJob;
use App\Services\Billing\ProductCatalogService;
use App\Services\Storage\B2StorageProvider;
use App\Services\Storage\GoogleDriveProvider;
use App\Services\Storage\OneDriveProvider;
use App\Services\BandwidthQuotaService;
use App\Services\AccountDeletionService;
use App\Services\BrokenLinkDetector;
use App\Services\DonationTransparencyService;
use App\Services\NintendoEshopSyncService;
use App\Services\SwitchIgdbEnricher;
use App\Services\UserBadgeService;
use App\Services\SwitchCheatResolver;
use App\Services\UserProfileBadgeService;
use App\Support\AdminGovernance;
use App\Support\StorageProviderCatalog;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\JsonResponse;

class AdminController extends Controller
{
    private const CATALOG_B2_IMAGE_CACHE_KEY = 'admin:catalog:b2-image-assets:v1';
    private const CATALOG_B2_IMAGE_CACHE_TTL_SECONDS = 21600;
    private const CATALOG_OPERATIONS_SAMPLE_LIMIT = 12;

    public function __construct(
        private UserProfileBadgeService $userProfileBadgeService,
        private UserBadgeService $userBadgeService,
        private BandwidthQuotaService $bandwidthQuotaService
    )
    {
    }

    public function index(
        DonationTransparencyService $donationTransparencyService,
        ProductCatalogService $productCatalogService
    )
    {
        $now = now();
        $last24hStart = $now->copy()->subDay();
        $last7dStart = $now->copy()->subDays(7);
        $prev7dStart = $now->copy()->subDays(14);
        $currentMonthStart = $now->copy()->startOfMonth();
        $previousMonthStart = $currentMonthStart->copy()->subMonth();
        $annualSupportThreshold = $productCatalogService->annualSupportThreshold();

        $buildMetrics = function (string $modelClass, string $dateColumn = 'created_at') use ($last24hStart, $last7dStart, $prev7dStart) {
            $total = $modelClass::count();
            $last24h = $modelClass::where($dateColumn, '>=', $last24hStart)->count();
            $last7d = $modelClass::where($dateColumn, '>=', $last7dStart)->count();
            $prev7d = $modelClass::whereBetween($dateColumn, [$prev7dStart, $last7dStart])->count();

            $growthPct = 0.0;
            if ($prev7d > 0) {
                $growthPct = round((($last7d - $prev7d) / $prev7d) * 100, 1);
            } elseif ($last7d > 0) {
                $growthPct = 100.0;
            }

            return [
                'total' => (int) $total,
                'last_24h' => (int) $last24h,
                'last_7d' => (int) $last7d,
                'prev_7d' => (int) $prev7d,
                'growth_pct' => $growthPct,
            ];
        };

        $stats = [
            'users' => User::count(),
            'games' => Game::count(),
            'consoles' => DeviceCode::count(),
            'saves' => Save::count(),
            'pending_games' => Game::where(function ($q) {
                $q->whereNull('title')->orWhere('title', '');
            })->count(),
            'users_metrics' => $buildMetrics(User::class),
            'games_metrics' => $buildMetrics(Game::class),
            'consoles_metrics' => $buildMetrics(DeviceCode::class),
            'saves_metrics' => $buildMetrics(Save::class),
        ];

        // Financeiro removido da dashboard (a seção mora em admin.finance.dashboard).
        // O payload financeiro é CARO (cohorts/retention/annualHistory) e não deve
        // rodar quando a seção não é renderizada — gate por domínio 'finance'.
        $growthBoard = collect([
            ['label' => 'Usuarios', 'metrics' => $stats['users_metrics'], 'icon' => 'users'],
            ['label' => 'Jogos', 'metrics' => $stats['games_metrics'], 'icon' => 'gamepad'],
            ['label' => 'Consoles', 'metrics' => $stats['consoles_metrics'], 'icon' => 'cpu'],
            ['label' => 'Saves', 'metrics' => $stats['saves_metrics'], 'icon' => 'save'],
        ])->map(function (array $row): array {
            return [
                'label' => $row['label'],
                'icon' => $row['icon'],
                'total' => (int) ($row['metrics']['total'] ?? 0),
                'last_24h' => (int) ($row['metrics']['last_24h'] ?? 0),
                'last_7d' => (int) ($row['metrics']['last_7d'] ?? 0),
                'prev_7d' => (int) ($row['metrics']['prev_7d'] ?? 0),
                'growth_pct' => (float) ($row['metrics']['growth_pct'] ?? 0),
            ];
        })->values();

        $torrentSnapshot = $this->torrentSnapshot();
        $userOpsSnapshot = $this->userOpsSnapshot($annualSupportThreshold);

        // ── Central de Operações: status dos servidores + beta-testers ──────────────
        $svcActive = function (string $svc): string {
            return trim((string) @shell_exec('systemctl is-active ' . escapeshellarg($svc) . ' 2>/dev/null'));
        };
        $serverStatus = collect([
            ['key' => 'nginx',  'label' => 'Web (nginx)',               'svc' => 'nginx.service'],
            ['key' => 'mysql',  'label' => 'Banco (MySQL)',             'svc' => 'mysql.service'],
            ['key' => 'redis',  'label' => 'Cache (Redis)',             'svc' => 'redis-server.service'],
        ])->map(function (array $s) use ($svcActive) {
            $status = $svcActive($s['svc']);
            if ($status === '' && $s['key'] === 'mysql') {
                $status = $svcActive('mariadb.service');
            }
            return [
                'key' => $s['key'],
                'label' => $s['label'],
                'status' => $status !== '' ? $status : 'unknown',
                'active' => $status === 'active',
            ];
        })->values()->all();

        $betaTesters = [
            'active_count' => (int) \App\Models\HbAppBetaAccess::where('is_active', true)->count(),
            'recent' => \App\Models\HbAppBetaAccess::where('is_active', true)
                ->with('user')
                ->orderByDesc('id')->limit(10)->get(),
        ];

        $realtimeSnapshot = [
            'jobs_pending' => DB::table('jobs')->count(),
            'broken_open' => BrokenReport::query()
                ->whereNull('validated_at')
                ->where('reason', BrokenReport::REASON_USER_REPORT)
                ->where('auto_detected', false)
                ->count(),
            'device_errors_24h' => DeviceError::query()->where('created_at', '>=', $last24hStart)->count(),
            'device_logs_24h' => DeviceLog::query()->where('created_at', '>=', $last24hStart)->count(),
            'new_users_24h' => (int)($stats['users_metrics']['last_24h'] ?? 0),
            'new_games_24h' => (int)($stats['games_metrics']['last_24h'] ?? 0),
        ];

        // Verificações de Saúde do Sistema
        $health = [
            'storage_link' => file_exists(public_path('storage')),
            'env_gdrive' => !empty(config('services.google.client_id')),
            'env_onedrive' => !empty(config('services.microsoft.client_id')),
            'debug_mode' => config('app.debug'),
        ];

        $backupStatus = json_decode((string) Setting::get('backup.database_gdrive.status', '{}'), true);
        if (!is_array($backupStatus)) {
            $backupStatus = [];
        }

        $backupDriveState = [
            'status' => 'missing_user',
            'label' => 'Usuário 4809 não encontrado',
            'ok' => false,
        ];

        $backupOwner = User::query()->find(4809);
        if ($backupOwner) {
            if (empty($backupOwner->google_token)) {
                $backupDriveState = [
                    'status' => 'disconnected',
                    'label' => 'Google Drive desconectado',
                    'ok' => false,
                ];
            } else {
                $hasBearer = filled(app(GoogleDriveProvider::class)->ensureBearer($backupOwner));
                $backupDriveState = [
                    'status' => $hasBearer ? 'connected' : 'invalid',
                    'label' => $hasBearer ? 'Google Drive conectado' : 'Token Google inválido',
                    'ok' => $hasBearer,
                ];
            }
        }

        return view('admin.dashboard', compact(
            'stats',
            'health',
            'backupDriveState',
            'realtimeSnapshot',
            'growthBoard',
            'torrentSnapshot',
            'userOpsSnapshot',
            'serverStatus',
            'nexServers',
            'betaTesters'
        ));
    }

    /**
     * Snapshot de usuários & acessos para a Dashboard.
     *
     * @return array<string,int>
     */
    private function userOpsSnapshot(float $annualSupportThreshold = 0.0): array
    {
        return \Illuminate\Support\Facades\Cache::remember('admin_dash_userops:v2', 300, function () use ($annualSupportThreshold) {
            // premium_eligible_users migrou do payload financeiro (removido da dashboard)
            // para cá: é o único KPI monetário que o card de Usuários ainda mostra.
            $premiumEligible = (int) DB::query()->fromSub(
                Donation::query()
                    ->where('status', 'approved')
                    ->whereNotNull('user_id')
                    ->whereNotNull('paid_at')
                    ->where('paid_at', '>=', now()->subMonths(12))
                    ->groupBy('user_id')
                    ->havingRaw('SUM(amount) >= ?', [$annualSupportThreshold]),
                'premium_eligible_users'
            )->count();

            return [
                'total'         => (int) User::count(),
                'new_24h'       => (int) User::where('created_at', '>=', now()->subDay())->count(),
                'new_7d'        => (int) User::where('created_at', '>=', now()->subDays(7))->count(),
                'contributors'  => (int) User::where('is_contributor', true)->count(),
                'banned'        => (int) User::where('contrib_banned', true)->count(),
                'premium_eligible' => $premiumEligible,
                'admins'        => (int) User::whereHas('roles', function ($q) {
                    $q->where('name', 'like', 'admin.%')->orWhere('name', 'super admin');
                })->count(),
            ];
        });
    }

    /**
     * Placar de cobertura do catálogo (medidores) para a Dashboard.
     *
     * Percentuais de qualidade SEGMENTADOS Switch vs retro — retro não tem fonte de
     * faixa etária, então afundaria a régua se misturado. Tudo em COUNT agregado
     * (zero N+1), cacheado por CatalogCacheVersion (invalida no save/bulk). Denominador
     * = catálogo vivo (is_active=1), que é a régua de qualidade que importa.
     *
     * @return array<string,mixed>
     */
    private function catalogCoverageSnapshot(): array
    {
        $ver = \App\Services\Catalog\CatalogCacheVersion::current();

        $maxBytes = (int) config('catalog.chunkable_max_bytes', 0);

        return \Illuminate\Support\Facades\Cache::remember("admin_dash_coverage:v2:{$ver}", 600, function () use ($maxBytes) {
            $pct = fn (int $have, int $total): float => $total > 0 ? round(($have / $total) * 100, 1) : 0.0;

            $switch = fn () => Game::query()->where('is_active', 1)->where('console', 'Switch');
            $retro  = fn () => Game::query()->where('is_active', 1)->where('console', '!=', 'Switch');

            $switchTotal   = (int) $switch()->count();
            $switchChunked = (int) $switch()->whereNotNull('chunked_at')->count();
            $switchUpdChnk = (int) $switch()->whereNotNull('update_chunked_at')->count();
            $switchAge     = (int) $switch()->whereNotNull('age_rating')->count();

            $retroTotal   = (int) $retro()->count();
            $retroChunked = (int) $retro()->whereNotNull('chunked_at')->count();

            $dlcTotal   = (int) DB::table('game_dlcs')->count();
            $dlcChunked = (int) DB::table('game_dlcs')->whereNotNull('chunked_at')->count();

            $inactive = (int) Game::query()->where('is_active', 0)->count();

            // Itens NÃO-chunkáveis por tamanho (fonte > teto de staging da VPS) = SUCESSO/N-A,
            // não "não-chunkado". Saem do denominador de cobertura (nada mais a fazer neles).
            $switchTooBig = $retroTooBig = $dlcTooBig = $updTooBig = 0;
            if ($maxBytes > 0) {
                $switchTooBig = (int) $switch()->whereNull('chunked_at')
                    ->whereRaw('CAST(fileSize AS UNSIGNED) > ?', [$maxBytes])->count();
                $retroTooBig = (int) $retro()->whereNull('chunked_at')
                    ->whereRaw('CAST(fileSize AS UNSIGNED) > ?', [$maxBytes])->count();
                $dlcTooBig = (int) DB::table('game_dlcs')->whereNull('chunked_at')
                    ->where('size_bytes', '>', $maxBytes)->count();
                $updTooBig = (int) $switch()->whereNull('update_chunked_at')
                    ->whereExists(function ($q) use ($maxBytes) {
                        $q->select(DB::raw(1))->from('game_updates as gu')
                            ->whereColumn('gu.base_title_id', 'games.titleid')
                            ->where('gu.size_bytes', '>', $maxBytes);
                    })->count();
            }

            // Denominadores = só o que é chunkável (exclui os grandes-demais não-chunkados).
            $switchChunkable = max(0, $switchTotal - $switchTooBig);
            $retroChunkable  = max(0, $retroTotal - $retroTooBig);
            $dlcChunkable    = max(0, $dlcTotal - $dlcTooBig);
            $switchUpdBase   = max(0, $switchTotal - $updTooBig);

            $switchChunkPct = $pct($switchChunked, $switchChunkable);
            $switchUpdPct   = $pct($switchUpdChnk, $switchUpdBase);
            $switchAgePct   = $pct($switchAge, $switchTotal);
            $retroChunkPct  = $pct($retroChunked, $retroChunkable);
            $dlcChunkPct    = $pct($dlcChunked, $dlcChunkable);

            // Health score 0-100: média ponderada das coberturas que mais pesam na
            // experiência (chunk Switch domina; faixa e chunk de DLC completam).
            $healthScore = (int) round(
                $switchChunkPct * 0.45
                + $switchAgePct * 0.25
                + $dlcChunkPct  * 0.20
                + $retroChunkPct * 0.10
            );

            return [
                'switch' => [
                    'total' => $switchTotal, 'chunkable' => $switchChunkable,
                    'chunked' => $switchChunked, 'chunk_pct' => $switchChunkPct, 'too_big' => $switchTooBig,
                    'update_chunked' => $switchUpdChnk, 'update_pct' => $switchUpdPct, 'update_too_big' => $updTooBig,
                    'age' => $switchAge, 'age_pct' => $switchAgePct,
                ],
                'retro' => [
                    'total' => $retroTotal, 'chunkable' => $retroChunkable,
                    'chunked' => $retroChunked, 'chunk_pct' => $retroChunkPct, 'too_big' => $retroTooBig,
                ],
                'dlc' => [
                    'total' => $dlcTotal, 'chunkable' => $dlcChunkable,
                    'chunked' => $dlcChunked, 'chunk_pct' => $dlcChunkPct, 'too_big' => $dlcTooBig,
                ],
                'too_big_total' => $switchTooBig + $retroTooBig + $dlcTooBig + $updTooBig,
                'inactive' => $inactive,
                'health_score' => max(0, min(100, $healthScore)),
            ];
        });
    }

    /**
     * Snapshot operacional dos torrents para a Dashboard (visão à mão, sem abrir
     * o painel). Contagem por status + sinais de atenção (erro, ref B2 perdida).
     *
     * @return array<string,mixed>
     */
    private function torrentSnapshot(): array
    {
        return \Illuminate\Support\Facades\Cache::remember('admin_dash_torrents:v2', 120, function () {
            // Só torrents NÃO-arquivados: a visão do painel é dos ativos/em-andamento/
            // falhos. Arquivados (concluídos e limpos) só poluem a visão geral.
            $active = fn () => DB::table('torrents')->whereNull('archived_at');

            $byStatus = $active()
                ->selectRaw('status, COUNT(*) c')
                ->groupBy('status')
                ->pluck('c', 'status')
                ->all();

            return [
                'by_status'   => $byStatus,
                'total'       => (int) $active()->count(),
                'with_error'  => (int) $active()
                    ->whereNotNull('error')->where('error', '!=', '')->count(),
                // Completo mas sem referência de upload B2 (uploaded_files vazio) — o
                // sintoma que o usuário reportou de "perder a referência".
                'ref_lost'    => (int) $active()
                    ->whereIn('status', ['uploaded', 'completed'])
                    ->where(function ($q) {
                        $q->whereNull('uploaded_files')->orWhere('uploaded_files', '[]')->orWhere('uploaded_files', '');
                    })->count(),
                'chunk_pending' => (int) $active()
                    ->whereIn('chunk_status', ['pending', 'queued', 'running'])->count(),
            ];
        });
    }

    /**
     * Conciliação do catálogo: jogos cuja versão de update publicada está ATRÁS
     * da última versão conhecida no titledb, e bases que o titledb diz ter updates
     * mas nós não temos nenhum. Caro (parseia versions JSON) → cache 1h.
     *
     * @return array<string,mixed>
     */
    private function catalogReconcileSnapshot(): array
    {
        return \Illuminate\Support\Facades\Cache::remember('admin_dash_reconcile:v2', 3600, function () {
            // O que TEMOS: maior versão de update + nº de DLCs, por base.
            $ourUpd = DB::table('game_updates')
                ->selectRaw('UPPER(TRIM(base_title_id)) tid, MAX(version_int) v')
                ->groupBy('tid')->pluck('v', 'tid')->all();
            $ourDlc = DB::table('game_dlcs')
                ->selectRaw('UPPER(TRIM(base_title_id)) tid, COUNT(*) c')
                ->groupBy('tid')->pluck('c', 'tid')->all();

            // Bases do NOSSO catálogo visível (não o titledb inteiro), com o título.
            $bases = Game::query()->visible()
                ->whereRaw('LOWER(titleid) LIKE ?', ['%000'])
                ->get(['titleid', 'title'])
                ->keyBy(fn ($g) => strtoupper(trim((string) $g->titleid)));

            // titledb: última versão conhecida por base (parseia versions JSON).
            $tdbLatest = [];
            \App\Models\TitledbEntry::query()->where('has_updates', true)
                ->select(['titleid', 'versions'])
                ->orderBy('id')->chunk(2000, function ($rows) use (&$tdbLatest) {
                    foreach ($rows as $e) {
                        $versions = is_array($e->versions) ? $e->versions : [];
                        $max = 0;
                        foreach (array_keys($versions) as $vk) {
                            $max = max($max, (int) $vk);
                        }
                        if ($max > 0) {
                            $tdbLatest[strtoupper(trim((string) $e->titleid))] = $max;
                        }
                    }
                });

            // titledb: nº de DLCs por base (deriva a base do titleid do DLC via os
            // 16 bits baixos — base termina em low13=0, update em 0x800, DLC no resto).
            $tdbDlc = [];
            \App\Models\TitledbEntry::query()->select(['titleid'])
                ->orderBy('id')->chunk(5000, function ($rows) use (&$tdbDlc) {
                    foreach ($rows as $e) {
                        $tid = strtoupper(trim((string) $e->titleid));
                        if (strlen($tid) !== 16 || !ctype_xdigit($tid)) {
                            continue;
                        }
                        $low = hexdec(substr($tid, 12, 4));
                        $l13 = $low & 0x1FFF;
                        if ($l13 === 0 || $l13 === 0x800) {
                            continue; // base ou update
                        }
                        $base = substr($tid, 0, 12) . sprintf('%04X', $low & ~0x1FFF);
                        $tdbDlc[$base] = ($tdbDlc[$base] ?? 0) + 1;
                    }
                });

            $behind = 0; $missingUpdate = 0; $missingDlcGames = 0;
            $priority = [];
            foreach ($bases as $tid => $g) {
                $our     = (int) ($ourUpd[$tid] ?? -1);
                $latest  = (int) ($tdbLatest[$tid] ?? 0);
                $isBehind      = $latest > 0 && $our >= 0 && $our < $latest;
                $isMissingUpd  = $latest > 0 && $our < 0;
                $missDlc = max(0, (int) ($tdbDlc[$tid] ?? 0) - (int) ($ourDlc[$tid] ?? 0));

                if ($isBehind)     $behind++;
                if ($isMissingUpd) $missingUpdate++;
                if ($missDlc > 0)  $missingDlcGames++;

                if ($isBehind || $isMissingUpd || $missDlc > 0) {
                    // Prioridade: falta o update inteiro > atraso de versão > DLCs faltando.
                    $score = ($isMissingUpd ? 5_000_000 : 0)
                        + ($isBehind ? min(2_000_000, ($latest - $our)) : 0)
                        + $missDlc * 100_000;
                    $priority[] = [
                        'titleid'        => $tid,
                        'title'          => (string) ($g->title ?: $tid),
                        'ours'           => max(0, $our),
                        'latest'         => $latest,
                        'missing_update' => $isMissingUpd,
                        'behind'         => $isBehind,
                        'missing_dlc'    => $missDlc,
                        'score'          => $score,
                    ];
                }
            }
            usort($priority, fn ($a, $b) => $b['score'] <=> $a['score']);

            return [
                'behind'            => $behind,
                'missing_update'    => $missingUpdate,
                'missing_dlc_games' => $missingDlcGames,
                'checked'           => $bases->count(),
                'priority'          => array_slice($priority, 0, 14),
            ];
        });
    }

    public function financeDashboard(
        Request $request,
        DonationTransparencyService $donationTransparencyService,
        ProductCatalogService $productCatalogService
    )
    {
        $annualSupportThreshold = $productCatalogService->annualSupportThreshold();
        $totalUsers = (int) User::count();
        $monthsBack = (int) $request->integer('period', 12);
        if (!in_array($monthsBack, [6, 12, 18, 24], true)) {
            $monthsBack = 12;
        }

        $granularity = strtolower(trim((string) $request->query('view', 'month')));
        if (!in_array($granularity, ['month', 'quarter'], true)) {
            $granularity = 'month';
        }

        $financePayload = $this->buildFinanceGovernancePayload(
            donationTransparencyService: $donationTransparencyService,
            annualSupportThreshold: $annualSupportThreshold,
            totalUsers: $totalUsers,
            monthsBack: $monthsBack
        );

        $offersSnapshot = [
            'active_watches' => MarketplaceWatch::query()->where('is_active', true)->count(),
            'active_offers' => MarketplaceOffer::query()->where('is_active', true)->count(),
            'affiliate_offers' => MarketplaceOffer::query()->where('is_active', true)->where('is_affiliate', true)->count(),
            'offers_updated_7d' => MarketplaceOffer::query()->where('updated_at', '>=', now()->subDays(7))->count(),
        ];
        $chartSeries = $granularity === 'quarter'
            ? $this->aggregateFinanceSeriesByQuarter($financePayload['financeMonths'])
            : $financePayload['financeMonths'];
        $channelGoals = $this->buildChannelGoals(
            businessSnapshot: $financePayload['businessSnapshot'],
            totalUsers: $totalUsers,
            offersSnapshot: $offersSnapshot
        );
        $retentionSummary = $this->buildRetentionSummary($financePayload['retentionSeries']);
        $strategicAlerts = $this->buildStrategicAlerts(
            businessSnapshot: $financePayload['businessSnapshot'],
            strategySnapshot: $financePayload['strategySnapshot'],
            offersSnapshot: $offersSnapshot
        );
        $priorityActions = $this->buildPriorityActions($strategicAlerts);
        return view('admin.finance.dashboard', [
            'businessSnapshot' => $financePayload['businessSnapshot'],
            'financeMonths' => $financePayload['financeMonths'],
            'chartSeries' => $chartSeries,
            'strategySnapshot' => $financePayload['strategySnapshot'],
            'cohortRows' => $financePayload['cohortRows'],
            'retentionSeries' => $financePayload['retentionSeries'],
            'retentionSummary' => $retentionSummary,
            'donationSnapshot' => $financePayload['donationSnapshot'],
            'offersSnapshot' => $offersSnapshot,
            'channelGoals' => $channelGoals,
            'periodOptions' => [6, 12, 18, 24],
            'selectedPeriod' => $monthsBack,
            'selectedView' => $granularity,
            'strategicAlerts' => $strategicAlerts,
            'priorityActions' => $priorityActions,
        ]);
    }

    public function governanceAccess(Request $request)
    {
        $query = trim((string) $request->query('q', ''));
        $baseUsersQuery = User::query()
            ->when($query !== '', function ($builder) use ($query) {
                $builder->where(function ($inner) use ($query) {
                    $inner->where('name', 'like', '%' . $query . '%')
                        ->orWhere('email', 'like', '%' . $query . '%')
                        ->orWhere('username', 'like', '%' . $query . '%');
                });
            })
            ->with('roles:name')
            ->orderBy('name');

        $usersWithAccess = (clone $baseUsersQuery)
            ->whereHas('roles', fn ($roles) => $roles->where('name', 'like', 'admin.%'))
            ->paginate(15, ['*'], 'with_access_page')
            ->withQueryString();

        $usersWithoutAccess = (clone $baseUsersQuery)
            ->whereDoesntHave('roles', fn ($roles) => $roles->where('name', 'like', 'admin.%'))
            ->paginate(15, ['*'], 'without_access_page')
            ->withQueryString();

        $roleDefinitions = $this->buildGovernanceRoleCatalog();

        app('cache')->forget('spatie.permission.cache');

        return view('admin.governance.access', [
            'usersWithAccess' => $usersWithAccess,
            'usersWithoutAccess' => $usersWithoutAccess,
            'adminRoles' => $roleDefinitions,
            'query' => $query,
        ]);
    }

    /**
     * Build the admin role catalog (definitions + synced permissions) used by
     * both the governance index and the per-user edit page.
     */
    private function buildGovernanceRoleCatalog()
    {
        return AdminGovernance::roleDefinitions()
            ->map(function (array $definition) {
                $role = Role::query()
                    ->with('permissions:name')
                    ->firstOrCreate(['name' => $definition['name']]);

                if (!empty($definition['permissions'])) {
                    $role->syncPermissions($definition['permissions']);
                }

                return [
                    'name' => $definition['name'],
                    'label' => $definition['label'],
                    'description' => $definition['description'],
                    'capability_groups' => $definition['capability_groups'] ?? [],
                    'domains' => collect((array) ($definition['domains'] ?? []))
                        ->map(fn (string $domain) => [
                            'key' => $domain,
                            'label' => AdminGovernance::domainLabel($domain),
                        ])
                        ->values()
                        ->all(),
                    'permissions' => $role->permissions
                        ->pluck('name')
                        ->sort()
                        ->values()
                        ->all(),
                ];
            })
            ->sortBy('name')
            ->values();
    }

    public function governanceAccessEdit(User $user)
    {
        $user->load('roles:name');

        $roleCatalog = $this->buildGovernanceRoleCatalog();

        $assignedRoleNames = $user->roles
            ->pluck('name')
            ->filter(fn ($name) => str_starts_with($name, 'admin.'))
            ->values();

        app('cache')->forget('spatie.permission.cache');

        return view('admin.governance.access_edit', compact('user', 'roleCatalog', 'assignedRoleNames'));
    }

    public function assignGovernanceAccess(Request $request)
    {
        $data = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'roles' => 'nullable|array',
            'roles.*' => 'string',
        ]);

        $user = User::query()->with('roles:name')->findOrFail((int) $data['user_id']);
        $requestedRoles = collect((array) ($data['roles'] ?? []))
            ->map(fn ($roleName) => trim((string) $roleName))
            ->filter()
            ->unique()
            ->values();

        if ($requestedRoles->contains('admin.super')) {
            $requestedRoles = collect(['admin.super']);
        }

        $validRoleDefinitions = AdminGovernance::roleDefinitions()->keyBy('name');
        $invalidRoles = $requestedRoles
            ->reject(fn (string $roleName) => $validRoleDefinitions->has($roleName))
            ->values();

        abort_if($invalidRoles->isNotEmpty(), 422, 'Role administrativa inválida.');

        $rolesToSync = $requestedRoles->map(function (string $roleName) use ($validRoleDefinitions) {
            $definition = $validRoleDefinitions->get($roleName);
            $role = Role::query()->firstOrCreate(['name' => $roleName]);
            $role->syncPermissions((array) ($definition['permissions'] ?? []));

            return $role->name;
        })->all();

        $nonAdminRoles = $user->roles->pluck('name')
            ->reject(fn (string $name) => str_starts_with($name, 'admin.'))
            ->values()
            ->all();

        $user->syncRoles(array_values(array_unique(array_merge($nonAdminRoles, $rolesToSync))));

        app('cache')->forget('spatie.permission.cache');

        // Admin de qualquer domínio também contribui com o catálogo (set-only).
        $user->unsetRelation('roles')->syncContributorFromAdminRoles();

        $assignedRolesText = $requestedRoles->isEmpty()
            ? 'nenhuma role admin'
            : $requestedRoles->join(', ');

        return redirect()
            ->route('admin.governance.access', ['q' => $request->query('q')])
            ->with('success', "Acessos admin atualizados para {$user->email}: {$assignedRolesText}.");
    }

    public function brokenLinks(Request $request)
    {
        $library = trim((string) $request->query('library', ''));
        $status = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('q', ''));
        $manualReason = BrokenReport::REASON_USER_REPORT;
        $deviceIdentityExpr = "COALESCE(CASE WHEN LENGTH(TRIM(COALESCE(device_id, CHAR(32)))) > 0 THEN device_id END, device_fingerprint, CONCAT(CHAR(117,115,101,114,58), COALESCE(user_id, 0), CHAR(58), id))";

        $games = Game::query()
            ->withTrashed()
            ->with(['user:id,name'])
            ->whereHas('brokenReports', fn($q) => $q->where('reason', $manualReason)->where('auto_detected', false))
            ->withCount([
                'brokenReports as reports_total' => fn($q) => $q->where('reason', $manualReason)->where('auto_detected', false),
                'brokenReports as reports_open' => fn($q) => $q->where('reason', $manualReason)->where('auto_detected', false)->whereNull('validated_at'),
                'brokenReports as reports_confirmed' => fn($q) => $q->where('reason', $manualReason)->where('auto_detected', false)->where('is_valid', true),
            ])
            ->addSelect([
                'last_broken_reason' => BrokenReport::query()
                    ->select('reason')
                    ->whereColumn('broken_reports.game_id', 'games.id')
                    ->where('reason', $manualReason)
                    ->where('auto_detected', false)
                    ->latest('id')
                    ->limit(1),
                'last_broken_http_code' => BrokenReport::query()
                    ->select('http_code')
                    ->whereColumn('broken_reports.game_id', 'games.id')
                    ->where('reason', $manualReason)
                    ->where('auto_detected', false)
                    ->latest('id')
                    ->limit(1),
                'last_broken_at' => BrokenReport::query()
                    ->select('created_at')
                    ->whereColumn('broken_reports.game_id', 'games.id')
                    ->where('reason', $manualReason)
                    ->where('auto_detected', false)
                    ->latest('id')
                    ->limit(1),
                'reports_distinct_devices' => BrokenReport::query()
                    ->selectRaw("COUNT(DISTINCT {$deviceIdentityExpr})")
                    ->whereColumn('broken_reports.game_id', 'games.id')
                    ->where('reason', $manualReason)
                    ->where('auto_detected', false),
            ]);

        if (in_array($library, ['community', 'premium'], true)) {
            $games->whereHas('brokenReports', fn($q) => $q->where('reason', $manualReason)->where('auto_detected', false)->where('library', $library));
        }

        if ($status === 'deleted') {
            $games->onlyTrashed();
        } elseif ($status === 'active') {
            $games->whereNull('games.deleted_at');
        }

        if ($search !== '') {
            $like = '%' . str_replace('%', '\\%', $search) . '%';
            $games->where(function ($q) use ($like) {
                $q->where('games.title', 'like', $like)
                    ->orWhere('games.titleid', 'like', $like)
                    ->orWhere('games.filename', 'like', $like);
            });
        }

        $games = $games
            ->orderByDesc('reports_distinct_devices')
            ->orderByDesc('reports_confirmed')
            ->orderByDesc('reports_open')
            ->orderByDesc('last_broken_at')
            ->paginate(30)
            ->withQueryString();

        $titleIds = $games->pluck('titleid')->filter()->unique()->values();
        $mirrorMetaByTitleId = [];
        if ($titleIds->isNotEmpty()) {
            $rows = GameShare::query()
                ->join('games as mirror_games', 'mirror_games.id', '=', 'game_shares.game_id')
                ->where('game_shares.is_active', true)
                ->where('mirror_games.status', 'active')
                ->whereIn('mirror_games.titleid', $titleIds->all())
                ->groupBy('mirror_games.titleid', DB::raw("CASE WHEN COALESCE(NULLIF(mirror_games.storage_provider, ''), 'google') = 'b2' THEN 1 ELSE 0 END"))
                ->selectRaw(
                    "mirror_games.titleid as titleid, CASE WHEN COALESCE(NULLIF(mirror_games.storage_provider, ''), 'google') = 'b2' THEN 1 ELSE 0 END as premium_bucket, COUNT(DISTINCT game_shares.id) as mirrors_count, GROUP_CONCAT(DISTINCT COALESCE(NULLIF(mirror_games.storage_provider, ''), 'google') ORDER BY mirror_games.storage_provider SEPARATOR ',') as providers_csv"
                )
                ->get();

            foreach ($rows as $row) {
                $providers = collect(explode(',', (string) $row->providers_csv))
                    ->map(fn($p) => strtolower(trim((string) $p)))
                    ->filter()
                    ->unique()
                    ->values();

                $isPremiumRow = (int) ($row->premium_bucket ?? 0) === 1;
                if ($isPremiumRow) {
                    $providers = $providers->filter(fn($p) => in_array($p, StorageProviderCatalog::premium(), true))->values();
                } else {
                    $providers = $providers->filter(fn($p) => !in_array($p, StorageProviderCatalog::premium(), true))->values();
                }

                $key = (string) $row->titleid . '|' . ($isPremiumRow ? 'premium' : 'community');
                $mirrorMetaByTitleId[$key] = [
                    'mirrors_count' => (int) $row->mirrors_count,
                    'providers' => $providers->all(),
                ];
            }
        }

        $metrics = [
            'suspects_open' => BrokenReport::query()->where('reason', $manualReason)->where('auto_detected', false)->whereNull('validated_at')->count(),
            'confirmed' => BrokenReport::query()->where('reason', $manualReason)->where('auto_detected', false)->where('is_valid', true)->count(),
            'distinct_devices' => (int) (BrokenReport::query()
                ->where('reason', $manualReason)
                ->where('auto_detected', false)
                ->selectRaw("COUNT(DISTINCT {$deviceIdentityExpr}) as aggregate")
                ->value('aggregate') ?? 0),
            'games_with_10_plus_devices' => (int) BrokenReport::query()
                ->selectRaw('game_id')
                ->where('reason', $manualReason)
                ->where('auto_detected', false)
                ->groupBy('game_id')
                ->havingRaw("COUNT(DISTINCT {$deviceIdentityExpr}) >= 10")
                ->get()
                ->count(),
            'total_reported_games' => Game::withTrashed()->whereHas('brokenReports', fn($q) => $q->where('reason', $manualReason)->where('auto_detected', false))->count(),
        ];

        return view('admin.broken-links', compact('games', 'library', 'status', 'search', 'metrics', 'mirrorMetaByTitleId'));
    }

    public function runUserBrokenReportsValidation(Request $request)
    {
        $pending = BrokenReport::query()
            ->where('reason', BrokenReport::REASON_USER_REPORT)
            ->where('auto_detected', false)
            ->whereNull('validated_at')
            ->count();

        if ($pending <= 0) {
            return response()->json([
                'ok' => true,
                'message' => 'Não há reports manuais pendentes para validar.',
                'pending' => 0,
            ]);
        }

        if (config('queue.default') === 'sync') {
            ValidateUserReportedBrokenGamesJob::dispatchAfterResponse();
        } else {
            ValidateUserReportedBrokenGamesJob::dispatch();
        }

        return response()->json([
            'ok' => true,
            'message' => "Validação em lote iniciada para {$pending} reports manuais.",
            'pending' => $pending,
        ]);
    }

    public function restoreBrokenGame(int $id)
    {
        $game = Game::withTrashed()->findOrFail($id);
        $game = $this->canonicalBrokenGame($game);

        if ($game->trashed()) {
            $game->restore();
        }

        return redirect()->back()->with('success', 'Jogo restaurado com sucesso.');
    }

    public function verifyBrokenGamePfs0(int $id, BrokenLinkDetector $detector): JsonResponse
    {
        $game = Game::withTrashed()->with('user')->findOrFail($id);
        $game = $this->canonicalBrokenGame($game);

        $result = $detector->testUserReport($game);
        $isBroken = (bool) ($result['broken'] ?? false);
        $reason = (string) ($result['reason'] ?? '');
        $httpCode = $result['http_code'] ?? null;

        return response()->json([
            'ok' => true,
            'available' => !$isBroken,
            'broken' => $isBroken,
            'reason' => $reason !== '' ? $reason : null,
            'http_code' => $httpCode,
            'message' => $isBroken
                ? 'Arquivo continua indisponível/quebrado no teste PFS0.'
                : 'Arquivo disponível com header PFS0 válido.',
        ]);
    }

    public function resolveBrokenGameReports(Request $request, int $id, BrokenLinkDetector $detector)
    {
        $game = Game::withTrashed()->with('user')->findOrFail($id);
        $game = $this->canonicalBrokenGame($game);
        $check = $detector->testUserReport($game);
        $stillBroken = (bool) ($check['broken'] ?? false);

        if ($stillBroken) {
            return response()->json([
                'ok' => false,
                'message' => 'Arquivo ainda indisponível no teste PFS0. Não foi possível resolver.',
                'reason' => $check['reason'] ?? null,
            ], 422);
        }

        $removed = \App\Models\BrokenReport::query()
            ->where('game_id', $game->id)
            ->where('reason', \App\Models\BrokenReport::REASON_USER_REPORT)
            ->where('auto_detected', false)
            ->delete();

        if ($game->trashed()) {
            $game->restore();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'removed_reports' => (int) $removed,
                'message' => "Reports removidos: {$removed}.",
            ]);
        }

        return redirect()->back()->with('success', "Reports removidos: {$removed}.");
    }

    private function canonicalBrokenGame(Game $game): Game
    {
        return $game;
    }

    public function localGames(Request $request)
    {
        $dir = storage_path('app/public/games');
        if (!file_exists($dir)) {
            mkdir($dir, 0755, true);
        }

        $files = [];
        $search = $request->query('q');

        $allFiles = scandir($dir);
        foreach ($allFiles as $file) {
            if ($file === '.' || $file === '..') continue;
            
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (!in_array($ext, ['nsp', 'nsz', 'xci', 'xcz'])) continue;

            if ($search && stripos($file, $search) === false) continue;

            $path = $dir . '/' . $file;
            $files[] = [
                'name' => $file,
                'size' => filesize($path),
                'path' => $path,
                'exists_in_db' => Game::where('filename', $file)->exists(),
            ];
        }

        return view('admin.games.local', compact('files', 'search'));
    }

    public function users(Request $request)
    {
        $premiumMinimum = 49.90;
        $premiumSince = now()->subMonths(12)->startOfDay();
        $referralPremiumSales = max(1, (int) config('referrals.premium_unlock_sales', 3));
        $search = trim((string) $request->get('search', ''));
        $accessFilter = trim((string) $request->get('access', ''));
        $activeCreditExpr = "EXISTS(
                SELECT 1
                FROM bandwidth_credits bc
                WHERE bc.user_id = users.id
                  AND bc.remaining_bytes > 0
                  AND (bc.expires_at IS NULL OR bc.expires_at > NOW())
            )";
        $referralSalesExpr = "COALESCE((
                SELECT COUNT(*)
                FROM donations rd
                WHERE rd.referral_user_id = users.id
                  AND rd.status = 'approved'
                  AND rd.paid_at IS NOT NULL
            ), 0)";
        $latestConsoleDeviceIdExpr = DeviceCode::query()
            ->select('device_id')
            ->whereColumn('user_id', 'users.id')
            ->whereNotNull('device_id')
            ->whereRaw("TRIM(device_id) <> ''")
            ->orderByDesc('id')
            ->limit(1);
        $latestConsoleStateDeviceIdExpr = ConsoleState::query()
            ->select('device_id')
            ->whereColumn('user_id', 'users.id')
            ->whereNotNull('device_id')
            ->whereRaw("TRIM(device_id) <> ''")
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->limit(1);
        $lastDeviceActiveAtExpr = "COALESCE(
                (
                    SELECT MAX(cs.last_seen_at)
                    FROM console_states cs
                    WHERE cs.user_id = users.id
                ),
                (
                    SELECT MAX(dc.updated_at)
                    FROM device_codes dc
                    WHERE dc.user_id = users.id
                ),
                (
                    SELECT MAX(dc.created_at)
                    FROM device_codes dc
                    WHERE dc.user_id = users.id
                )
            )";
        $supportTotalExpr = "COALESCE((
                SELECT SUM(d.amount)
                FROM donations d
                WHERE d.user_id = users.id
                  AND d.status = 'approved'
                  AND d.paid_at IS NOT NULL
                  AND d.paid_at >= ?
            ), 0)";
        $iconDefaults = [
            'pc' => 'HAC',
            'hmsDisplay' => '555555',
            'hmsMain' => '323232',
            'hmsSub' => 'ffffff',
            'hmsBezel' => '000000',
            'lcMain' => '0ab9e6',
            'lcSub' => '001e1e',
            'rcMain' => 'ff3c28',
            'rcSub' => '1e0a0a',
            'size' => 'm',
        ];
        $colorProfiles = [
            'Gray' => ['main' => '7c818e', 'sub' => '323844'],
            'Neon Blue' => ['main' => '00bde3', 'sub' => '1d3557'],
            'Blue' => ['main' => '4655f5', 'sub' => '19224f'],
            'Neon Red' => ['main' => 'ff4554', 'sub' => '5a0f1f'],
            'Neon Pink' => ['main' => 'ff5ab9', 'sub' => '5a1b43'],
            'Neon Green' => ['main' => '1edc7f', 'sub' => '0f4a33'],
            'Neon Yellow' => ['main' => 'e8e33f', 'sub' => '5a520f'],
            'Neon Orange' => ['main' => 'ff8c32', 'sub' => '5f2f0b'],
            'Neon Purple' => ['main' => 'b04bff', 'sub' => '3a1760'],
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

        $query = User::query()
            ->select('users.*')
            ->withCount(['games', 'consoles', 'saves'])
            ->withSum([
                'donations as support_total_12m' => fn($q) => $q
                    ->where('status', 'approved')
                    ->whereNotNull('paid_at')
                    ->where('paid_at', '>=', $premiumSince),
            ], 'amount');
        $query->selectRaw("{$referralSalesExpr} as referral_premium_sales_count");
        $query->selectRaw("{$activeCreditExpr} as has_active_credit");
        $query->selectSub($latestConsoleDeviceIdExpr, 'primary_console_device_id');
        $query->selectSub($latestConsoleStateDeviceIdExpr, 'last_console_state_device_id');
        $query->selectRaw("{$lastDeviceActiveAtExpr} as last_device_active_at");

        // Filtro de busca
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%");

                if (is_numeric($search)) {
                    $q->orWhere('users.id', (int) $search);
                }

                $q->orWhereHas('consoles', function ($consoleQuery) use ($search) {
                    $consoleQuery->where('device_id', 'like', "%{$search}%")
                        ->orWhere('serial', 'like', "%{$search}%")
                        ->orWhere('user_code', 'like', "%{$search}%")
                        ->orWhere('console_name', 'like', "%{$search}%");
                });

                $q->orWhereHas('consoleStates', function ($stateQuery) use ($search) {
                    $stateQuery->where('device_id', 'like', "%{$search}%")
                        ->orWhere('alias', 'like', "%{$search}%");
                });

                $q->orWhereHas('saves', function ($saveQuery) use ($search) {
                    $saveQuery->where('device_id', 'like', "%{$search}%");
                });
            });
        }

        $summaryQuery = clone $query;

        $superAdminExpr = "(LOWER(TRIM(COALESCE(users.type, ''))) = 'super admin')";
        $manualLifetimeExpr = "COALESCE(users.premium_grant_lifetime, 0) = 1";
        $manualTemporaryExpr = "(
                COALESCE(users.premium_grant_lifetime, 0) = 0
                AND users.premium_granted_until IS NOT NULL
                AND users.premium_granted_until >= CURDATE()
                AND (users.premium_granted_from IS NULL OR users.premium_granted_from <= CURDATE())
            )";
        $subscriptionExpr = "(
                TRIM(COALESCE(subscription_plan_code, '')) <> ''
                AND plan_expire_date IS NOT NULL
                AND plan_expire_date >= CURDATE()
            )";
        $supportEligibleExpr = "({$supportTotalExpr} >= ?)";
        $referralEligibleExpr = "({$referralSalesExpr} >= ?)";
        $premiumEligibleExpr = "(
                {$activeCreditExpr}
                OR {$supportEligibleExpr}
                OR {$referralEligibleExpr}
                OR {$superAdminExpr}
                OR {$manualLifetimeExpr}
                OR {$manualTemporaryExpr}
                OR {$subscriptionExpr}
            )";

        $accessFilterMap = [
            'padrao' => [
                'sql' => "NOT {$premiumEligibleExpr}",
                'bindings' => [$premiumSince, $premiumMinimum, $referralPremiumSales],
            ],
            'super_admin' => [
                'sql' => $superAdminExpr,
                'bindings' => [],
            ],
            'premium_bonus' => [
                'sql' => $activeCreditExpr,
                'bindings' => [],
            ],
            'premium_vitalicio' => [
                'sql' => $manualLifetimeExpr,
                'bindings' => [],
            ],
            'premium_temporario' => [
                'sql' => $manualTemporaryExpr,
                'bindings' => [],
            ],
            'premium_assinatura' => [
                'sql' => $subscriptionExpr,
                'bindings' => [],
            ],
            'premium_indicacao' => [
                'sql' => $referralEligibleExpr,
                'bindings' => [$referralPremiumSales],
            ],
            'premium_apoio' => [
                'sql' => $supportEligibleExpr,
                'bindings' => [$premiumSince, $premiumMinimum],
            ],
        ];

        if (isset($accessFilterMap[$accessFilter])) {
            $query->whereRaw($accessFilterMap[$accessFilter]['sql'], $accessFilterMap[$accessFilter]['bindings']);
        }

        // Ordenação
        $sort = (string) $request->get('sort', 'created_at');
        $direction = strtolower((string) $request->get('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $allowedSorts = ['id', 'name', 'email', 'type', 'created_at', 'games_count', 'consoles_count', 'saves_count', 'effective_access', 'last_device_active_at'];
        $premiumExpr = "CASE WHEN {$premiumEligibleExpr} THEN 1 ELSE 0 END";
        $effectiveAccessRankExpr = "CASE
                WHEN {$superAdminExpr} THEN 70
                WHEN {$manualLifetimeExpr} THEN 60
                WHEN {$manualTemporaryExpr} THEN 50
                WHEN {$subscriptionExpr} THEN 40
                WHEN {$activeCreditExpr} THEN 30
                WHEN {$referralEligibleExpr} THEN 20
                WHEN {$supportEligibleExpr} THEN 10
                ELSE 0
            END";

        $query->selectRaw("{$premiumExpr} as is_premium_user", [$premiumSince, $premiumMinimum, $referralPremiumSales]);
        $query->selectRaw("{$effectiveAccessRankExpr} as effective_access_rank", [$referralPremiumSales, $premiumSince, $premiumMinimum]);

        $query->orderByRaw(
            "CASE WHEN {$premiumEligibleExpr} THEN 0 ELSE 1 END ASC",
            [$premiumSince, $premiumMinimum, $referralPremiumSales]
        );

        if ($sort === 'effective_access') {
            $query->orderBy('effective_access_rank', $direction);
        } elseif ($sort === 'last_device_active_at') {
            $query->orderByRaw("CASE WHEN last_device_active_at IS NULL THEN 1 ELSE 0 END ASC");
            $query->orderBy('last_device_active_at', $direction);
        } elseif (in_array($sort, $allowedSorts)) {
            $query->orderBy($sort, $direction);
        } else {
            $query->orderBy('created_at', 'desc');
        }

        $query->orderByDesc('id');

        $users = $query->paginate(20);
        $users->getCollection()->load([
            'consoles' => fn ($q) => $q
                ->select(['id', 'user_id', 'device_id', 'console_name', 'switch_model', 'joycon_left_color', 'joycon_right_color', 'is_switch_lite', 'is_switch_oled', 'status', 'created_at'])
                ->orderByDesc('id'),
        ]);
        $consoleDeviceIds = $users->getCollection()
            ->flatMap(fn (User $user) => ($user->consoles ?? collect())->pluck('device_id'))
            ->filter(fn ($deviceId) => trim((string) $deviceId) !== '')
            ->map(fn ($deviceId) => strtoupper(trim((string) $deviceId)))
            ->unique()
            ->values();
        $consoleStateMap = $consoleDeviceIds->isEmpty()
            ? collect()
            : ConsoleState::query()
                ->whereIn(\DB::raw('UPPER(device_id)'), $consoleDeviceIds->all())
                ->get(['device_id', 'system_metadata', 'software_versions', 'storage_stats', 'installed_games', 'installed_saves', 'accounts', 'last_seen_at', 'report_at'])
                ->keyBy(fn ($state) => strtoupper(trim((string) $state->device_id)));
        $deviceErrorVersionByDevice = $consoleDeviceIds->isEmpty()
            ? collect()
            : DeviceError::query()
                ->whereIn(\DB::raw('UPPER(device_id)'), $consoleDeviceIds->all())
                ->whereNotNull('app_version')
                ->whereRaw("TRIM(app_version) <> ''")
                ->orderByDesc('created_at')
                ->get(['device_id', 'app_version'])
                ->groupBy(fn ($error) => strtoupper(trim((string) $error->device_id)))
                ->map(fn ($rows) => trim((string) ($rows->first()->app_version ?? '')));
        $users->getCollection()->transform(function (User $user) use ($premiumMinimum, $referralPremiumSales) {
            $user->admin_access = $user->premiumAccessSnapshot($premiumMinimum, 12, $referralPremiumSales);

            $primaryDeviceId = trim((string) ($user->primary_console_device_id ?? ''));
            $stateDeviceId = trim((string) ($user->last_console_state_device_id ?? ''));
            $user->admin_device_id = $primaryDeviceId !== '' ? $primaryDeviceId : ($stateDeviceId !== '' ? $stateDeviceId : null);

            return $user;
        });
        $users->getCollection()->transform(function (User $user) use ($consoleStateMap, $iconDefaults, $colorProfiles, $deviceErrorVersionByDevice) {
            $user->setRelation('consoles', ($user->consoles ?? collect())->map(function ($console) use ($consoleStateMap, $iconDefaults, $colorProfiles, $deviceErrorVersionByDevice) {
                $deviceKey = strtoupper(trim((string) ($console->device_id ?? '')));
                $state = $deviceKey !== '' ? $consoleStateMap->get($deviceKey) : null;
                $console->telemetry_last_seen_at = $state?->last_seen_at;
                $console->telemetry_report_at = $state?->report_at;
                $meta = is_array($state?->system_metadata) ? $state->system_metadata : [];
                $versions = is_array($state?->software_versions) ? $state->software_versions : [];
                $storageStats = is_array($state?->storage_stats) ? $state->storage_stats : [];
                $installedGames = is_array($state?->installed_games) ? $state->installed_games : [];
                $installedSaves = is_array($state?->installed_saves) ? $state->installed_saves : [];
                $accounts = is_array($state?->accounts) ? $state->accounts : [];

                $switchModel = trim((string) ($console->switch_model ?? ''));
                $leftColor = trim((string) ($console->joycon_left_color ?? ''));
                $rightColor = trim((string) ($console->joycon_right_color ?? ''));

                if ($switchModel === '') {
                    $switchModel = !empty($console->is_switch_lite) ? 'Lite' : (!empty($console->is_switch_oled) ? 'OLED' : 'Padrão');
                }

                if ($leftColor === '' && $switchModel === 'Lite') {
                    $leftColor = 'Gray';
                }
                if ($rightColor === '' && $switchModel === 'Lite') {
                    $rightColor = $leftColor !== '' ? $leftColor : 'Gray';
                }

                $leftProfile = $colorProfiles[$leftColor] ?? $colorProfiles['Neon Blue'];
                $rightProfile = $colorProfiles[$rightColor] ?? $colorProfiles['Neon Red'];
                $shellProfile = $switchModel === 'Lite'
                    ? ($colorProfiles[$leftColor] ?? $colorProfiles['Gray'])
                    : ['main' => $iconDefaults['hmsMain'], 'sub' => $iconDefaults['hmsSub']];

                $productCode = trim((string) ($meta['product_code'] ?? ''));
                if ($productCode === '') {
                    $productCode = $switchModel === 'Lite' ? 'HDH' : ($switchModel === 'OLED' ? 'HEG' : 'HAC');
                }

                $params = array_merge($iconDefaults, [
                    'pc' => $productCode,
                    'hmsMain' => $shellProfile['main'],
                    'hmsSub' => $shellProfile['sub'],
                    'lcMain' => $leftProfile['main'],
                    'lcSub' => $leftProfile['sub'],
                    'rcMain' => $rightProfile['main'],
                    'rcSub' => $rightProfile['sub'],
                ]);

                $versionApp = trim((string) ($versions['app'] ?? ($meta['versions']['app'] ?? '')));
                if ($versionApp === '' && $deviceKey !== '') {
                    $versionApp = trim((string) ($deviceErrorVersionByDevice->get($deviceKey) ?? ''));
                }

                $storageEntries = collect($storageStats)
                    ->filter(function ($entry) {
                        return is_array($entry)
                            && (
                                isset($entry['used_bytes'])
                                || isset($entry['free_bytes'])
                                || isset($entry['available_bytes'])
                                || isset($entry['total_bytes'])
                            );
                    })
                    ->map(function (array $entry) {
                        $usedBytes = isset($entry['used_bytes']) ? (int) $entry['used_bytes'] : null;
                        $freeBytes = isset($entry['free_bytes']) ? (int) $entry['free_bytes'] : (isset($entry['available_bytes']) ? (int) $entry['available_bytes'] : null);
                        $totalBytes = isset($entry['total_bytes']) ? (int) $entry['total_bytes'] : null;
                        $progress = null;
                        if (($totalBytes ?? 0) > 0) {
                            if (($usedBytes ?? -1) >= 0) {
                                $progress = (int) max(0, min(100, round(($usedBytes / $totalBytes) * 100)));
                            } elseif (($freeBytes ?? -1) >= 0) {
                                $progress = (int) max(0, min(100, round((($totalBytes - $freeBytes) / $totalBytes) * 100)));
                            }
                        }

                        return [
                            'mount' => isset($entry['mount']) ? (string) $entry['mount'] : '',
                            'used_bytes' => $usedBytes,
                            'free_bytes' => $freeBytes,
                            'total_bytes' => $totalBytes,
                            'progress' => $progress,
                        ];
                    })
                    ->take(2)
                    ->values()
                    ->all();

                $accountsPreview = collect($accounts)
                    ->filter(fn ($item) => is_array($item))
                    ->map(function (array $account) {
                        $name = trim((string) ($account['nickname'] ?? ''));
                        $uid = trim((string) ($account['account_uid'] ?? ''));
                        $avatarRaw = trim((string) ($account['profile_image_jpeg_b64'] ?? ''));
                        $avatar = null;
                        if ($avatarRaw !== '') {
                            $avatar = str_starts_with($avatarRaw, 'data:')
                                ? $avatarRaw
                                : 'data:image/jpeg;base64,' . $avatarRaw;
                        }

                        return [
                            'name' => $name !== '' ? $name : ($uid !== '' ? Str::upper(Str::limit($uid, 10, '...')) : __('Perfil')),
                            'avatar' => $avatar,
                        ];
                    })
                    ->take(3)
                    ->values()
                    ->all();

                $console->telemetry_games_count = (int) ($meta['installed_games_count'] ?? count($installedGames));
                $console->telemetry_saves_count = (int) ($meta['installed_saves_count'] ?? count($installedSaves));
                $console->telemetry_accounts_count = (int) ($meta['accounts_count'] ?? count($accounts));
                $console->telemetry_version_app = $versionApp;
                $console->telemetry_version_hos = trim((string) ($versions['hos'] ?? ($meta['versions']['hos'] ?? ($meta['hos_version'] ?? ''))));
                $console->telemetry_version_firmware = trim((string) ($versions['firmware'] ?? ($meta['versions']['firmware'] ?? ($meta['firmware_title'] ?? ''))));
                $console->telemetry_version_cfw = trim((string) ($versions['cfw'] ?? ($meta['versions']['cfw'] ?? ($meta['cfw'] ?? ''))));
                $console->telemetry_version_cfw_build = trim((string) ($versions['cfw_version'] ?? ($meta['versions']['cfw_version'] ?? ($meta['cfw_version'] ?? ''))));
                $console->telemetry_accounts_preview = $accountsPreview;
                $console->telemetry_storage_entries = $storageEntries;
                $console->telemetry_sysmodule_expected = isset($versions['sysmodule_expected']) ? (int) $versions['sysmodule_expected'] : null;
                $console->telemetry_sysmodule_active = isset($versions['sysmodule_active']) ? (bool) $versions['sysmodule_active'] : null;
                $console->telemetry_sysmodule_progress = isset($versions['sysmodule_progress']) ? (float) $versions['sysmodule_progress'] : null;

                $console->dashboard_icon = 'https://wb.lp1.chameleon.srv.nintendo.net/img?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);

                return $console;
            }));

            return $user;
        });

        $summaryRow = $summaryQuery
            ->selectRaw('COUNT(*) as total_users')
            ->selectRaw("SUM(CASE WHEN {$superAdminExpr} THEN 1 ELSE 0 END) as super_admin_count")
            ->selectRaw("SUM(CASE WHEN {$manualLifetimeExpr} THEN 1 ELSE 0 END) as premium_vitalicio_count")
            ->selectRaw("SUM(CASE WHEN {$manualTemporaryExpr} THEN 1 ELSE 0 END) as premium_temporario_count")
            ->selectRaw("SUM(CASE WHEN {$subscriptionExpr} THEN 1 ELSE 0 END) as premium_assinatura_count")
            ->selectRaw("SUM(CASE WHEN {$activeCreditExpr} THEN 1 ELSE 0 END) as premium_bonus_count")
            ->selectRaw("SUM(CASE WHEN {$referralEligibleExpr} THEN 1 ELSE 0 END) as premium_indicacao_count", [$referralPremiumSales])
            ->selectRaw("SUM(CASE WHEN {$supportEligibleExpr} THEN 1 ELSE 0 END) as premium_apoio_count", [$premiumSince, $premiumMinimum])
            ->selectRaw("SUM(CASE WHEN NOT {$premiumEligibleExpr} THEN 1 ELSE 0 END) as padrao_count", [$premiumSince, $premiumMinimum, $referralPremiumSales])
            ->first();

        $accessSummary = [
            ['key' => 'total', 'label' => 'Total', 'count' => (int) ($summaryRow->total_users ?? 0), 'badge_class' => 'bg-dark'],
            ['key' => 'padrao', 'label' => 'Padrão', 'count' => (int) ($summaryRow->padrao_count ?? 0), 'badge_class' => 'bg-secondary'],
            ['key' => 'premium_temporario', 'label' => 'Temporário', 'count' => (int) ($summaryRow->premium_temporario_count ?? 0), 'badge_class' => 'bg-warning text-dark'],
            ['key' => 'premium_vitalicio', 'label' => 'Vitalício', 'count' => (int) ($summaryRow->premium_vitalicio_count ?? 0), 'badge_class' => 'bg-warning text-dark'],
            ['key' => 'premium_assinatura', 'label' => 'Assinatura', 'count' => (int) ($summaryRow->premium_assinatura_count ?? 0), 'badge_class' => 'bg-success'],
            ['key' => 'premium_indicacao', 'label' => 'Indicação', 'count' => (int) ($summaryRow->premium_indicacao_count ?? 0), 'badge_class' => 'bg-info text-dark'],
            ['key' => 'premium_apoio', 'label' => 'Apoio', 'count' => (int) ($summaryRow->premium_apoio_count ?? 0), 'badge_class' => 'bg-success'],
            ['key' => 'premium_bonus', 'label' => 'Bônus', 'count' => (int) ($summaryRow->premium_bonus_count ?? 0), 'badge_class' => 'bg-primary'],
            ['key' => 'super_admin', 'label' => 'Super Admin', 'count' => (int) ($summaryRow->super_admin_count ?? 0), 'badge_class' => 'bg-danger'],
        ];

        $accessOptions = [
            '' => 'Todos os acessos',
            'padrao' => 'Somente padrão',
            'premium_temporario' => 'Premium temporário',
            'premium_vitalicio' => 'Premium vitalício',
            'premium_assinatura' => 'Premium assinatura',
            'premium_indicacao' => 'Premium por indicação',
            'premium_apoio' => 'Premium por apoio',
            'premium_bonus' => 'Premium bônus',
            'super_admin' => 'Super Admin',
        ];

        return view('admin.users.index', compact('users', 'sort', 'direction', 'accessFilter', 'accessOptions', 'accessSummary'));
    }

    public function gamesManage(Request $request)
    {
        // Painel de trabalho facetado: busca universal + filtros por sinais REAIS de
        // saúde (não mais 'status', coluna morta). withCount evita N+1 nos chips.
        $query = Game::query()
            ->with(['user:id,name,email'])
            ->withCount(['updates', 'dlcs', 'libraryUsers']);

        // Busca universal: título, titleid parcial (hex), filename ou nsuid.
        $search = trim((string) $request->get('search', $request->get('q', '')));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('titleid', 'like', "%{$search}%")
                    ->orWhere('filename', 'like', "%{$search}%")
                    ->orWhere('eshop_nsuid', 'like', "%{$search}%");
            });
        }

        // Escopo de console (Switch vs retro-tudo).
        $console = trim((string) $request->get('console', ''));
        if ($console === 'Switch') {
            $query->where('console', 'Switch');
        } elseif ($console === 'retro') {
            $query->where('console', '!=', 'Switch');
        }

        // is_active = portão REAL de visibilidade (substitui filtro por status).
        $active = $request->get('active', '');
        if ($active === '1' || $active === '0') {
            $query->where('is_active', (int) $active);
        }

        // Chunk: convertido (v3), faltante (chunkável) ou grande-demais (N/A por tamanho).
        // "Faltante" NÃO inclui os grandes-demais: fonte acima do teto de staging não é
        // chunkável, é sucesso/N-A — não uma lacuna.
        $chunkMaxBytes = (int) config('catalog.chunkable_max_bytes', 0);
        $chunk = trim((string) $request->get('chunk', ''));
        if ($chunk === 'missing') {
            $query->whereNull('chunked_at');
            if ($chunkMaxBytes > 0) {
                $query->where(function ($q) use ($chunkMaxBytes) {
                    $q->whereNull('fileSize')
                        ->orWhereRaw('CAST(fileSize AS UNSIGNED) <= ?', [$chunkMaxBytes]);
                });
            }
        } elseif ($chunk === 'done') {
            $query->whereNotNull('chunked_at');
        } elseif ($chunk === 'toobig') {
            $query->whereNull('chunked_at');
            $query->whereRaw($chunkMaxBytes > 0 ? 'CAST(fileSize AS UNSIGNED) > ?' : '1 = 0', $chunkMaxBytes > 0 ? [$chunkMaxBytes] : []);
        }

        // Faixa etária ausente (sinal de curadoria Switch).
        $rating = trim((string) $request->get('rating', ''));
        if ($rating === 'missing') {
            $query->whereNull('age_rating');
        }

        // Provider de storage.
        $provider = trim((string) $request->get('provider', ''));
        if ($provider !== '') {
            $query->where('storage_provider', $provider);
        }

        // Marcado para reparo (chunk map / fonte quebrada).
        if ($request->get('repair', '') === '1') {
            $query->whereNotNull('needs_repair_at');
        }

        // Sem update / sem DLC (via subquery, sem N+1).
        $has = trim((string) $request->get('has', ''));
        if ($has === 'no_update') {
            $query->doesntHave('updates');
        } elseif ($has === 'no_dlc') {
            $query->doesntHave('dlcs');
        }

        $games = $query
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.games.manage', [
            'games' => $games,
            'chunkMaxBytes' => $chunkMaxBytes,
            'filters' => [
                'search'   => $search,
                'console'  => $console,
                'active'   => (string) $active,
                'chunk'    => $chunk,
                'rating'   => $rating,
                'provider' => $provider,
                'repair'   => (string) $request->get('repair', ''),
                'has'      => $has,
            ],
        ]);
    }

    /**
     * LACUNA-A: portão real de visibilidade do catálogo. is_active 0/1 — o único
     * switch reversível que esconde/mostra um jogo (status é imutável). Invalida o
     * cache do catálogo (o observer saved() do Game já faz bump()).
     */
    public function toggleGameActive(Request $request, int $game)
    {
        $model = Game::query()->findOrFail($game);
        $target = $request->has('active')
            ? (int) $request->boolean('active')
            : (int) !$model->is_active;
        $model->is_active = $target;
        $model->save();

        $label = $target ? __('ativado') : __('desativado');
        return back()->with('success', __('Jogo :label.', ['label' => $label]));
    }

    /**
     * LACUNA-D: editor de metadado textual do Game a nível de CATÁLOGO (título /
     * faixa etária). Antes só existia o editor user-scoped. Invalida CatalogCacheVersion
     * via observer saved().
     */
    public function updateGameMetadata(Request $request, int $gameId)
    {
        $model = Game::query()->findOrFail($gameId);
        $data = $request->validate([
            'title'      => ['nullable', 'string', 'max:255'],
            'age_rating' => ['nullable', 'string', 'max:16'],
        ]);

        if ($request->has('title')) {
            $model->title = trim((string) $data['title']) ?: $model->title;
        }
        if ($request->has('age_rating')) {
            $model->age_rating = ($data['age_rating'] ?? '') !== '' ? $data['age_rating'] : null;
        }
        $model->save();

        return back()->with('success', __('Metadados atualizados.'));
    }

    /**
     * LACUNA-C: ponte web-admin para (re)chunkar v3 um jogo sem expor o
     * X-Pipeline-Secret. Dispara ChunkGameV3Job no worker 'low' usando a chave B2
     * de origem já persistida em Game::url (games/<tid>/base/<tid>.nsp). Idempotente:
     * o job pula se o manifest já existe (serve o caso 'chunk faltante').
     */
    public function rechunkGame(Request $request, int $game)
    {
        $model = Game::query()->findOrFail($game);
        $b2Path = ltrim((string) $model->url, '/');

        if ($b2Path === '' || !str_ends_with(strtolower($b2Path), '.nsp')) {
            return back()->with('error', __('Fonte B2 do jogo indisponível para chunkar.'));
        }

        $manifestKey = preg_replace('#/[^/]+\.nsp$#i', '/manifest.json', $b2Path);
        \App\Jobs\ChunkGameV3Job::dispatch(
            (string) $model->titleid,
            'base',
            $b2Path,
            (string) $manifestKey
        );

        return back()->with('success', __('Chunk v3 enfileirado (worker low).'));
    }

    /**
     * LACUNA-B: bulk-actions com seleção (linhas OU todos-do-filtro). Espelha o
     * padrão admin.torrents.bulk (action + ids[] <=500). Ações idempotentes.
     */
    public function bulkGames(Request $request)
    {
        // curate-age fica de fora: o comando nps:curate-age-rating não aceita
        // escopo por titleid (roda catálogo-inteiro) — não dá pra scopar por seleção
        // sem inventar opção. Fica como próximo passo (dar --titleid ao comando).
        $data = $request->validate([
            'action' => ['required', 'string', 'in:activate,deactivate,chunk,cache-images'],
            'ids'    => ['required', 'array', 'min:1', 'max:500'],
            'ids.*'  => ['integer'],
        ]);

        $action = $data['action'];
        $ids = array_slice(array_map('intval', $data['ids']), 0, 500);
        $games = Game::query()->whereIn('id', $ids)->get();
        $n = $games->count();

        foreach ($games as $g) {
            switch ($action) {
                case 'activate':
                case 'deactivate':
                    $g->is_active = $action === 'activate' ? 1 : 0;
                    $g->save();
                    break;
                case 'chunk':
                    $b2Path = ltrim((string) $g->url, '/');
                    if ($b2Path !== '' && str_ends_with(strtolower($b2Path), '.nsp')) {
                        $manifestKey = preg_replace('#/[^/]+\.nsp$#i', '/manifest.json', $b2Path);
                        \App\Jobs\ChunkGameV3Job::dispatch((string) $g->titleid, 'base', $b2Path, (string) $manifestKey);
                    }
                    break;
                case 'cache-images':
                    // Enfileira o comando de cache de imagens escopado ao titleid.
                    if ($g->titleid) {
                        \Illuminate\Support\Facades\Artisan::queue('assets:sync-complete', [
                            '--games-only' => true,
                            '--titleid' => [$g->titleid],
                        ])->onQueue('low');
                    }
                    break;
            }
        }

        // Ações que mudam o catálogo devem invalidar o cache imediatamente.
        \App\Services\Catalog\CatalogCacheVersion::bump();

        return back()->with('success', __(':n itens processados (:action).', ['n' => $n, 'action' => $action]));
    }

    public function verifyGameProvider(Request $request, int $gameId)
    {
        $game = Game::with('user')->findOrFail($gameId);
        $provider = strtolower((string)($game->storage_provider ?? 'google'));

        try {
            [$exists, $detail] = $this->performProviderVerification($provider, $game);
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->with('error', "Falha na verificação manual: {$e->getMessage()}");
        }

        $statusText = $exists ? 'ARQUIVO ENCONTRADO' : 'ARQUIVO NÃO ENCONTRADO';
        return redirect()
            ->back()
            ->with('info', "Verificação manual [{$provider}] #{$game->id}: {$statusText}. {$detail}");
    }

    public function phantomUsers(Request $request)
    {
        $days = (int)config('phantom-users.inactive_days', 180);
        $threshold = now()->subDays($days);

        $users = User::query()
            ->withCount(['games', 'consoles', 'saves'])
            ->phantomCandidates($threshold)
            ->orderByRaw('COALESCE(last_login_at, created_at) ASC')
            ->paginate(25)
            ->withQueryString();

        return view('admin.users.phantoms', [
            'users' => $users,
            'inactiveDays' => $days,
            'threshold' => $threshold,
        ]);
    }

    public function userShow($id, ?string $section = null)
    {
        $viewer = request()->user();
        $previewLimit = 100;
        $activeCreditExpr = "EXISTS(
                SELECT 1
                FROM bandwidth_credits bc
                WHERE bc.user_id = users.id
                  AND bc.remaining_bytes > 0
                  AND (bc.expires_at IS NULL OR bc.expires_at > NOW())
            )";
        $referralSalesExpr = "COALESCE((
                SELECT COUNT(*)
                FROM donations rd
                WHERE rd.referral_user_id = users.id
                  AND rd.status = 'approved'
                  AND rd.paid_at IS NOT NULL
            ), 0)";
        $latestConsoleDeviceIdExpr = DeviceCode::query()
            ->select('device_id')
            ->whereColumn('user_id', 'users.id')
            ->whereNotNull('device_id')
            ->whereRaw("TRIM(device_id) <> ''")
            ->orderByDesc('id')
            ->limit(1);
        $latestConsoleStateDeviceIdExpr = ConsoleState::query()
            ->select('device_id')
            ->whereColumn('user_id', 'users.id')
            ->whereNotNull('device_id')
            ->whereRaw("TRIM(device_id) <> ''")
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->limit(1);
        $visibleSections = $this->userAdminSectionsForViewer($viewer);
        $activeSection = in_array((string) $section, $visibleSections, true)
            ? (string) $section
            : ($visibleSections[0] ?? 'account');

        $canFinanceView = AdminGovernance::canAccessDomain($viewer, 'finance');

        $relations = [
            'primaryBadge',
        ];

        if ($activeSection === 'games' || $activeSection === 'shares') {
            $relations['games'] = fn($q) => $q
                ->select(['id', 'user_id', 'title', 'titleid', 'console', 'status', 'filename', 'storage_provider'])
                ->orderByDesc('id')
                ->limit($previewLimit);
        }

        if ($activeSection === 'consoles') {
            $relations['consoles'] = fn($q) => $q
                ->select(['id', 'user_id', 'device_id', 'user_code', 'serial', 'console_name', 'switch_model', 'joycon_left_color', 'joycon_right_color', 'status', 'created_at'])
                ->orderByDesc('id')
                ->limit($previewLimit);
        }

        if ($activeSection === 'saves') {
            $relations['saves'] = fn($q) => $q
                ->select(['id', 'user_id', 'game_name', 'title_id', 'device_id', 'created_at', 'size_bytes', 'storage_provider', 'slot_name', 'progress_percent', 'path', 'gdrive_file_id'])
                ->orderByDesc('created_at')
                ->limit($previewLimit);
        }

        if ($activeSection === 'folders') {
            $relations['gameFolders'] = fn($q) => $q
                ->select(['id', 'user_id', 'name', 'driveid', 'folderid', 'description'])
                ->orderByDesc('id')
                ->limit($previewLimit);
        }

        if ($canFinanceView) {
            $relations['donations'] = fn($q) => $q
                ->orderByDesc('paid_at')
                ->orderByDesc('id')
                ->limit($previewLimit);
        }

        if ($activeSection === 'shares') {
            $relations['shares'] = fn($q) => $q
                ->with(['game:id,title,titleid,type,storage_provider'])
                ->withCount('accesses')
                ->orderByDesc('id')
                ->limit($previewLimit);
        }

        if ($activeSection === 'badges') {
            $relations['badges'] = fn($q) => $q->orderByDesc('priority');
        }

        $user = User::query()
            ->select('users.*')
            ->selectRaw("{$referralSalesExpr} as referral_premium_sales_count")
            ->selectRaw("{$activeCreditExpr} as has_active_credit")
            ->selectSub($latestConsoleDeviceIdExpr, 'primary_console_device_id')
            ->selectSub($latestConsoleStateDeviceIdExpr, 'last_console_state_device_id')
            ->withCount(['games', 'consoles', 'saves', 'gameFolders', 'shares', 'badges', 'donations'])
            ->with($relations)
            ->findOrFail($id);

        $allBadges = $activeSection === 'badges'
            ? Badge::query()->orderByDesc('priority')->get()
            : collect();

        $emailMatchedDonations = collect();
        if (!empty($user->email)) {
            $emailMatchedDonations = Donation::query()
                ->whereNull('user_id')
                ->where('payer_email', $user->email)
                ->orderByDesc('paid_at')
                ->orderByDesc('id')
                ->limit($previewLimit)
                ->get();
        }
        $donationsForAnalysis = collect($user->donations ?? [])
            ->concat($emailMatchedDonations)
            ->unique('id')
            ->sortByDesc(function ($d) {
                return optional($d->paid_at)->timestamp ?? optional($d->created_at)->timestamp ?? 0;
            })
            ->values();

        $paidDonationStatuses = ['approved', 'paid'];
        $donationStats = [
            'total' => (float)$donationsForAnalysis->whereIn('status', $paidDonationStatuses)->sum('amount'),
            'count' => (int)$donationsForAnalysis->whereIn('status', $paidDonationStatuses)->count(),
            'last_paid_at' => $donationsForAnalysis
                ->whereIn('status', $paidDonationStatuses)
                ->filter(fn($d) => !empty($d->paid_at))
                ->sortByDesc(fn($d) => $d->paid_at)
                ->first()?->paid_at,
        ];

        $consoleSaveStats = Save::query()
            ->selectRaw('UPPER(device_id) as device_key, COUNT(*) as saves_count, MAX(created_at) as last_save_at')
            ->where('user_id', $user->id)
            ->whereNotNull('device_id')
            ->whereRaw("TRIM(device_id) <> ''")
            ->groupBy('device_key')
            ->get()
            ->keyBy('device_key');

        $consoleStatesByDevice = collect();
        $deviceErrorVersionByDevice = collect();
        if ($activeSection === 'consoles') {
            $deviceIds = $user->consoles
                ->pluck('device_id')
                ->filter(fn($deviceId) => trim((string) $deviceId) !== '')
                ->map(fn($deviceId) => strtoupper(trim((string) $deviceId)))
                ->unique()
                ->values();

            if ($deviceIds->isNotEmpty()) {
                $consoleStatesByDevice = ConsoleState::query()
                    ->whereIn(\DB::raw('UPPER(device_id)'), $deviceIds->all())
                    ->get(['device_id', 'controller_colors', 'system_metadata', 'software_versions', 'storage_stats', 'accounts', 'installed_games', 'installed_saves', 'last_seen_at', 'report_at'])
                    ->mapWithKeys(function ($state) {
                        return [
                            strtoupper(trim((string) $state->device_id)) => [
                                'device_id' => $state->device_id,
                                'controller_colors' => is_array($state->controller_colors) ? $state->controller_colors : [],
                                'system_metadata' => is_array($state->system_metadata) ? $state->system_metadata : [],
                                'software_versions' => is_array($state->software_versions) ? $state->software_versions : [],
                                'storage_stats' => is_array($state->storage_stats) ? $state->storage_stats : [],
                                'accounts' => is_array($state->accounts) ? $state->accounts : [],
                                'installed_games' => is_array($state->installed_games) ? $state->installed_games : [],
                                'installed_saves' => is_array($state->installed_saves) ? $state->installed_saves : [],
                                'last_seen_at' => optional($state->last_seen_at)?->toIso8601String(),
                                'report_at' => optional($state->report_at)?->toIso8601String(),
                            ],
                        ];
                    });

                $deviceErrorVersionByDevice = DeviceError::query()
                    ->whereIn(\DB::raw('UPPER(device_id)'), $deviceIds->all())
                    ->whereNotNull('app_version')
                    ->whereRaw("TRIM(app_version) <> ''")
                    ->orderByDesc('created_at')
                    ->get(['device_id', 'app_version'])
                    ->groupBy(fn ($error) => strtoupper(trim((string) $error->device_id)))
                    ->map(fn ($rows) => trim((string) ($rows->first()->app_version ?? '')));
            }

            $iconDefaults = [
                'pc' => 'HAC',
                'hmsDisplay' => '555555',
                'hmsMain' => '323232',
                'hmsSub' => 'ffffff',
                'hmsBezel' => '000000',
                'lcMain' => '0ab9e6',
                'lcSub' => '001e1e',
                'rcMain' => 'ff3c28',
                'rcSub' => '1e0a0a',
                'size' => 'm',
            ];
            $colorProfiles = [
                'Gray' => ['main' => '7c818e', 'sub' => '323844'],
                'Neon Blue' => ['main' => '00bde3', 'sub' => '1d3557'],
                'Blue' => ['main' => '4655f5', 'sub' => '19224f'],
                'Neon Red' => ['main' => 'ff4554', 'sub' => '5a0f1f'],
                'Neon Pink' => ['main' => 'ff5ab9', 'sub' => '5a1b43'],
                'Neon Green' => ['main' => '1edc7f', 'sub' => '0f4a33'],
                'Neon Yellow' => ['main' => 'e8e33f', 'sub' => '5a520f'],
                'Neon Orange' => ['main' => 'ff8c32', 'sub' => '5f2f0b'],
                'Neon Purple' => ['main' => 'b04bff', 'sub' => '3a1760'],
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

            $user->setRelation('consoles', $user->consoles->map(function ($console) use ($consoleStatesByDevice, $iconDefaults, $colorProfiles, $deviceErrorVersionByDevice) {
                $consoleKey = strtoupper(trim((string) $console->device_id));
                $consoleState = $consoleKey !== '' ? ($consoleStatesByDevice[$consoleKey] ?? null) : null;
                $systemMeta = is_array($consoleState['system_metadata'] ?? null) ? $consoleState['system_metadata'] : [];
                $versions = is_array($consoleState['software_versions'] ?? null) ? $consoleState['software_versions'] : [];
                $storageStats = is_array($consoleState['storage_stats'] ?? null) ? $consoleState['storage_stats'] : [];
                $accounts = is_array($consoleState['accounts'] ?? null) ? $consoleState['accounts'] : [];
                $installedSaves = is_array($consoleState['installed_saves'] ?? null) ? $consoleState['installed_saves'] : [];
                $installedGames = is_array($consoleState['installed_games'] ?? null) ? $consoleState['installed_games'] : [];

                $consoleName = trim((string) ($systemMeta['console_name'] ?? $console->console_name ?? ''));
                $switchModel = trim((string) ($console->switch_model ?? ''));
                $leftColor = trim((string) ($console->joycon_left_color ?? ''));
                $rightColor = trim((string) ($console->joycon_right_color ?? ''));

                if ($switchModel === '') {
                    $switchModel = !empty($console->is_switch_lite) ? 'Lite' : (!empty($console->is_switch_oled) ? 'OLED' : 'Padrão');
                }
                if ($leftColor === '' && $switchModel === 'Lite') {
                    $leftColor = 'Gray';
                }
                if ($rightColor === '' && $switchModel === 'Lite') {
                    $rightColor = $leftColor !== '' ? $leftColor : 'Gray';
                }

                $leftProfile = $colorProfiles[$leftColor] ?? $colorProfiles['Neon Blue'];
                $rightProfile = $colorProfiles[$rightColor] ?? $colorProfiles['Neon Red'];
                $shellProfile = $switchModel === 'Lite'
                    ? ($colorProfiles[$leftColor] ?? $colorProfiles['Gray'])
                    : ['main' => $iconDefaults['hmsMain'], 'sub' => $iconDefaults['hmsSub']];
                $productCode = trim((string) ($systemMeta['product_code'] ?? ''));
                if ($productCode === '') {
                    $productCode = $switchModel === 'Lite' ? 'HDH' : ($switchModel === 'OLED' ? 'HEG' : 'HAC');
                }

                $params = array_merge($iconDefaults, [
                    'pc' => $productCode,
                    'hmsMain' => $shellProfile['main'],
                    'hmsSub' => $shellProfile['sub'],
                    'lcMain' => $leftProfile['main'],
                    'lcSub' => $leftProfile['sub'],
                    'rcMain' => $rightProfile['main'],
                    'rcSub' => $rightProfile['sub'],
                ]);

                $storageEntries = collect($storageStats)
                    ->filter(function ($entry) {
                        return is_array($entry)
                            && (
                                isset($entry['used_bytes'])
                                || isset($entry['free_bytes'])
                                || isset($entry['available_bytes'])
                                || isset($entry['total_bytes'])
                            );
                    })
                    ->map(function (array $entry) {
                        $usedBytes = isset($entry['used_bytes']) ? (int) $entry['used_bytes'] : null;
                        $freeBytes = isset($entry['free_bytes']) ? (int) $entry['free_bytes'] : (isset($entry['available_bytes']) ? (int) $entry['available_bytes'] : null);
                        $totalBytes = isset($entry['total_bytes']) ? (int) $entry['total_bytes'] : null;
                        $progress = null;
                        if (($totalBytes ?? 0) > 0) {
                            if (($usedBytes ?? -1) >= 0) {
                                $progress = (int) max(0, min(100, round(($usedBytes / $totalBytes) * 100)));
                            } elseif (($freeBytes ?? -1) >= 0) {
                                $progress = (int) max(0, min(100, round((($totalBytes - $freeBytes) / $totalBytes) * 100)));
                            }
                        }

                        return [
                            'mount' => isset($entry['mount']) ? (string) $entry['mount'] : '',
                            'used_bytes' => $usedBytes,
                            'free_bytes' => $freeBytes,
                            'total_bytes' => $totalBytes,
                            'progress' => $progress,
                        ];
                    })
                    ->values()
                    ->all();

                $accountsCount = (int) ($systemMeta['accounts_count'] ?? count($accounts));
                $savesCount = (int) ($systemMeta['installed_saves_count'] ?? count($installedSaves));
                $gamesCount = (int) ($systemMeta['installed_games_count'] ?? count($installedGames));
                $versionApp = trim((string) ($versions['app'] ?? ($systemMeta['versions']['app'] ?? '')));
                if ($versionApp === '' && $consoleKey !== '') {
                    $versionApp = trim((string) ($deviceErrorVersionByDevice->get($consoleKey) ?? ''));
                }
                $versionHos = trim((string) ($versions['hos'] ?? ($systemMeta['versions']['hos'] ?? ($systemMeta['hos_version'] ?? ''))));
                $versionFirmware = trim((string) ($versions['firmware'] ?? ($systemMeta['versions']['firmware'] ?? ($systemMeta['firmware_title'] ?? ''))));
                $versionCfw = trim((string) ($versions['cfw'] ?? ($systemMeta['versions']['cfw'] ?? ($systemMeta['cfw'] ?? ''))));
                $versionCfwBuild = trim((string) ($versions['cfw_version'] ?? ($systemMeta['versions']['cfw_version'] ?? ($systemMeta['cfw_version'] ?? ''))));
                $sysmoduleExpected = isset($versions['sysmodule_expected']) ? (int) $versions['sysmodule_expected'] : null;
                $sysmoduleActive = isset($versions['sysmodule_active']) ? (bool) $versions['sysmodule_active'] : null;
                $sysmoduleProgress = isset($versions['sysmodule_progress']) ? (float) $versions['sysmodule_progress'] : null;
                $accountsPreview = collect($accounts)
                    ->filter(fn ($item) => is_array($item))
                    ->map(function (array $account) {
                        $name = trim((string) ($account['nickname'] ?? ''));
                        $uid = trim((string) ($account['account_uid'] ?? ''));
                        $avatarRaw = trim((string) ($account['profile_image_jpeg_b64'] ?? ''));
                        $avatar = null;
                        if ($avatarRaw !== '') {
                            $avatar = str_starts_with($avatarRaw, 'data:')
                                ? $avatarRaw
                                : 'data:image/jpeg;base64,' . $avatarRaw;
                        }

                        return [
                            'name' => $name !== '' ? $name : ($uid !== '' ? Str::upper(Str::limit($uid, 10, '...')) : __('Perfil')),
                            'avatar' => $avatar,
                        ];
                    })
                    ->take(3)
                    ->values()
                    ->all();

                $console->dashboard_name = $consoleName !== '' ? $consoleName : 'Nintendo Switch';
                $console->dashboard_icon = 'https://wb.lp1.chameleon.srv.nintendo.net/img?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
                $console->telemetry_accounts_count = $accountsCount;
                $console->telemetry_saves_count = $savesCount;
                $console->telemetry_games_count = $gamesCount;
                $console->telemetry_accounts_preview = $accountsPreview;
                $console->telemetry_storage_entries = $storageEntries;
                $console->telemetry_version_app = $versionApp;
                $console->telemetry_version_hos = $versionHos;
                $console->telemetry_version_firmware = $versionFirmware;
                $console->telemetry_version_cfw = $versionCfw;
                $console->telemetry_version_cfw_build = $versionCfwBuild;
                $console->telemetry_sysmodule_expected = $sysmoduleExpected;
                $console->telemetry_sysmodule_active = $sysmoduleActive;
                $console->telemetry_sysmodule_progress = $sysmoduleProgress;
                $console->telemetry_last_seen_at = $consoleState['last_seen_at'] ?? null;
                $console->telemetry_report_at = $consoleState['report_at'] ?? null;

                return $console;
            }));
        }

        $currentWindowKey = now()->format('Y-m');
        $currentUsageWindow = UsageWindow::query()
            ->where('user_id', $user->id)
            ->where('window_key', $currentWindowKey)
            ->first();

        $downloadsMonthQuery = DownloadGrant::query()
            ->where('user_id', $user->id)
            ->where('created_at', '>=', now()->startOfMonth());

        $downloadsTotalQuery = DownloadGrant::query()
            ->where('user_id', $user->id);

        $bandwidthStats = [
            'window_key' => $currentWindowKey,
            'bytes_used' => (int) ($currentUsageWindow->bytes_used ?? 0),
            'bytes_limit' => (int) ($currentUsageWindow->bytes_limit ?? 0),
            'bonus_bytes' => $this->bandwidthQuotaService->activeCreditBytes((int) $user->id),
            'bytes_remaining' => max(0, (int) ($currentUsageWindow->bytes_limit ?? 0) - (int) ($currentUsageWindow->bytes_used ?? 0)),
            'usage_pct' => (float) (
                ((int) ($currentUsageWindow->bytes_limit ?? 0)) > 0
                    ? round((((int) ($currentUsageWindow->bytes_used ?? 0)) / ((int) $currentUsageWindow->bytes_limit)) * 100, 2)
                    : 0
            ),
            'downloads_count_month' => (int) (clone $downloadsMonthQuery)->count(),
            'downloads_count_total' => (int) (clone $downloadsTotalQuery)->count(),
            'downloaded_bytes_month' => (int) (clone $downloadsMonthQuery)->sum('bytes_accounted'),
            'downloaded_bytes_total' => (int) (clone $downloadsTotalQuery)->sum('bytes_accounted'),
            'last_download_at' => (clone $downloadsTotalQuery)->max('created_at'),
            'fair_use' => $this->bandwidthQuotaService->fairUsePolicy(),
        ];
        $bandwidthStats['bytes_total_available'] = (int) $bandwidthStats['bytes_remaining'] + (int) $bandwidthStats['bonus_bytes'];
        $bandwidthStats['quota_debit_by_policy_month'] = $this->bandwidthQuotaService->quotaDebitForDownloadedBytes((int) $bandwidthStats['downloaded_bytes_month']);
        $bandwidthStats['quota_debit_by_policy_total'] = $this->bandwidthQuotaService->quotaDebitForDownloadedBytes((int) $bandwidthStats['downloaded_bytes_total']);

        $premiumSupportTotal12m = (float) Donation::query()
            ->where('user_id', $user->id)
            ->where('status', 'approved')
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', now()->subMonths(12)->startOfDay())
            ->sum('amount');

        $user->support_total_12m = $premiumSupportTotal12m;
        $user->admin_access = $user->premiumAccessSnapshot(49.90, 12, max(1, (int) config('referrals.premium_unlock_sales', 3)));
        $primaryDeviceId = trim((string) ($user->primary_console_device_id ?? ''));
        $stateDeviceId = trim((string) ($user->last_console_state_device_id ?? ''));
        $user->admin_device_id = $primaryDeviceId !== '' ? $primaryDeviceId : ($stateDeviceId !== '' ? $stateDeviceId : null);
        $isPremiumUser = $user->hasReachedAnnualSupport();

        if ($section !== null && $activeSection !== $section) {
            return redirect()->to($this->userAdminUrl($user, $activeSection));
        }

        return view('admin.users.show', compact('user', 'allBadges', 'donationStats', 'consoleSaveStats', 'consoleStatesByDevice', 'donationsForAnalysis', 'bandwidthStats', 'isPremiumUser', 'premiumSupportTotal12m', 'previewLimit', 'activeSection'));
    }

    public function catalogOperations(Request $request)
    {
        $catalogOps = $this->buildCatalogOperationsPayload($request);

        return view('admin.catalog.operations', compact('catalogOps'));
    }

    /**
     * Integridade do catálogo: fontes truncadas/corrompidas, chunk incompleto e
     * temporários vazados nas entradas de conteúdo (torrent, multipart, etc.).
     * ?fresh=1 força re-checagem (senão usa o cache do comando agendado).
     */
    public function cacheGameImagesProgress(Request $request): JsonResponse
    {
        $data = $request->validate([
            'only_missing' => 'nullable|boolean',
            'force' => 'nullable|boolean',
        ]);

        $jobId = (string) Str::uuid();
        $ownerId = (int) optional($request->user())->id;
        $onlyMissing = (bool) ($data['only_missing'] ?? true);
        $force = (bool) ($data['force'] ?? false);

        Cache::put("npshop:job:{$jobId}", [
            'status' => 'queued',
            'started_at' => now()->toIso8601String(),
            'owner_id' => $ownerId > 0 ? $ownerId : null,
            'total' => 0,
            'processed' => 0,
            'ok' => 0,
            'err' => 0,
            'current' => 'Aguardando worker da fila...',
            'logs' => [],
            'errors' => [],
            'operation' => 'cache_game_images',
            'operation_label' => $force ? 'Recache forçado de imagens' : 'Cacheando imagens faltantes',
        ], now()->addHours(6));

        if (config('queue.default') === 'sync') {
            CacheGameImagesProgressJob::dispatchAfterResponse($jobId, $ownerId, $onlyMissing, $force);
        } else {
            CacheGameImagesProgressJob::dispatch($jobId, $ownerId, $onlyMissing, $force);
        }

        return response()->json([
            'message' => $force
                ? 'Recache forçado de imagens iniciado.'
                : 'Cache de imagens faltantes iniciado.',
            'job_id' => $jobId,
        ]);
    }

    public function storeCatalogManualSource(Request $request, NintendoEshopSyncService $eshopSync, SwitchIgdbEnricher $igdb): JsonResponse
    {
        $data = $request->validate([
            'titleid' => ['required', 'string', 'max:32'],
            'source' => ['required', 'string', 'in:eshop,tinfoil,igdb'],
            'value' => ['required', 'string', 'max:2048'],
            'region' => ['nullable', 'string', 'max:10'],
        ]);

        $titleId = nps_normalize_titleid((string) ($data['titleid'] ?? ''));
        if ($titleId === null) {
            return response()->json(['message' => 'TitleID inválido.'], 422);
        }

        $source = strtolower(trim((string) ($data['source'] ?? '')));
        $value = trim((string) ($data['value'] ?? ''));
        $region = strtoupper(trim((string) ($data['region'] ?? 'BR'))) ?: 'BR';

        return match ($source) {
            'eshop' => $this->storeManualEshopSource($titleId, $value, $region, $eshopSync),
            'tinfoil' => $this->dispatchManualTinfoilSource($request, $titleId, $value),
            'igdb' => $this->storeManualIgdbSource($titleId, $value, $igdb),
            default => response()->json(['message' => 'Fonte inválida.'], 422),
        };
    }

    public function uploadCatalogAssets(Request $request): JsonResponse
    {
        $data = $request->validate([
            'titleid' => ['required', 'string', 'max:32'],
            'image_file' => ['nullable', 'file', 'max:10240'],
            'banner_file' => ['nullable', 'file', 'max:15360'],
        ]);

        $titleId = nps_normalize_titleid((string) ($data['titleid'] ?? ''));
        if ($titleId === null) {
            return response()->json(['message' => 'TitleID inválido.'], 422);
        }

        if (!$request->hasFile('image_file') && !$request->hasFile('banner_file')) {
            return response()->json(['message' => 'Envie pelo menos uma imagem ou banner.'], 422);
        }

        $b2 = app(B2StorageProvider::class);
        $updates = [];

        if ($request->hasFile('image_file')) {
            $iconBytes = @file_get_contents($request->file('image_file')->getRealPath());
            if (!is_string($iconBytes) || $iconBytes === '') {
                return response()->json(['message' => 'Falha ao ler a imagem enviada.'], 422);
            }

            $iconJpg = $this->convertToSquareJpeg($iconBytes, 512);
            $icon80 = $this->convertToSquareJpeg($iconBytes, 80);
            if ($iconJpg === null || $icon80 === null) {
                return response()->json(['message' => 'Formato de imagem inválido para ícone.'], 422);
            }

            $iconPath = "site/images/{$titleId}_icon.jpg";
            if (!$b2->uploadString($iconJpg, $iconPath)) {
                return response()->json(['message' => 'Falha ao enviar o ícone para o B2.'], 422);
            }

            $this->storeRomfsIcon80($titleId, $icon80);
            $updates['image'] = $b2->generateCdnUrl($iconPath);
        }

        if ($request->hasFile('banner_file')) {
            $bannerBytes = @file_get_contents($request->file('banner_file')->getRealPath());
            if (!is_string($bannerBytes) || $bannerBytes === '') {
                return response()->json(['message' => 'Falha ao ler o banner enviado.'], 422);
            }

            $bannerJpg = $this->convertToJpeg($bannerBytes);
            if ($bannerJpg === null) {
                return response()->json(['message' => 'Formato de imagem inválido para banner.'], 422);
            }

            $bannerPath = "site/images/{$titleId}.jpg";
            if (!$b2->uploadString($bannerJpg, $bannerPath)) {
                return response()->json(['message' => 'Falha ao enviar o banner para o B2.'], 422);
            }

            $updates['banner'] = $b2->generateCdnUrl($bannerPath);
        }

        if ($updates !== []) {
            $updates['updated_at'] = now();
            DB::table('games')
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
                ->update($updates);
            \App\Services\Catalog\CatalogCacheVersion::bump();
        }

        Cache::forget(self::CATALOG_B2_IMAGE_CACHE_KEY);

        return response()->json([
            'message' => 'Assets enviados e aplicados ao catálogo.',
            'titleid' => $titleId,
            'updated' => array_keys($updates),
        ]);
    }

    private function buildCatalogOperationsPayload(Request $request): array
    {
        $b2ImageCache = $this->buildCatalogB2ImageAssetIndex($request->boolean('refresh_assets'));
        $totalSwitchTitles = $this->countGroupedCatalogRows(
            $this->catalogSwitchTitleRowsQuery()
        );

        $assetRowsQuery = $this->catalogSwitchTitleRowsQuery()
            ->selectRaw("SUM(CASE WHEN TRIM(COALESCE(g.image, '')) <> '' THEN 1 ELSE 0 END) as rows_with_image")
            ->selectRaw("SUM(CASE WHEN TRIM(COALESCE(g.banner, '')) <> '' THEN 1 ELSE 0 END) as rows_with_banner")
            ->havingRaw('rows_with_image = 0 OR rows_with_banner = 0');

        $assetMissingCount = $this->countGroupedCatalogRows(clone $assetRowsQuery);
        $assetRows = $this->mapCatalogGapRows(
            (clone $assetRowsQuery)
                ->orderByRaw('CASE WHEN rows_with_image = 0 AND rows_with_banner = 0 THEN 0 WHEN rows_with_image = 0 THEN 1 ELSE 2 END')
                ->orderBy('title')
                ->limit(self::CATALOG_OPERATIONS_SAMPLE_LIMIT)
                ->get(),
            $b2ImageCache
        );

        $assetMissingTitleIds = (clone $assetRowsQuery)
            ->pluck('titleid')
            ->map(fn ($titleId) => strtoupper(trim((string) $titleId)))
            ->filter()
            ->values();
        $assetB2RecoverableCount = $assetMissingTitleIds
            ->filter(fn (string $titleId) => !empty($b2ImageCache['assets'][$titleId]['icon'] ?? null) || !empty($b2ImageCache['assets'][$titleId]['banner'] ?? null))
            ->count();

        $eshopRowsQuery = $this->catalogEshopMissingRowsQuery();
        $tinfoilRowsQuery = $this->catalogTinfoilMissingRowsQuery();
        $igdbRowsQuery = $this->catalogIgdbMissingRowsQuery();

        $gaps = [
            'assets' => [
                'key' => 'assets',
                'label' => 'Sem imagem/banner',
                'short_label' => 'Assets',
                'missing' => $assetMissingCount,
                'covered' => max(0, $totalSwitchTitles - $assetMissingCount),
                'coverage_pct' => $this->catalogCoveragePercent($totalSwitchTitles, $totalSwitchTitles - $assetMissingCount),
                'severity' => $assetMissingCount > 0 ? 'warning' : 'success',
                'rows' => $assetRows,
                'b2_recoverable' => $assetB2RecoverableCount,
            ],
            'eshop' => [
                'key' => 'eshop',
                'label' => 'Sem dados eShop BR',
                'short_label' => 'eShop',
                'missing' => $this->countGroupedCatalogRows(clone $eshopRowsQuery),
                'covered' => 0,
                'coverage_pct' => 0,
                'severity' => 'info',
                'enabled' => Schema::hasTable('eshop_titles'),
                'rows' => $this->mapCatalogGapRows(
                    (clone $eshopRowsQuery)->orderBy('title')->limit(self::CATALOG_OPERATIONS_SAMPLE_LIMIT)->get(),
                    $b2ImageCache
                ),
            ],
            'tinfoil' => [
                'key' => 'tinfoil',
                'label' => 'Sem dados Tinfoil',
                'short_label' => 'Tinfoil',
                'missing' => $this->countGroupedCatalogRows(clone $tinfoilRowsQuery),
                'covered' => 0,
                'coverage_pct' => 0,
                'severity' => 'danger',
                'enabled' => Schema::hasTable('module_builds'),
                'rows' => $this->mapCatalogGapRows(
                    (clone $tinfoilRowsQuery)->orderBy('title')->limit(self::CATALOG_OPERATIONS_SAMPLE_LIMIT)->get(),
                    $b2ImageCache
                ),
            ],
            'igdb' => [
                'key' => 'igdb',
                'label' => 'Sem dados IGDB',
                'short_label' => 'IGDB',
                'missing' => $this->countGroupedCatalogRows(clone $igdbRowsQuery),
                'covered' => 0,
                'coverage_pct' => 0,
                'severity' => 'primary',
                'enabled' => Schema::hasTable('retro_game_metadata'),
                'rows' => $this->mapCatalogGapRows(
                    (clone $igdbRowsQuery)->orderBy('title')->limit(self::CATALOG_OPERATIONS_SAMPLE_LIMIT)->get(),
                    $b2ImageCache
                ),
            ],
        ];

        foreach (['eshop', 'tinfoil', 'igdb'] as $key) {
            $missing = (int) $gaps[$key]['missing'];
            $covered = max(0, $totalSwitchTitles - $missing);
            $gaps[$key]['covered'] = $covered;
            $gaps[$key]['coverage_pct'] = $this->catalogCoveragePercent($totalSwitchTitles, $covered);
        }

        return [
            'total_switch_titles' => $totalSwitchTitles,
            'generated_at' => now()->toIso8601String(),
            'sample_limit' => self::CATALOG_OPERATIONS_SAMPLE_LIMIT,
            'b2_image_cache' => $b2ImageCache,
            'gaps' => $gaps,
            'sources' => [
                'eshop' => [
                    'last_synced_at' => Schema::hasTable('eshop_titles')
                        ? DB::table('eshop_titles')->max('last_synced_at')
                        : null,
                ],
                'tinfoil' => [
                    'last_synced_at' => Schema::hasTable('module_builds')
                        ? DB::table('module_builds')
                            ->where($this->tinfoilCatalogScope())
                            ->max('updated_at')
                        : null,
                ],
                'igdb' => [
                    'last_synced_at' => Schema::hasTable('retro_game_metadata')
                        ? DB::table('retro_game_metadata')
                            ->whereRaw("LOWER(TRIM(COALESCE(source, ''))) = 'igdb'")
                            ->max('last_synced_at')
                        : null,
                ],
            ],
        ];
    }

    private function storeManualEshopSource(string $titleId, string $url, string $region, NintendoEshopSyncService $eshopSync): JsonResponse
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return response()->json(['message' => 'Informe uma URL válida da eShop.'], 422);
        }

        try {
            $product = $eshopSync->fetchProductFromUrl($url, $region);
            if (!$product || trim((string) ($product['nsuid'] ?? '')) === '') {
                return response()->json(['message' => 'Produto eShop não encontrado nessa URL.'], 422);
            }

            if (!$eshopSync->upsertProduct($product, $region)) {
                return response()->json(['message' => 'Produto eShop sem NSUID/título válido.'], 422);
            }

            DB::table('games')
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
                ->update([
                    'eshop_nsuid' => (string) $product['nsuid'],
                    'eshop_region' => strtoupper((string) ($product['region'] ?? $region)),
                    'age_rating' => $product['age_rating'] ?? null,
                    'updated_at' => now(),
                ]);

            if (!empty($product['age_rating'])) {
                DB::table('gamedata')
                    ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
                    ->update(['age_rating' => (string) $product['age_rating']]);
            }

            \App\Services\Catalog\CatalogCacheVersion::bump();

            return response()->json([
                'message' => 'Fonte eShop vinculada ao TitleID.',
                'source' => 'eshop',
                'titleid' => $titleId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Manual eShop source failed', [
                'titleid' => $titleId,
                'url' => $url,
                'message' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'Falha ao consultar a URL da eShop.'], 422);
        }
    }

    private function dispatchManualTinfoilSource(Request $request, string $titleId, string $value): JsonResponse
    {
        $parsedTitleId = $this->extractTitleIdFromCatalogSourceValue($value) ?? $titleId;
        $jobId = (string) Str::uuid();
        $ownerId = (int) optional($request->user())->id;

        Cache::put("npshop:job:{$jobId}", [
            'status' => 'queued',
            'started_at' => now()->toIso8601String(),
            'owner_id' => $ownerId > 0 ? $ownerId : null,
            'total' => 1,
            'processed' => 0,
            'ok' => 0,
            'err' => 0,
            'current' => 'Aguardando worker da fila...',
            'logs' => ["Fonte manual Tinfoil recebida para {$parsedTitleId}."],
            'errors' => [],
            'operation' => 'analyze_tinfoil_titles',
            'operation_label' => 'Analisando fonte manual Tinfoil',
        ], now()->addHours(6));

        if (config('queue.default') === 'sync') {
            AnalyzeTinfoilTitlesJob::dispatchAfterResponse($jobId, $ownerId, [$parsedTitleId]);
        } else {
            AnalyzeTinfoilTitlesJob::dispatch($jobId, $ownerId, [$parsedTitleId]);
        }

        return response()->json([
            'message' => 'Análise Tinfoil manual iniciada.',
            'source' => 'tinfoil',
            'titleid' => $parsedTitleId,
            'job_id' => $jobId,
        ]);
    }

    private function storeManualIgdbSource(string $titleId, string $value, SwitchIgdbEnricher $igdb): JsonResponse
    {
        $sourceId = $this->extractIgdbSourceId($value);
        if ($sourceId === '') {
            return response()->json(['message' => 'Informe uma URL ou ID válido do IGDB.'], 422);
        }

        $title = Game::resolveTitleByTitleId($titleId, $titleId);

        DB::table('retro_game_metadata')->updateOrInsert(
            ['titleid' => $titleId],
            [
                'normalized_name' => $title,
                'console_code' => 'switch',
                'console_name' => 'Nintendo Switch',
                'source' => 'igdb',
                'source_id' => $sourceId,
                'match_score' => 100,
                'last_synced_at' => now(),
                'raw_json' => json_encode([
                    'manual_source' => true,
                    'source_url_or_id' => $value,
                    'recorded_at' => now()->toIso8601String(),
                ], JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $enriched = $igdb->enrichByTitleId($titleId);

        return response()->json([
            'message' => ($enriched['ok'] ?? false)
                ? 'Fonte IGDB salva e enriquecimento executado.'
                : 'Fonte IGDB salva manualmente. Enriquecimento automático não encontrou match confiável.',
            'source' => 'igdb',
            'titleid' => $titleId,
            'igdb_source_id' => $sourceId,
        ]);
    }

    private function extractTitleIdFromCatalogSourceValue(string $value): ?string
    {
        if (preg_match('/([A-F0-9]{16})/i', $value, $matches) === 1) {
            return nps_normalize_titleid((string) $matches[1]);
        }

        return null;
    }

    private function extractIgdbSourceId(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (preg_match('/(?:igdb\.com\/games\/|\/games\/)([a-z0-9-]+)/i', $value, $matches) === 1) {
            return substr(strtolower((string) $matches[1]), 0, 64);
        }

        if (preg_match('/\b(\d{2,})\b/', $value, $matches) === 1) {
            return (string) $matches[1];
        }

        if (preg_match('/^[a-z0-9-]{2,80}$/i', $value) === 1) {
            return substr(strtolower($value), 0, 64);
        }

        return '';
    }

    private function buildCatalogB2ImageAssetIndex(bool $force = false): array
    {
        $cached = Cache::get(self::CATALOG_B2_IMAGE_CACHE_KEY);
        if (!$force && $this->isValidCatalogB2ImageCache($cached)) {
            $cached['source'] = 'cache';
            return $cached;
        }

        $empty = [
            'source' => 'empty',
            'generated_at' => null,
            'ttl_seconds' => self::CATALOG_B2_IMAGE_CACHE_TTL_SECONDS,
            'prefix' => 'site/images',
            'assets' => [],
            'title_count' => 0,
            'file_count' => 0,
            'icon_count' => 0,
            'banner_count' => 0,
            'error' => null,
        ];

        try {
            $files = app(B2StorageProvider::class)->listFilesRecursive('site/images');
            $assets = [];
            $fileCount = 0;
            $iconCount = 0;
            $bannerCount = 0;

            foreach ($files as $file) {
                $path = trim((string) ($file['FullPath'] ?? $file['Path'] ?? ''));
                if ($path === '') {
                    continue;
                }

                if (!preg_match('#^site/images/([A-F0-9]{16})(?:_(icon))?\.(?:jpg|jpeg|png|webp)$#i', $path, $matches)) {
                    continue;
                }

                $titleId = strtoupper($matches[1]);
                $kind = !empty($matches[2]) ? 'icon' : 'banner';
                $assets[$titleId] ??= [];
                $assets[$titleId][$kind] = $path;
                $fileCount++;

                if ($kind === 'icon') {
                    $iconCount++;
                } else {
                    $bannerCount++;
                }
            }

            $payload = array_merge($empty, [
                'source' => 'fresh',
                'generated_at' => now()->toIso8601String(),
                'assets' => $assets,
                'title_count' => count($assets),
                'file_count' => $fileCount,
                'icon_count' => $iconCount,
                'banner_count' => $bannerCount,
            ]);

            Cache::put(self::CATALOG_B2_IMAGE_CACHE_KEY, $payload, now()->addSeconds(self::CATALOG_B2_IMAGE_CACHE_TTL_SECONDS));

            return $payload;
        } catch (\Throwable $e) {
            if ($this->isValidCatalogB2ImageCache($cached)) {
                $cached['source'] = 'stale';
                $cached['error'] = $e->getMessage();
                return $cached;
            }

            return array_merge($empty, [
                'source' => 'error',
                'generated_at' => now()->toIso8601String(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function isValidCatalogB2ImageCache(mixed $payload): bool
    {
        return is_array($payload)
            && isset($payload['assets'])
            && is_array($payload['assets']);
    }

    private function catalogSwitchBaseQuery(string $alias = 'g')
    {
        return DB::table("games as {$alias}")
            ->whereNull("{$alias}.deleted_at")
            ->where("{$alias}.status", 'active')
            ->where(function ($builder) use ($alias) {
                $builder->whereRaw("LOWER(COALESCE({$alias}.console, '')) like ?", ['%switch%'])
                    ->orWhereNotNull("{$alias}.eshop_nsuid");
            })
            ->whereRaw("UPPER(TRIM(COALESCE({$alias}.titleid, ''))) REGEXP '^[0-9A-F]{16}$'");
    }

    private function catalogSwitchTitleRowsQuery()
    {
        $query = $this->catalogSwitchBaseQuery('g');

        return $this->applyCatalogTitleSelect($query, 'g');
    }

    private function applyCatalogTitleSelect($query, string $alias)
    {
        return $query
            ->leftJoin('gamedata as gd', function ($join) use ($alias) {
                $join->on(DB::raw('UPPER(TRIM(gd.titleid))'), '=', DB::raw("UPPER(TRIM({$alias}.titleid))"));
            })
            ->selectRaw("UPPER(TRIM({$alias}.titleid)) as titleid")
            ->selectRaw("COALESCE(MAX(NULLIF(TRIM({$alias}.title), '')), MAX(NULLIF(TRIM(gd.name), '')), UPPER(TRIM({$alias}.titleid))) as title")
            ->selectRaw("COUNT(*) as variants")
            ->selectRaw("MAX({$alias}.updated_at) as updated_at")
            ->groupBy(DB::raw("UPPER(TRIM({$alias}.titleid))"));
    }

    private function catalogEshopMissingRowsQuery()
    {
        $query = $this->catalogSwitchBaseQuery('g');

        if (Schema::hasTable('eshop_titles')) {
            $query->where(function ($missing) {
                $missing->whereNull('g.eshop_nsuid')
                    ->orWhereRaw("TRIM(COALESCE(g.eshop_nsuid, '')) = ''")
                    ->orWhereNotExists(function ($eshop) {
                        $eshop->select(DB::raw(1))
                            ->from('eshop_titles as et')
                            ->whereColumn('et.nsuid', 'g.eshop_nsuid')
                            ->whereRaw("UPPER(TRIM(COALESCE(et.region, ''))) = 'BR'");
                    });
            });
        }

        return $this->applyCatalogTitleSelect($query, 'g');
    }

    private function catalogTinfoilMissingRowsQuery()
    {
        $query = $this->catalogSwitchBaseQuery('g');

        if (Schema::hasTable('module_builds')) {
            $query->whereNotExists(function ($moduleBuilds) {
                $moduleBuilds->select(DB::raw(1))
                    ->from('module_builds as mb')
                    ->whereRaw('UPPER(TRIM(mb.title_id)) = UPPER(TRIM(g.titleid))')
                    ->where($this->tinfoilCatalogScope('mb'));
            });
        }

        return $this->applyCatalogTitleSelect($query, 'g');
    }

    private function catalogIgdbMissingRowsQuery()
    {
        $query = $this->catalogSwitchBaseQuery('g');

        if (Schema::hasTable('retro_game_metadata')) {
            $query->whereNotExists(function ($metadata) {
                $metadata->select(DB::raw(1))
                    ->from('retro_game_metadata as rm')
                    ->whereRaw('UPPER(TRIM(rm.titleid)) = UPPER(TRIM(g.titleid))')
                    ->whereRaw("LOWER(TRIM(COALESCE(rm.source, ''))) = 'igdb'");
            });
        }

        return $this->applyCatalogTitleSelect($query, 'g');
    }

    private function tinfoilCatalogScope(string $alias = 'module_builds'): callable
    {
        return function ($query) use ($alias) {
            $query->where("{$alias}.notes", 'Analisado via tinfoil.media')
                ->orWhereRaw("LOWER(COALESCE(CAST({$alias}.metadata AS CHAR), '')) LIKE '%\"tinfoil\"%'");
        };
    }

    private function countGroupedCatalogRows($query): int
    {
        return (int) DB::query()->fromSub($query, 'catalog_gap_rows')->count();
    }

    private function mapCatalogGapRows($rows, array $b2ImageCache): array
    {
        return collect($rows)
            ->map(function ($row) use ($b2ImageCache): array {
                $titleId = strtoupper(trim((string) ($row->titleid ?? '')));
                $asset = is_array($b2ImageCache['assets'][$titleId] ?? null) ? $b2ImageCache['assets'][$titleId] : [];
                $rowsWithImage = (int) ($row->rows_with_image ?? 0);
                $rowsWithBanner = (int) ($row->rows_with_banner ?? 0);

                return [
                    'titleid' => $titleId,
                    'title' => trim((string) ($row->title ?? '')) ?: $titleId,
                    'variants' => (int) ($row->variants ?? 0),
                    'updated_at' => $row->updated_at ?? null,
                    'missing_image' => property_exists($row, 'rows_with_image') ? $rowsWithImage === 0 : null,
                    'missing_banner' => property_exists($row, 'rows_with_banner') ? $rowsWithBanner === 0 : null,
                    'b2_icon_path' => (string) ($asset['icon'] ?? ''),
                    'b2_banner_path' => (string) ($asset['banner'] ?? ''),
                    'has_b2_icon' => !empty($asset['icon'] ?? null),
                    'has_b2_banner' => !empty($asset['banner'] ?? null),
                ];
            })
            ->values()
            ->all();
    }

    private function catalogCoveragePercent(int $total, int $covered): int
    {
        if ($total <= 0) {
            return 0;
        }

        return (int) round((max(0, $covered) / $total) * 100);
    }

    private function userAdminSectionsForViewer(?User $viewer): array
    {
        $canFinanceView = AdminGovernance::canAccessDomain($viewer, 'finance');
        $canSupportView = AdminGovernance::canAccessDomain($viewer, 'support');
        $canUserOpsView = AdminGovernance::canAccessDomain($viewer, 'user_ops');

        return array_values(array_filter([
            $canUserOpsView ? 'account' : null,
            ($canUserOpsView || $canSupportView) ? 'consoles' : null,
            $canUserOpsView ? 'games' : null,
            ($canUserOpsView || $canSupportView) ? 'saves' : null,
            $canUserOpsView ? 'shares' : null,
            $canFinanceView ? 'donations' : null,
            $canUserOpsView ? 'badges' : null,
            $canUserOpsView ? 'folders' : null,
        ]));
    }

    private function userAdminUrl(User|int $user, string $section = 'account'): string
    {
        $userId = $user instanceof User ? (int) $user->id : (int) $user;

        return route('admin.users.show', [
            'id' => $userId,
            'section' => $section,
        ]);
    }

    public function updateUserAccount(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $previousType = trim(strtolower((string) $user->type));
        $data = $this->validateUserAccountPayload($request, $user);

        $user->name = (string) ($data['name'] ?? $user->name);
        $user->username = (string) ($data['username'] ?? $user->username);
        $user->email = (string) ($data['email'] ?? $user->email);
        $user->type = trim((string) ($data['type'] ?? '')) ?: $user->type;
        $user->title = trim((string) ($data['title'] ?? '')) ?: null;
        $user->phone = trim((string) ($data['phone'] ?? '')) ?: null;
        $user->lang = trim((string) ($data['lang'] ?? '')) ?: $user->lang;

        if (array_key_exists('plan', $data)) {
            $user->plan = $data['plan'];
        }

        $user->plan_expire_date = $data['plan_expire_date'] ?? null;
        $user->referral_code = $data['referral_code'] ?? $user->referral_code;
        $user->referred_by_user_id = $data['referred_by_user_id'] ?? null;
        $wasNotPremium = !$user->hasReachedAnnualSupport();
        $user->premium_grant_lifetime = (bool) ($data['premium_grant_lifetime'] ?? false);
        $user->premium_granted_from = $data['premium_granted_from'] ?? null;
        $user->premium_granted_until = $data['premium_granted_until'] ?? null;
        $user->premium_grant_plan_code = $data['premium_grant_plan_code'] ?? null;
        $user->premium_grant_source = $data['premium_grant_source'] ?? null;
        $user->premium_grant_note = $data['premium_grant_note'] ?? null;
        $user->premium_granted_by = $data['premium_granted_by'] ?? null;
        $user->is_active = (bool) ($data['is_active'] ?? false);
        $user->is_certified = (bool) ($data['is_certified'] ?? false);
        // Se o usuário não tinha premium e agora tem acesso manual ou por plano, reseta o toggle
        // para null para que a biblioteca premium apareça automaticamente no console.
        $nowHasPremium = $user->hasManualPremiumAccess()
            || (!empty($user->plan_expire_date) && Carbon::parse($user->plan_expire_date)->endOfDay()->isFuture());
        if ($wasNotPremium && $nowHasPremium && $user->show_premium_library_on_console !== true) {
            $user->show_premium_library_on_console = null;
        }
        $user->save();
        $this->userProfileBadgeService->sync($user, (string) ($data['type'] ?? ''));
        $this->userBadgeService->syncForUser($user);
        $freshUser = $user->fresh();

        if ($freshUser && !$freshUser->hasReachedAnnualSupport()) {
            $windowKey = now()->format('Y-m');
            $usageWindow = UsageWindow::query()->firstOrNew([
                'user_id' => (int) $freshUser->id,
                'window_key' => $windowKey,
            ]);

            if (!$usageWindow->exists) {
                $usageWindow->bytes_used = 0;
            }

            $usageWindow->bytes_limit = 0;
            $usageWindow->save();
        }

        try {
            Artisan::call('bandwidth:ensure', [
                '--user' => (int) $user->id,
                '--allow-downgrade' => true,
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to run bandwidth ensure after user account update', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        $currentType = trim(strtolower((string) $user->fresh()->type));
        if (
            $previousType !== UserProfileBadgeService::TYPE_DIVULGADOR
            && $currentType === UserProfileBadgeService::TYPE_DIVULGADOR
            && !empty($user->email)
        ) {
            try {
                Mail::to($user->email)->send(new \App\Mail\ReferralCreatorWelcomeMail($user->fresh()));
            } catch (\Throwable $e) {
                Log::error('Failed to send divulgador welcome email', [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'message' => 'Conta atualizada com sucesso.',
            ]);
        }

        return redirect()->to($this->userAdminUrl($user, 'account'))
            ->with('success', 'Conta atualizada com sucesso.');
    }

    public function destroyUserAccount(Request $request, $id, AccountDeletionService $accountDeletionService)
    {
        $viewer = $request->user();
        if (!AdminGovernance::canAccessDomain($viewer, 'user_ops')) {
            abort(403);
        }

        $user = User::findOrFail($id);
        if ((int) $viewer->id === (int) $user->id) {
            return redirect()->to($this->userAdminUrl($user, 'account'))
                ->with('error', 'Você não pode excluir sua própria conta pelo painel admin.');
        }

        if ($user->isSuperAdmin()) {
            return redirect()->to($this->userAdminUrl($user, 'account'))
                ->with('error', 'Conta super admin não pode ser excluída por este fluxo.');
        }

        $request->validate([
            'confirm_user_deletion' => ['accepted'],
        ]);

        $deletionName = (string) ($user->name ?? '');
        $deletionEmail = (string) ($user->email ?? '');
        $ticketNumber = trim((string) $request->input('ticket_number', '')) ?: null;
        if ($deletionEmail !== '') {
            Mail::to($deletionEmail)->send(new \App\Mail\AccountDeletedConfirmationMail($deletionName, $deletionEmail, $ticketNumber));
        }

        $accountDeletionService->deleteUser($user);

        return redirect()->route('admin.users.index')
            ->with('success', 'Usuário e dados relacionados foram excluídos.');
    }

    public function grantPremiumGlobal(Request $request)
    {
        $data = $request->validate([
            'premium_granted_from' => 'required|date|after_or_equal:today',
            'premium_granted_until' => 'required|date|after_or_equal:premium_granted_from',
            'premium_grant_plan_code' => 'nullable|string|max:64',
            'premium_grant_source' => 'nullable|string|max:64',
            'premium_grant_note' => 'nullable|string|max:255',
        ]);

        $fromDate = Carbon::parse((string) $data['premium_granted_from'])->toDateString();
        $untilDate = Carbon::parse((string) $data['premium_granted_until'])->toDateString();
        $planCode = trim((string) ($data['premium_grant_plan_code'] ?? ''));
        $source = trim((string) ($data['premium_grant_source'] ?? '')) ?: 'admin_global_campaign';
        $note = trim((string) ($data['premium_grant_note'] ?? ''));
        $grantedBy = (int) optional($request->user())->id;

        $query = User::query()
            ->where(function ($q) use ($fromDate, $untilDate) {
                $q->whereNull('premium_granted_from')
                    ->orWhereNull('premium_granted_until')
                    ->orWhereDate('premium_granted_from', '>', $fromDate)
                    ->orWhereDate('premium_granted_until', '<', $untilDate);
            })
            ->where(function ($q) {
                $q->whereNull('premium_grant_lifetime')
                    ->orWhere('premium_grant_lifetime', false);
            });

        $updatePayload = [
            'premium_granted_from' => $fromDate,
            'premium_granted_until' => $untilDate,
            'premium_grant_source' => $source,
            'premium_grant_note' => $note !== '' ? $note : "Grant global via painel admin ({$fromDate} até {$untilDate})",
            'premium_granted_by' => $grantedBy > 0 ? $grantedBy : null,
            'updated_at' => now(),
        ];

        if ($planCode !== '') {
            $updatePayload['premium_grant_plan_code'] = $planCode;
        }

        $affected = $query->update($updatePayload);

        Setting::query()
            ->where('key', 'like', 'premium_campaign_alert_sent_%')
            ->delete();
        Setting::set('premium_campaign_from_date', $fromDate);
        Setting::set('premium_campaign_until_date', $untilDate);
        Setting::set('premium_campaign_last_configured_by', (string) $grantedBy);
        Setting::set('premium_campaign_last_configured_at', now()->toDateTimeString());

        try {
            Artisan::call('bandwidth:ensure-premium-quota', [
                '--window' => now()->format('Y-m'),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to run premium quota ensure after global premium grant', [
                'granted_until' => $untilDate,
                'granted_from' => $fromDate,
                'affected_users' => $affected,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect()->route('admin.dashboard')->with(
            'success',
            "Premium liberado de {$fromDate} até {$untilDate} para {$affected} usuário(s) elegíveis."
        );
    }

    private function validateUserAccountPayload(Request $request, User $user): array
    {
        $normalizedType = strtolower(trim((string) $request->input('type', '')));
        $typeAliases = [
            'padrao' => UserProfileBadgeService::TYPE_PADRAO,
            'padrão' => UserProfileBadgeService::TYPE_PADRAO,
            'premium' => UserProfileBadgeService::TYPE_PREMIUM,
            'divulgador' => UserProfileBadgeService::TYPE_DIVULGADOR,
            'apoiador' => UserProfileBadgeService::TYPE_APOIADOR,
            // compatibilidade com tipos legados
            'owner' => UserProfileBadgeService::TYPE_PADRAO,
            'super admin' => UserProfileBadgeService::TYPE_PREMIUM,
            'super_admin' => UserProfileBadgeService::TYPE_PREMIUM,
        ];
        if ($normalizedType !== '' && isset($typeAliases[$normalizedType])) {
            $request->merge(['type' => $typeAliases[$normalizedType]]);
        }

        $usernameInput = trim((string) $request->input('username', ''));
        $emailInput = trim((string) $request->input('email', ''));
        $usernameChanged = mb_strtolower($usernameInput) !== mb_strtolower(trim((string) $user->username));
        $emailChanged = mb_strtolower($emailInput) !== mb_strtolower(trim((string) $user->email));

        $rules = [
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'type' => 'required|string|in:padrao,premium,divulgador,apoiador',
            'title' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'lang' => 'nullable|string|max:10',
            'plan' => 'nullable|integer|min:0',
            'plan_expire_date' => 'nullable|date',
            'referral_code' => 'nullable|string|max:32|unique:users,referral_code,' . $user->id,
            'referred_by_user_id' => 'nullable|integer|exists:users,id',
            'premium_grant_lifetime' => 'nullable|boolean',
            'premium_granted_from' => 'nullable|date',
            'premium_granted_until' => 'nullable|date|after_or_equal:premium_granted_from',
            'premium_grant_plan_code' => 'nullable|string|max:64',
            'premium_grant_source' => 'nullable|string|max:64',
            'premium_grant_note' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
            'is_certified' => 'nullable|boolean',
        ];

        if ($usernameChanged) {
            $rules['username'] .= '|unique:users,username,' . $user->id;
        }
        if ($emailChanged) {
            $rules['email'] .= '|unique:users,email,' . $user->id;
        }

        $data = $request->validate($rules);

        $referredByUserId = !empty($data['referred_by_user_id']) ? (int) $data['referred_by_user_id'] : null;
        if ($referredByUserId && $referredByUserId === (int) $user->id) {
            $referredByUserId = null;
        }

        $premiumGrantEnabled = $request->boolean('premium_grant_lifetime') || !empty($data['premium_granted_until']);

        return [
            'name' => trim((string)$data['name']),
            'username' => trim((string)$data['username']),
            'email' => trim((string)$data['email']),
            'type' => trim((string)($data['type'] ?? UserProfileBadgeService::TYPE_PADRAO)),
            'title' => trim((string)($data['title'] ?? '')),
            'phone' => trim((string)($data['phone'] ?? '')),
            'lang' => trim((string)($data['lang'] ?? '')),
            'plan' => array_key_exists('plan', $data) ? $data['plan'] : null,
            'plan_expire_date' => $data['plan_expire_date'] ?? null,
            'referral_code' => ($code = strtoupper(trim((string)($data['referral_code'] ?? '')))) !== '' ? $code : null,
            'referred_by_user_id' => $referredByUserId,
            'premium_grant_lifetime' => $request->boolean('premium_grant_lifetime'),
            'premium_granted_from' => $data['premium_granted_from'] ?? null,
            'premium_granted_until' => $data['premium_granted_until'] ?? null,
            'premium_grant_plan_code' => trim((string)($data['premium_grant_plan_code'] ?? '')) ?: null,
            'premium_grant_source' => trim((string)($data['premium_grant_source'] ?? '')) ?: null,
            'premium_grant_note' => trim((string)($data['premium_grant_note'] ?? '')) ?: null,
            'premium_granted_by' => $premiumGrantEnabled ? (int) optional($request->user())->id : null,
            'is_active' => $request->boolean('is_active'),
            'is_certified' => $request->boolean('is_certified'),
        ];
    }

    public function toggleStatus($id)
    {
        $user = User::findOrFail($id);
        $user->is_active = !$user->is_active;
        $user->save();

        return redirect()->back()->with('success', 'Status do usuário ' . ($user->is_active ? 'Ativado' : 'Desativado') . ' com sucesso!');
    }

    public function updateUserConsole(Request $request, $userId, $consoleId)
    {
        $user = User::findOrFail($userId);
        $console = DeviceCode::where('id', $consoleId)->where('user_id', $user->id)->firstOrFail();

        $data = $request->validate([
            'device_id' => 'nullable|string|max:64',
            'serial' => 'nullable|string|max:64',
            'console_name' => 'nullable|string|max:80',
            'switch_model' => 'nullable|string|max:20',
            'joycon_left_color' => 'nullable|string|max:40',
            'joycon_right_color' => 'nullable|string|max:40',
            'status' => 'nullable|string|in:pending,approved,denied,revoked,active,enabled,ok',
        ]);

        $console->device_id = strtoupper(trim((string)($data['device_id'] ?? $console->device_id)));
        $console->serial = strtoupper(trim((string)($data['serial'] ?? $console->serial)));
        $console->console_name = trim((string)($data['console_name'] ?? '')) ?: null;
        $console->switch_model = trim((string)($data['switch_model'] ?? '')) ?: null;
        $console->joycon_left_color = trim((string)($data['joycon_left_color'] ?? '')) ?: null;
        $console->joycon_right_color = trim((string)($data['joycon_right_color'] ?? '')) ?: null;
        $console->status = (string)($data['status'] ?? $console->status);
        $console->is_switch_lite = $console->switch_model === 'Lite';
        $console->is_switch_oled = $console->switch_model === 'OLED';
        $console->joycon_color = $console->joycon_left_color && $console->joycon_right_color
            ? ($console->joycon_left_color === $console->joycon_right_color
                ? $console->joycon_left_color
                : ($console->joycon_left_color . ' / ' . $console->joycon_right_color))
            : ($console->joycon_left_color ?: $console->joycon_right_color);
        $console->profile_locked_at = now();
        $console->save();

        return redirect()->to($this->userAdminUrl($user, 'consoles'))
            ->with('success', 'Console atualizado com sucesso.');
    }

    public function destroyUserConsole(Request $request, $userId, $consoleId)
    {
        $user = User::findOrFail($userId);
        $console = DeviceCode::where('id', $consoleId)->where('user_id', $user->id)->firstOrFail();

        DB::transaction(function () use ($console, $request) {
            $console->status = 'revoked';
            $console->revoked_at = now();
            $console->save();

            if ($request->boolean('force')) {
                $console->forceDelete();
            } else {
                $console->delete();
            }
        });

        return redirect()->to($this->userAdminUrl($user, 'consoles'))
            ->with('success', 'Console removido com sucesso.');
    }

    public function updateUserGame(Request $request, $userId, $gameId)
    {
        $user = User::findOrFail($userId);
        $game = Game::where('id', $gameId)->where('user_id', $user->id)->firstOrFail();

        $data = $request->validate([
            'title' => 'nullable|string|max:256',
            'titleid' => 'nullable|string|max:16',
            'console' => 'nullable|string|max:64',
            'type' => 'nullable|string|in:base,update,dlc',
            'storage_provider' => 'nullable|string|in:google,onedrive,b2',
            'filename' => 'nullable|string|max:256',
        ]);

        $game->title = trim((string)($data['title'] ?? '')) ?: null;
        $game->titleid = strtoupper(trim((string)($data['titleid'] ?? ''))) ?: null;
        $game->console = trim((string)($data['console'] ?? '')) ?: null;
        $game->type = trim((string)($data['type'] ?? '')) ?: null;
        $game->storage_provider = trim((string)($data['storage_provider'] ?? '')) ?: $game->storage_provider;
        $game->filename = trim((string)($data['filename'] ?? '')) ?: null;
        $game->save();

        return redirect()->to($this->userAdminUrl($user, 'games'))
            ->with('success', 'Jogo atualizado com sucesso.');
    }

    public function destroyUserGame($userId, $gameId)
    {
        $user = User::findOrFail($userId);
        $game = Game::where('id', $gameId)->where('user_id', $user->id)->firstOrFail();
        $game->delete();

        return redirect()->to($this->userAdminUrl($user, 'games'))
            ->with('success', 'Jogo removido com sucesso.');
    }

    public function updateUserSave(Request $request, $userId, $saveId)
    {
        $user = User::findOrFail($userId);
        $save = Save::where('id', $saveId)->where('user_id', $user->id)->firstOrFail();

        $data = $request->validate([
            'title_id' => 'nullable|string|max:32',
            'game_name' => 'nullable|string|max:255',
            'slot_name' => 'nullable|string|max:255',
            'device_id' => 'nullable|string|max:64',
            'storage_provider' => 'nullable|string|max:32',
            'size_bytes' => 'nullable|integer|min:0',
            'gdrive_file_id' => 'nullable|string|max:255',
            'path' => 'nullable|string|max:1024',
            'progress_percent' => 'nullable|numeric|min:0|max:100',
        ]);

        $save->title_id = strtoupper(trim((string)($data['title_id'] ?? ''))) ?: $save->title_id;
        $save->game_name = trim((string)($data['game_name'] ?? '')) ?: null;
        $save->slot_name = trim((string)($data['slot_name'] ?? '')) ?: null;
        $save->device_id = strtoupper(trim((string)($data['device_id'] ?? ''))) ?: null;
        $save->storage_provider = trim((string)($data['storage_provider'] ?? '')) ?: null;
        $save->size_bytes = isset($data['size_bytes']) ? (int)$data['size_bytes'] : $save->size_bytes;
        $save->gdrive_file_id = trim((string)($data['gdrive_file_id'] ?? '')) ?: null;
        $save->path = trim((string)($data['path'] ?? '')) ?: $save->path;
        if (array_key_exists('progress_percent', $data)) {
            $save->progress_percent = $data['progress_percent'] !== null ? (float)$data['progress_percent'] : null;
            $save->progress_updated_at = $data['progress_percent'] !== null ? now() : $save->progress_updated_at;
        }
        $save->save();

        return redirect()->to($this->userAdminUrl($user, 'saves'))
            ->with('success', 'Save atualizado com sucesso.');
    }

    public function destroyUserSave($userId, $saveId)
    {
        $user = User::findOrFail($userId);
        $save = Save::where('id', $saveId)->where('user_id', $user->id)->firstOrFail();

        $path = ltrim(str_replace('\\', '/', (string)$save->path), '/');
        if ($path !== '') {
            foreach (['saves', 'public', 'local'] as $disk) {
                try {
                    if (Storage::disk($disk)->exists($path)) {
                        Storage::disk($disk)->delete($path);
                        break;
                    }
                } catch (\Throwable $e) {
                    // best effort
                }
            }
        }

        $save->delete();

        return redirect()->to($this->userAdminUrl($user, 'saves'))
            ->with('success', 'Save removido com sucesso.');
    }

    public function updateUserFolder(Request $request, $userId, $folderId)
    {
        $user = User::findOrFail($userId);
        $folder = \App\Models\GameFolder::where('id', $folderId)->where('user_id', $user->id)->firstOrFail();

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:255',
            'driveid' => 'nullable|string|max:255',
            'folderid' => 'required|string|max:255',
        ]);

        $folder->name = trim((string)$data['name']);
        $folder->description = trim((string)($data['description'] ?? '')) ?: null;
        $folder->driveid = trim((string)($data['driveid'] ?? '')) ?: '';
        $folder->folderid = trim((string)$data['folderid']);
        $folder->save();

        return redirect()->to($this->userAdminUrl($user, 'folders'))
            ->with('success', 'Pasta atualizada com sucesso.');
    }

    public function destroyUserFolder($userId, $folderId)
    {
        $user = User::findOrFail($userId);
        $folder = \App\Models\GameFolder::where('id', $folderId)->where('user_id', $user->id)->firstOrFail();
        $folder->delete();

        return redirect()->to($this->userAdminUrl($user, 'folders'))
            ->with('success', 'Pasta removida com sucesso.');
    }

    public function updateUserDonation(Request $request, $userId, $donationId)
    {
        $user = User::findOrFail($userId);
        $donation = Donation::where('id', $donationId)->where('user_id', $user->id)->firstOrFail();

        $data = $request->validate([
            'amount' => 'required|numeric|min:0',
            'currency' => 'required|string|size:3',
            'status' => 'required|string|in:pending,approved,paid,failed,cancelled,refunded,chargeback',
            'provider' => 'nullable|string|max:60',
            'transaction_id' => 'nullable|string|max:255',
            'paid_at' => 'nullable|date',
            'payer_email' => 'nullable|email|max:255',
            'payer_name' => 'nullable|string|max:255',
        ]);

        $donation->amount = (float)$data['amount'];
        $donation->currency = strtoupper(trim((string)$data['currency']));
        $donation->status = trim((string)$data['status']);
        $donation->provider = trim((string)($data['provider'] ?? '')) ?: $donation->provider;
        $donation->transaction_id = trim((string)($data['transaction_id'] ?? '')) ?: null;
        $donation->paid_at = $data['paid_at'] ?? null;
        $donation->payer_email = trim((string)($data['payer_email'] ?? '')) ?: null;
        $donation->payer_name = trim((string)($data['payer_name'] ?? '')) ?: null;
        $donation->save();

        return redirect()->to($this->userAdminUrl($user, 'donations'))
            ->with('success', 'Doação atualizada com sucesso.');
    }

    public function destroyUserDonation($userId, $donationId)
    {
        $user = User::findOrFail($userId);
        $donation = Donation::where('id', $donationId)->where('user_id', $user->id)->firstOrFail();
        $donation->delete();

        return redirect()->to($this->userAdminUrl($user, 'donations'))
            ->with('success', 'Doação removida com sucesso.');
    }

    public function updateUserShare(Request $request, $userId, $shareId)
    {
        $user = User::findOrFail($userId);
        $share = GameShare::where('id', $shareId)->where('owner_id', $user->id)->firstOrFail();

        $data = $request->validate([
            'description' => 'nullable|string|max:2000',
            'is_active' => 'nullable|boolean',
            'game_id' => 'nullable|integer|exists:games,id',
            'regenerate_token' => 'nullable|boolean',
        ]);

        $newGameId = $data['game_id'] ?? null;
        if ($newGameId) {
            $ownsGame = Game::where('id', (int)$newGameId)->where('user_id', $user->id)->exists();
            if (!$ownsGame) {
                return redirect()->to($this->userAdminUrl($user, 'shares'))
                    ->with('error', 'Não é possível vincular share para jogo que não pertence ao usuário.');
            }
            $share->game_id = (int)$newGameId;
        }

        $share->description = trim((string)($data['description'] ?? '')) ?: null;
        $share->is_active = $request->boolean('is_active');

        if ($request->boolean('regenerate_token')) {
            $share->share_token = Str::random(32);
        }

        $share->save();

        return redirect()->to($this->userAdminUrl($user, 'shares'))
            ->with('success', 'Share atualizado com sucesso.');
    }

    public function destroyUserShare($userId, $shareId)
    {
        $user = User::findOrFail($userId);
        $share = GameShare::where('id', $shareId)->where('owner_id', $user->id)->firstOrFail();
        $share->delete();

        return redirect()->to($this->userAdminUrl($user, 'shares'))
            ->with('success', 'Share removido com sucesso.');
    }

    public function attachUserBadge(Request $request, $userId)
    {
        $user = User::findOrFail($userId);
        $data = $request->validate([
            'badge_id' => 'required|integer|exists:badges,id',
            'earned_at' => 'nullable|date',
        ]);

        $badgeId = (int)$data['badge_id'];
        $user->badges()->syncWithoutDetaching([
            $badgeId => [
                'earned_at' => $data['earned_at'] ?? now(),
                'is_manual' => true,
            ],
        ]);

        if (!$user->primary_badge_id) {
            $user->primary_badge_id = $badgeId;
            $user->save();
        }

        return redirect()->to($this->userAdminUrl($user, 'badges'))
            ->with('success', 'Badge vinculado ao usuário com sucesso.');
    }

    public function detachUserBadge($userId, $badgeId)
    {
        $user = User::findOrFail($userId);
        $badgeId = (int)$badgeId;

        $user->badges()->detach($badgeId);
        if ((int)$user->primary_badge_id === $badgeId) {
            $user->primary_badge_id = null;
            $user->save();
        }

        return redirect()->to($this->userAdminUrl($user, 'badges'))
            ->with('success', 'Badge removido do usuário com sucesso.');
    }

    public function setUserPrimaryBadge(Request $request, $userId)
    {
        $user = User::findOrFail($userId);
        $data = $request->validate([
            'badge_id' => 'nullable|integer|exists:badges,id',
        ]);

        $badgeId = $data['badge_id'] ?? null;
        if ($badgeId !== null) {
            $hasBadge = $user->badges()->where('badges.id', (int)$badgeId)->exists();
            if (!$hasBadge) {
                return redirect()->to($this->userAdminUrl($user, 'badges'))
                    ->with('error', 'Badge principal deve estar previamente vinculado ao usuário.');
            }
        }

        $user->primary_badge_id = $badgeId ? (int)$badgeId : null;
        $user->save();

        return redirect()->to($this->userAdminUrl($user, 'badges'))
            ->with('success', 'Badge principal atualizado com sucesso.');
    }


    public function integrityGameMetadataEdit(int $gameId)
    {
        $game = Game::query()->with('user')->findOrFail($gameId);

        return view('admin.integrity_metadata', compact('game'));
    }

    private function missingIntegrityMetadataRepresentativeIdsQuery()
    {
        $query = DB::table('games')
            ->selectRaw('MIN(id) as id')
            ->whereNull('deleted_at')
            ->groupByRaw("COALESCE(NULLIF(UPPER(TRIM(titleid)), ''), CONCAT('game:', id))");

        $this->applyMissingIntegrityImageFilter($query);

        return $query;
    }

    private function applyMissingIntegrityImageFilter($query, string $tablePrefix = ''): void
    {
        $imageColumn = $tablePrefix === '' ? 'image' : $tablePrefix . '.image';

        $query->where(function ($q) use ($imageColumn) {
            $q->whereNull($imageColumn)
                ->orWhereRaw("TRIM(COALESCE({$imageColumn}, '')) = ''")
                ->orWhereRaw("LOWER(TRIM(COALESCE({$imageColumn}, ''))) LIKE ?", ['%nogame%']);
        });
    }

    private function buildTitledbIntegrityStats(): array
    {
        $totalInTitledb = DB::table('titledb_versions')
            ->where('type', 'base')
            ->distinct()
            ->count('titleid');

        $totalInB2 = DB::query()
            ->fromSub($this->deduplicatedB2GamesQuery(), 'g')
            ->count();

        $needsUpdate = $this->missingTitledbUpdatesQuery('')->count();
        $missingCount = $this->missingTitledbTitlesQuery('')->count();

        $withMetadata = DB::table('titledb_versions as tv')
            ->join('titledb_entries as te', DB::raw('LOWER(te.titleid)'), '=', DB::raw('LOWER(tv.titleid)'))
            ->where('tv.type', 'base')
            ->whereNotNull('te.title')
            ->distinct()
            ->count('tv.titleid');

        return compact('totalInTitledb', 'totalInB2', 'needsUpdate', 'missingCount', 'withMetadata');
    }

    private function deduplicatedB2GamesQuery()
    {
        return DB::table('games')
            ->selectRaw('UPPER(TRIM(titleid)) as titleid')
            ->selectRaw("MAX(NULLIF(TRIM(title), '')) as game_title")
            ->where('storage_provider', 'b2')
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->whereRaw("TRIM(COALESCE(titleid, '')) <> ''")
            ->groupByRaw('UPPER(TRIM(titleid))');
    }

    private function latestB2GameUpdatesQuery()
    {
        return DB::table('game_updates')
            ->selectRaw('UPPER(TRIM(base_title_id)) as base_titleid')
            ->selectRaw('MAX(version_int) as our_max')
            ->where('storage_provider', 'b2')
            ->whereRaw("TRIM(COALESCE(base_title_id, '')) <> ''")
            ->groupByRaw('UPPER(TRIM(base_title_id))');
    }

    private function missingTitledbUpdatesQuery(string $search)
    {
        $query = DB::query()
            ->fromSub($this->deduplicatedB2GamesQuery(), 'g')
            ->join('titledb_versions as tv', function ($j) {
                $j->on(DB::raw("CONCAT(SUBSTRING(g.titleid, 1, 13), '800')"), '=', 'tv.titleid')
                    ->where('tv.type', '=', 'update');
            })
            ->leftJoinSub($this->latestB2GameUpdatesQuery(), 'gu', function ($j) {
                $j->on('gu.base_titleid', '=', 'g.titleid');
            })
            ->leftJoin('titledb_entries as te', DB::raw('LOWER(te.titleid)'), '=', DB::raw('LOWER(g.titleid)'))
            ->whereRaw('tv.version_int > COALESCE(gu.our_max, 0)')
            ->select([
                'g.titleid as base_titleid',
                'g.game_title',
                'te.title as titledb_title',
                'te.icon_url',
                DB::raw('COALESCE(gu.our_max, 0) as our_latest'),
                'tv.version_int as titledb_latest',
                DB::raw('tv.version_int - COALESCE(gu.our_max, 0) as gap'),
            ])
            ->orderByDesc('gap')
            ->orderBy('g.titleid');

        if ($search !== '') {
            $query->where(function ($sq) use ($search) {
                $sq->where('g.game_title', 'like', "%{$search}%")
                    ->orWhere('te.title', 'like', "%{$search}%")
                    ->orWhere('g.titleid', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    private function missingTitledbTitlesQuery(string $search)
    {
        $query = DB::table('titledb_versions as tv')
            ->leftJoinSub($this->deduplicatedB2GamesQuery(), 'g', function ($j) {
                $j->on(DB::raw('UPPER(TRIM(tv.titleid))'), '=', 'g.titleid');
            })
            ->leftJoin('titledb_entries as te', DB::raw('LOWER(te.titleid)'), '=', DB::raw('LOWER(tv.titleid)'))
            ->leftJoin('titledb_versions as tv_upd', function ($j) {
                $j->on(DB::raw("CONCAT(SUBSTRING(UPPER(TRIM(tv.titleid)), 1, 13), '800')"), '=', 'tv_upd.titleid')
                    ->where('tv_upd.type', '=', 'update');
            })
            ->where('tv.type', 'base')
            ->whereNull('g.titleid')
            ->select([
                'tv.titleid',
                'te.title as titledb_title',
                'te.icon_url',
                'te.publisher',
                'te.release_date',
                'te.rating',
                DB::raw('COALESCE(tv_upd.version_int, 0) as latest_update_version'),
            ])
            ->orderByDesc('te.rating')
            ->orderBy('tv.titleid');

        if ($search !== '') {
            $query->where(function ($sq) use ($search) {
                $sq->where('te.title', 'like', "%{$search}%")
                    ->orWhere('tv.titleid', 'like', "%{$search}%")
                    ->orWhere('te.publisher', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    public function updateIntegrityGameAssets(Request $request, int $gameId)
    {
        $game = Game::findOrFail($gameId);

        $data = $request->validate([
            'image_file' => 'required|file|image|max:10240',
            'banner_file' => 'nullable|file|image|max:15360',
        ]);

        $rawTitleId = strtoupper(trim((string) ($game->titleid ?? '')));
        $titleId = $rawTitleId;
        if ($titleId === '') {
            $titleId = strtoupper(str_pad(dechex((int) $game->id), 16, '0', STR_PAD_LEFT));
        }

        $iconBytes = @file_get_contents($request->file('image_file')->getRealPath());
        if (!is_string($iconBytes) || $iconBytes === '') {
            return redirect()->back()->with('error', 'Falha ao ler a imagem enviada.');
        }

        $iconJpg = $this->convertToSquareJpeg($iconBytes, 512);
        if ($iconJpg === null) {
            return redirect()->back()->with('error', 'Formato de imagem inválido para ícone.');
        }
        $icon80 = $this->convertToSquareJpeg($iconBytes, 80);
        if ($icon80 === null) {
            return redirect()->back()->with('error', 'Falha ao gerar ícone 80x80 para romfs.');
        }

        $disk = Storage::disk('public');
        $iconPath = 'site/images/' . $titleId . '_icon.jpg';
        $disk->put($iconPath, $iconJpg);
        $this->storeRomfsIcon80($titleId, $icon80);

        $bannerPath = null;
        if ($request->hasFile('banner_file')) {
            $bannerBytes = @file_get_contents($request->file('banner_file')->getRealPath());
            if (is_string($bannerBytes) && $bannerBytes !== '') {
                $bannerJpg = $this->convertToJpeg($bannerBytes);
                if ($bannerJpg !== null) {
                    $bannerPath = 'site/images/' . $titleId . '.jpg';
                    $disk->put($bannerPath, $bannerJpg);
                }
            }
        }

        $assetUpdates = ['image' => '/storage/' . $iconPath];
        if ($bannerPath !== null) {
            $assetUpdates['banner'] = '/storage/' . $bannerPath;
        }

        if ($rawTitleId !== '') {
            $updatedCount = Game::query()
                ->whereRaw("UPPER(TRIM(COALESCE(titleid, ''))) = ?", [$rawTitleId])
                ->update($assetUpdates);
        } else {
            $game->fill($assetUpdates);
            $game->save();
            $updatedCount = 1;
        }

        return redirect()
            ->back()
            ->with('success', 'Ícone atualizado em 512x512 e banner salvo com sucesso em ' . $updatedCount . ' registro(s).');
    }

    public function integritySourceCheck(Request $request, int $gameId): JsonResponse
    {
        $game = Game::findOrFail($gameId);
        $titleId = strtoupper(trim((string) ($game->titleid ?? '')));

        if ($titleId === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Jogo sem TitleID para validar fontes.',
            ], 422);
        }

        $sources = [
            'libs' => ['found' => false, 'detail' => null],
            'eshop' => ['found' => false, 'detail' => null],
            'b2' => ['found' => false, 'detail' => null],
            'tinfoil' => ['found' => false, 'detail' => null],
            'romfs_icon_80' => ['found' => false, 'detail' => null],
        ];

        try {
            $libsResponse = Http::timeout(8)->connectTimeout(4)->get("https://api.nlib.cc/nx/{$titleId}");
            $sources['libs']['found'] = $libsResponse->successful();
            $sources['libs']['detail'] = $libsResponse->successful()
                ? 'Encontrado via nlib.'
                : ('HTTP ' . $libsResponse->status());
        } catch (\Throwable $e) {
            $sources['libs']['detail'] = 'Falha de conexão.';
        }

        if (Schema::hasTable('eshop_titles')) {
            $eshopQuery = DB::table('eshop_titles')
                ->where(function ($q) use ($game) {
                    $nsuid = trim((string) ($game->eshop_nsuid ?? ''));
                    if ($nsuid !== '') {
                        $q->where('nsuid', $nsuid);
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                });
            if (Schema::hasColumn('eshop_titles', 'titleid')) {
                $eshopQuery->orWhereRaw("UPPER(TRIM(COALESCE(titleid, ''))) = ?", [$titleId]);
            }
            $eshopExists = $eshopQuery->exists();
            $sources['eshop']['found'] = $eshopExists;
            $sources['eshop']['detail'] = $eshopExists ? 'Registro localizado na eShop.' : 'Sem registro local eShop.';
        } else {
            $sources['eshop']['detail'] = 'Tabela eshop_titles indisponível.';
        }

        $b2LocalExists = Game::query()
            ->whereRaw("UPPER(TRIM(COALESCE(titleid, ''))) = ?", [$titleId])
            ->where('storage_provider', 'b2')
            ->exists();
        $sources['b2']['found'] = $b2LocalExists;
        $sources['b2']['detail'] = $b2LocalExists
            ? 'Encontrado na base local B2.'
            : 'Sem resultado em B2 local.';

        $titledbExists = \App\Models\TitledbEntry::query()
            ->whereRaw("UPPER(TRIM(COALESCE(titleid, ''))) = ?", [$titleId])
            ->exists();
        $resourceExists = \App\Models\TinfoilResource::query()
            ->whereRaw("UPPER(TRIM(COALESCE(title_id, ''))) = ?", [$titleId])
            ->exists();
        $sources['tinfoil']['found'] = $titledbExists || $resourceExists;
        $sources['tinfoil']['detail'] = $sources['tinfoil']['found'] ? 'Encontrado no espelho Tinfoil local.' : 'Sem resultado Tinfoil local.';

        $romfsIconPath = '/var/www/NPShopSwitch/romfs/icons/' . $titleId . '.jpg';
        if (is_file($romfsIconPath)) {
            $size = @getimagesize($romfsIconPath);
            $is80 = is_array($size) && (($size[0] ?? 0) === 80) && (($size[1] ?? 0) === 80);
            $sources['romfs_icon_80']['found'] = $is80;
            $sources['romfs_icon_80']['detail'] = $is80
                ? 'Ícone 80x80 presente em romfs/icons.'
                : 'Arquivo presente, mas fora do tamanho 80x80.';
        } else {
            $sources['romfs_icon_80']['detail'] = 'Ícone não encontrado em romfs/icons.';
        }

        return response()->json([
            'ok' => true,
            'titleid' => $titleId,
            'sources' => $sources,
        ]);
    }

    public function rebuildRomfsIcons80(Request $request)
    {
        $onlyMissing = $request->boolean('only_missing', true);

        $titleIds = Game::query()
            ->whereNotNull('titleid')
            ->whereRaw("TRIM(COALESCE(titleid, '')) <> ''")
            ->distinct()
            ->pluck('titleid')
            ->map(fn ($v) => strtoupper(trim((string) $v)))
            ->filter(fn ($v) => preg_match('/^[A-F0-9]{16}$/', $v) === 1)
            ->values();

        $processed = 0;
        $updated = 0;
        $skipped = 0;
        $missingSource = 0;

        $publicDisk = Storage::disk('public');

        foreach ($titleIds as $titleId) {
            $processed++;
            $romfsPath = '/var/www/NPShopSwitch/romfs/icons/' . $titleId . '.jpg';

            if ($onlyMissing && is_file($romfsPath)) {
                $size = @getimagesize($romfsPath);
                $is80 = is_array($size) && (($size[0] ?? 0) === 80) && (($size[1] ?? 0) === 80);
                if ($is80) {
                    $skipped++;
                    continue;
                }
            }

            $sourceBytes = null;
            $candidateRel = 'site/images/' . $titleId . '_icon.jpg';
            if ($publicDisk->exists($candidateRel)) {
                $sourceBytes = $publicDisk->get($candidateRel);
            }

            if (!is_string($sourceBytes) || $sourceBytes === '') {
                $game = Game::query()
                    ->whereRaw("UPPER(TRIM(COALESCE(titleid, ''))) = ?", [$titleId])
                    ->whereNotNull('image')
                    ->whereRaw("TRIM(COALESCE(image, '')) <> ''")
                    ->latest('id')
                    ->first(['image']);

                $imgRef = trim((string) ($game->image ?? ''));
                if ($imgRef !== '' && str_starts_with($imgRef, '/storage/')) {
                    $rel = ltrim(substr($imgRef, strlen('/storage/')), '/');
                    if ($rel !== '' && $publicDisk->exists($rel)) {
                        $sourceBytes = $publicDisk->get($rel);
                    }
                }
            }

            if (!is_string($sourceBytes) || $sourceBytes === '') {
                $missingSource++;
                continue;
            }

            $icon80 = $this->convertToSquareJpeg($sourceBytes, 80);
            if ($icon80 === null) {
                $missingSource++;
                continue;
            }

            $this->storeRomfsIcon80($titleId, $icon80);
            $updated++;
        }

        return redirect()
            ->back()
            ->with('success', "Rebuild romfs 80x80 concluído. Processados: {$processed}, atualizados: {$updated}, pulados: {$skipped}, sem fonte: {$missingSource}.");
    }

    /**
     * Decodifica bytes de imagem em um GdImage, aceitando também AVIF (que o
     * imagecreatefromstring nem sempre auto-detecta). Facilita o envio de
     * icon/banner em AVIF: tenta GD direto → imagecreatefromavif → ImageMagick.
     *
     * @return \GdImage|false
     */
    private function decodeImageBytes(string $bytes)
    {
        $img = @imagecreatefromstring($bytes);
        if ($img !== false) {
            return $img;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'imgdec_');
        if ($tmp === false) {
            return false;
        }
        try {
            file_put_contents($tmp, $bytes);

            // AVIF via GD (recebe caminho, não string).
            if (function_exists('imagecreatefromavif')) {
                $img = @imagecreatefromavif($tmp);
                if ($img !== false) {
                    return $img;
                }
            }

            // Rede de segurança: ImageMagick converte qualquer formato → PNG → GD.
            $png = $tmp . '.png';
            @exec('convert ' . escapeshellarg($tmp) . ' ' . escapeshellarg($png) . ' 2>/dev/null', $out, $rc);
            if ($rc === 0 && is_file($png)) {
                $pngBytes = @file_get_contents($png);
                @unlink($png);
                if (is_string($pngBytes) && $pngBytes !== '') {
                    $img = @imagecreatefromstring($pngBytes);
                    if ($img !== false) {
                        return $img;
                    }
                }
            }

            return false;
        } finally {
            @unlink($tmp);
        }
    }

    private function convertToJpeg(string $bytes): ?string
    {
        $img = $this->decodeImageBytes($bytes);
        if (!$img) {
            return null;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $canvas = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $img, 0, 0, 0, 0, $w, $h);

        ob_start();
        imagejpeg($canvas, null, 88);
        $jpg = ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($img);

        return is_string($jpg) && $jpg !== '' ? $jpg : null;
    }

    private function convertToSquareJpeg(string $bytes, int $size = 512): ?string
    {
        $img = $this->decodeImageBytes($bytes);
        if (!$img) {
            return null;
        }

        $srcW = imagesx($img);
        $srcH = imagesy($img);
        if ($srcW < 1 || $srcH < 1) {
            imagedestroy($img);
            return null;
        }

        $side = min($srcW, $srcH);
        $srcX = (int) floor(($srcW - $side) / 2);
        $srcY = (int) floor(($srcH - $side) / 2);

        $canvas = imagecreatetruecolor($size, $size);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopyresampled($canvas, $img, 0, 0, $srcX, $srcY, $size, $size, $side, $side);

        ob_start();
        imagejpeg($canvas, null, 90);
        $jpg = ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($img);

        return is_string($jpg) && $jpg !== '' ? $jpg : null;
    }

    private function storeRomfsIcon80(string $titleId, string $jpg80): void
    {
        $dir = '/var/www/NPShopSwitch/romfs/icons';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents(rtrim($dir, '/') . '/' . strtoupper($titleId) . '.jpg', $jpg80);
    }

    public function settings()
    {
        $settings = Setting::pluck('value', 'key')->all();
        $transparencyService = app(DonationTransparencyService::class);
        $costBreakdown = $transparencyService->costBreakdown();
        $donationSnapshot = $transparencyService->monthlySnapshot();
        $annualHistory = $transparencyService->annualHistory((int) now()->year);
        $recentCostSnapshots = $transparencyService->recentCostSnapshots(12);

        $settings['community_b2_fallback_enabled'] = (string) ($settings['community_b2_fallback_enabled'] ?? '1');
        $settings['community_b2_fallback_min_downloads'] = (string) ($settings['community_b2_fallback_min_downloads'] ?? '180');
        $settings['community_b2_fallback_keywords'] = (string) ($settings['community_b2_fallback_keywords'] ?? implode(PHP_EOL, [
            'mario',
            'zelda',
            'pokemon',
            'pokémon',
            'metroid',
            'animal crossing',
            'smash',
            'kirby',
            'donkey kong',
            'splatoon',
        ]));
        $premiumProvidersAvailable = StorageProviderCatalog::availablePremium();
        $premiumProvidersEnabled = StorageProviderCatalog::premium();

        return view('admin.settings', compact('settings', 'costBreakdown', 'donationSnapshot', 'annualHistory', 'recentCostSnapshots', 'premiumProvidersAvailable', 'premiumProvidersEnabled'));
    }

    public function infraStorage()
    {
        $settings = Setting::pluck('value', 'key')->all();
        $b2Stats = $this->fetchB2InfraStats();
        $b2Reconciliation = $this->loadB2ReconciliationSnapshot();
        $queueStats = $this->buildInfraQueueStats();
        $premiumProvidersAvailable = StorageProviderCatalog::availablePremium();
        $premiumProvidersEnabled = StorageProviderCatalog::premium();

        return view('admin.infra.storage', compact(
            'settings',
            'b2Stats',
            'b2Reconciliation',
            'queueStats',
            'premiumProvidersAvailable',
            'premiumProvidersEnabled'
        ));
    }

    public function infraStorageQueueMetrics(): JsonResponse
    {
        return response()->json($this->buildInfraQueueStats());
    }

    public function updateInfraStorageMirrorProviders(Request $request)
    {
        $data = $request->validate([
            'premium_enabled_providers' => 'nullable|array',
            'premium_enabled_providers.*' => 'string|in:b2',
            'premium_provider_priority' => 'nullable|array',
            'premium_provider_priority.*' => 'nullable|integer|min:1|max:99',
            'premium_signed_link_source' => 'nullable|string|in:b2',
        ]);

        $enabledPremiumProviders = $this->orderedPremiumProviders(
            selectedProviders: (array) ($data['premium_enabled_providers'] ?? []),
            priorityInput: (array) ($data['premium_provider_priority'] ?? []),
            fallbackOrder: ['b2']
        );

        Setting::set('premium_enabled_providers', json_encode($enabledPremiumProviders, JSON_UNESCAPED_UNICODE));
        Setting::set('premium_signed_link_source', 'b2');
        Cache::forget('storage_provider_catalog:premium_enabled');

        return redirect()
            ->route('admin.infra.storage')
            ->with('success', 'Storages de mirror e prioridade atualizados com sucesso.');
    }

    private function buildInfraQueueStats(): array
    {
        $queueNames = ['default', 'high', 'critical'];
        $redisConnection = (string) config('queue.connections.redis.connection', 'default');
        $redis = Redis::connection($redisConnection);
        $nowTs = time();

        $queues = [];
        $totalPending = 0;
        $totalReserved = 0;
        $totalDelayed = 0;

        $pendingByQueue = [];

        foreach ($queueNames as $queueName) {
            $pending = (int) $redis->llen('queues:' . $queueName);
            $reserved = (int) $redis->zcard('queues:' . $queueName . ':reserved');
            $delayed = (int) $redis->zcard('queues:' . $queueName . ':delayed');

            $pendingByQueue[$queueName] = $pending;
            $queues[] = [
                'name' => $queueName,
                'pending' => $pending,
                'reserved' => $reserved,
                'delayed' => $delayed,
            ];

            $totalPending += $pending;
            $totalReserved += $reserved;
            $totalDelayed += $delayed;
        }

        $failedTotal = (int) DB::table('failed_jobs')->count();
        $failed24h = (int) DB::table('failed_jobs')
            ->where('failed_at', '>=', now()->subDay())
            ->count();
        $failed1h = (int) DB::table('failed_jobs')
            ->where('failed_at', '>=', now()->subHour())
            ->count();

        $snapshotNow = now();
        $snapshotTs = $snapshotNow->timestamp;
        $historyKey = 'admin:infra:queue-stats:history';
        $history = Cache::get($historyKey);
        if (!is_array($history)) {
            $history = [];
        }

        $history[] = [
            'ts' => $snapshotTs,
            'queues' => $pendingByQueue,
            'total_pending' => $totalPending,
        ];

        $history = array_values(array_filter(
            $history,
            fn ($row) => is_array($row) && (int) ($row['ts'] ?? 0) >= ($snapshotTs - 3600)
        ));
        if (count($history) > 360) {
            $history = array_slice($history, -360);
        }
        Cache::put($historyKey, $history, now()->addHours(6));

        $windowSeconds = 300;
        $minimumElapsedSeconds = 60;
        $targetTs = $snapshotTs - $windowSeconds;

        $baseline = null;
        foreach ($history as $row) {
            $rowTs = (int) ($row['ts'] ?? 0);
            if ($rowTs <= $targetTs) {
                $baseline = $row;
            }
        }
        if (!$baseline) {
            foreach ($history as $row) {
                $rowTs = (int) ($row['ts'] ?? 0);
                if ($rowTs <= ($snapshotTs - $minimumElapsedSeconds)) {
                    $baseline = $row;
                    break;
                }
            }
        }

        $netDrainPerMinute = 0.0;
        if (is_array($baseline)) {
            $baselineTs = (int) ($baseline['ts'] ?? 0);
            $elapsed = max(1, $snapshotTs - $baselineTs);
            $baselineTotal = (int) ($baseline['total_pending'] ?? $totalPending);
            $deltaTotal = $baselineTotal - $totalPending;
            $netDrainPerMinute = round(($deltaTotal * 60) / $elapsed, 2);
            if (abs($netDrainPerMinute) > 5000) {
                $netDrainPerMinute = 0.0;
            }
        }

        $queues = collect($queues)->map(function (array $queue) use ($baseline, $snapshotTs, $minimumElapsedSeconds, $redis, $nowTs) {
            $name = (string) ($queue['name'] ?? '');
            $pending = (int) ($queue['pending'] ?? 0);
            $drainPerMinute = 0.0;
            $etaMinutes = null;
            $completed15m = (int) $redis->zcount('admin:infra:queue-metrics:completed:' . $name, $nowTs - 900, $nowTs);
            $completed1h = (int) $redis->zcount('admin:infra:queue-metrics:completed:' . $name, $nowTs - 3600, $nowTs);
            $failed15m = (int) $redis->zcount('admin:infra:queue-metrics:failed:' . $name, $nowTs - 900, $nowTs);
            $failed1h = (int) $redis->zcount('admin:infra:queue-metrics:failed:' . $name, $nowTs - 3600, $nowTs);
            $throughputPerMin = round($completed1h / 60, 2);
            $operationalEtaMinutes = null;
            $durationAvgSec = null;
            $durationP95Sec = null;

            if (is_array($baseline)) {
                $baselineTs = (int) ($baseline['ts'] ?? 0);
                $elapsed = max(1, $snapshotTs - $baselineTs);
                if ($elapsed >= $minimumElapsedSeconds) {
                    $baselinePending = (int) data_get($baseline, 'queues.' . $name, $pending);
                    $delta = $baselinePending - $pending;
                    $drainPerMinute = round(($delta * 60) / $elapsed, 2);
                    if (abs($drainPerMinute) > 5000) {
                        $drainPerMinute = 0.0;
                    }

                    if ($drainPerMinute > 0.01 && $pending > 0) {
                        $etaMinutes = round($pending / $drainPerMinute, 2);
                    }
                }
            }

            if ($throughputPerMin > 0.01 && $pending > 0) {
                $operationalEtaMinutes = round($pending / $throughputPerMin, 2);
            }

            $durationRows = $redis->zrangebyscore('admin:infra:queue-metrics:duration:' . $name, $nowTs - 3600, $nowTs);
            $durations = [];
            foreach ($durationRows as $row) {
                $parts = explode(':', (string) $row, 2);
                $ms = (int) ($parts[0] ?? 0);
                if ($ms > 0) {
                    $durations[] = $ms;
                }
            }

            if (!empty($durations)) {
                sort($durations);
                $countDurations = count($durations);
                $durationAvgSec = round((array_sum($durations) / $countDurations) / 1000, 2);
                $p95Index = (int) floor(($countDurations - 1) * 0.95);
                $durationP95Sec = round(((int) ($durations[$p95Index] ?? end($durations))) / 1000, 2);
            }

            $queueAlert = 'ok';
            if ($pending > 0 && $completed15m === 0 && (int) ($queue['reserved'] ?? 0) === 0) {
                $queueAlert = 'stalled';
            }
            if ($operationalEtaMinutes !== null && $operationalEtaMinutes >= (72 * 60)) {
                $queueAlert = 'critical';
            } elseif ($operationalEtaMinutes !== null && $operationalEtaMinutes >= (24 * 60) && $queueAlert === 'ok') {
                $queueAlert = 'warning';
            }

            $queue['drain_per_min'] = $drainPerMinute;
            $queue['eta_min'] = $etaMinutes;
            $queue['completed_15m'] = $completed15m;
            $queue['completed_1h'] = $completed1h;
            $queue['failed_15m'] = $failed15m;
            $queue['failed_1h'] = $failed1h;
            $queue['throughput_per_min'] = $throughputPerMin;
            $queue['operational_eta_min'] = $operationalEtaMinutes;
            $queue['duration_avg_sec'] = $durationAvgSec;
            $queue['duration_p95_sec'] = $durationP95Sec;
            $queue['alert_level'] = $queueAlert;

            return $queue;
        })->values()->all();

        $globalAlert = collect($queues)
            ->pluck('alert_level')
            ->filter()
            ->reduce(function (string $carry, string $level): string {
                $priority = ['ok' => 0, 'stalled' => 1, 'warning' => 2, 'critical' => 3];
                return ($priority[$level] ?? 0) > ($priority[$carry] ?? 0) ? $level : $carry;
            }, 'ok');

        return [
            'server_time' => $snapshotNow->toIso8601String(),
            'queues' => $queues,
            'totals' => [
                'pending' => $totalPending,
                'reserved' => $totalReserved,
                'delayed' => $totalDelayed,
            ],
            'failed' => [
                'total' => $failedTotal,
                'last_24h' => $failed24h,
                'last_1h' => $failed1h,
            ],
            'net_drain_per_min' => $netDrainPerMinute,
            'alerts' => [
                'level' => $globalAlert,
            ],
        ];
    }

    public function suggestB2Titles(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
        ]);

        $query = trim((string) ($data['q'] ?? ''));
        if ($query === '') {
            return response()->json(['items' => []]);
        }

        $qUpper = Str::upper($query);
        $like = '%' . $query . '%';
        $gameDataMatches = GameData::query()
            ->where(function ($builder) use ($like, $qUpper) {
                $builder->where('name', 'like', $like)
                    ->orWhereRaw('UPPER(TRIM(titleid)) LIKE ?', ['%' . $qUpper . '%']);
            })
            ->orderBy('name')
            ->limit(30)
            ->get(['titleid', 'name'])
            ->map(function (GameData $row): array {
                return [
                    'game_id' => Str::upper(trim((string) $row->titleid)),
                    'name' => trim((string) ($row->name ?: ('Title ' . $row->titleid))),
                    'source' => 'gamedata',
                ];
            });

        $items = collect($gameDataMatches)
            ->filter(fn (array $item) => ($item['game_id'] ?? '') !== '')
            ->unique('game_id')
            ->values();

        $typedTitleId = nps_normalize_titleid($query);
        if ($typedTitleId !== null && !$items->contains(fn (array $item): bool => (string) ($item['game_id'] ?? '') === $typedTitleId)) {
            $items->prepend([
                'game_id' => $typedTitleId,
                'name' => 'TitleID manual (' . $typedTitleId . ')',
                'source' => 'manual',
            ]);
        }

        $items = $items
            ->unique('game_id')
            ->take(20)
            ->values();

        return response()->json(['items' => $items]);
    }

    public function fetchB2TitleDetail(Request $request, string $titleId): JsonResponse
    {
        $normalizedTitleId = nps_normalize_titleid($titleId);
        if ($normalizedTitleId === null) {
            return response()->json([
                'message' => 'TitleID inválido.',
            ], 422);
        }

        $catalog = $this->buildB2TitleCatalogByTitleId($normalizedTitleId, false);
        if (!is_array($catalog)) {
            return response()->json([
                'message' => 'TitleID não encontrado no bucket B2.',
            ], 404);
        }

        return response()->json($catalog);
    }

    public function importB2Single(Request $request): JsonResponse
    {
        try {
            $data = $request->validate([
                'titleid' => ['required', 'string', 'max:32'],
            ]);

            $normalizedTitleId = nps_normalize_titleid((string) ($data['titleid'] ?? ''));
            if ($normalizedTitleId === null) {
                return response()->json([
                    'message' => 'TitleID inválido.',
                ], 422);
            }

            $catalog = $this->buildB2TitleCatalogByTitleId($normalizedTitleId, true);
            if (!is_array($catalog) || trim((string) data_get($catalog, 'game.path', '')) === '') {
                return response()->json([
                    'message' => 'TitleID não encontrado no bucket B2.',
                ], 404);
            }

            $ownerUserId = $this->resolveB2ImportOwnerId($request);
            if ($ownerUserId === null) {
                return response()->json([
                    'message' => 'Nenhum usuário disponível para importar o title do B2.',
                ], 422);
            }

            $counters = [
                'base_created' => 0,
                'base_updated' => 0,
                'updates_created' => 0,
                'updates_updated' => 0,
                'dlcs_created' => 0,
                'dlcs_updated' => 0,
            ];

            DB::transaction(function () use ($catalog, $ownerUserId, &$counters): void {
                $baseTitleId = nps_normalize_titleid((string) data_get($catalog, 'game.titleid')) ?? '';
                $title = trim((string) data_get($catalog, 'game.title', ''));
                $finalUrl = ltrim(trim((string) data_get($catalog, 'game.path', '')), '/');
                $filename = basename($finalUrl);
                $sizeBytes = max(0, (int) data_get($catalog, 'game.size_bytes', 0));
                $iconUrl = trim((string) data_get($catalog, 'game.icon', ''));

                if ($baseTitleId === '' || $finalUrl === '') {
                    throw new \RuntimeException('missing_b2_base_path');
                }

                // One canonical record per titleid+provider — not scoped by user_id.
                $game = Game::query()
                    ->withTrashed()
                    ->whereRaw('UPPER(TRIM(titleid)) = ?', [$baseTitleId])
                    ->where('storage_provider', 'b2')
                    ->first();

                if (!$game) {
                    $game = new Game();
                    $game->forceFill([
                        'user_id' => $ownerUserId,
                        'titleid' => $baseTitleId,
                        'title' => $title !== '' ? $title : 'Title ' . $baseTitleId,
                        'url' => $finalUrl,
                        'drive_file_id' => $finalUrl,
                        'filename' => $filename,
                        'image' => $iconUrl !== '' ? $iconUrl : nps_b2_cdn_url("site/images/{$baseTitleId}.jpg"),
                        'banner' => $iconUrl !== '' ? $iconUrl : nps_b2_cdn_url("site/images/{$baseTitleId}.jpg"),
                        'storage_provider' => 'b2',
                        'console' => 'switch',
                        'fileSize' => $sizeBytes,
                        'status' => 'active',
                        'shared' => 1,
                    ])->save();
                    $counters['base_created']++;
                } else {
                    $restored = false;
                    if ($game->trashed()) {
                        $game->restore();
                        $restored = true;
                    }

                    $values = [
                        'title' => $title !== '' ? $title : (trim((string) $game->title) ?: 'Title ' . $baseTitleId),
                        'url' => $finalUrl,
                        'drive_file_id' => $finalUrl,
                        'filename' => $filename,
                        'fileSize' => $sizeBytes,
                        'storage_provider' => 'b2',
                        'shared' => 1,
                    ];
                    if ($iconUrl !== '' && trim((string) $game->image) === '') {
                        $values['image'] = $iconUrl;
                    }
                    if ($iconUrl !== '' && trim((string) $game->banner) === '') {
                        $values['banner'] = $iconUrl;
                    }

                    $game->forceFill($values);
                    if ($game->isDirty()) {
                        $game->save();
                        $counters['base_updated']++;
                    } elseif ($restored) {
                        $counters['base_updated']++;
                    }
                }

                GameShare::firstOrCreate(
                    [
                        'owner_id' => $ownerUserId,
                        'game_id' => (int) $game->id,
                    ],
                    [
                        'is_active' => true,
                        'share_token' => Str::uuid()->toString(),
                        'description' => 'Importação B2',
                    ]
                );

                foreach ((array) ($catalog['updates'] ?? []) as $update) {
                    $programId = nps_normalize_titleid((string) ($update['program_id'] ?? ''));
                    $url = ltrim(trim((string) ($update['path'] ?? '')), '/');
                    if ($programId === null || $url === '') {
                        continue;
                    }

                    $versionInt = max(0, (int) ($update['version_int'] ?? 0));
                    $existing = GameUpdate::query()
                        ->where('base_title_id', $baseTitleId)
                        ->where('program_id', $programId)
                        ->where('version_int', $versionInt)
                        ->where('storage_provider', 'b2')
                        ->first();

                    $values = [
                        'base_title_id' => $baseTitleId,
                        'program_id' => $programId,
                        'version_int' => $versionInt,
                        'version' => 'v' . $versionInt,
                        'filename' => basename($url),
                        'url' => $url,
                        'drive_file_id' => $url,
                        'bunny_url' => $url,
                        'fileSize' => max(0, (int) ($update['size_bytes'] ?? 0)),
                        'size_bytes' => max(0, (int) ($update['size_bytes'] ?? 0)),
                        'storage_provider' => 'b2',
                    ];

                    if ($existing) {
                        $existing->forceFill($values);
                        if ($existing->isDirty()) {
                            $existing->save();
                            $counters['updates_updated']++;
                        }
                        continue;
                    }

                    (new GameUpdate())->forceFill($values)->save();
                    $counters['updates_created']++;
                }

                foreach ((array) ($catalog['dlcs'] ?? []) as $dlc) {
                    $programId = nps_normalize_titleid((string) ($dlc['program_id'] ?? ''));
                    $url = ltrim(trim((string) ($dlc['path'] ?? '')), '/');
                    if ($programId === null || $url === '') {
                        continue;
                    }

                    $existing = GameDlc::query()
                        ->where('base_title_id', $baseTitleId)
                        ->where('program_id', $programId)
                        ->where('storage_provider', 'b2')
                        ->first();

                    $values = [
                        'base_title_id' => $baseTitleId,
                        'program_id' => $programId,
                        'name' => trim((string) ($dlc['name'] ?? '')) ?: 'DLC ' . $programId,
                        'filename' => basename($url),
                        'url' => $url,
                        'drive_file_id' => $url,
                        'bunny_url' => $url,
                        'fileSize' => max(0, (int) ($dlc['size_bytes'] ?? 0)),
                        'size_bytes' => max(0, (int) ($dlc['size_bytes'] ?? 0)),
                        'storage_provider' => 'b2',
                    ];

                    if ($existing) {
                        $existing->forceFill($values);
                        if ($existing->isDirty()) {
                            $existing->save();
                            $counters['dlcs_updated']++;
                        }
                        continue;
                    }

                    (new GameDlc())->forceFill($values)->save();
                    $counters['dlcs_created']++;
                }
            });

            return response()->json([
                'ok' => true,
                'message' => 'Importação concluída com sucesso.',
                'stats' => $counters + [
                    'children_imported_total' => (int) (
                        ($counters['updates_created'] ?? 0)
                        + ($counters['updates_updated'] ?? 0)
                        + ($counters['dlcs_created'] ?? 0)
                        + ($counters['dlcs_updated'] ?? 0)
                    ),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('B2 single title import failed', [
                'titleid' => (string) $request->input('titleid', ''),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'message' => 'Falha ao importar title manualmente do B2.',
                'error' => app()->hasDebugModeEnabled() ? $e->getMessage() : null,
            ], 500);
        }
    }

    private function resolveB2ImportOwnerId(?Request $request = null): ?int
    {
        $requestUserId = (int) optional($request?->user())->id;
        if ($requestUserId > 0) {
            return $requestUserId;
        }

        return User::whereIn('type', ['super admin', 'super_admin'])->orderBy('id')->value('id')
            ?? User::orderBy('id')->value('id');
    }

    private function fetchB2SearchResults(string $query, int $pageSize = 20, string $consoleCatalog = 'switch'): array
    {
        return [];
    }

    private function fetchB2GamePayloadByTitleIdForAdmin(string $titleId, ?Request $request = null): ?array
    {
        $normalizedTitleId = nps_normalize_titleid($titleId);
        if ($normalizedTitleId === null) {
            return null;
        }

        return null;
    }

    private function hydrateB2PayloadWithBaseChildren(array $payload, string $requestedTitleId, ?Request $request = null): array
    {
        $requested = nps_normalize_titleid($requestedTitleId);
        $resolvedBase = nps_normalize_titleid((string) (
            data_get($payload, 'game.id')
            ?? data_get($payload, 'game.titleid')
            ?? $requested
        ));

        if ($resolvedBase === null) {
            return $payload;
        }

        return $payload;
    }

    private function extractPathFromSignedUrl(string $url): string
    {
        return (string) parse_url($url, PHP_URL_PATH);
    }

    private function normalizeB2CatalogPath(string $path): string
    {
        $normalized = trim(str_replace('\\', '/', rawurldecode((string)$path)));
        if ($normalized === '') {
            return '';
        }

        if (str_starts_with($normalized, '/')) {
            $normalized = ltrim($normalized, '/');
        }

        // External legacy API payload paths are not valid for B2 storage catalog rows.
        if (str_contains(strtolower('/' . $normalized), '/magic-monkei/')) {
            return '';
        }

        return '/' . $normalized;
    }

    private function resolveB2CatalogUrlValue(string $rawValue): string
    {
        $raw = trim((string)$rawValue);
        if ($raw === '') {
            return '';
        }

        $path = $this->normalizeB2CatalogPath($this->extractPathFromSignedUrl($raw));
        if ($path !== '') {
            return $path;
        }

        if (filter_var($raw, FILTER_VALIDATE_URL) !== false) {
            // Never persist absolute external URL for B2 rows.
            return '';
        }

        return $this->normalizeB2CatalogPath($raw);
    }

    private function resolveApiStorageProviderFromRawUrl(?string $rawValue, string $fallback = 'b2'): string
    {
        $fallback = strtolower(trim($fallback));
        if ($fallback !== 'b2') {
            $fallback = 'b2';
        }

        $raw = trim((string) $rawValue);
        if ($raw === '') {
            return $fallback;
        }

        return $fallback;
    }

    private function resolveCatalogUrlValueForStorage(string $rawValue, string $storageProvider): string
    {
        $provider = strtolower(trim($storageProvider));

        return $provider === 'b2'
            ? $this->resolveB2CatalogUrlValue($rawValue)
            : '';
    }

    private function extractFilenameFromUrl(string $url): string
    {
        return basename((string) parse_url($url, PHP_URL_PATH));
    }

    private function buildB2TitleCatalogByTitleId(string $titleId, bool $withSizes = false): ?array
    {
        $normalizedTitleId = nps_normalize_titleid($titleId);
        if ($normalizedTitleId === null) {
            return null;
        }

        $paths = $this->listB2TitlePathsByTitleId($normalizedTitleId);
        $contentPaths = collect($paths)
            ->map(fn ($path) => trim(str_replace('\\', '/', (string) $path), '/'))
            ->filter(fn (string $path) => $this->isB2GameContentPath($path))
            ->unique()
            ->values()
            ->all();

        if ($contentPaths === []) {
            return null;
        }

        $baseCandidates = [];
        $updatesByIdentity = [];
        $dlcsByProgram = [];

        foreach ($contentPaths as $path) {
            $classified = $this->classifyB2TitleContentPath($path, $normalizedTitleId);
            if (!is_array($classified)) {
                continue;
            }

            $kind = (string) ($classified['kind'] ?? '');
            if ($kind === 'base') {
                $baseCandidates[] = $path;
                continue;
            }

            if ($kind === 'update') {
                $programId = (string) ($classified['program_id'] ?? '');
                $versionInt = max(0, (int) ($classified['version_int'] ?? 0));
                if ($programId === '') {
                    continue;
                }

                $key = $programId . '|' . $versionInt;
                $updatesByIdentity[$key] = $this->pickPreferredB2ContentItem(
                    $updatesByIdentity[$key] ?? null,
                    [
                        'program_id' => $programId,
                        'name' => basename($path),
                        'version_int' => $versionInt,
                        'path' => $path,
                    ]
                );
                continue;
            }

            if ($kind === 'dlc') {
                $programId = (string) ($classified['program_id'] ?? '');
                if ($programId === '') {
                    continue;
                }

                $dlcsByProgram[$programId] = $this->pickPreferredB2ContentItem(
                    $dlcsByProgram[$programId] ?? null,
                    [
                        'program_id' => $programId,
                        'name' => basename($path),
                        'path' => $path,
                    ]
                );
            }
        }

        $basePath = $this->pickBestB2BasePath($normalizedTitleId, $baseCandidates);
        if ($basePath === null) {
            return null;
        }

        $titleMeta = $this->lookupGameDataTitleMeta($normalizedTitleId);
        $baseSize = $withSizes ? $this->resolveB2ObjectSize($basePath) : 0;
        $updates = collect(array_values($updatesByIdentity))
            ->map(fn (array $item) => $this->hydrateB2ContentItemForUi($item, $withSizes))
            ->sortBy([
                ['version_int', 'desc'],
                ['program_id', 'asc'],
            ])
            ->values();
        $dlcs = collect(array_values($dlcsByProgram))
            ->map(fn (array $item) => $this->hydrateB2ContentItemForUi($item, $withSizes))
            ->sortBy('program_id')
            ->values();

        return [
            'game' => [
                'titleid' => $normalizedTitleId,
                'title' => $titleMeta['title'],
                'icon' => $titleMeta['icon'],
                'signed_url' => app(B2StorageProvider::class)->generateCdnUrl($basePath),
                'path' => $basePath,
                'size' => $baseSize > 0 ? $this->formatBytesForAdmin($baseSize) : '',
                'size_bytes' => $baseSize,
                'gamedata_found' => (bool) $titleMeta['gamedata_found'],
            ],
            'updates' => $updates,
            'dlcs' => $dlcs,
            'counts' => [
                'updates' => $updates->count(),
                'dlcs' => $dlcs->count(),
            ],
        ];
    }

    /**
     * @return array<int,string>
     */
    private function listB2TitlePathsByTitleId(string $titleId): array
    {
        $normalizedTitleId = nps_normalize_titleid($titleId);
        if ($normalizedTitleId === null) {
            return [];
        }

        $cacheKey = 'admin:b2:title-paths:v2:' . $normalizedTitleId;
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return collect($cached)
                ->map(fn ($path) => trim(str_replace('\\', '/', (string) $path), '/'))
                ->filter(fn (string $path) => $path !== '')
                ->unique()
                ->values()
                ->all();
        }

        /** @var B2StorageProvider $b2 */
        $b2 = app(B2StorageProvider::class);
        $paths = [];

        try {
            $rows = $b2->listFilesRecursive("games/{$normalizedTitleId}");
            foreach ($rows as $row) {
                $path = trim(str_replace('\\', '/', (string) ($row['FullPath'] ?? '')), '/');
                if ($path !== '') {
                    $paths[] = $path;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Admin B2 title lookup failed', [
                'titleid' => $normalizedTitleId,
                'prefix' => "games/{$normalizedTitleId}",
                'error' => $e->getMessage(),
            ]);
        }

        $paths = array_values(array_unique($paths));
        Cache::put(
            $cacheKey,
            $paths,
            now()->addMinutes(max(1, (int) env('B2_ADMIN_TITLE_LOOKUP_CACHE_MINUTES', 15)))
        );

        return $paths;
    }

    private function isB2GameContentPath(string $path): bool
    {
        return preg_match('/\.(nsp|nsz|xci|xcz)$/i', $path) === 1;
    }

    private function classifyB2TitleContentPath(string $path, string $baseTitleId): ?array
    {
        $normalized = trim(str_replace('\\', '/', $path), '/');
        if (!$this->isB2GameContentPath($normalized)) {
            return null;
        }

        $basePattern = preg_quote($baseTitleId, '#');
        if (preg_match('#^games/' . $basePattern . '/updates?/([A-F0-9]{16})/[^/]+$#i', $normalized, $matches) === 1) {
            $programId = strtoupper($matches[1]);

            return [
                'kind' => 'update',
                'program_id' => $programId,
                'version_int' => $this->extractB2VersionIntFromItem([
                    'url' => $normalized,
                    'name' => basename($normalized),
                ]),
            ];
        }

        if (preg_match('#^games/' . $basePattern . '/dlcs?/([A-F0-9]{16})/[^/]+$#i', $normalized, $matches) === 1) {
            return [
                'kind' => 'dlc',
                'program_id' => strtoupper($matches[1]),
            ];
        }

        if (preg_match('#^games/' . $basePattern . '/base/[^/]+$#i', $normalized) === 1) {
            return ['kind' => 'base'];
        }

        if (preg_match('#^games/' . $basePattern . '/([A-F0-9]{16})\.(nsp|nsz|xci|xcz)$#i', $normalized, $matches) === 1) {
            $programId = strtoupper($matches[1]);
            $suffix = substr($programId, -3);

            if ($suffix === '800') {
                return [
                    'kind' => 'update',
                    'program_id' => $programId,
                    'version_int' => $this->extractB2VersionIntFromItem([
                        'url' => $normalized,
                        'name' => basename($normalized),
                    ]),
                ];
            }

            if ($suffix !== '000') {
                return [
                    'kind' => 'dlc',
                    'program_id' => $programId,
                ];
            }

            return ['kind' => 'base'];
        }

        if ($this->scoreB2BasePath($normalized, $baseTitleId) >= 0) {
            return ['kind' => 'base'];
        }

        return null;
    }

    private function pickPreferredB2ContentItem(?array $current, array $candidate): array
    {
        if ($current === null) {
            return $candidate;
        }

        $currentScore = $this->scoreB2ContentPath((string) ($current['path'] ?? ''));
        $candidateScore = $this->scoreB2ContentPath((string) ($candidate['path'] ?? ''));

        return $candidateScore > $currentScore ? $candidate : $current;
    }

    private function scoreB2ContentPath(string $path): int
    {
        $lower = strtolower($path);
        $score = 0;

        if (str_ends_with($lower, '.nsz')) {
            $score += 8;
        } elseif (str_ends_with($lower, '.nsp')) {
            $score += 6;
        } elseif (str_ends_with($lower, '.xcz')) {
            $score += 5;
        } elseif (str_ends_with($lower, '.xci')) {
            $score += 4;
        }

        if (str_contains($lower, '/base/')) {
            $score += 10;
        }

        return $score;
    }

    private function hydrateB2ContentItemForUi(array $item, bool $withSize): array
    {
        $path = trim((string) ($item['path'] ?? ''), '/');
        $sizeBytes = $withSize ? $this->resolveB2ObjectSize($path) : 0;

        $item['path'] = $path;
        $item['signed_url'] = $path !== '' ? app(B2StorageProvider::class)->generateCdnUrl($path) : '';
        $item['size_bytes'] = $sizeBytes;
        $item['size'] = $sizeBytes > 0 ? $this->formatBytesForAdmin($sizeBytes) : '';

        return $item;
    }

    /**
     * @return array{title:string,icon:string,gamedata_found:bool}
     */
    private function lookupGameDataTitleMeta(string $titleId): array
    {
        $normalizedTitleId = nps_normalize_titleid($titleId) ?? $titleId;
        $gameData = GameData::query()
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$normalizedTitleId])
            ->first(['titleid', 'name', 'image', 'cover_url']);

        $title = trim((string) ($gameData?->name ?? ''));
        $iconRaw = trim((string) ($gameData?->cover_url ?: $gameData?->image ?: ''));
        $gamedataFound = $gameData !== null;

        if ($title === '') {
            $localGame = Game::query()
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$normalizedTitleId])
                ->orderByDesc('id')
                ->first(['title', 'image']);
            $title = trim((string) ($localGame?->title ?? ''));
            if ($iconRaw === '') {
                $iconRaw = trim((string) ($localGame?->image ?? ''));
            }
        }

        if ($title === '') {
            $title = 'Title ' . $normalizedTitleId;
        }

        $icon = $iconRaw !== '' && function_exists('nps_resolve_game_db_asset')
            ? (string) (nps_resolve_game_db_asset($iconRaw) ?? '')
            : '';
        if ($icon === '') {
            $icon = (string) nps_b2_cdn_url("site/images/{$normalizedTitleId}.jpg");
        }

        return [
            'title' => $title,
            'icon' => $icon,
            'gamedata_found' => $gamedataFound,
        ];
    }

    private function resolveB2ObjectSize(string $path): int
    {
        $normalized = trim($path, '/');
        if ($normalized === '') {
            return 0;
        }

        return (int) Cache::remember('admin:b2:object-size:v1:' . md5($normalized), now()->addHours(6), function () use ($normalized): int {
            try {
                if (!Storage::disk('b2')->exists($normalized)) {
                    return 0;
                }

                return max(0, (int) Storage::disk('b2')->size($normalized));
            } catch (\Throwable $e) {
                Log::warning('Admin B2 object size lookup failed', [
                    'path' => $normalized,
                    'error' => $e->getMessage(),
                ]);

                return 0;
            }
        });
    }

    private function formatBytesForAdmin(int $bytes): string
    {
        if ($bytes <= 0) {
            return '';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) $bytes;
        $unitIndex = 0;
        while ($value >= 1024 && $unitIndex < count($units) - 1) {
            $value /= 1024;
            $unitIndex++;
        }

        return number_format($value, $unitIndex === 0 ? 0 : 2, ',', '.') . ' ' . $units[$unitIndex];
    }

    private function resolveB2BasePathByTitleId(string $titleId): ?string
    {
        $normalizedTitleId = nps_normalize_titleid($titleId);
        if ($normalizedTitleId === null) {
            return null;
        }

        $cacheKey = 'admin:b2:base-path:titleid:' . $normalizedTitleId;
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $resolved = $this->pickBestB2BasePath($normalizedTitleId, $this->listB2TitlePathsByTitleId($normalizedTitleId));
        if ($resolved !== null) {
            Cache::put($cacheKey, $resolved, now()->addMinutes(15));
        }

        return $resolved;
    }

    /**
     * @param array<int,string> $paths
     */
    private function pickBestB2BasePath(string $titleId, array $paths): ?string
    {
        $bestPath = null;
        $bestScore = -1;

        foreach ($paths as $path) {
            $normalized = trim(str_replace('\\', '/', (string)$path), '/');
            if ($normalized === '') {
                continue;
            }

            $score = $this->scoreB2BasePath($normalized, $titleId);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestPath = $normalized;
            }
        }

        return $bestScore >= 0 ? $bestPath : null;
    }

    private function scoreB2BasePath(string $path, string $titleId): int
    {
        if (!preg_match('/\.(nsp|nsz|xci|xcz|ncz)$/i', $path)) {
            return -1000;
        }

        $lower = strtolower($path);
        $score = 0;

        if (str_contains($lower, '/games/')) {
            $score += 10;
        }
        if (str_contains($lower, '/' . strtolower($titleId) . '/')) {
            $score += 30;
        }
        if (str_contains($lower, '/base/')) {
            $score += 100;
        }
        if (str_contains($lower, '/updates/') || str_contains($lower, '/update/')) {
            $score -= 80;
        }
        if (str_contains($lower, '/dlc/')) {
            $score -= 80;
        }
        if (str_contains($lower, '[v0]')) {
            $score += 20;
        }
        if (str_ends_with($lower, '.nsz')) {
            $score += 8;
        } elseif (str_ends_with($lower, '.nsp')) {
            $score += 6;
        } elseif (str_ends_with($lower, '.xcz')) {
            $score += 5;
        } elseif (str_ends_with($lower, '.xci')) {
            $score += 4;
        } elseif (str_ends_with($lower, '.ncz')) {
            $score += 2;
        }

        return $score;
    }

    private function extractB2ProgramIdFromItem(array $item): string
    {
        $id = nps_normalize_titleid((string) ($item['id'] ?? ''));
        if ($id !== null) {
            return $id;
        }

        $source = rawurldecode((string) ($item['url'] ?? '') . ' ' . (string) ($item['name'] ?? ''));
        if (preg_match('/([A-F0-9]{16})/i', $source, $matches)) {
            return strtoupper($matches[1]);
        }

        return '';
    }

    private function extractB2VersionIntFromItem(array $item): int
    {
        $source = rawurldecode((string) ($item['url'] ?? '') . ' ' . (string) ($item['name'] ?? ''));

        if (preg_match('/\[v(\d+)\]/i', $source, $matches)) {
            return (int) $matches[1];
        }

        if (preg_match('/\bv(\d+)\b/i', $source, $matches)) {
            return (int) $matches[1];
        }

        return 0;
    }

    private function parseSizeToBytes(?string $sizeString): int
    {
        $sizeString = trim((string) $sizeString);
        if ($sizeString === '') {
            return 0;
        }

        if (!preg_match('/([\d\.]+)\s*(KB|MB|GB|TB)/i', $sizeString, $matches)) {
            return 0;
        }

        $value = (float) $matches[1];
        $unit = strtoupper($matches[2]);

        return match ($unit) {
            'KB' => (int) round($value * 1024),
            'MB' => (int) round($value * 1024 * 1024),
            'GB' => (int) round($value * 1024 * 1024 * 1024),
            'TB' => (int) round($value * 1024 * 1024 * 1024 * 1024),
            default => 0,
        };
    }

    /**
     * Estatísticas aproximadas do B2 com base no catálogo local + download_grants.
     * Não depende da API de origem do B2 e serve como referência operacional na UI.
     *
     * @return array<string,mixed>
     */
    private function fetchB2InfraStats(): array
    {
        $snapshot = $this->loadInfraStorageSnapshot();
        if (is_array($snapshot['b2'] ?? null)) {
            return $snapshot['b2'];
        }

        return Cache::remember('infra:b2:stats', now()->addMinutes(5), function (): array {
            $usdToBrl = (float) env('B2_USD_TO_BRL', env('INFRA_USD_BRL', 5.15));
            $storageUsdPerGb = (float) env('B2_STORAGE_USD_PER_GB_MONTH', 0.006);
            $egressUsdPerGb = (float) env('B2_EGRESS_USD_PER_GB', 0.01);
            $referenceMonthlyUsd = max(0.0, (float) (Setting::get('b2_monthly_estimated_usd', env('B2_MONTHLY_ESTIMATED_USD', 90))));
            $bytesPerGb = 1024 ** 3;

            $baseStorageBytes = (int) Game::query()
                ->where('storage_provider', 'b2')
                ->selectRaw('COALESCE(SUM(COALESCE(fileSize, 0)), 0) as total')
                ->value('total');
            $updateStorageBytes = (int) GameUpdate::query()
                ->where('storage_provider', 'b2')
                ->selectRaw('COALESCE(SUM(CASE WHEN COALESCE(fileSize, 0) > 0 THEN fileSize ELSE COALESCE(size_bytes, 0) END), 0) as total')
                ->value('total');
            $dlcStorageBytes = (int) GameDlc::query()
                ->where('storage_provider', 'b2')
                ->selectRaw('COALESCE(SUM(CASE WHEN COALESCE(fileSize, 0) > 0 THEN fileSize ELSE COALESCE(size_bytes, 0) END), 0) as total')
                ->value('total');

            $storageBytes = max(0, $baseStorageBytes + $updateStorageBytes + $dlcStorageBytes);

            $egressBytesMonth = null;
            $egressMode = strtolower(trim((string) env('B2_INFRA_EGRESS_MODE', 'off')));
            if ($egressMode === 'grants_sample') {
                try {
                    $monthStart = now()->startOfMonth();
                    $monthEnd = now()->endOfMonth();

                    $egressBytesMonth = (int) DownloadGrant::query()
                        ->whereBetween('created_at', [$monthStart, $monthEnd])
                        ->where(function ($q) {
                            $q->whereExists(function ($sub) {
                                $sub->select(DB::raw(1))
                                    ->from('games')
                                    ->whereColumn('games.url', 'download_grants.file_id')
                                    ->where('games.storage_provider', 'b2');
                            })->orWhereExists(function ($sub) {
                                $sub->select(DB::raw(1))
                                    ->from('game_updates')
                                    ->whereColumn('game_updates.url', 'download_grants.file_id')
                                    ->where('game_updates.storage_provider', 'b2');
                            })->orWhereExists(function ($sub) {
                                $sub->select(DB::raw(1))
                                    ->from('game_dlcs')
                                    ->whereColumn('game_dlcs.url', 'download_grants.file_id')
                                    ->where('game_dlcs.storage_provider', 'b2');
                            });
                        })
                        ->sum('bytes_accounted');
                } catch (\Throwable $e) {
                    Log::warning('B2 infra egress estimation skipped due to query failure', ['error' => $e->getMessage()]);
                    $egressBytesMonth = null;
                }
            }

            $storageUsd = round(($storageBytes / $bytesPerGb) * $storageUsdPerGb, 4);
            $egressUsd = $egressBytesMonth === null
                ? 0.0
                : round(($egressBytesMonth / $bytesPerGb) * $egressUsdPerGb, 4);

            return [
                'storage_bytes' => $storageBytes,
                'egress_bytes_month' => $egressBytesMonth === null ? null : max(0, $egressBytesMonth),
                'costs' => [
                    'storage_usd' => round($storageUsd, 2),
                    'storage_brl' => round($storageUsd * $usdToBrl, 2),
                    'egress_usd' => $egressBytesMonth === null ? null : round($egressUsd, 2),
                    'egress_brl' => $egressBytesMonth === null ? null : round($egressUsd * $usdToBrl, 2),
                ],
                'fx_brl_per_usd' => $usdToBrl,
                'rates' => [
                    'storage_usd_per_gb_month' => $storageUsdPerGb,
                    'egress_usd_per_gb' => $egressUsdPerGb,
                ],
                'reference_monthly_usd' => round($referenceMonthlyUsd, 2),
                'reference_monthly_brl' => round($referenceMonthlyUsd * $usdToBrl, 2),
                'month_key' => now()->format('Y-m'),
                'estimated' => true,
                'egress_mode' => $egressMode,
            ];
        });
    }

    /**
     * @return array<string,mixed>|null
     */
    private function loadInfraStorageSnapshot(): ?array
    {
        $cached = Cache::get('infra:storage:stats:snapshot');
        if (is_array($cached)) {
            return $cached;
        }

        $raw = (string) Setting::get('infra_storage_stats_snapshot', '');
        if ($raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }

        Cache::put('infra:storage:stats:snapshot', $decoded, now()->addMinutes(20));
        return $decoded;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function loadB2ReconciliationSnapshot(): ?array
    {
        $cached = Cache::get('infra:b2:reconciliation:snapshot');
        if (is_array($cached)) {
            return $cached;
        }

        $raw = (string) Setting::get('infra_b2_reconciliation_snapshot', '');
        if ($raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }

        Cache::put('infra:b2:reconciliation:snapshot', $decoded, now()->addHours(8));
        return $decoded;
    }

    public function mailTemplates()
    {
        $settings = Setting::pluck('value', 'key')->all();
        $specs = $this->mailTemplateSpecs();

        return view('admin.mail-templates', compact('settings', 'specs'));
    }

    public function maintenance()
    {
        $actions = [
            [
                'key' => 'cache_refresh',
                'title' => 'Limpar caches da aplicacao',
                'description' => 'Executa cache:clear, view:clear, config:clear e route:clear.',
                'tone' => 'warning',
            ],
            [
                'key' => 'forwarders_sync',
                'title' => 'Sincronizar forwarders',
                'description' => 'Executa o sync de forwarders e aplica migrations pendentes com force.',
                'tone' => 'info',
            ],
            [
                'key' => 'queue_flush',
                'title' => 'Esvaziar fila',
                'description' => 'Executa queue:flush. Use apenas em incidente operacional.',
                'tone' => 'danger',
            ],
        ];

        $logs = AdminActionLog::query()
            ->with('user:id,name,email')
            ->where('domain', 'governance')
            ->latest()
            ->limit(50)
            ->get();

        return view('admin.maintenance', compact('actions', 'logs'));
    }

    public function runMaintenanceAction(Request $request)
    {
        $data = $request->validate([
            'action' => 'required|in:cache_refresh,forwarders_sync,queue_flush',
        ]);

        $action = (string) $data['action'];
        $actor = $request->user();
        $summary = null;
        $context = [];

        if ($action === 'cache_refresh') {
            Artisan::call('cache:clear');
            Artisan::call('view:clear');
            Artisan::call('config:clear');
            Artisan::call('route:clear');
            $summary = 'Caches da aplicacao limpos manualmente.';
        } elseif ($action === 'forwarders_sync') {
            Artisan::call('forwarders:sync');
            Artisan::call('migrate', ['--force' => true]);
            $summary = 'Sync de forwarders executado com migrate --force.';
        } elseif ($action === 'queue_flush') {
            Artisan::call('queue:flush');
            $summary = 'Fila limpada manualmente.';
        }

        $context['artisan_exit_code'] = Artisan::output();

        AdminActionLog::query()->create([
            'user_id' => $actor?->id,
            'action' => 'maintenance.' . $action,
            'domain' => 'governance',
            'target' => 'admin-maintenance',
            'summary' => $summary,
            'context' => $context,
        ]);

        Log::warning('Admin maintenance action executed', [
            'action' => $action,
            'user_id' => $actor?->id,
            'user_email' => $actor?->email,
            'summary' => $summary,
        ]);

        return redirect()
            ->route('admin.maintenance.index')
            ->with('success', 'Ação de manutenção executada e auditada com sucesso.');
    }

    public function runDatabaseBackup(Request $request)
    {
        abort_unless(AdminGovernance::canAccessDomain($request->user(), 'infra'), 403);

        $skipUpload = $request->boolean('skip_upload');
        $arguments = [
            '--user' => 4809,
            '--keep' => 15,
            '--b2-path' => 'database backups',
        ];

        if ($skipUpload) {
            $arguments['--skip-upload'] = true;
        }

        $exitCode = Artisan::call('backup:database-gdrive', $arguments);
        $output = trim(Artisan::output());

        if ($exitCode !== 0) {
            return redirect()
                ->route('admin.dashboard')
                ->with('error', $output !== '' ? $output : 'Falha ao executar o backup manual.');
        }

        return redirect()
            ->route('admin.dashboard')
            ->with('success', $output !== '' ? $output : 'Backup executado com sucesso.');
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'donation_cost_storage' => 'nullable|numeric|min:0',
            'donation_cost_egress' => 'nullable|numeric|min:0',
            'donation_cost_vps' => 'nullable|numeric|min:0',
            'donation_cost_maintenance' => 'nullable|numeric|min:0',
            'donation_cost_support' => 'nullable|numeric|min:0',
            'donation_initial_carryover' => 'nullable|numeric',
            'donation_carryover_start_ym' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'community_b2_fallback_enabled' => 'nullable|boolean',
            'community_b2_fallback_min_downloads' => 'nullable|integer|min:0|max:1000000',
            'community_b2_fallback_keywords' => 'nullable|string|max:4000',
            'premium_enabled_providers' => 'nullable|array',
            'premium_enabled_providers.*' => 'string|in:b2',
            'premium_provider_priority' => 'nullable|array',
            'premium_provider_priority.*' => 'nullable|integer|min:1|max:99',
        ]);

        $data['community_b2_fallback_enabled'] = $request->boolean('community_b2_fallback_enabled') ? '1' : '0';
        $data['community_b2_fallback_min_downloads'] = (string) (int) ($data['community_b2_fallback_min_downloads'] ?? 180);
        $data['community_b2_fallback_keywords'] = trim((string) ($data['community_b2_fallback_keywords'] ?? ''));
        $enabledPremiumProviders = $this->orderedPremiumProviders(
            selectedProviders: (array) ($data['premium_enabled_providers'] ?? []),
            priorityInput: (array) ($data['premium_provider_priority'] ?? []),
            fallbackOrder: StorageProviderCatalog::premium()
        );
        $data['premium_enabled_providers'] = json_encode($enabledPremiumProviders, JSON_UNESCAPED_UNICODE);

        foreach ($data as $key => $value) {
            if ($value !== null) {
                Setting::set($key, $value);
            }
        }
        Cache::forget('storage_provider_catalog:premium_enabled');

        $transparencyService = app(DonationTransparencyService::class);
        $transparencyService->refreshCurrentMonthSnapshot();
        $transparencyService->lockPastMonths();

        return redirect()->back()->with('success', 'Configurações atualizadas com sucesso.');
    }

    /**
     * @param array<int,string> $selectedProviders
     * @param array<string,mixed> $priorityInput
     * @param array<int,string> $fallbackOrder
     * @return array<int,string>
     */
    private function orderedPremiumProviders(array $selectedProviders, array $priorityInput = [], array $fallbackOrder = []): array
    {
        $available = StorageProviderCatalog::availablePremium();
        $availableMap = array_flip($available);

        $selected = collect($selectedProviders)
            ->map(fn ($provider) => StorageProviderCatalog::normalize((string) $provider))
            ->filter(fn ($provider) => isset($availableMap[$provider]))
            ->unique()
            ->values()
            ->all();

        if ($selected === []) {
            $normalizedFallback = collect($fallbackOrder)
                ->map(fn ($provider) => StorageProviderCatalog::normalize((string) $provider))
                ->filter(fn ($provider) => isset($availableMap[$provider]))
                ->values()
                ->all();

            return $normalizedFallback !== [] ? $normalizedFallback : ['b2'];
        }

        $priorityMap = collect($priorityInput)
            ->mapWithKeys(function ($position, $provider) use ($availableMap) {
                $normalized = StorageProviderCatalog::normalize((string) $provider);
                if (!isset($availableMap[$normalized]) || !is_numeric($position)) {
                    return [];
                }

                return [$normalized => max(1, (int) $position)];
            })
            ->all();

        $fallbackRank = [];
        $cursor = 0;

        foreach ($fallbackOrder as $provider) {
            $normalized = StorageProviderCatalog::normalize((string) $provider);
            if (!isset($availableMap[$normalized]) || isset($fallbackRank[$normalized])) {
                continue;
            }

            $fallbackRank[$normalized] = $cursor++;
        }

        usort($selected, function (string $a, string $b) use ($priorityMap, $fallbackRank, $availableMap): int {
            $aPriority = $priorityMap[$a] ?? 999;
            $bPriority = $priorityMap[$b] ?? 999;
            if ($aPriority !== $bPriority) {
                return $aPriority <=> $bPriority;
            }

            $aFallback = $fallbackRank[$a] ?? 999;
            $bFallback = $fallbackRank[$b] ?? 999;
            if ($aFallback !== $bFallback) {
                return $aFallback <=> $bFallback;
            }

            return ($availableMap[$a] ?? 999) <=> ($availableMap[$b] ?? 999);
        });

        return array_values($selected);
    }

    public function lockDonationMonth(Request $request)
    {
        $data = $request->validate([
            'month_key' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ]);

        $monthKey = (string) $data['month_key'];
        $month = Carbon::createFromFormat('Y-m', $monthKey)->startOfMonth();

        $transparencyService = app(DonationTransparencyService::class);
        $transparencyService->monthlySnapshot($month);

        $row = DonationMonthlyCost::query()->where('month_key', $monthKey)->first();
        if (!$row) {
            return redirect()->back()->with('error', 'Não foi possível localizar o snapshot do mês informado.');
        }

        if ($row->is_locked) {
            return redirect()->back()->with('info', "O mês {$monthKey} já está fechado.");
        }

        $row->is_locked = true;
        $row->locked_at = now();
        $row->save();

        return redirect()->back()->with('success', "Mês {$monthKey} fechado manualmente com sucesso.");
    }

    public function updateMailTemplates(Request $request)
    {
        $data = $request->validate([
            'mail_donation_announcement_subject' => 'nullable|string|max:255',
            'mail_donation_announcement_body' => 'nullable|string',
            'mail_donation_reminder_subject' => 'nullable|string|max:255',
            'mail_donation_reminder_body' => 'nullable|string',
            'mail_donation_thank_you_subject' => 'nullable|string|max:255',
            'mail_donation_thank_you_body' => 'nullable|string',
            'mail_donation_version_subject' => 'nullable|string|max:255',
            'mail_donation_version_body' => 'nullable|string',
            'mail_donation_news_subject' => 'nullable|string|max:255',
            'mail_donation_news_body' => 'nullable|string',
        ]);

        foreach ($data as $key => $value) {
            Setting::set($key, $value ?? '');
        }

        return redirect()->route('admin.settings.mail')->with('success', 'Templates de e-mail atualizados!');
    }

    public function sendMailTemplate(Request $request)
    {
        $data = $request->validate([
            'template' => 'required|in:announcement,reminder,thank_you,version,news',
        ]);

        if ($data['template'] === 'thank_you') {
            return redirect()->route('admin.settings.mail')->with(
                'warning',
                'O template de agradecimento é automático por nova doação aprovada e não pode ser disparado manualmente.'
            );
        }

        $usersQuery = User::query()
            ->whereNotNull('email')
            ->where('email', '<>', '');
        $recipients = (clone $usersQuery)->count();
        if ($recipients === 0) {
            return redirect()->route('admin.settings.mail')->with(
                'warning',
                'Nenhum usuário com e-mail válido encontrado.'
            );
        }

        SendManualTemplateMailJob::dispatch($data['template']);

        return redirect()->route('admin.settings.mail')->with(
            'success',
            'Disparo de e-mails iniciado em background. Você pode continuar usando o painel enquanto o envio é processado.'
        );
    }

    public function importB2(Request $request)
    {
        return $this->dispatchB2RealImportJob(
            request: $request,
            mode: 'complete',
            operation: 'import_b2_real_complete',
            operationLabel: 'Importando B2 Real Completo',
            queuedLogMessage: 'Job de importacao B2 real completo enfileirado.',
            successMessage: 'Importação B2 real completa iniciada em background.'
        );
    }

    public function importB2OnlyNew(Request $request)
    {
        return $this->dispatchB2RealImportJob(
            request: $request,
            mode: 'only_new',
            operation: 'import_b2_real_only_new',
            operationLabel: 'Importando B2 Apenas Novos',
            queuedLogMessage: 'Job de importacao B2 apenas novos enfileirado.',
            successMessage: 'Importação B2 real (apenas novos) iniciada em background.'
        );
    }

    private function dispatchB2RealImportJob(
        Request $request,
        string $mode,
        string $operation,
        string $operationLabel,
        string $queuedLogMessage,
        string $successMessage
    ) {
        $jobId = (string) Str::uuid();
        $ownerUserId = $this->resolveB2ImportOwnerId($request);

        if (!$ownerUserId) {
            Log::error('B2 real import blocked: no valid user found to attach imported files.', [
                'job_id' => $jobId,
                'requested_by' => (int) optional($request->user())->id,
                'mode' => $mode,
            ]);

            return response()->json([
                'message' => 'Falha no processamento: nenhum usuário disponível para importar os arquivos do B2.',
            ], 422);
        }

        $ownerId = (int) $ownerUserId;

        Cache::put("npshop:job:{$jobId}", [
            'status' => 'queued',
            'started_at' => now()->toIso8601String(),
            'owner_id' => $ownerId > 0 ? $ownerId : null,
            'total' => 0,
            'processed' => 0,
            'ok' => 0,
            'skip' => 0,
            'err' => 0,
            'current' => 'Aguardando worker da fila...',
            'logs' => [$queuedLogMessage],
            'errors' => [],
            'operation' => $operation,
            'operation_label' => $operationLabel,
        ], now()->addHours(6));

        if (config('queue.default') === 'sync') {
            ScanB2StorageJob::dispatchAfterResponse($jobId, $ownerUserId, $ownerId > 0 ? $ownerId : null, $mode);
        } else {
            ScanB2StorageJob::dispatch($jobId, $ownerUserId, $ownerId > 0 ? $ownerId : null, $mode);
        }

        return response()->json([
            'ok' => true,
            'message' => $successMessage,
            'job_id' => $jobId,
        ]);
    }

    public function cacheSwitchGameImages(Request $request)
    {
        $force = (bool) $request->boolean('force', false);
        $onlyMissing = $force ? false : (bool) $request->boolean('only_missing', true);

        if (config('queue.default') === 'sync') {
            CacheSwitchGameImagesJob::dispatchAfterResponse($onlyMissing, $force);
        } else {
            CacheSwitchGameImagesJob::dispatch($onlyMissing, $force);
        }

        $modeLabel = $force ? 'forçado (sobrescrevendo)' : ($onlyMissing ? 'somente faltantes' : 'completo');

        return redirect()->back()->with(
            'success',
            "Job de cache de imagens enfileirado em background ({$modeLabel})."
        );
    }

    public function cacheGameImages(Request $request)
    {
        return $this->cacheSwitchGameImages($request);
    }

    public function syncForwardersProgress(Request $request): JsonResponse
    {
        $jobId = (string) Str::uuid();
        $ownerId = (int) optional($request->user())->id;

        Cache::put("npshop:job:{$jobId}", [
            'status' => 'queued',
            'started_at' => now()->toIso8601String(),
            'owner_id' => $ownerId > 0 ? $ownerId : null,
            'total' => 0,
            'processed' => 0,
            'ok' => 0,
            'err' => 0,
            'current' => 'Aguardando worker da fila...',
            'logs' => [],
            'errors' => [],
            'operation' => 'sync_forwarders',
            'operation_label' => 'Sincronizando forwarders',
        ], now()->addHours(6));

        if (config('queue.default') === 'sync') {
            SyncForwardersProgressJob::dispatchAfterResponse($jobId, $ownerId);
        } else {
            SyncForwardersProgressJob::dispatch($jobId, $ownerId);
        }

        return response()->json([
            'message' => 'Sincronização de forwarders iniciada.',
            'job_id' => $jobId,
        ]);
    }

    public function enrichForwardersProgress(Request $request): JsonResponse
    {
        $jobId = (string) Str::uuid();
        $ownerId = (int) optional($request->user())->id;
        $limit = max(1, (int) $request->integer('limit', 500));
        $onlyMissing = (bool) $request->boolean('only_missing', true);
        $fromLibrary = (bool) $request->boolean('from_library', true);

        Cache::put("npshop:job:{$jobId}", [
            'status' => 'queued',
            'started_at' => now()->toIso8601String(),
            'owner_id' => $ownerId > 0 ? $ownerId : null,
            'total' => 0,
            'processed' => 0,
            'ok' => 0,
            'err' => 0,
            'current' => 'Aguardando worker da fila...',
            'logs' => [],
            'errors' => [],
            'operation' => 'enrich_forwarders',
            'operation_label' => 'Enriquecendo forwarders via IGDB',
        ], now()->addHours(6));

        if (config('queue.default') === 'sync') {
            EnrichRetroMetadataBatchJob::dispatchAfterResponse($jobId, $ownerId, $limit, $fromLibrary, $onlyMissing);
        } else {
            EnrichRetroMetadataBatchJob::dispatch($jobId, $ownerId, $limit, $fromLibrary, $onlyMissing);
        }

        return response()->json([
            'message' => 'Enriquecimento de forwarders iniciado.',
            'job_id' => $jobId,
        ]);
    }

    public function enrichSwitchIgdbProgress(Request $request): JsonResponse
    {
        $jobId = (string) Str::uuid();
        $ownerId = (int) optional($request->user())->id;
        $limit = max(1, (int) $request->integer('limit', 300));
        $onlyMissing = (bool) $request->boolean('only_missing', true);

        Cache::put("npshop:job:{$jobId}", [
            'status' => 'queued',
            'started_at' => now()->toIso8601String(),
            'owner_id' => $ownerId > 0 ? $ownerId : null,
            'total' => 0,
            'processed' => 0,
            'ok' => 0,
            'err' => 0,
            'current' => 'Aguardando worker da fila...',
            'logs' => [],
            'errors' => [],
            'operation' => 'enrich_switch_igdb',
            'operation_label' => 'Enriquecendo jogos Switch via IGDB',
        ], now()->addHours(6));

        if (config('queue.default') === 'sync') {
            EnrichSwitchIgdbBatchJob::dispatchAfterResponse($jobId, $ownerId, $limit, $onlyMissing);
        } else {
            EnrichSwitchIgdbBatchJob::dispatch($jobId, $ownerId, $limit, $onlyMissing);
        }

        return response()->json([
            'message' => 'Enriquecimento de jogos Switch via IGDB iniciado.',
            'job_id' => $jobId,
        ]);
    }

    public function analyzeTinfoilProgress(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title_id' => 'nullable|string|max:32',
            'mode' => 'nullable|string|in:single,missing,all,full',
            'limit' => 'nullable|integer|min:1|max:1000',
        ]);

        $mode = (string) ($data['mode'] ?? 'single');
        $titleId = nps_normalize_titleid((string) ($data['title_id'] ?? ''));
        $limit = max(1, (int) ($data['limit'] ?? 200));
        $ownerId = (int) optional($request->user())->id;

        if (in_array($mode, ['missing', 'all', 'full'], true)) {
            $query = Game::query()
                ->selectRaw('DISTINCT UPPER(TRIM(titleid)) as titleid')
                ->where('status', 'active')
                ->where(function ($builder) {
                    $builder->whereRaw('LOWER(COALESCE(console, "")) like ?', ['%switch%'])
                        ->orWhereNotNull('eshop_nsuid');
                })
                ->whereRaw("UPPER(TRIM(titleid)) REGEXP '^[0-9A-F]{16}$'")
                ->orderBy('titleid');

            if ($mode === 'missing' && Schema::hasTable('module_builds')) {
                $query->whereNotExists(function ($moduleBuilds) {
                    $moduleBuilds->select(DB::raw(1))
                        ->from('module_builds as mb')
                        ->whereRaw('UPPER(TRIM(mb.title_id)) = UPPER(TRIM(games.titleid))')
                        ->where($this->tinfoilCatalogScope('mb'));
                });
            }

            if (in_array($mode, ['missing', 'all'], true)) {
                $query->limit($limit);
            }

            $titleIds = $query->pluck('titleid')->values()->all();
        } else {
            $titleIds = $titleId ? [$titleId] : [];
        }

        if ($titleIds === []) {
            return response()->json([
                'message' => 'Informe um TitleID válido ou use o modo de lote.',
            ], 422);
        }

        $jobId = (string) Str::uuid();

        Cache::put("npshop:job:{$jobId}", [
            'status' => 'queued',
            'started_at' => now()->toIso8601String(),
            'owner_id' => $ownerId > 0 ? $ownerId : null,
            'total' => count($titleIds),
            'processed' => 0,
            'ok' => 0,
            'err' => 0,
            'current' => 'Aguardando worker da fila...',
            'logs' => [],
            'errors' => [],
            'operation' => 'analyze_tinfoil_titles',
            'operation_label' => 'Analisando patches/cheats via Tinfoil',
        ], now()->addHours(6));

        if (config('queue.default') === 'sync') {
            AnalyzeTinfoilTitlesJob::dispatchAfterResponse($jobId, $ownerId, $titleIds);
        } else {
            AnalyzeTinfoilTitlesJob::dispatch($jobId, $ownerId, $titleIds);
        }

        return response()->json([
            'message' => match ($mode) {
                'missing' => 'Análise dos títulos sem dados Tinfoil iniciada.',
                'all' => 'Análise em lote da Tinfoil iniciada.',
                'full' => 'Análise completa da base Tinfoil iniciada.',
                default => 'Análise da Tinfoil iniciada para o TitleID informado.',
            },
            'job_id' => $jobId,
        ]);
    }

    public function syncNintendoEshopProgress(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mode' => 'nullable|string|in:pending,linked,full',
            'region' => 'nullable|string|max:10',
            'limit' => 'nullable|integer|min:1|max:5000',
            'query' => 'nullable|string|max:255',
        ]);

        $mode = strtolower(trim((string) ($data['mode'] ?? 'pending'))) ?: 'pending';
        $region = strtoupper(trim((string) ($data['region'] ?? 'BR'))) ?: 'BR';
        $limit = max(1, (int) ($data['limit'] ?? 120));
        $query = trim((string) ($data['query'] ?? ''));
        $ownerId = (int) optional($request->user())->id;
        $jobId = (string) Str::uuid();

        Cache::put("npshop:job:{$jobId}", [
            'status' => 'queued',
            'started_at' => now()->toIso8601String(),
            'owner_id' => $ownerId > 0 ? $ownerId : null,
            'total' => 0,
            'processed' => 0,
            'ok' => 0,
            'err' => 0,
            'current' => 'Aguardando worker da fila...',
            'logs' => [],
            'errors' => [],
            'operation' => 'sync_nintendo_eshop',
            'operation_label' => 'Sincronizando eShop oficial',
        ], now()->addHours(6));

        if (config('queue.default') === 'sync') {
            SyncNintendoEshopProgressJob::dispatchAfterResponse($jobId, $ownerId, $region, $mode, $limit, $query);
        } else {
            SyncNintendoEshopProgressJob::dispatch($jobId, $ownerId, $region, $mode, $limit, $query);
        }

        return response()->json([
            'message' => match ($mode) {
                'linked' => "Atualização da eShop {$region} para títulos já vinculados iniciada.",
                'full' => "Sincronização completa da eShop {$region} iniciada.",
                default => "Sincronização da eShop {$region} para títulos pendentes iniciada.",
            },
            'job_id' => $jobId,
        ]);
    }

    private function performProviderVerification(string $provider, Game $game): array
    {
        $owner = $game->user;
        if (!$owner) {
            return [false, 'Jogo sem usuário dono vinculado.'];
        }

        $reference = $this->extractProviderReference($provider, (string)$game->url);
        if ($reference === '') {
            return [false, 'URL/ID do arquivo ausente no jogo.'];
        }

        return match ($provider) {
            'google' => [
                app(GoogleDriveProvider::class)->fileExists($owner, $reference),
                "ref={$reference}",
            ],
            'onedrive' => [
                app(OneDriveProvider::class)->fileExists($owner, $reference),
                "ref={$reference}",
            ],
            'b2' => [
                app(B2StorageProvider::class)->fileExists($owner, $reference),
                "path={$reference}",
            ],
            default => [false, "Provider '{$provider}' sem verificação manual implementada."],
        };
    }

    private function buildTinfoilIntegrityCoverage(SwitchCheatResolver $resolver): array
    {
        $tinfoilScope = function ($query) {
            $query->where('notes', 'Analisado via tinfoil.media')
                ->orWhereRaw("LOWER(COALESCE(CAST(metadata AS CHAR), '')) LIKE '%\"tinfoil\"%'");
        };

        $titlePage = DB::table('module_builds')
            ->select('title_id')
            ->where($tinfoilScope)
            ->groupBy('title_id')
            ->orderBy('title_id')
            ->paginate(15, ['title_id'], 'tinfoil_page');

        $titleIds = collect($titlePage->items())
            ->pluck('title_id')
            ->map(fn ($value) => nps_normalize_titleid((string) $value))
            ->filter()
            ->values();

        if ($titleIds->isEmpty()) {
            return [
                'stats' => [
                    'analyzed_titles' => 0,
                    'known_switch_titles' => (int) Game::query()
                        ->where('status', 'active')
                        ->where(function ($builder) {
                            $builder->whereRaw('LOWER(COALESCE(console, "")) like ?', ['%switch%'])
                                ->orWhereNotNull('eshop_nsuid');
                        })
                        ->whereRaw("UPPER(TRIM(titleid)) REGEXP '^[0-9A-F]{16}$'")
                        ->distinct('titleid')
                        ->count('titleid'),
                    'patches_total' => 0,
                    'patches_with_catalog_match' => 0,
                    'patches_with_cheats' => 0,
                ],
                'reports' => collect(),
                'pagination' => $titlePage,
            ];
        }

        $moduleBuilds = ModuleBuild::query()
            ->whereIn(DB::raw('UPPER(TRIM(title_id))'), $titleIds->all())
            ->where($tinfoilScope)
            ->orderBy('title_id')
            ->orderBy('id')
            ->get();

        $games = Game::query()
            ->whereIn(DB::raw('UPPER(TRIM(titleid))'), $titleIds->all())
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->orderByRaw("COALESCE(title, '') ASC")
            ->get()
            ->groupBy(fn (Game $game) => strtoupper(trim((string) $game->titleid)));

        $updates = GameUpdate::query()
            ->whereIn(DB::raw('UPPER(TRIM(base_title_id))'), $titleIds->all())
            ->orderByDesc('version_int')
            ->get()
            ->groupBy(fn (GameUpdate $update) => strtoupper(trim((string) $update->base_title_id)));

        $cheatCountsByVersion = Cheat::query()
            ->whereIn(DB::raw('UPPER(TRIM(titleid))'), $titleIds->all())
            ->where('category', 'tinfoil.media')
            ->get()
            ->groupBy(fn (Cheat $cheat) => strtoupper(trim((string) $cheat->titleid)))
            ->map(function ($titleCheats) {
                return $titleCheats
                    ->groupBy(function (Cheat $cheat) {
                        $version = trim((string) data_get($cheat->metadata, 'tinfoil.patch_version', ''));
                        if ($version === '' && preg_match('/\b(v\d+)\b/i', (string) $cheat->description, $matches)) {
                            $version = strtoupper($matches[1]);
                        }

                        return strtoupper($version !== '' ? $version : 'SEM_VERSAO');
                    })
                    ->map->count();
            });

        $reports = $moduleBuilds
            ->groupBy('title_id')
            ->map(function ($rows, string $titleId) use ($games, $updates, $cheatCountsByVersion, $resolver) {
                $baseGame = $games->get($titleId)?->first();
                $title = trim((string) ($baseGame?->title ?? '')) ?: (string) ($rows->first()->name ?? Game::resolveTitleByTitleId($titleId, $titleId));
                $titleUpdates = $updates->get($titleId, collect());
                $versionCheatCounts = $cheatCountsByVersion->get($titleId, collect());
                $hasBaseGame = $baseGame !== null;

                $patches = $rows->flatMap(function (ModuleBuild $build) use ($titleId, $titleUpdates, $versionCheatCounts, $resolver, $hasBaseGame) {
                    $meta = is_array($build->metadata) ? $build->metadata : [];
                    $tinfoil = is_array($meta['tinfoil'] ?? null) ? $meta['tinfoil'] : [];
                    $versions = collect($tinfoil['versions'] ?? [])
                        ->filter(fn ($value) => trim((string) $value) !== '')
                        ->values();

                    if ($versions->isEmpty()) {
                        $fallbackVersion = trim((string) ($tinfoil['version'] ?? ''));
                        if ($fallbackVersion !== '') {
                            $versions = collect([$fallbackVersion]);
                        }
                    }

                    $buildId = strtoupper(trim((string) ($tinfoil['build_id'] ?? $build->build_id ?? '')));
                    $patchDates = is_array($tinfoil['patch_dates'] ?? null) ? $tinfoil['patch_dates'] : [];
                    $updateCount = $titleUpdates->count();

                    return $versions->map(function (string $versionLabel) use ($titleId, $titleUpdates, $versionCheatCounts, $resolver, $hasBaseGame, $buildId, $tinfoil, $patchDates, $updateCount, $build) {
                        $matchingUpdates = [];
                        $expectedVersionInt = $this->mapTinfoilPatchToVersionInt($versionLabel);
                        $expectedProgramId = $this->mapBaseTitleIdToUpdateProgramId($titleId);

                        foreach ($titleUpdates as $update) {
                            $resolvedBuildId = $resolver->buildIdForVersion($titleId, (int) ($update->version_int ?? 0));
                            $matchesBuildId = $resolvedBuildId && $resolvedBuildId === $buildId;
                            $matchesVersionInt = $expectedVersionInt !== null
                                && (int) ($update->version_int ?? 0) === $expectedVersionInt;

                            if ($matchesBuildId || $matchesVersionInt) {
                                $matchingUpdates[] = [
                                    'id' => (int) $update->id,
                                    'version' => trim((string) ($update->version ?? '')) ?: ('v' . (int) ($update->version_int ?? 0)),
                                    'version_int' => (int) ($update->version_int ?? 0),
                                    'match_reason' => $matchesBuildId ? 'build_id' : 'version_int',
                                ];
                            }
                        }

                        $cheatCount = (int) ($versionCheatCounts->get(strtoupper($versionLabel)) ?? 0);
                        $catalogStatus = 'missing';
                        $catalogLabel = 'Sem update local';
                        $localPresence = strtoupper($versionLabel) === 'V0'
                            ? $hasBaseGame
                            : collect($titleUpdates)->contains(fn ($update) => $expectedVersionInt !== null && (int) ($update->version_int ?? 0) === $expectedVersionInt);
                        $localVersionLabel = $expectedVersionInt !== null ? '[v' . $expectedVersionInt . ']' : null;

                        if (strtoupper($versionLabel) === 'V0') {
                            $catalogStatus = $hasBaseGame ? 'base' : 'missing';
                            $catalogLabel = $hasBaseGame ? 'Base local' : 'Base ausente';
                        } elseif ($matchingUpdates !== []) {
                            $catalogStatus = 'matched';
                            $matchReason = collect($matchingUpdates)->pluck('match_reason')->contains('build_id')
                                ? 'BID'
                                : 'versão';
                            $catalogLabel = "Match por {$matchReason}";
                        } elseif ($updateCount > 0) {
                            $catalogStatus = 'unknown';
                            $catalogLabel = $expectedVersionInt !== null
                                ? "Há {$updateCount} update(s) locais, mas sem match de BID/versão"
                                : "Há {$updateCount} update(s) locais, mas sem BID local";
                        }

                        return [
                            'version' => $versionLabel,
                            'expected_version_int' => $expectedVersionInt,
                            'expected_version_label' => $localVersionLabel,
                            'expected_program_id' => $expectedProgramId,
                            'patch_date' => $patchDates[$versionLabel] ?? ($tinfoil['patch_date'] ?? null),
                            'build_id' => $buildId,
                            'build_short' => $tinfoil['build_id_short'] ?? ($buildId !== '' ? substr($buildId, 0, 16) : null),
                            'has_cheats' => $cheatCount > 0,
                            'cheat_count' => $cheatCount,
                            'has_catalog_match' => $matchingUpdates !== [],
                            'local_presence' => $localPresence,
                            'catalog_status' => $catalogStatus,
                            'catalog_label' => $catalogLabel,
                            'matching_updates' => $matchingUpdates,
                            'analyzed_at' => optional($build->updated_at)->toIso8601String(),
                        ];
                    });
                })->sortBy(function (array $patch) {
                    if (preg_match('/(\d+)/', (string) ($patch['version'] ?? ''), $matches)) {
                        return (int) $matches[1];
                    }

                    return PHP_INT_MAX;
                })->values();

                return [
                    'title_id' => $titleId,
                    'title' => $title,
                    'patch_total' => $patches->count(),
                    'patches_with_cheats' => $patches->where('has_cheats', true)->count(),
                    'patches_with_catalog_match' => $patches->where('has_catalog_match', true)->count(),
                    'patches' => $patches,
                ];
            })
            ->values();

        $knownSwitchTitles = (int) Game::query()
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->where(function ($builder) {
                $builder->whereRaw('LOWER(COALESCE(console, "")) like ?', ['%switch%'])
                    ->orWhereNotNull('eshop_nsuid');
            })
            ->whereRaw("UPPER(TRIM(titleid)) REGEXP '^[0-9A-F]{16}$'")
            ->distinct('titleid')
            ->count('titleid');

        return [
            'stats' => [
                'analyzed_titles' => (int) $titlePage->total(),
                'known_switch_titles' => $knownSwitchTitles,
                'patches_total' => (int) $reports->sum('patch_total'),
                'patches_with_catalog_match' => (int) $reports->sum('patches_with_catalog_match'),
                'patches_with_cheats' => (int) $reports->sum('patches_with_cheats'),
            ],
            'reports' => $reports,
            'pagination' => $titlePage,
        ];
    }

    private function buildEshopCoverageSummary(): array
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('eshop_titles')) {
            return [
                'enabled' => false,
                'stats' => [
                    'known_switch_titles' => 0,
                    'linked_titles' => 0,
                    'br_titles' => 0,
                    'priced_titles' => 0,
                    'missing_br_titles' => 0,
                ],
                'recent' => collect(),
            ];
        }

        $baseSwitchQuery = Game::query()
            ->where('status', 'active')
            ->where(function ($builder) {
                $builder->whereRaw('LOWER(COALESCE(console, "")) like ?', ['%switch%'])
                    ->orWhereNotNull('eshop_nsuid');
            })
            ->whereRaw("UPPER(TRIM(titleid)) REGEXP '^[0-9A-F]{16}$'");

        $knownSwitchTitles = (clone $baseSwitchQuery)->distinct('titleid')->count('titleid');
        $linkedTitles = (clone $baseSwitchQuery)
            ->whereNotNull('eshop_nsuid')
            ->whereRaw("TRIM(COALESCE(eshop_nsuid, '')) <> ''")
            ->distinct('titleid')
            ->count('titleid');

        $brTitles = (clone $baseSwitchQuery)
            ->whereExists(function ($eshop) {
                $eshop->select(DB::raw(1))
                    ->from('eshop_titles')
                    ->whereColumn('eshop_titles.nsuid', 'games.eshop_nsuid')
                    ->whereRaw("UPPER(TRIM(COALESCE(eshop_titles.region, ''))) = 'BR'");
            })
            ->distinct('titleid')
            ->count('titleid');

        $pricedTitles = (clone $baseSwitchQuery)
            ->whereExists(function ($eshop) {
                $eshop->select(DB::raw(1))
                    ->from('eshop_titles')
                    ->whereColumn('eshop_titles.nsuid', 'games.eshop_nsuid')
                    ->whereRaw("UPPER(TRIM(COALESCE(eshop_titles.region, ''))) = 'BR'")
                    ->where(function ($price) {
                        $price->whereNotNull('eshop_titles.price_discount')
                            ->orWhereNotNull('eshop_titles.price_base');
                    });
            })
            ->distinct('titleid')
            ->count('titleid');

        $missingBrTitles = (clone $baseSwitchQuery)
            ->where(function ($missing) {
                $missing->whereNull('games.eshop_nsuid')
                    ->orWhereRaw("TRIM(COALESCE(games.eshop_nsuid, '')) = ''")
                    ->orWhereNotExists(function ($eshop) {
                        $eshop->select(DB::raw(1))
                            ->from('eshop_titles')
                            ->whereColumn('eshop_titles.nsuid', 'games.eshop_nsuid')
                            ->whereRaw("UPPER(TRIM(COALESCE(eshop_titles.region, ''))) = 'BR'");
                    });
            })
            ->distinct('titleid')
            ->count('titleid');

        $recent = DB::table('games')
            ->join('eshop_titles', 'eshop_titles.nsuid', '=', 'games.eshop_nsuid')
            ->where('games.status', 'active')
            ->whereRaw("UPPER(TRIM(COALESCE(eshop_titles.region, ''))) = 'BR'")
            ->select([
                'games.titleid',
                'games.title',
                'eshop_titles.title as eshop_title',
                'eshop_titles.price_base',
                'eshop_titles.price_discount',
                'eshop_titles.currency',
                'eshop_titles.last_synced_at',
            ])
            ->orderByDesc('eshop_titles.last_synced_at')
            ->limit(8)
            ->get()
            ->map(fn ($row) => [
                'titleid' => (string) $row->titleid,
                'title' => trim((string) ($row->title ?: $row->eshop_title ?: '')) ?: (string) $row->titleid,
                'price_base' => $row->price_base !== null ? (float) $row->price_base : null,
                'price_discount' => $row->price_discount !== null ? (float) $row->price_discount : null,
                'currency' => trim((string) ($row->currency ?? '')) ?: null,
                'last_synced_at' => $row->last_synced_at,
            ]);

        return [
            'enabled' => true,
            'stats' => [
                'known_switch_titles' => (int) $knownSwitchTitles,
                'linked_titles' => (int) $linkedTitles,
                'br_titles' => (int) $brTitles,
                'priced_titles' => (int) $pricedTitles,
                'missing_br_titles' => (int) $missingBrTitles,
            ],
            'recent' => $recent,
        ];
    }

    private function mapTinfoilPatchToVersionInt(?string $patchLabel): ?int
    {
        $label = strtoupper(trim((string) $patchLabel));
        if (!preg_match('/^V(\d+)$/', $label, $matches)) {
            return null;
        }

        return (int) $matches[1] * 65536;
    }

    private function mapBaseTitleIdToUpdateProgramId(?string $titleId): ?string
    {
        $normalized = nps_normalize_titleid($titleId);
        if ($normalized === null) {
            return null;
        }

        return substr($normalized, 0, 13) . '800';
    }

    private function buildLocalIntegrityReports(): array
    {
        $baseJoin = function ($join) {
            $join->on(DB::raw('UPPER(TRIM(games.titleid))'), '=', DB::raw('UPPER(TRIM(game_updates.base_title_id))'));
        };
        $dlcBaseJoin = function ($join) {
            $join->on(DB::raw('UPPER(TRIM(games.titleid))'), '=', DB::raw('UPPER(TRIM(game_dlcs.base_title_id))'));
        };
        $missingRefFilter = function ($query, string $urlCol = 'url', string $driveCol = 'drive_file_id', string $bunnyCol = 'bunny_url') {
            $query->whereRaw("TRIM(COALESCE({$urlCol}, '')) = ''")
                ->whereRaw("TRIM(COALESCE({$driveCol}, '')) = ''");
            if ($bunnyCol !== '') {
                $query->whereRaw("TRIM(COALESCE({$bunnyCol}, '')) = ''");
            }
        };

        $orphanUpdates = DB::table('game_updates')
            ->leftJoin('games', $baseJoin)
            ->whereNull('games.id')
            ->orderByDesc('game_updates.id')
            ->limit(20)
            ->get([
                'game_updates.id',
                'game_updates.base_title_id',
                'game_updates.program_id',
                'game_updates.version_int',
                'game_updates.version',
                'game_updates.storage_provider',
                'game_updates.url',
            ]);

        $orphanDlcs = DB::table('game_dlcs')
            ->leftJoin('games', $dlcBaseJoin)
            ->whereNull('games.id')
            ->orderByDesc('game_dlcs.id')
            ->limit(20)
            ->get([
                'game_dlcs.id',
                'game_dlcs.base_title_id',
                'game_dlcs.program_id',
                'game_dlcs.name',
                'game_dlcs.storage_provider',
                'game_dlcs.url',
            ]);

        $gamesWithoutOwner = Game::query()
            ->leftJoin('users', 'users.id', '=', 'games.user_id')
            ->whereNull('games.deleted_at')
            ->where(function ($query) {
                $query->whereNull('games.user_id')
                    ->orWhereNull('users.id');
            })
            ->orderByDesc('games.id')
            ->limit(20)
            ->get([
                'games.id',
                'games.titleid',
                'games.title',
                'games.filename',
                'games.storage_provider',
                'games.user_id',
            ]);

        $missingStorageRefs = collect()
            ->concat(
                Game::query()
                    ->whereNull('deleted_at')
                    ->where(fn ($query) => $missingRefFilter($query, 'url', 'drive_file_id', 'bunny_url'))
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get(['id', 'titleid', 'title', 'filename', 'storage_provider'])
                    ->map(fn (Game $game) => [
                        'content_type' => 'base',
                        'id' => $game->id,
                        'title_id' => $game->titleid,
                        'label' => trim((string) ($game->title ?: $game->filename)) ?: 'Sem nome',
                        'storage_provider' => $game->storage_provider,
                    ])
            )
            ->concat(
                GameUpdate::query()
                    ->where(fn ($query) => $missingRefFilter($query, 'url', 'drive_file_id', ''))
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get(['id', 'base_title_id', 'version', 'version_int', 'storage_provider'])
                    ->map(fn (GameUpdate $update) => [
                        'content_type' => 'update',
                        'id' => $update->id,
                        'title_id' => $update->base_title_id,
                        'label' => trim((string) ($update->version ?: ('[v' . (int) $update->version_int . ']'))),
                        'storage_provider' => $update->storage_provider,
                    ])
            )
            ->concat(
                GameDlc::query()
                    ->where(fn ($query) => $missingRefFilter($query, 'url', 'drive_file_id', ''))
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get(['id', 'base_title_id', 'name', 'program_id', 'storage_provider'])
                    ->map(fn (GameDlc $dlc) => [
                        'content_type' => 'dlc',
                        'id' => $dlc->id,
                        'title_id' => $dlc->base_title_id,
                        'label' => trim((string) ($dlc->name ?: $dlc->program_id)) ?: 'DLC sem nome',
                        'storage_provider' => $dlc->storage_provider,
                    ])
            )
            ->take(20)
            ->values();

        $softDeletedBasesWithChildren = Game::onlyTrashed()
            ->withCount(['updates', 'dlcs'])
            ->orderByDesc('deleted_at')
            ->get(['id', 'titleid', 'title', 'filename', 'deleted_at'])
            ->filter(fn (Game $game) => (int) $game->updates_count > 0 || (int) $game->dlcs_count > 0)
            ->take(20)
            ->values();

        $missingStorageRefsCount = (int) Game::query()
            ->whereNull('deleted_at')
            ->where(fn ($query) => $missingRefFilter($query, 'url', 'drive_file_id', 'bunny_url'))
            ->count()
            + (int) GameUpdate::query()
                ->where(fn ($query) => $missingRefFilter($query, 'url', 'drive_file_id', ''))
                ->count()
            + (int) GameDlc::query()
                ->where(fn ($query) => $missingRefFilter($query, 'url', 'drive_file_id', ''))
                ->count();

        $updatesWithoutVersion = GameUpdate::query()
            ->where(function ($query) {
                $query->whereNull('version_int')
                    ->orWhere('version_int', '<=', 0);
            })
            ->orderByDesc('id')
            ->limit(20)
            ->get(['id', 'base_title_id', 'program_id', 'version', 'filename', 'storage_provider']);

        return [
            'stats' => [
                'orphan_updates' => DB::table('game_updates')
                    ->leftJoin('games', $baseJoin)
                    ->whereNull('games.id')
                    ->count(),
                'orphan_dlcs' => DB::table('game_dlcs')
                    ->leftJoin('games', $dlcBaseJoin)
                    ->whereNull('games.id')
                    ->count(),
                'games_without_owner' => Game::query()
                    ->leftJoin('users', 'users.id', '=', 'games.user_id')
                    ->whereNull('games.deleted_at')
                    ->where(function ($query) {
                        $query->whereNull('games.user_id')
                            ->orWhereNull('users.id');
                    })
                    ->count(),
                'missing_storage_refs' => $missingStorageRefsCount,
                'soft_deleted_bases_with_children' => Game::onlyTrashed()
                    ->withCount(['updates', 'dlcs'])
                    ->get()
                    ->filter(fn (Game $game) => (int) $game->updates_count > 0 || (int) $game->dlcs_count > 0)
                    ->count(),
                'updates_without_version' => GameUpdate::query()
                    ->where(function ($query) {
                        $query->whereNull('version_int')
                            ->orWhere('version_int', '<=', 0);
                    })
                    ->count(),
            ],
            'orphan_updates' => $orphanUpdates,
            'orphan_dlcs' => $orphanDlcs,
            'games_without_owner' => $gamesWithoutOwner,
            'missing_storage_refs' => $missingStorageRefs,
            'soft_deleted_bases_with_children' => $softDeletedBasesWithChildren,
            'updates_without_version' => $updatesWithoutVersion,
        ];
    }

    private function extractProviderReference(string $provider, string $url): string
    {
        $value = trim($url);
        if ($value === '') {
            return '';
        }

        if ($provider === 'google') {
            if (preg_match('~/d/([a-zA-Z0-9_-]+)~', $value, $m)) {
                return $m[1];
            }
            if (preg_match('/[?&]id=([a-zA-Z0-9_-]+)/', $value, $m)) {
                return $m[1];
            }
        }

        if ($provider === 'onedrive') {
            if (preg_match('~/items/([^/?]+)~', $value, $m)) {
                return $m[1];
            }
        }

        return $value;
    }

    public function requestStats(Request $request)
    {
        $days = (int)$request->query('days', 7);
        $days = max(1, min($days, 30));
        $stats = requestStats()->summary($days);

        return view('admin.request-stats', [
            'stats' => $stats,
            'days' => $days,
        ]);
    }

    protected function mailTemplateSpecs(): array
    {
        return [
            'announcement' => [
                'label' => 'E-mail de anúncio',
                'hint' => 'Use para destacar vantagens do app e acionar doações de qualquer valor sem pressão.',
                'subject_field' => 'mail_donation_announcement_subject',
                'body_field' => 'mail_donation_announcement_body',
                'default_subject' => 'NPShop crescendo com a sua ajuda',
                'default_body' => view('emails.donation.defaults.announcement')->render(),
            ],
            'reminder' => [
                'label' => 'Lembrete estratégico',
                'hint' => 'Reforce o impacto das doações no servidor e o que ainda está por vir.',
                'subject_field' => 'mail_donation_reminder_subject',
                'body_field' => 'mail_donation_reminder_body',
                'default_subject' => 'Lembrete: NPShop precisa de apoio contínuo',
                'default_body' => view('emails.donation.defaults.reminder')->render(),
            ],
            'thank_you' => [
                'label' => 'Agradecimento caloroso',
                'hint' => 'Ideal para testes com doadores atuais e para destacar o suporte ao servidor.',
                'subject_field' => 'mail_donation_thank_you_subject',
                'body_field' => 'mail_donation_thank_you_body',
                'default_subject' => 'Obrigado por apoiar o NPShop',
                'default_body' => view('emails.donation.defaults.thank-you')->render(),
            ],
            'version' => [
                'label' => 'Nova versão liberada',
                'hint' => 'Detalhe melhorias técnicas e o que vem na próxima atualização.',
                'subject_field' => 'mail_donation_version_subject',
                'body_field' => 'mail_donation_version_body',
                'default_subject' => 'Nova versão liberada do NPShop',
                'default_body' => view('emails.donation.defaults.version-release')->render(),
            ],
            'news' => [
                'label' => 'Novidades & roadmap',
                'hint' => 'Links diretos para novidades e planos futuros que sustentam as doações.',
                'subject_field' => 'mail_donation_news_subject',
                'body_field' => 'mail_donation_news_body',
                'default_subject' => 'Novidades e roadmap do NPShop',
                'default_body' => view('emails.donation.defaults.news')->render(),
            ],
        ];
    }

    public function donorReport(Request $request, ProductCatalogService $productCatalogService)
    {
        $annualSupportThreshold = $productCatalogService->annualSupportThreshold();
        $last12MonthsStart = now()->subMonths(12);
        $totalUsers = User::count();
        $donationBase = Donation::query()
            ->where('status', 'approved')
            ->whereNotNull('user_id')
            ->whereNotNull('paid_at');

        $totalDonors = (clone $donationBase)->distinct('user_id')->count('user_id');
        $totalAmount = (clone $donationBase)->sum('amount');
        $totalPayments = (clone $donationBase)->count();
        $revenueLast30Days = (float) (clone $donationBase)
            ->where('paid_at', '>=', now()->subDays(30))
            ->sum('amount');
        $supportersLast30Days = (clone $donationBase)
            ->where('paid_at', '>=', now()->subDays(30))
            ->distinct('user_id')
            ->count('user_id');
        $annualPlanDonors = (int) DB::query()->fromSub(
            Donation::query()
                ->where('status', 'approved')
                ->whereNotNull('user_id')
                ->whereNotNull('paid_at')
                ->where('paid_at', '>=', $last12MonthsStart)
                ->groupBy('user_id')
                ->havingRaw('SUM(amount) >= ?', [$annualSupportThreshold]),
            'qualified_supporters'
        )->count();
        $annualPlanTransactions = (clone $donationBase)
            ->where('amount', '>=', $annualSupportThreshold)
            ->count();
        $repeatDonors = (int) DB::query()->fromSub(
            Donation::query()
                ->where('status', 'approved')
                ->whereNotNull('user_id')
                ->whereNotNull('paid_at')
                ->groupBy('user_id')
                ->havingRaw('COUNT(*) > 1'),
            'repeat_donors'
        )->count();
        $microSupporters = max($totalDonors - $annualPlanDonors, 0);

        $donorAggregates = Donation::select([
            'donations.user_id',
            DB::raw('SUM(donations.amount) as total_amount'),
            DB::raw('COUNT(*) as donations_count'),
            DB::raw('MAX(donations.paid_at) as last_paid_at'),
            DB::raw('MIN(donations.paid_at) as first_paid_at'),
            DB::raw(sprintf(
                "SUM(CASE WHEN donations.paid_at >= '%s' THEN donations.amount ELSE 0 END) as amount_last_12m",
                $last12MonthsStart->toDateTimeString()
            )),
            DB::raw(sprintf(
                "SUM(CASE WHEN donations.paid_at >= '%s' THEN 1 ELSE 0 END) as donations_last_12m",
                $last12MonthsStart->toDateTimeString()
            )),
            DB::raw(sprintf(
                "SUM(CASE WHEN donations.paid_at >= '%s' AND donations.amount >= %.2f THEN 1 ELSE 0 END) as qualifying_payments",
                $last12MonthsStart->toDateTimeString(),
                $annualSupportThreshold
            )),
            DB::raw(sprintf(
                "CASE WHEN SUM(CASE WHEN donations.paid_at >= '%s' THEN donations.amount ELSE 0 END) >= %.2f THEN 1 ELSE 0 END as paid_annual",
                $last12MonthsStart->toDateTimeString(),
                $annualSupportThreshold
            )),
            'users.name',
            'users.email',
            'users.type',
            'users.plan',
            'users.is_certified',
            'users.last_login_at',
            'users.created_at',
        ])
            ->join('users', 'users.id', '=', 'donations.user_id')
            ->where('donations.status', 'approved')
            ->groupBy(
                'donations.user_id',
                'users.name',
                'users.email',
                'users.type',
                'users.plan',
                'users.is_certified',
                'users.last_login_at',
                'users.created_at'
            )
            ->orderByDesc('total_amount')
            ->paginate(25);

        $donorAggregates->getCollection()->transform(function ($donor) use ($annualSupportThreshold) {
            $supportLast12m = round((float) ($donor->amount_last_12m ?? 0), 2);

            if ($supportLast12m >= ($annualSupportThreshold * 4)) {
                $donor->support_tier = 'Elite';
                $donor->support_tier_class = 'bg-dark text-white';
            } elseif ($supportLast12m >= ($annualSupportThreshold * 2)) {
                $donor->support_tier = 'Avançado';
                $donor->support_tier_class = 'bg-primary text-white';
            } elseif ($supportLast12m >= $annualSupportThreshold) {
                $donor->support_tier = 'Premium';
                $donor->support_tier_class = 'bg-success text-white';
            } elseif ($supportLast12m > 0) {
                $donor->support_tier = 'Entrada';
                $donor->support_tier_class = 'bg-warning text-dark';
            } else {
                $donor->support_tier = 'Inativo';
                $donor->support_tier_class = 'bg-light text-muted';
            }

            return $donor;
        });

        $conversionRate = $totalUsers > 0 ? round(($totalDonors / $totalUsers) * 100, 2) : 0;
        $annualPlanConversion = $totalDonors > 0 ? round(($annualPlanDonors / $totalDonors) * 100, 2) : 0;
        $annualPlanCoverage = $totalUsers > 0 ? round(($annualPlanDonors / $totalUsers) * 100, 2) : 0;
        $ali = $totalDonors > 0 ? $totalAmount / $totalDonors : 0;
        $averageTicket = $totalPayments > 0 ? $totalAmount / $totalPayments : 0;

        return view('admin.users.donors', [
            'totalUsers' => $totalUsers,
            'totalDonors' => $totalDonors,
            'totalAmount' => $totalAmount,
            'totalPayments' => $totalPayments,
            'revenueLast30Days' => $revenueLast30Days,
            'supportersLast30Days' => $supportersLast30Days,
            'annualPlanDonors' => $annualPlanDonors,
            'annualPlanTransactions' => $annualPlanTransactions,
            'annualSupportThreshold' => $annualSupportThreshold,
            'conversionRate' => $conversionRate,
            'annualPlanConversion' => $annualPlanConversion,
            'annualPlanCoverage' => $annualPlanCoverage,
            'ali' => $ali,
            'averageTicket' => $averageTicket,
            'repeatDonors' => $repeatDonors,
            'microSupporters' => $microSupporters,
            'donorRanking' => $donorAggregates,
        ]);
    }

    public function premiumDownloadQuotas(Request $request)
    {
        $defaultWindowKey = now()->format('Y-m');
        $windowKey = trim((string) $request->query('window', $defaultWindowKey));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $windowKey)) {
            $windowKey = $defaultWindowKey;
        }

        $monthStart = \Illuminate\Support\Carbon::createFromFormat('Y-m', $windowKey)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $premiumSince = now()->subMonths(12)->startOfDay();

        $search = trim((string) $request->query('search', ''));
        $sort = trim((string) $request->query('sort', 'quota_used'));
        $direction = strtolower(trim((string) $request->query('direction', 'desc'))) === 'asc' ? 'asc' : 'desc';
        $previewTargetEgressGb = is_numeric($request->query('preview_target_egress_gb'))
            ? max(0.0, (float) $request->query('preview_target_egress_gb'))
            : null;
        $previewExtraEgressGb = is_numeric($request->query('preview_extra_egress_gb'))
            ? max(0.0, (float) $request->query('preview_extra_egress_gb'))
            : 0.0;

        $premiumSupportQuery = Donation::query()
            ->selectRaw('user_id, SUM(amount) as support_total_12m, MAX(paid_at) as last_paid_at')
            ->where('status', 'approved')
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $premiumSince)
            ->groupBy('user_id')
            ->havingRaw('SUM(amount) >= ?', [49.90]);

        $legacyWeekKeys = $this->legacyWeekWindowKeysForMonth($monthStart);
        $legacyWeekKeysSql = implode(
            ',',
            array_map(
                static fn(string $key): string => "'" . str_replace("'", "''", $key) . "'",
                $legacyWeekKeys
            )
        );

        $usageWindowSummaryQuery = UsageWindow::query()
            ->selectRaw('user_id')
            ->selectRaw("CASE WHEN SUM(CASE WHEN window_key = '{$windowKey}' THEN 1 ELSE 0 END) > 0
                    THEN COALESCE(SUM(CASE WHEN window_key = '{$windowKey}' THEN bytes_limit ELSE 0 END), 0)
                    ELSE COALESCE(SUM(CASE WHEN window_key IN ({$legacyWeekKeysSql}) THEN bytes_limit ELSE 0 END), 0)
                END as quota_limit")
            ->selectRaw("CASE WHEN SUM(CASE WHEN window_key = '{$windowKey}' THEN 1 ELSE 0 END) > 0
                    THEN COALESCE(SUM(CASE WHEN window_key = '{$windowKey}' THEN bytes_used ELSE 0 END), 0)
                    ELSE COALESCE(SUM(CASE WHEN window_key IN ({$legacyWeekKeysSql}) THEN bytes_used ELSE 0 END), 0)
                END as quota_used")
            ->where(function ($query) use ($windowKey, $legacyWeekKeys) {
                $query->where('window_key', $windowKey)
                    ->orWhereIn('window_key', $legacyWeekKeys);
            })
            ->groupBy('user_id');

        $monthlyGrantsQuery = DownloadGrant::query()
            ->selectRaw('user_id')
            ->selectRaw('COUNT(*) as downloads_count_month')
            ->selectRaw('COUNT(DISTINCT device_id) as devices_count_month')
            ->selectRaw('COALESCE(SUM(bytes_expected), 0) as bytes_expected_month')
            ->selectRaw('COALESCE(SUM(bytes_accounted), 0) as bytes_accounted_month')
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count")
            ->selectRaw("SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count")
            ->selectRaw("SUM(CASE WHEN status = 'issued' THEN 1 ELSE 0 END) as issued_count")
            ->selectRaw("SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) as expired_count")
            ->selectRaw('MAX(created_at) as last_download_at_month')
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->groupBy('user_id');

        $lifetimeGrantsQuery = DownloadGrant::query()
            ->selectRaw('user_id')
            ->selectRaw('COUNT(*) as downloads_count_total')
            ->selectRaw('COALESCE(SUM(bytes_accounted), 0) as bytes_accounted_total')
            ->selectRaw('MAX(created_at) as last_download_at_total')
            ->groupBy('user_id');

        $query = User::query()
            ->joinSub(clone $premiumSupportQuery, 'premium', function ($join) {
                $join->on('premium.user_id', '=', 'users.id');
            })
            ->leftJoinSub(clone $usageWindowSummaryQuery, 'uws', function ($join) {
                $join->on('uws.user_id', '=', 'users.id');
            })
            ->leftJoinSub(clone $monthlyGrantsQuery, 'mg', function ($join) {
                $join->on('mg.user_id', '=', 'users.id');
            })
            ->leftJoinSub(clone $lifetimeGrantsQuery, 'lg', function ($join) {
                $join->on('lg.user_id', '=', 'users.id');
            })
            ->select([
                'users.id',
                'users.name',
                'users.email',
                'users.username',
                'users.type',
                'users.plan',
                'users.last_login_at',
            ])
            ->selectRaw('premium.support_total_12m')
            ->selectRaw('premium.last_paid_at as premium_last_paid_at')
            ->selectRaw('COALESCE(uws.quota_limit, 0) as quota_limit')
            ->selectRaw('COALESCE(uws.quota_used, 0) as quota_used')
            ->selectRaw('GREATEST(COALESCE(uws.quota_limit, 0) - COALESCE(uws.quota_used, 0), 0) as quota_remaining')
            ->selectRaw('CASE WHEN COALESCE(uws.quota_limit, 0) > 0 THEN ROUND((COALESCE(uws.quota_used, 0) / uws.quota_limit) * 100, 2) ELSE 0 END as quota_usage_pct')
            ->selectRaw('COALESCE(mg.downloads_count_month, 0) as downloads_count_month')
            ->selectRaw('COALESCE(mg.devices_count_month, 0) as devices_count_month')
            ->selectRaw('COALESCE(mg.bytes_expected_month, 0) as bytes_expected_month')
            ->selectRaw('COALESCE(mg.bytes_accounted_month, 0) as bytes_accounted_month')
            ->selectRaw('COALESCE(mg.completed_count, 0) as completed_count')
            ->selectRaw('COALESCE(mg.active_count, 0) as active_count')
            ->selectRaw('COALESCE(mg.issued_count, 0) as issued_count')
            ->selectRaw('COALESCE(mg.expired_count, 0) as expired_count')
            ->selectRaw('mg.last_download_at_month')
            ->selectRaw('COALESCE(lg.downloads_count_total, 0) as downloads_count_total')
            ->selectRaw('COALESCE(lg.bytes_accounted_total, 0) as bytes_accounted_total')
            ->selectRaw('lg.last_download_at_total');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('users.name', 'like', '%' . $search . '%')
                    ->orWhere('users.email', 'like', '%' . $search . '%')
                    ->orWhere('users.username', 'like', '%' . $search . '%')
                    ->orWhere('users.id', 'like', '%' . $search . '%');
            });
        }

        $allowedSorts = [
            'id' => 'users.id',
            'name' => 'users.name',
            'support_total_12m' => 'premium.support_total_12m',
            'quota_limit' => 'quota_limit',
            'quota_used' => 'quota_used',
            'quota_remaining' => 'quota_remaining',
            'quota_usage_pct' => 'quota_usage_pct',
            'downloads_count_month' => 'downloads_count_month',
            'downloads_count_total' => 'downloads_count_total',
            'bytes_accounted_month' => 'bytes_accounted_month',
            'bytes_accounted_total' => 'bytes_accounted_total',
            'last_download_at_month' => 'last_download_at_month',
            'last_download_at_total' => 'last_download_at_total',
            'last_login_at' => 'users.last_login_at',
        ];

        $sortColumn = $allowedSorts[$sort] ?? 'quota_used';
        $query->orderBy($sortColumn, $direction)->orderBy('users.id', 'desc');

        $rows = $query->paginate(30)->withQueryString();

        $summary = DB::query()
            ->fromSub(clone $premiumSupportQuery, 'premium')
            ->leftJoinSub(clone $usageWindowSummaryQuery, 'uws', function ($join) {
                $join->on('uws.user_id', '=', 'premium.user_id');
            })
            ->leftJoinSub(clone $monthlyGrantsQuery, 'mg', function ($join) {
                $join->on('mg.user_id', '=', 'premium.user_id');
            })
            ->leftJoinSub(clone $lifetimeGrantsQuery, 'lg', function ($join) {
                $join->on('lg.user_id', '=', 'premium.user_id');
            })
            ->selectRaw('COUNT(*) as premium_users')
            ->selectRaw('SUM(CASE WHEN COALESCE(uws.quota_limit, 0) > 0 OR COALESCE(uws.quota_used, 0) > 0 THEN 1 ELSE 0 END) as users_with_quota_window')
            ->selectRaw('COALESCE(SUM(COALESCE(uws.quota_limit, 0)), 0) as total_quota_limit')
            ->selectRaw('COALESCE(SUM(COALESCE(uws.quota_used, 0)), 0) as total_quota_used')
            ->selectRaw('COALESCE(SUM(COALESCE(mg.downloads_count_month, 0)), 0) as total_downloads_month')
            ->selectRaw('COALESCE(SUM(COALESCE(mg.bytes_accounted_month, 0)), 0) as total_bytes_accounted_month')
            ->selectRaw('COALESCE(SUM(COALESCE(lg.downloads_count_total, 0)), 0) as total_downloads_all_time')
            ->selectRaw('COALESCE(SUM(COALESCE(lg.bytes_accounted_total, 0)), 0) as total_bytes_accounted_all_time')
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

        $donorRanking = Donation::query()
            ->join('users', 'users.id', '=', 'donations.user_id')
            ->where('donations.status', 'approved')
            ->whereNotNull('donations.paid_at')
            ->selectRaw('donations.user_id')
            ->selectRaw('users.name')
            ->selectRaw('users.email')
            ->selectRaw('COALESCE(SUM(donations.amount), 0) as total_donated')
            ->selectRaw('COUNT(donations.id) as donations_count')
            ->selectRaw('MAX(donations.paid_at) as last_paid_at')
            ->groupBy('donations.user_id', 'users.name', 'users.email')
            ->orderByDesc('total_donated')
            ->orderByDesc('last_paid_at')
            ->limit(30)
            ->get();

        $observedMonthEgressBytes = (int) DownloadGrant::query()
            ->whereBetween('created_at', [$monthStart, $monthEnd])
            ->sum(DB::raw('COALESCE(bytes_accounted, bytes_expected, 0)'));

        $previewTargetBytes = $previewTargetEgressGb !== null
            ? (int) floor($previewTargetEgressGb * 1024 * 1024 * 1024)
            : 0;
        $previewExtraBytes = (int) floor($previewExtraEgressGb * 1024 * 1024 * 1024);

        $effectiveTargetBytes = $previewTargetBytes > 0
            ? $previewTargetBytes
            : max(0, $observedMonthEgressBytes + $previewExtraBytes);

        $rebalanceEligibleUsersQuery = User::query()
            ->select(['users.id'])
            ->withSum([
                'donations as support_total_12m' => fn ($q) => $q
                    ->where('status', 'approved')
                    ->whereNotNull('paid_at')
                    ->whereBetween('paid_at', [$premiumSince, $monthEnd]),
            ], 'amount')
            ->where(function ($q) use ($premiumSince, $monthEnd) {
                $q->whereHas('donations', function ($dq) use ($premiumSince, $monthEnd) {
                    $dq->where('status', 'approved')
                        ->whereNotNull('paid_at')
                        ->whereBetween('paid_at', [$premiumSince, $monthEnd]);
                })->orWhere(function ($sq) use ($monthEnd) {
                    $sq->whereRaw("TRIM(COALESCE(subscription_plan_code, '')) <> ''")
                        ->whereNotNull('plan_expire_date')
                        ->whereDate('plan_expire_date', '>=', $monthEnd->toDateString());
                })->orWhereExists(function ($rq) {
                    $rq->selectRaw('1')
                        ->from('donations as rd')
                        ->whereColumn('rd.referral_user_id', 'users.id')
                        ->where('rd.status', 'approved')
                        ->whereNotNull('rd.paid_at');
                })->orWhereRaw("LOWER(TRIM(COALESCE(type, ''))) = 'super admin'")
                ->orWhere('premium_grant_lifetime', true)
                ->orWhere(function ($mq) use ($monthEnd) {
                    $mq->whereNotNull('premium_granted_until')
                        ->whereDate('premium_granted_until', '>=', $monthEnd->toDateString())
                        ->where(function ($sq) use ($monthEnd) {
                            $sq->whereNull('premium_granted_from')
                                ->orWhereDate('premium_granted_from', '<=', $monthEnd->toDateString());
                        });
                });
            });

        $previewAggregate = DB::query()
            ->fromSub($rebalanceEligibleUsersQuery, 'eu')
            ->leftJoin('usage_windows as uw', function ($join) use ($windowKey) {
                $join->on('uw.user_id', '=', 'eu.id')
                    ->where('uw.window_key', '=', $windowKey);
            })
            ->selectRaw('COUNT(*) as eligible_users')
            ->selectRaw('COALESCE(SUM(CASE WHEN COALESCE(eu.support_total_12m, 0) > 0 THEN eu.support_total_12m ELSE 1 END), 0) as weight_total')
            ->selectRaw('COALESCE(SUM(COALESCE(uw.bytes_used, 0)), 0) as floor_bytes_total')
            ->first();

        $eligibleUsersCount = max(0, (int) ($previewAggregate->eligible_users ?? 0));
        $floorBytesTotal = max(0, (int) ($previewAggregate->floor_bytes_total ?? 0));
        $effectiveTargetBytes = max($effectiveTargetBytes, $floorBytesTotal);
        $extraPoolBytes = max(0, $effectiveTargetBytes - $floorBytesTotal);
        $projectedAvgBytes = $eligibleUsersCount > 0
            ? (int) floor($effectiveTargetBytes / $eligibleUsersCount)
            : 0;

        $rebalancePreview = [
            'target_egress_gb' => $previewTargetEgressGb,
            'extra_egress_gb' => $previewExtraEgressGb,
            'observed_month_egress_bytes' => $observedMonthEgressBytes,
            'effective_target_bytes' => $effectiveTargetBytes,
            'eligible_users' => $eligibleUsersCount,
            'weight_total' => (float) ($previewAggregate->weight_total ?? 0.0),
            'floor_bytes_total' => $floorBytesTotal,
            'extra_pool_bytes' => $extraPoolBytes,
            'projected_avg_bytes_per_user' => $projectedAvgBytes,
        ];

        $annualPlans = (array) config('npshop_products.annual_plans', []);
        $monthlyPlans = (array) config('npshop_products.monthly_plans', []);
        $defaultPlanCode = strtolower(trim((string) config('referrals.default_premium_plan_code', 'toad')));

        $premiumUsersForPotential = User::query()
            ->joinSub(clone $premiumSupportQuery, 'premium', function ($join) {
                $join->on('premium.user_id', '=', 'users.id');
            })
            ->select([
                'users.id',
                'users.subscription_plan_code',
                'users.premium_grant_plan_code',
            ])
            ->get();

        $premiumUserIds = $premiumUsersForPotential->pluck('id')->map(fn($id) => (int) $id)->filter()->unique()->values();
        $latestPlanDonationsByUser = collect();
        if ($premiumUserIds->isNotEmpty()) {
            $latestPlanDonationsByUser = Donation::query()
                ->whereIn('user_id', $premiumUserIds->all())
                ->where('status', 'approved')
                ->whereNotNull('paid_at')
                ->where('product_type', 'plan')
                ->orderByDesc('paid_at')
                ->orderByDesc('id')
                ->get(['user_id', 'product_code', 'billing_interval'])
                ->unique('user_id')
                ->keyBy('user_id');
        }

        $totalPotentialMonthlyBytes = 0;
        foreach ($premiumUsersForPotential as $premiumUser) {
            $planCode = strtolower(trim((string) ($premiumUser->subscription_plan_code ?? '')));
            if ($planCode === '') {
                $planCode = strtolower(trim((string) ($premiumUser->premium_grant_plan_code ?? '')));
            }
            if ($planCode === '') {
                $planCode = $defaultPlanCode;
            }

            $interval = 'annual';
            $latestPlan = $latestPlanDonationsByUser->get((int) $premiumUser->id);
            if ($latestPlan && strtolower((string) ($latestPlan->billing_interval ?? 'annual')) === 'monthly') {
                $interval = 'monthly';
            }

            $planMonthlyGb = 0.0;
            if ($interval === 'monthly') {
                $planMonthlyGb = (float) ($monthlyPlans[$planCode]['monthly_gb'] ?? 0);
                if ($planMonthlyGb <= 0) {
                    $planMonthlyGb = (float) ($annualPlans[$planCode]['monthly_gb'] ?? 0);
                }
            } else {
                $planMonthlyGb = (float) ($annualPlans[$planCode]['monthly_gb'] ?? 0);
                if ($planMonthlyGb <= 0) {
                    $planMonthlyGb = (float) ($monthlyPlans[$planCode]['monthly_gb'] ?? 0);
                }
            }

            if ($planMonthlyGb > 0) {
                $totalPotentialMonthlyBytes += (int) floor($planMonthlyGb * 1024 * 1024 * 1024);
            }
        }

        return view('admin.users.premium-download-quotas', [
            'rows' => $rows,
            'summary' => $summary,
            'windowKey' => $windowKey,
            'monthStart' => $monthStart,
            'monthEnd' => $monthEnd,
            'windowOptions' => $windowOptions,
            'search' => $search,
            'sort' => $sort,
            'direction' => $direction,
            'donorRanking' => $donorRanking,
            'rebalancePreview' => $rebalancePreview,
            'totalPotentialMonthlyBytes' => $totalPotentialMonthlyBytes,
        ]);
    }

    public function rebalancePremiumDownloadQuotas(Request $request)
    {
        $payload = $request->validate([
            'window' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'target_egress_gb' => ['nullable', 'numeric', 'min:0'],
            'extra_egress_gb' => ['nullable', 'numeric', 'min:0'],
            'b2_monthly_budget_tb' => ['nullable', 'numeric', 'min:0'],
            'b2_current_egress_tb' => ['nullable', 'numeric', 'min:0'],
            'notify_push' => ['nullable', 'boolean'],
            'announce_mural' => ['nullable', 'boolean'],
            'reset_usage' => ['nullable', 'boolean'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $window = (string) $payload['window'];
        $targetEgressGb = isset($payload['target_egress_gb']) ? (float) $payload['target_egress_gb'] : null;
        $extraEgressGb = (float) ($payload['extra_egress_gb'] ?? 0);
        $b2MonthlyBudgetTb = isset($payload['b2_monthly_budget_tb']) ? (float) $payload['b2_monthly_budget_tb'] : null;
        $b2CurrentEgressTb = isset($payload['b2_current_egress_tb']) ? (float) $payload['b2_current_egress_tb'] : null;
        $notifyPush = $request->boolean('notify_push');
        $announceMural = $request->boolean('announce_mural');
        $resetUsage = $request->boolean('reset_usage');
        $dryRun = $request->boolean('dry_run');

        $manualB2InputUsed = false;
        $b2RemainingTb = null;
        if ($b2MonthlyBudgetTb !== null && $b2CurrentEgressTb !== null && $b2MonthlyBudgetTb > 0) {
            $manualB2InputUsed = true;
            $b2RemainingTb = max(0.0, $b2MonthlyBudgetTb - $b2CurrentEgressTb);
            $targetEgressGb = $b2MonthlyBudgetTb * 1024;
            $extraEgressGb = 0.0;
        }

        $params = [
            '--window' => $window,
            '--extra-egress-gb' => $extraEgressGb,
            '--reset-usage' => $resetUsage,
            '--dry-run' => $dryRun,
        ];

        if ($targetEgressGb !== null && $targetEgressGb > 0) {
            $params['--target-egress-gb'] = $targetEgressGb;
        }

        $exitCode = Artisan::call('bandwidth:rebalance-premium-quota', $params);
        $output = trim((string) Artisan::output());

        if ($exitCode === 0 && !$dryRun && ($notifyPush || $announceMural)) {
            $announcementTitle = 'Redistribuição de banda premium ativa';
            $announcementMessage = 'Devido à sobra de egress do ciclo atual, redistribuímos a banda premium para ampliar o acesso da comunidade neste período.';

            if ($announceMural && $request->user()) {
                Post::query()->create([
                    'user_id' => (int) $request->user()->id,
                    'title' => $announcementTitle,
                    'body' => $announcementMessage,
                    'is_public' => true,
                    'is_announcement' => true,
                    'is_admin_broadcast' => true,
                ]);
            }

            if ($notifyPush) {
                $jobId = (string) Str::uuid();
                $pushPayload = [
                    'type' => 'system',
                    'title' => $announcementTitle,
                    'message' => $announcementMessage,
                    'action_url' => route('posts.index', [], false),
                    'route' => null,
                    'route_params' => [],
                    'expires_at' => null,
                ];

                if (config('queue.default') === 'sync') {
                    SendBroadcastPushNotificationJob::dispatchAfterResponse($jobId, (int) ($request->user()?->id ?? 0), $pushPayload);
                } else {
                    SendBroadcastPushNotificationJob::dispatch($jobId, (int) ($request->user()?->id ?? 0), $pushPayload)->onQueue('default');
                }
            }
        }

        AdminActionLog::query()->create([
            'user_id' => $request->user()?->id,
            'action' => 'finance.premium_download_quotas.rebalance',
            'domain' => 'finance',
            'target' => 'premium-download-quotas',
            'summary' => 'Rebalance de cotas premium executado via painel admin.',
            'context' => [
                'window' => $window,
                'target_egress_gb' => $targetEgressGb,
                'extra_egress_gb' => $extraEgressGb,
                'manual_b2_input_used' => $manualB2InputUsed,
                'b2_monthly_budget_tb' => $b2MonthlyBudgetTb,
                'b2_current_egress_tb' => $b2CurrentEgressTb,
                'b2_remaining_tb' => $b2RemainingTb,
                'notify_push' => $notifyPush,
                'announce_mural' => $announceMural,
                'reset_usage' => $resetUsage,
                'dry_run' => $dryRun,
                'artisan_exit_code' => $exitCode,
                'artisan_output' => $output,
            ],
        ]);

        return redirect()
            ->route('admin.premium-download-quotas', ['window' => $window])
            ->with($exitCode === 0 ? 'success' : 'error', $output !== '' ? $output : 'Falha ao rebalancear cotas premium.');
    }

    public function commercialTrials(Request $request)
    {
        $perPage = max(10, min(200, (int) $request->query('per_page', 30)));
        $page = max(1, (int) $request->query('page', 1));
        $search = trim((string) $request->query('q', ''));
        $status = strtolower(trim((string) $request->query('status', 'all')));
        $consumptionBand = strtolower(trim((string) $request->query('consumption_band', 'all')));

        $base = BandwidthCredit::query()
            ->from('bandwidth_credits as bc')
            ->where('bc.source_type', 'first_device_trial')
            ->leftJoin('users as u', 'u.id', '=', 'bc.user_id')
            ->leftJoin('device_codes as dc', function ($join) {
                $join->on('dc.user_id', '=', 'bc.user_id')
                    ->whereIn('dc.status', ['approved', 'active', 'enabled', 'ok'])
                    ->whereNull('dc.deleted_at');
            })
            ->selectRaw('bc.id')
            ->selectRaw('bc.user_id')
            ->selectRaw('bc.source_code')
            ->selectRaw('bc.granted_bytes')
            ->selectRaw('bc.remaining_bytes')
            ->selectRaw('bc.created_at as trial_started_at')
            ->selectRaw('bc.expires_at as trial_expires_at')
            ->selectRaw('u.name as user_name')
            ->selectRaw('u.email as user_email')
            ->selectRaw('u.subscription_plan_code')
            ->selectRaw('u.plan_expire_date')
            ->selectRaw("MAX(dc.device_id) as device_id")
            ->groupBy('bc.id', 'bc.user_id', 'bc.source_code', 'bc.granted_bytes', 'bc.remaining_bytes', 'bc.created_at', 'bc.expires_at', 'u.name', 'u.email', 'u.subscription_plan_code', 'u.plan_expire_date');

        if ($search !== '') {
            $base->where(function ($q) use ($search) {
                $q->where('u.name', 'like', '%' . $search . '%')
                    ->orWhere('u.email', 'like', '%' . $search . '%')
                    ->orWhere('dc.device_id', 'like', '%' . $search . '%');
            });
        }

        $rows = $base->orderByDesc('bc.created_at')->get()->map(function ($row) {
            $planCode = trim((string) ($row->subscription_plan_code ?? ''));
            $planExpireDate = $row->plan_expire_date ? Carbon::parse((string) $row->plan_expire_date)->endOfDay() : null;
            $converted = $planCode !== '' && $planExpireDate && $planExpireDate->isFuture();
            $expiresAt = $row->trial_expires_at ? Carbon::parse((string) $row->trial_expires_at) : null;
            $startedAt = $row->trial_started_at ? Carbon::parse((string) $row->trial_started_at) : null;
            $expired = $expiresAt ? $expiresAt->isPast() : false;
            $remainingRatio = (int) ($row->granted_bytes ?? 0) > 0
                ? ((int) $row->remaining_bytes / (int) $row->granted_bytes)
                : 0;

            $row->converted = $converted;
            $row->expired = $expired;
            $row->trial_started_at = $startedAt;
            $row->trial_expires_at = $expiresAt;
            $row->consumed_bytes = max(0, (int) $row->granted_bytes - (int) $row->remaining_bytes);
            $row->consumed_pct = max(0, min(100, (int) round((1 - $remainingRatio) * 100)));
            $row->conversion_priority = (!$converted && $expired) ? 3 : ((!$converted) ? 2 : 1);

            return $row;
        });

        if ($status === 'converted') {
            $rows = $rows->where('converted', true)->values();
        } elseif ($status === 'not_converted') {
            $rows = $rows->where('converted', false)->values();
        } elseif ($status === 'expired_not_converted') {
            $rows = $rows->where('converted', false)->where('expired', true)->values();
        }

        if ($consumptionBand === 'low') {
            $rows = $rows->where('consumed_pct', '<=', 25)->values();
        } elseif ($consumptionBand === 'medium') {
            $rows = $rows->where('consumed_pct', '>', 25)->where('consumed_pct', '<=', 75)->values();
        } elseif ($consumptionBand === 'high') {
            $rows = $rows->where('consumed_pct', '>', 75)->values();
        }

        $summary = [
            'total_trials' => $rows->count(),
            'converted' => $rows->where('converted', true)->count(),
            'not_converted' => $rows->where('converted', false)->count(),
            'expired_not_converted' => $rows->where('converted', false)->where('expired', true)->count(),
        ];

        $conversionRate = $summary['total_trials'] > 0
            ? round(($summary['converted'] / $summary['total_trials']) * 100, 1)
            : 0.0;
        $avgConsumedPct = $rows->count() > 0 ? (float) round((float) $rows->avg('consumed_pct'), 1) : 0.0;
        $avgConsumedPctConverted = $rows->where('converted', true)->count() > 0
            ? (float) round((float) $rows->where('converted', true)->avg('consumed_pct'), 1)
            : 0.0;
        $avgConsumedPctNotConverted = $rows->where('converted', false)->count() > 0
            ? (float) round((float) $rows->where('converted', false)->avg('consumed_pct'), 1)
            : 0.0;
        $startedLast7d = $rows->filter(fn ($row) => $row->trial_started_at && $row->trial_started_at->gte(now()->subDays(7)))->count();
        $convertedLast7d = $rows->filter(function ($row) {
            if (!$row->converted) {
                return false;
            }
            return $row->trial_started_at && $row->trial_started_at->gte(now()->subDays(7));
        })->count();

        $dashboard = [
            'conversion_rate_pct' => $conversionRate,
            'avg_consumed_pct' => $avgConsumedPct,
            'avg_consumed_pct_converted' => $avgConsumedPctConverted,
            'avg_consumed_pct_not_converted' => $avgConsumedPctNotConverted,
            'started_last_7d' => $startedLast7d,
            'converted_from_last_7d' => $convertedLast7d,
        ];

        $totalRows = $rows->count();
        $totalPages = max(1, (int) ceil($totalRows / max(1, $perPage)));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $rows = $rows
            ->sortByDesc('conversion_priority')
            ->values()
            ->forPage($page, $perPage);

        return view('admin.commercial.trials', [
            'rows' => $rows,
            'summary' => $summary,
            'dashboard' => $dashboard,
            'search' => $search,
            'status' => $status,
            'consumptionBand' => $consumptionBand,
            'page' => $page,
            'perPage' => $perPage,
            'totalRows' => $totalRows,
            'totalPages' => $totalPages,
        ]);
    }

    public function commercialTrialsNotify(Request $request)
    {
        $payload = $request->validate([
            'selected_user_ids' => ['required', 'array', 'min:1'],
            'selected_user_ids.*' => ['integer', 'min:1'],
            'title' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:500'],
            'action_url' => ['nullable', 'url', 'max:255'],
        ]);

        $userIds = collect($payload['selected_user_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($userIds === []) {
            return back()->with('error', 'Nenhum usuário válido selecionado para notificação.');
        }

        $jobPayload = [
            'type' => 'system',
            'title' => (string) $payload['title'],
            'message' => (string) $payload['message'],
            'action_url' => trim((string) ($payload['action_url'] ?? '')) ?: route('donate.public', [], false),
            'route' => null,
            'route_params' => [],
            'expires_at' => now()->addDays(7)->toDateTimeString(),
        ];

        if (config('queue.default') === 'sync') {
            SendTargetedPushNotificationJob::dispatchAfterResponse((int) ($request->user()->id ?? 0), $userIds, $jobPayload);
        } else {
            SendTargetedPushNotificationJob::dispatch((int) ($request->user()->id ?? 0), $userIds, $jobPayload)->onQueue('default');
        }

        AdminActionLog::query()->create([
            'user_id' => $request->user()?->id,
            'action' => 'commercial.trials.notify',
            'domain' => 'commercial',
            'target' => 'trials-notify',
            'summary' => 'Envio de notificação em massa para usuários de trial.',
            'context' => [
                'selected_users' => count($userIds),
                'title' => (string) $payload['title'],
            ],
        ]);

        return redirect()
            ->route('admin.commercial.trials.index')
            ->with('success', 'Notificação enfileirada para ' . count($userIds) . ' usuários.');
    }

    /**
     * @return array<int,string>
     */
    private function legacyWeekWindowKeysForMonth(\Illuminate\Support\Carbon $monthStart): array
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

    /**
     * @return array<string,mixed>
     */
    private function buildFinanceGovernancePayload(
        DonationTransparencyService $donationTransparencyService,
        float $annualSupportThreshold,
        int $totalUsers,
        int $monthsBack = 12
    ): array
    {
        $monthsBack = max(3, min(24, $monthsBack));
        $now = now();
        $currentMonthStart = $now->copy()->startOfMonth();
        $previousMonthStart = $currentMonthStart->copy()->subMonth();
        $windowStart = $currentMonthStart->copy()->subMonths($monthsBack - 1);

        $approvedDonationBase = Donation::query()
            ->where('status', 'approved')
            ->whereNotNull('paid_at');

        $totalRevenue = (float) (clone $approvedDonationBase)->sum('amount');
        $currentMonthRevenue = (float) (clone $approvedDonationBase)
            ->whereBetween('paid_at', [$currentMonthStart, $currentMonthStart->copy()->endOfMonth()])
            ->sum('amount');
        $previousMonthRevenue = (float) (clone $approvedDonationBase)
            ->whereBetween('paid_at', [$previousMonthStart, $previousMonthStart->copy()->endOfMonth()])
            ->sum('amount');
        $currentMonthTransactions = (int) (clone $approvedDonationBase)
            ->whereBetween('paid_at', [$currentMonthStart, $currentMonthStart->copy()->endOfMonth()])
            ->count();
        $currentMonthSupporters = (int) (clone $approvedDonationBase)
            ->whereBetween('paid_at', [$currentMonthStart, $currentMonthStart->copy()->endOfMonth()])
            ->distinct('user_id')
            ->count('user_id');
        $totalDonors = (int) (clone $approvedDonationBase)
            ->whereNotNull('user_id')
            ->distinct('user_id')
            ->count('user_id');
        $premiumEligibleUsers = (int) DB::query()->fromSub(
            Donation::query()
                ->where('status', 'approved')
                ->whereNotNull('user_id')
                ->whereNotNull('paid_at')
                ->where('paid_at', '>=', now()->subMonths(12))
                ->groupBy('user_id')
                ->havingRaw('SUM(amount) >= ?', [$annualSupportThreshold]),
            'premium_eligible_users'
        )->count();
        $repeatDonors = (int) DB::query()->fromSub(
            Donation::query()
                ->where('status', 'approved')
                ->whereNotNull('user_id')
                ->whereNotNull('paid_at')
                ->groupBy('user_id')
                ->havingRaw('COUNT(*) > 1'),
            'repeat_donors'
        )->count();
        $averageTicket = $currentMonthTransactions > 0
            ? round($currentMonthRevenue / $currentMonthTransactions, 2)
            : 0.0;
        $revenueGrowthPct = $previousMonthRevenue > 0
            ? round((($currentMonthRevenue - $previousMonthRevenue) / $previousMonthRevenue) * 100, 1)
            : ($currentMonthRevenue > 0 ? 100.0 : 0.0);
        $daysInMonth = (int) $currentMonthStart->copy()->endOfMonth()->day;
        $daysElapsed = max(1, (int) min($daysInMonth, $now->day));
        $avgDailyRevenue = round($currentMonthRevenue / $daysElapsed, 2);

        $donationSnapshot = $donationTransparencyService->monthlySnapshot();
        $years = collect(range(0, 1))
            ->map(fn (int $offset) => (int) $now->copy()->subYears($offset)->year)
            ->unique()
            ->values();
        $annualMonths = $years
            ->flatMap(function (int $year) use ($donationTransparencyService) {
                return collect((array) ($donationTransparencyService->annualHistory($year)['months'] ?? []));
            })
            ->filter(fn (array $row) => !empty($row['month_key']))
            ->sortBy('month_key')
            ->values();

        $financeMonths = $annualMonths
            ->filter(fn (array $row) => (string) $row['month_key'] >= $windowStart->format('Y-m'))
            ->values()
            ->map(function (array $row): array {
                return [
                    'month_key' => (string) ($row['month_key'] ?? ''),
                    'label' => (string) ($row['month_label'] ?? ''),
                    'raised' => round((float) ($row['raised'] ?? 0), 2),
                    'goal' => round((float) ($row['target_display'] ?? 0), 2),
                    'progress_percent' => round((float) ($row['progress_percent'] ?? 0), 1),
                    'supporters' => (int) ($row['supporters'] ?? 0),
                ];
            })
            ->values()
            ->all();

        $cohortRaw = Donation::query()
            ->where('status', 'approved')
            ->whereNotNull('user_id')
            ->whereNotNull('paid_at')
            ->selectRaw("DATE_FORMAT(MIN(paid_at), '%Y-%m') as cohort_month")
            ->selectRaw('user_id')
            ->groupBy('user_id')
            ->get();

        $cohortSize = $cohortRaw
            ->groupBy('cohort_month')
            ->map(fn ($rows) => (int) $rows->count());

        $retentionSeries = [];
        $cohortRows = [];
        $approvedByUser = Donation::query()
            ->where('status', 'approved')
            ->whereNotNull('user_id')
            ->whereNotNull('paid_at')
            ->get(['user_id', 'amount', 'paid_at'])
            ->groupBy('user_id');

        foreach ($cohortRaw->groupBy('cohort_month') as $cohortMonth => $rows) {
            if (!$cohortMonth) {
                continue;
            }

            $cohortUsers = $rows->pluck('user_id')->filter()->unique()->values();
            $size = (int) $cohortUsers->count();
            if ($size <= 0) {
                continue;
            }

            $month0 = 0;
            $month1 = 0;
            $month3 = 0;
            $month6 = 0;

            foreach ($cohortUsers as $userId) {
                $payments = collect($approvedByUser->get($userId, collect()))
                    ->map(function ($donation) use ($cohortMonth) {
                        $donationMonth = Carbon::parse($donation->paid_at)->format('Y-m');
                        $offset = Carbon::createFromFormat('Y-m', $cohortMonth)->diffInMonths(Carbon::createFromFormat('Y-m', $donationMonth), false);

                        return [
                            'offset' => $offset,
                            'amount' => (float) $donation->amount,
                        ];
                    });

                $month0 += $payments->contains(fn ($item) => $item['offset'] === 0) ? 1 : 0;
                $month1 += $payments->contains(fn ($item) => $item['offset'] === 1) ? 1 : 0;
                $month3 += $payments->contains(fn ($item) => $item['offset'] >= 1 && $item['offset'] <= 3) ? 1 : 0;
                $month6 += $payments->contains(fn ($item) => $item['offset'] >= 1 && $item['offset'] <= 6) ? 1 : 0;
            }

            $cohortRows[] = [
                'cohort_month' => $cohortMonth,
                'size' => $size,
                'm1_retention_pct' => round(($month1 / $size) * 100, 1),
                'm3_retention_pct' => round(($month3 / $size) * 100, 1),
                'm6_retention_pct' => round(($month6 / $size) * 100, 1),
                'estimated_churn_pct' => round(100 - (($month6 / $size) * 100), 1),
            ];

            $retentionSeries[] = [
                'cohort_month' => $cohortMonth,
                'size' => $size,
                'm1' => round(($month1 / $size) * 100, 1),
                'm3' => round(($month3 / $size) * 100, 1),
                'm6' => round(($month6 / $size) * 100, 1),
            ];
        }

        $last90DaysDonors = (int) (clone $approvedDonationBase)
            ->where('paid_at', '>=', now()->subDays(90))
            ->distinct('user_id')
            ->count('user_id');
        $last30DaysDonors = (int) (clone $approvedDonationBase)
            ->where('paid_at', '>=', now()->subDays(30))
            ->distinct('user_id')
            ->count('user_id');
        $recentDonorDropPct = $last90DaysDonors > 0
            ? round(max(0, 100 - (($last30DaysDonors / $last90DaysDonors) * 100)), 1)
            : 0.0;

        $strategySnapshot = [
            'current_month_supporters' => $currentMonthSupporters,
            'last_30d_donors' => $last30DaysDonors,
            'last_90d_donors' => $last90DaysDonors,
            'recent_donor_drop_pct' => $recentDonorDropPct,
            'repeat_donor_rate_pct' => $totalDonors > 0 ? round(($repeatDonors / $totalDonors) * 100, 1) : 0.0,
            'premium_share_of_donors_pct' => $totalDonors > 0 ? round(($premiumEligibleUsers / $totalDonors) * 100, 1) : 0.0,
            'cohort_count' => count($cohortRows),
            'avg_daily_revenue' => $avgDailyRevenue,
            'days_elapsed' => $daysElapsed,
            'days_remaining' => max(0, $daysInMonth - $daysElapsed),
        ];

        $goalCurrentMonth = round((float) ($donationSnapshot['target_display'] ?? 0), 2);
        $projectedMonthRevenue = round($avgDailyRevenue * $daysInMonth, 2);
        $requiredDailyRevenue = max(0, $goalCurrentMonth - $currentMonthRevenue);
        $requiredDailyRevenue = $strategySnapshot['days_remaining'] > 0
            ? round($requiredDailyRevenue / $strategySnapshot['days_remaining'], 2)
            : 0.0;
        $trailingQuarterRevenue = (float) (clone $approvedDonationBase)
            ->where('paid_at', '>=', now()->subDays(90))
            ->sum('amount');
        $runwayMonths = $goalCurrentMonth > 0
            ? round(($trailingQuarterRevenue / 3) / $goalCurrentMonth, 2)
            : 0.0;

        $businessSnapshot = [
            'annual_support_threshold' => $annualSupportThreshold,
            'total_revenue' => round($totalRevenue, 2),
            'current_month_revenue' => round($currentMonthRevenue, 2),
            'previous_month_revenue' => round($previousMonthRevenue, 2),
            'current_month_transactions' => $currentMonthTransactions,
            'current_month_supporters' => $currentMonthSupporters,
            'total_donors' => $totalDonors,
            'premium_eligible_users' => $premiumEligibleUsers,
            'repeat_donors' => $repeatDonors,
            'average_ticket' => $averageTicket,
            'revenue_growth_pct' => $revenueGrowthPct,
            'donor_conversion_pct' => $totalUsers > 0 ? round(($totalDonors / $totalUsers) * 100, 2) : 0.0,
            'premium_conversion_pct' => $totalUsers > 0 ? round(($premiumEligibleUsers / $totalUsers) * 100, 2) : 0.0,
            'current_progress_pct' => round((float) ($donationSnapshot['progress_percent'] ?? 0), 1),
            'current_goal' => $goalCurrentMonth,
            'current_balance_after' => round((float) ($donationSnapshot['balance_after'] ?? 0), 2),
            'projected_month_revenue' => $projectedMonthRevenue,
            'projected_progress_pct' => $goalCurrentMonth > 0 ? round(($projectedMonthRevenue / $goalCurrentMonth) * 100, 1) : 0.0,
            'required_daily_revenue' => $requiredDailyRevenue,
            'runway_months' => $runwayMonths,
        ];

        return [
            'businessSnapshot' => $businessSnapshot,
            'financeMonths' => $financeMonths,
            'strategySnapshot' => $strategySnapshot,
            'cohortRows' => $cohortRows,
            'retentionSeries' => $retentionSeries,
            'donationSnapshot' => $donationSnapshot,
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $series
     * @return array<int,array<string,mixed>>
     */
    private function aggregateFinanceSeriesByQuarter(array $series): array
    {
        return collect($series)
            ->groupBy(function (array $row): string {
                $monthKey = (string) ($row['month_key'] ?? '');
                try {
                    $date = Carbon::createFromFormat('Y-m', $monthKey);
                    return sprintf('%d-T%d', (int) $date->year, (int) ceil(((int) $date->month) / 3));
                } catch (\Throwable) {
                    return $monthKey;
                }
            })
            ->map(function ($rows, string $quarterKey): array {
                $raised = round((float) $rows->sum('raised'), 2);
                $goal = round((float) $rows->sum('goal'), 2);
                $supporters = (int) $rows->sum('supporters');

                return [
                    'month_key' => $quarterKey,
                    'label' => $quarterKey,
                    'raised' => $raised,
                    'goal' => $goal,
                    'supporters' => $supporters,
                    'progress_percent' => $goal > 0 ? round(($raised / $goal) * 100, 1) : 0.0,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int,array{tone:string,title:string,description:string}>
     */
    private function buildStrategicAlerts(array $businessSnapshot, array $strategySnapshot, array $offersSnapshot): array
    {
        $alerts = [];

        if ((float) ($businessSnapshot['current_progress_pct'] ?? 0) < 60) {
            $alerts[] = [
                'tone' => 'danger',
                'title' => 'Meta mensal em risco',
                'description' => 'A cobertura do mês está abaixo de 60%. Priorize campanhas de apoio, comunicação e gatilhos de upgrade premium.',
            ];
        }

        if ((float) ($businessSnapshot['revenue_growth_pct'] ?? 0) < 0) {
            $alerts[] = [
                'tone' => 'warning',
                'title' => 'Receita desacelerando',
                'description' => 'O mês atual está abaixo do mês anterior. Revise canais, oferta premium e mensagens de ativação.',
            ];
        }

        if ((float) ($strategySnapshot['repeat_donor_rate_pct'] ?? 0) < 25) {
            $alerts[] = [
                'tone' => 'warning',
                'title' => 'Recorrência baixa',
                'description' => 'Poucos doadores voltam a apoiar. Falta transformar valor pontual em hábito contínuo de manutenção da comunidade.',
            ];
        }

        if ((float) ($strategySnapshot['recent_donor_drop_pct'] ?? 0) > 45) {
            $alerts[] = [
                'tone' => 'danger',
                'title' => 'Queda recente de tração',
                'description' => 'A base pagante dos últimos 30 dias caiu forte contra os últimos 90 dias. Reaja antes de perder previsibilidade.',
            ];
        }

        if ((int) ($offersSnapshot['active_watches'] ?? 0) < 5) {
            $alerts[] = [
                'tone' => 'info',
                'title' => 'Radar de afiliados pequeno',
                'description' => 'O monitoramento de ofertas ainda está curto. Expandir watches pode abrir novas entradas de receita indireta.',
            ];
        }

        if ($alerts === []) {
            $alerts[] = [
                'tone' => 'success',
                'title' => 'Painel estável',
                'description' => 'Não há alertas críticos imediatos. O momento é bom para experimentar automações e novas alavancas de conversão.',
            ];
        }

        return $alerts;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function buildChannelGoals(array $businessSnapshot, int $totalUsers, array $offersSnapshot): array
    {
        $nonDonorBase = max(0, $totalUsers - (int) ($businessSnapshot['total_donors'] ?? 0));
        $goalGap = max(0, (float) ($businessSnapshot['current_goal'] ?? 0) - (float) ($businessSnapshot['current_month_revenue'] ?? 0));
        $averageTicket = max(0.0, (float) ($businessSnapshot['average_ticket'] ?? 0));
        $annualThreshold = max(0.0, (float) ($businessSnapshot['annual_support_threshold'] ?? 0));
        $donorsNeeded = $averageTicket > 0 ? (int) ceil($goalGap / $averageTicket) : 0;
        $premiumNeeded = $annualThreshold > 0 ? (int) ceil($goalGap / $annualThreshold) : 0;
        $referralUsers = (int) User::query()->whereNotNull('referred_by_user_id')->count();
        $referralDonors = (int) DB::query()->fromSub(
            Donation::query()
                ->where('status', 'approved')
                ->whereNotNull('paid_at')
                ->whereNotNull('user_id')
                ->whereNotNull('referral_user_id')
                ->select('user_id')
                ->distinct(),
            'referral_donor_users'
        )->count();

        return [
            [
                'channel' => 'Comunidade orgânica',
                'actual' => $nonDonorBase,
                'meta' => $donorsNeeded,
                'unit' => 'novos doadores',
                'note' => 'Base ainda gratuita que pode ser ativada para fechar o mês.',
            ],
            [
                'channel' => 'Indicação / referral',
                'actual' => $referralUsers,
                'meta' => $referralDonors,
                'unit' => 'indicados pagantes',
                'note' => 'Usuários trazidos por creators e sua capacidade de conversão.',
            ],
            [
                'channel' => 'Premium anual',
                'actual' => (int) ($businessSnapshot['premium_eligible_users'] ?? 0),
                'meta' => $premiumNeeded,
                'unit' => 'upgrades para cobrir o gap',
                'note' => 'Quanto o ticket anual de baixo valor ajuda a fechar a meta.',
            ],
            [
                'channel' => 'Afiliado / ofertas',
                'actual' => (int) ($offersSnapshot['active_watches'] ?? 0),
                'meta' => max(12, (int) ($offersSnapshot['active_watches'] ?? 0)),
                'unit' => 'watches ativos',
                'note' => 'Capacidade comercial indireta para empurrar receita complementar.',
            ],
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $retentionSeries
     * @return array<string,float>
     */
    private function buildRetentionSummary(array $retentionSeries): array
    {
        $rows = collect($retentionSeries)->take(-6)->values();
        $count = max(1, $rows->count());

        return [
            'm1' => round((float) $rows->avg('m1'), 1),
            'm3' => round((float) $rows->avg('m3'), 1),
            'm6' => round((float) $rows->avg('m6'), 1),
            'sample' => $rows->count(),
        ];
    }

    /**
     * @param array<int,array{tone:string,title:string,description:string}> $alerts
     * @return array<int,array{score:int,title:string,description:string}>
     */
    private function buildPriorityActions(array $alerts): array
    {
        $toneScore = [
            'danger' => 95,
            'warning' => 75,
            'info' => 55,
            'success' => 25,
        ];

        return collect($alerts)
            ->map(function (array $alert) use ($toneScore): array {
                return [
                    'score' => (int) ($toneScore[$alert['tone']] ?? 50),
                    'title' => $alert['title'],
                    'description' => $alert['description'],
                ];
            })
            ->sortByDesc('score')
            ->values()
            ->all();
    }

    public function deviceErrors(Request $request)
    {
        $githubReleaseSummary = $this->fetchNpShopHomebrewReleaseVersions();
        $defaultAppVersion = trim((string) ($githubReleaseSummary['latest_version'] ?? ''));

        if (!$request->has('app_version') && $defaultAppVersion !== '') {
            $request->query->set('app_version', $defaultAppVersion);
        }

        $baseQuery = DeviceError::query();
        $baseQuery = $this->applyDeviceErrorFilters($baseQuery, $request, ['selected_user']);

        $userOptionsQuery = (clone $baseQuery)
            ->selectRaw('COALESCE(device_errors.user_id, 0) as option_user_id, users.email as user_email, COUNT(*) as error_count, MAX(device_errors.created_at) as latest_created_at')
            ->leftJoin('users', 'users.id', '=', 'device_errors.user_id')
            ->groupBy('option_user_id', 'users.email')
            ->orderByRaw('CASE WHEN users.email IS NULL THEN 1 ELSE 0 END')
            ->orderBy('users.email');

        $userOptions = $userOptionsQuery->get()->map(function ($item) {
            return (object) [
                'value' => (int) $item->option_user_id === 0 ? 'guest' : (string) $item->option_user_id,
                'label' => $item->user_email ?: 'Sem usuario vinculado',
                'error_count' => (int) $item->error_count,
                'latest_created_at' => $item->latest_created_at,
            ];
        });

        $selectedUserValue = trim((string) $request->query('selected_user', ''));
        if ($selectedUserValue === '' && $userOptions->isNotEmpty()) {
            $selectedUserValue = (string) $userOptions->first()->value;
        }

        $query = DeviceError::query();
        $query = $this->applyDeviceErrorFilters($query, $request);
        $query = $this->applySelectedUserFilter($query, $selectedUserValue);

        $deviceErrors = (clone $query)
            ->selectRaw('COALESCE(user_id, 0) as grouped_user_id, device_id, COUNT(*) as error_count, MAX(id) as latest_error_id, MAX(created_at) as latest_created_at')
            ->groupBy('grouped_user_id', 'device_id')
            ->orderByDesc('latest_created_at')
            ->paginate(12)
            ->withQueryString();

        $groupItems = collect($deviceErrors->items());
        $latestErrors = DeviceError::with('user')
            ->whereIn('id', $groupItems->pluck('latest_error_id')->filter()->all())
            ->get()
            ->keyBy('id');

        $groupSelectors = $groupItems
            ->map(fn ($group) => [
                'user_id' => (int) $group->grouped_user_id,
                'device_id' => (string) $group->device_id,
            ])
            ->values();

        $errorsByGroup = collect();

        if ($groupSelectors->isNotEmpty()) {
            $groupedErrors = (clone $query)
                ->with('user')
                ->where(function ($builder) use ($groupSelectors) {
                    foreach ($groupSelectors as $selector) {
                        $builder->orWhere(function ($orWhere) use ($selector) {
                            $selector['user_id'] === 0
                                ? $orWhere->whereNull('user_id')
                                : $orWhere->where('user_id', $selector['user_id']);

                            $orWhere->where('device_id', $selector['device_id']);
                        });
                    }
                })
                ->orderByDesc('reported_at')
                ->orderByDesc('id')
                ->get();

            $errorsByGroup = $groupedErrors->groupBy(function (DeviceError $error): string {
                return $this->deviceErrorGroupKey($error->user_id, $error->device_id);
            });
        }

        $deviceErrors->setCollection(
            $groupItems->map(function ($group) use ($latestErrors, $errorsByGroup) {
                $groupKey = $this->deviceErrorGroupKey(
                    (int) $group->grouped_user_id === 0 ? null : (int) $group->grouped_user_id,
                    $group->device_id
                );

                $errors = $errorsByGroup->get($groupKey, collect())->values();
                $latestError = $latestErrors->get($group->latest_error_id) ?? $errors->first();
                $user = $latestError?->user ?? $errors->first()?->user;

                return (object) [
                    'group_key' => $groupKey,
                    'user' => $user,
                    'user_id' => (int) $group->grouped_user_id === 0 ? null : (int) $group->grouped_user_id,
                    'device_id' => $group->device_id,
                    'error_count' => (int) $group->error_count,
                    'latest_error_id' => (int) $group->latest_error_id,
                    'latest_created_at' => $group->latest_created_at,
                    'latest_error' => $latestError,
                    'errors' => $errors,
                    'latest_guidance' => $latestError ? $this->deviceErrorGuidance($latestError) : null,
                    'timeline_guidance' => $errors->mapWithKeys(fn (DeviceError $error) => [
                        (int) $error->id => $this->deviceErrorGuidance($error),
                    ]),
                    'severity_counts' => $errors->countBy(fn (DeviceError $error) => strtolower((string) ($error->severity ?: 'unknown'))),
                    'source_counts' => $errors->countBy(fn (DeviceError $error) => (string) ($error->source ?: '-')),
                ];
            })
        );

        $severities = DeviceError::query()
            ->select('severity')
            ->distinct()
            ->whereNotNull('severity')
            ->orderBy('severity')
            ->pluck('severity');

        $sources = DeviceError::query()
            ->select('source')
            ->distinct()
            ->whereNotNull('source')
            ->orderBy('source')
            ->pluck('source');

        $versions = DeviceError::query()
            ->selectRaw("COALESCE(NULLIF(app_version, ''), 'desconhecida') as app_version_label")
            ->distinct()
            ->orderByDesc('app_version_label')
            ->pluck('app_version_label');

        $versions = collect($versions)
            ->merge($githubReleaseSummary['versions'])
            ->filter(fn ($value) => trim((string) $value) !== '')
            ->unique()
            ->sort(function ($left, $right) {
                $left = (string) $left;
                $right = (string) $right;

                if ($left === 'desconhecida') {
                    return 1;
                }

                if ($right === 'desconhecida') {
                    return -1;
                }

                return version_compare($right, $left);
            })
            ->values();

        $selectedOption = $userOptions->firstWhere('value', $selectedUserValue);

        $reportBaseQuery = clone $query;
        $reportTotals = [
            'errors' => (clone $reportBaseQuery)->count(),
            'devices' => (clone $reportBaseQuery)->distinct('device_id')->count('device_id'),
            'users' => (clone $reportBaseQuery)->distinct('user_id')->count('user_id'),
            'latest_at' => (clone $reportBaseQuery)->max('created_at'),
        ];

        $versionReports = (clone $reportBaseQuery)
            ->selectRaw("COALESCE(NULLIF(app_version, ''), 'desconhecida') as app_version_label, COUNT(*) as error_count, COUNT(DISTINCT device_id) as device_count, COUNT(DISTINCT user_id) as user_count, MAX(created_at) as latest_created_at")
            ->groupBy('app_version_label')
            ->orderByDesc('error_count')
            ->limit(8)
            ->get();

        $sourceReports = (clone $reportBaseQuery)
            ->selectRaw("COALESCE(NULLIF(source, ''), '-') as source_label, COUNT(*) as error_count, COUNT(DISTINCT device_id) as device_count, MAX(created_at) as latest_created_at")
            ->groupBy('source_label')
            ->orderByDesc('error_count')
            ->limit(8)
            ->get();

        $recurringReports = (clone $reportBaseQuery)
            ->selectRaw("
                COALESCE(NULLIF(app_version, ''), 'desconhecida') as app_version_label,
                COALESCE(NULLIF(source, ''), '-') as source_label,
                COALESCE(NULLIF(code, ''), '-') as code_label,
                message,
                COUNT(*) as error_count,
                COUNT(DISTINCT device_id) as device_count,
                COUNT(DISTINCT user_id) as user_count,
                MAX(created_at) as latest_created_at
            ")
            ->groupBy('app_version_label', 'source_label', 'code_label', 'message')
            ->orderByDesc('error_count')
            ->orderByDesc('latest_created_at')
            ->limit(12)
            ->get();

        $dailyReports = (clone $reportBaseQuery)
            ->selectRaw("
                DATE(created_at) as report_date,
                COALESCE(NULLIF(app_version, ''), 'desconhecida') as app_version_label,
                COUNT(*) as error_count,
                COUNT(DISTINCT device_id) as device_count,
                COUNT(DISTINCT user_id) as user_count,
                MAX(created_at) as latest_created_at
            ")
            ->groupBy('report_date', 'app_version_label')
            ->orderByDesc('report_date')
            ->orderByDesc('error_count')
            ->limit(45)
            ->get();

        $severityReports = (clone $reportBaseQuery)
            ->selectRaw("
                COALESCE(NULLIF(severity, ''), 'unknown') as severity_label,
                COUNT(*) as error_count,
                COUNT(DISTINCT device_id) as device_count
            ")
            ->groupBy('severity_label')
            ->orderByDesc('error_count')
            ->get();

        $selectedVersion = trim((string) $request->query('app_version', ''));
        $latestReleaseVersion = trim((string) ($githubReleaseSummary['latest_version'] ?? ''));
        $previousReleaseVersion = collect($githubReleaseSummary['versions'])
            ->first(fn ($version) => (string) $version !== '' && (string) $version !== $latestReleaseVersion);
        $topVersion = $versionReports->first();
        $topSource = $sourceReports->first();
        $topRecurring = $recurringReports->first();
        $latestDaily = $dailyReports->first();
        $previousDaily = $dailyReports->skip(1)->first();

        $trendDelta = null;
        if ($latestDaily && $previousDaily) {
            $prevCount = (int) ($previousDaily->error_count ?? 0);
            $currCount = (int) ($latestDaily->error_count ?? 0);
            if ($prevCount > 0) {
                $trendDelta = round((($currCount - $prevCount) / $prevCount) * 100, 1);
            } elseif ($currCount > 0) {
                $trendDelta = 100.0;
            } else {
                $trendDelta = 0.0;
            }
        }

        $analysisCards = collect([
            [
                'title' => 'Versão dominante',
                'value' => $selectedVersion !== '' ? $selectedVersion : ($topVersion->app_version_label ?? '-'),
                'meta' => $topVersion
                    ? sprintf('%d erros em %d devices', (int) $topVersion->error_count, (int) $topVersion->device_count)
                    : 'Sem dados no filtro atual',
            ],
            [
                'title' => 'Origem dominante',
                'value' => $topSource->source_label ?? '-',
                'meta' => $topSource
                    ? sprintf('%d erros, último em %s', (int) $topSource->error_count, Carbon::parse($topSource->latest_created_at)->format('d/m H:i'))
                    : 'Sem dados no filtro atual',
            ],
            [
                'title' => 'Assinatura mais recorrente',
                'value' => $topRecurring?->code_label ?? '-',
                'meta' => $topRecurring
                    ? Str::limit((string) $topRecurring->message, 88)
                    : 'Sem recorrência relevante',
            ],
            [
                'title' => 'Tendência diária',
                'value' => $trendDelta === null ? 'Sem base' : (($trendDelta >= 0 ? '+' : '') . number_format($trendDelta, 1, ',', '.') . '%'),
                'meta' => $latestDaily
                    ? sprintf('%s com %d erros', Carbon::parse($latestDaily->report_date)->format('d/m/Y'), (int) $latestDaily->error_count)
                    : 'Sem dados diários',
            ],
        ])->values();

        $releaseComparison = collect([$latestReleaseVersion, $previousReleaseVersion])
            ->filter(fn ($version) => trim((string) $version) !== '')
            ->unique()
            ->map(function (string $version) {
                $row = DeviceError::query()
                    ->where('app_version', $version)
                    ->selectRaw('COUNT(*) as error_count, COUNT(DISTINCT device_id) as device_count, COUNT(DISTINCT user_id) as user_count, MAX(created_at) as latest_created_at')
                    ->first();

                return [
                    'version' => $version,
                    'error_count' => (int) ($row->error_count ?? 0),
                    'device_count' => (int) ($row->device_count ?? 0),
                    'user_count' => (int) ($row->user_count ?? 0),
                    'latest_created_at' => $row->latest_created_at,
                ];
            })
            ->values();

        $rejectedVersionTelemetry = telemetry()->rejectedDeviceErrorVersions();
        $rejectedVersionCollection = collect($rejectedVersionTelemetry['versions'] ?? []);

        $activeVersionFilter = trim((string) ($selectedVersion !== '' ? $selectedVersion : $defaultAppVersion));
        $releaseComparisonByVersion = $releaseComparison->keyBy('version');
        $activeReleaseStats = $activeVersionFilter !== ''
            ? $releaseComparisonByVersion->get($activeVersionFilter)
            : null;
        $latestReleaseStats = $latestReleaseVersion !== ''
            ? $releaseComparisonByVersion->get($latestReleaseVersion)
            : null;
        $previousReleaseStats = $previousReleaseVersion
            ? $releaseComparisonByVersion->get($previousReleaseVersion)
            : null;

        $deviceErrorNotices = collect();

        if ($activeVersionFilter !== '' && ((int) ($activeReleaseStats['error_count'] ?? 0)) === 0) {
            $deviceErrorNotices->push([
                'tone' => $activeVersionFilter === $latestReleaseVersion ? 'warning' : 'info',
                'title' => $activeVersionFilter === $latestReleaseVersion
                    ? 'Release atual sem eventos persistidos'
                    : 'Versão filtrada sem eventos persistidos',
                'description' => $activeVersionFilter === $latestReleaseVersion
                    ? 'O painel está aberto no latest do GitHub, mas ainda não há device errors salvos para essa release. Se o cliente estiver enviando app_version com prefixo ou sufixo fora do padrão, os eventos podem estar sendo ignorados antes de persistir.'
                    : sprintf('Nao ha device errors persistidos para %s no recorte atual. Se o rollout estiver recente, confirme se o cliente esta enviando app_version em formato canonico.', $activeVersionFilter),
            ]);
        }

        if (
            $latestReleaseVersion !== ''
            && ((int) ($latestReleaseStats['error_count'] ?? 0)) === 0
            && ((int) ($previousReleaseStats['error_count'] ?? 0)) > 0
        ) {
            $deviceErrorNotices->push([
                'tone' => 'warning',
                'title' => 'Gap entre releases detectado',
                'description' => sprintf(
                    'A release %s ainda nao apareceu na telemetria persistida, enquanto %s segue com %d erro(s) em %d device(s). Isso costuma indicar rollout parcial ou app_version enviada em formato nao canonico.',
                    $latestReleaseVersion,
                    $previousReleaseVersion,
                    (int) ($previousReleaseStats['error_count'] ?? 0),
                    (int) ($previousReleaseStats['device_count'] ?? 0)
                ),
            ]);
        }

        $activeRejectedVersion = $activeVersionFilter !== ''
            ? $rejectedVersionCollection->first(function (array $item) use ($activeVersionFilter) {
                return str_contains((string) ($item['label'] ?? ''), $activeVersionFilter);
            })
            : null;

        if ($activeRejectedVersion) {
            $deviceErrorNotices->push([
                'tone' => 'warning',
                'title' => 'Versao rejeitada detectada na telemetria',
                'description' => sprintf(
                    'O backend registrou %d rejeicao(oes) recentes de app_version ligada a %s. Valor observado: %s.',
                    (int) ($activeRejectedVersion['count'] ?? 0),
                    $activeVersionFilter,
                    (string) ($activeRejectedVersion['label'] ?? '-')
                ),
            ]);
        }

        $releaseTrend = collect();
        if ($latestReleaseVersion !== '' || ($previousReleaseVersion !== null && $previousReleaseVersion !== '')) {
            $trackedVersions = collect([$latestReleaseVersion, $previousReleaseVersion])
                ->filter(fn ($version) => trim((string) $version) !== '')
                ->unique()
                ->values();

            $trendRows = DeviceError::query()
                ->whereIn('app_version', $trackedVersions->all())
                ->selectRaw('DATE(created_at) as report_date, app_version, COUNT(*) as error_count, COUNT(DISTINCT device_id) as device_count, COUNT(DISTINCT user_id) as user_count')
                ->groupBy('report_date', 'app_version')
                ->orderBy('report_date')
                ->get();

            $groupedTrendRows = $trendRows->groupBy('report_date');
            $maxErrorCount = max(1, (int) $trendRows->max('error_count'));
            $maxDeviceCount = max(1, (int) $trendRows->max('device_count'));
            $maxUserCount = max(1, (int) $trendRows->max('user_count'));

            $releaseTrend = $groupedTrendRows->map(function ($rows, $reportDate) use ($latestReleaseVersion, $previousReleaseVersion, $maxErrorCount, $maxDeviceCount, $maxUserCount) {
                $latestRow = $rows->firstWhere('app_version', $latestReleaseVersion);
                $previousRow = $previousReleaseVersion ? $rows->firstWhere('app_version', $previousReleaseVersion) : null;
                $latestErrors = (int) ($latestRow->error_count ?? 0);
                $previousErrors = (int) ($previousRow->error_count ?? 0);
                $latestDevices = (int) ($latestRow->device_count ?? 0);
                $previousDevices = (int) ($previousRow->device_count ?? 0);
                $latestUsers = (int) ($latestRow->user_count ?? 0);
                $previousUsers = (int) ($previousRow->user_count ?? 0);

                return [
                    'report_date' => (string) $reportDate,
                    'latest_error_count' => $latestErrors,
                    'previous_error_count' => $previousErrors,
                    'latest_error_pct' => round(($latestErrors / $maxErrorCount) * 100, 1),
                    'previous_error_pct' => round(($previousErrors / $maxErrorCount) * 100, 1),
                    'latest_device_count' => $latestDevices,
                    'previous_device_count' => $previousDevices,
                    'latest_device_pct' => round(($latestDevices / $maxDeviceCount) * 100, 1),
                    'previous_device_pct' => round(($previousDevices / $maxDeviceCount) * 100, 1),
                    'latest_user_count' => $latestUsers,
                    'previous_user_count' => $previousUsers,
                    'latest_user_pct' => round(($latestUsers / $maxUserCount) * 100, 1),
                    'previous_user_pct' => round(($previousUsers / $maxUserCount) * 100, 1),
                ];
            })->values();
        }

        return view('admin.device-errors.index', compact(
            'deviceErrors',
            'severities',
            'sources',
            'versions',
            'userOptions',
            'selectedUserValue',
            'selectedOption',
            'reportTotals',
            'versionReports',
            'sourceReports',
            'recurringReports',
            'dailyReports',
            'severityReports',
            'analysisCards',
            'githubReleaseSummary',
            'defaultAppVersion',
            'latestReleaseVersion',
            'previousReleaseVersion',
            'releaseComparison',
            'releaseTrend',
            'deviceErrorNotices',
            'rejectedVersionTelemetry'
        ));
    }

    private function applyDeviceErrorFilters($query, Request $request, array $skip = [])
    {
        $deviceId = trim((string) $request->query('device_id', ''));
        if ($deviceId !== '') {
            $query->where('device_id', 'like', '%' . strtoupper($deviceId) . '%');
        }

        $userEmail = in_array('user_email', $skip, true) ? '' : trim((string) $request->query('user_email', ''));
        if ($userEmail !== '') {
            $query->whereHas('user', function ($userQuery) use ($userEmail) {
                $userQuery->where('email', 'like', '%' . $userEmail . '%');
            });
        }

        $severity = trim((string) $request->query('severity', ''));
        if ($severity !== '') {
            $query->where('severity', $severity);
        }

        $source = trim((string) $request->query('source', ''));
        if ($source !== '') {
            $query->where('source', $source);
        }

        $appVersion = trim((string) $request->query('app_version', ''));
        if ($appVersion !== '') {
            if ($appVersion === 'desconhecida') {
                $query->where(function ($versionQuery) {
                    $versionQuery->whereNull('app_version')
                        ->orWhereRaw("TRIM(COALESCE(app_version, '')) = ''");
                });
            } else {
                $query->where('app_version', $appVersion);
            }
        }

        $code = trim((string) $request->query('code', ''));
        if ($code !== '') {
            $query->where('code', 'like', '%' . $code . '%');
        }

        $from = trim((string) $request->query('from', ''));
        if ($from !== '') {
            $query->whereDate('created_at', '>=', $from);
        }

        $to = trim((string) $request->query('to', ''));
        if ($to !== '') {
            $query->whereDate('created_at', '<=', $to);
        }

        return $query;
    }

    private function deviceErrorGuidance(DeviceError $error): array
    {
        $code = strtolower(trim((string) ($error->code ?? '')));
        $message = strtolower(trim((string) ($error->message ?? '')));

        $base = [
            'title' => 'Falha operacional no app/console',
            'meaning' => 'O cliente encontrou uma falha durante execução e o app registrou telemetria de erro.',
            'impact' => 'Pode bloquear download, biblioteca, saves ou ações de sincronização.',
            'action' => 'Validar versão do app, rede e reproduzir com horário exato para cruzar com logs do backend.',
            'tone' => 'secondary',
            'reply_short' => 'Recebemos seu erro e já estamos analisando. Tente novamente e, se persistir, envie horário e print.',
            'reply_full' => 'Recebemos seu erro e já iniciamos a análise técnica. Por favor, tente novamente e, se persistir, nos envie o horário exato da tentativa e um print para correlacionarmos com os logs.',
        ];

        if (str_contains($message, 'timeout') || str_contains($code, 'timeout')) {
            return [
                'title' => 'Timeout de comunicação',
                'meaning' => 'A requisição excedeu o tempo limite antes de concluir.',
                'impact' => 'Usuário vê lentidão, falha intermitente ou download que não inicia/conclui.',
                'action' => 'Pedir nova tentativa em rede estável, checar conectividade e repetir fora do applet mode.',
                'reply_short' => 'Houve timeout. Tente novamente em rede estável e fora do applet mode.',
                'reply_full' => 'Identificamos uma falha de tempo limite na comunicação. Tente novamente com rede estável (preferencialmente 5GHz), abra o app fora do applet mode e nos envie o horário exato se voltar a ocorrer.',
                'tone' => 'warning',
            ];
        }

        if (str_contains($message, 'network') || str_contains($message, 'dns') || str_contains($message, 'socket') || str_contains($code, 'net_')) {
            return [
                'title' => 'Falha de rede',
                'meaning' => 'O app não conseguiu se comunicar com o backend/CDN de forma consistente.',
                'impact' => 'Downloads/sync ficam indisponíveis ou quebram no meio.',
                'action' => 'Orientar troca de rede/DNS, checar NAT/restrições e validar se outros endpoints respondem.',
                'reply_short' => 'Detectamos instabilidade de rede. Troque rede/DNS e teste de novo.',
                'reply_full' => 'Detectamos instabilidade de rede no momento da operação. Recomendamos trocar de rede/DNS e testar novamente. Se persistir, envie horário exato da tentativa para rastreamento.',
                'tone' => 'danger',
            ];
        }

        if (str_contains($message, 'auth') || str_contains($message, 'token') || str_contains($message, 'unauthorized') || str_contains($code, 'auth')) {
            return [
                'title' => 'Falha de autenticação/autorização',
                'meaning' => 'Credencial do cliente não foi aceita para a operação solicitada.',
                'impact' => 'Usuário perde acesso a recursos premium, downloads ou vinculação de conta.',
                'action' => 'Validar vínculo do device, status da conta e solicitar novo login/vínculo no app.',
                'reply_short' => 'Falha de autenticação detectada. Refaça login/vínculo e teste novamente.',
                'reply_full' => 'Seu erro indica falha de autenticação. Vamos revisar o vínculo da conta/dispositivo. Faça novo login/vínculo no app e teste novamente; se falhar, nos retorne com o horário da tentativa.',
                'tone' => 'danger',
            ];
        }

        if (str_contains($message, 'storage') || str_contains($message, 'disk') || str_contains($message, 'space') || str_contains($message, 'save')) {
            return [
                'title' => 'Falha relacionada a armazenamento/saves',
                'meaning' => 'Erro ocorreu ao manipular arquivos locais ou sincronização de saves.',
                'impact' => 'Saves podem não aparecer, não sincronizar ou gerar erro ao abrir.',
                'action' => 'Conferir espaço livre, permissões e se há arquivos corrompidos; orientar nova sincronização.',
                'reply_short' => 'Problema em saves/armazenamento. Verifique espaço e tente sincronizar novamente.',
                'reply_full' => 'Encontramos um problema relacionado a saves/armazenamento. Verifique espaço disponível e tente sincronizar novamente. Se necessário, podemos orientar limpeza/reenvio seguro.',
                'tone' => 'warning',
            ];
        }

        if (str_contains($message, 'exception') || str_contains($message, 'undefined') || str_contains($message, 'null') || str_contains($code, '500')) {
            return [
                'title' => 'Erro interno de aplicação',
                'meaning' => 'Há indício de exceção no código (backend ou app) durante a operação.',
                'impact' => 'A funcionalidade falha mesmo com conta e rede corretas.',
                'action' => 'Escalar para time técnico com ticket, horário, device_id e contexto completo da ação.',
                'reply_short' => 'Erro interno identificado. Já escalamos para análise técnica.',
                'reply_full' => 'Foi identificado um erro interno da aplicação. Já encaminhamos para análise técnica; por favor, envie o horário exato e o passo que estava executando para acelerarmos a correção.',
                'tone' => 'warning',
            ];
        }

        if (str_contains($message, 'download') || str_contains($code, 'dl_')) {
            return [
                'title' => 'Falha no fluxo de download',
                'meaning' => 'O pipeline de concessão/transferência do arquivo não completou.',
                'impact' => 'Download não inicia, para no meio ou retorna erro no cliente.',
                'action' => 'Validar grant/arquivo para o title, confirmar status do device e coletar horário exato de repro.',
                'reply_short' => 'Falha no download detectada. Vamos validar acesso/arquivo do título.',
                'reply_full' => 'Detectamos falha no fluxo de download. Vamos validar seu acesso e o arquivo do título. Tente novamente e, se repetir, envie horário exato e print do erro para ação imediata.',
                'tone' => 'danger',
            ];
        }
        return $base;
    }

    private function applySelectedUserFilter($query, ?string $selectedUserValue)
    {
        $selectedUserValue = trim((string) $selectedUserValue);

        if ($selectedUserValue === '') {
            return $query;
        }

        if ($selectedUserValue === 'guest') {
            return $query->whereNull('user_id');
        }

        if (ctype_digit($selectedUserValue)) {
            return $query->where('user_id', (int) $selectedUserValue);
        }

        return $query;
    }

    private function deviceErrorGroupKey(?int $userId, ?string $deviceId): string
    {
        return ($userId ?? 0) . '::' . (string) $deviceId;
    }

    public function deviceLogs(Request $request)
    {
        $query = DeviceLog::query()->with('user');
        $query = $this->applyDeviceLogFilters($query, $request);

        $levels = DeviceLog::query()
            ->select('level')
            ->whereNotNull('level')
            ->distinct()
            ->orderBy('level')
            ->pluck('level');

        $sources = DeviceLog::query()
            ->select('source')
            ->whereNotNull('source')
            ->distinct()
            ->orderBy('source')
            ->pluck('source');

        $versions = DeviceLog::query()
            ->selectRaw("COALESCE(NULLIF(app_version, ''), 'desconhecida') as app_version_label")
            ->distinct()
            ->orderByDesc('app_version_label')
            ->pluck('app_version_label');

        $reportTotals = [
            'logs' => (clone $query)->count(),
            'devices' => (clone $query)->distinct('device_id')->count('device_id'),
            'users' => (clone $query)->distinct('user_id')->count('user_id'),
            'latest_at' => (clone $query)->selectRaw('MAX(COALESCE(occurred_at, created_at)) as latest_at')->value('latest_at'),
        ];

        $sessionCountRow = (clone $query)
            ->selectRaw("COUNT(DISTINCT CONCAT(DATE(COALESCE(occurred_at, created_at)), '|', device_id, '|', COALESCE(user_id, 0), '|', COALESCE(NULLIF(session_id, ''), 'sem_sessao'))) as total")
            ->first();
        $reportTotals['sessions'] = (int) ($sessionCountRow->total ?? 0);

        $dailyReports = (clone $query)
            ->selectRaw("
                DATE(COALESCE(occurred_at, created_at)) as report_date,
                COUNT(*) as log_count,
                COUNT(DISTINCT CONCAT(device_id, '|', COALESCE(user_id, 0), '|', COALESCE(NULLIF(session_id, ''), 'sem_sessao'))) as session_count,
                COUNT(DISTINCT device_id) as device_count,
                MAX(COALESCE(occurred_at, created_at)) as latest_occurred_at
            ")
            ->groupBy('report_date')
            ->orderByDesc('report_date')
            ->limit(30)
            ->get();

        $sessionGroups = (clone $query)
            ->selectRaw("
                DATE(COALESCE(occurred_at, created_at)) as report_date,
                COALESCE(NULLIF(session_id, ''), 'sem_sessao') as grouped_session_id,
                device_id,
                COALESCE(user_id, 0) as grouped_user_id,
                COUNT(*) as log_count,
                MIN(COALESCE(occurred_at, created_at)) as first_occurred_at,
                MAX(COALESCE(occurred_at, created_at)) as last_occurred_at,
                MAX(id) as latest_log_id
            ")
            ->groupBy('report_date', 'grouped_session_id', 'device_id', 'grouped_user_id')
            ->orderByDesc('report_date')
            ->orderByDesc('last_occurred_at')
            ->paginate(20)
            ->withQueryString();

        $latestLogIds = collect($sessionGroups->items())->pluck('latest_log_id')->filter()->all();
        $latestLogs = DeviceLog::with('user')->whereIn('id', $latestLogIds)->get()->keyBy('id');

        $sessionGroups->setCollection(
            collect($sessionGroups->items())->map(function ($row) use ($latestLogs) {
                $latestLog = $latestLogs->get((int) $row->latest_log_id);
                $sessionId = $row->grouped_session_id === 'sem_sessao' ? '' : (string) $row->grouped_session_id;

                return (object) [
                    'report_date' => (string) $row->report_date,
                    'session_id' => $sessionId,
                    'device_id' => (string) $row->device_id,
                    'grouped_user_id' => (int) $row->grouped_user_id,
                    'log_count' => (int) $row->log_count,
                    'first_occurred_at' => $row->first_occurred_at,
                    'last_occurred_at' => $row->last_occurred_at,
                    'latest_log_id' => (int) $row->latest_log_id,
                    'latest_log' => $latestLog,
                    'user' => $latestLog?->user,
                ];
            })->values()
        );

        return view('admin.device-logs.index', compact(
            'sessionGroups',
            'dailyReports',
            'reportTotals',
            'levels',
            'sources',
            'versions'
        ));
    }

    public function deviceLogSessionShow(Request $request, $id)
    {
        $anchorLog = DeviceLog::with('user')->findOrFail($id);

        $day = trim((string) $request->query('day', optional($anchorLog->occurred_at ?? $anchorLog->created_at)->toDateString()));
        $sessionId = trim((string) $request->query('session_id', (string) ($anchorLog->session_id ?? '')));
        if ($sessionId === '__empty__') {
            $sessionId = '';
        }

        $deviceId = trim((string) $request->query('device_id', (string) $anchorLog->device_id));
        $groupedUserId = trim((string) $request->query('grouped_user_id', $anchorLog->user_id ? (string) $anchorLog->user_id : 'guest'));

        $sessionQuery = DeviceLog::query()->with('user');

        if ($day !== '') {
            $this->applyDeviceLogDayFilter($sessionQuery, $day);
        }

        if ($deviceId !== '') {
            $sessionQuery->where('device_id', $deviceId);
        }

        if ($sessionId === '') {
            $sessionQuery->where(function ($builder) {
                $builder->whereNull('session_id')
                    ->orWhereRaw("TRIM(COALESCE(session_id, '')) = ''");
            });
        } else {
            $sessionQuery->where('session_id', $sessionId);
        }

        if ($groupedUserId === 'guest' || $groupedUserId === '0') {
            $sessionQuery->whereNull('user_id');
        } elseif (ctype_digit($groupedUserId)) {
            $sessionQuery->where('user_id', (int) $groupedUserId);
        }

        $sessionLogs = $sessionQuery
            ->orderByRaw('COALESCE(occurred_at, created_at) desc')
            ->orderByDesc('id')
            ->paginate(200)
            ->withQueryString();

        return view('admin.device-logs.show', compact(
            'anchorLog',
            'sessionLogs',
            'day',
            'sessionId',
            'deviceId',
            'groupedUserId'
        ));
    }

    public function deviceLogsRealtime(Request $request): JsonResponse
    {
        $query = DeviceLog::query()->with('user');
        $query = $this->applyDeviceLogFilters($query, $request);

        $sinceId = max(0, (int) $request->query('since_id', 0));

        $newCount = $sinceId > 0
            ? (clone $query)->where('id', '>', $sinceId)->count()
            : 0;

        $newestId = (int) ((clone $query)->max('id') ?? 0);

        $latestAt = (clone $query)
            ->selectRaw('MAX(COALESCE(occurred_at, created_at)) as latest_at')
            ->value('latest_at');

        $lastFiveMinutes = now()->subMinutes(5);
        $lastFifteenMinutes = now()->subMinutes(15);

        $logsLastFiveMinutes = $this->applyDeviceLogSinceFilter((clone $query), $lastFiveMinutes)->count();

        $activeSessionsRow = $this->applyDeviceLogSinceFilter((clone $query), $lastFifteenMinutes)
            ->selectRaw("COUNT(DISTINCT CONCAT(device_id, '|', COALESCE(user_id, 0), '|', COALESCE(NULLIF(session_id, ''), 'sem_sessao'))) as total")
            ->first();

        $recentSessionRows = (clone $query)
            ->selectRaw("
                DATE(COALESCE(occurred_at, created_at)) as report_date,
                COALESCE(NULLIF(session_id, ''), 'sem_sessao') as grouped_session_id,
                device_id,
                COALESCE(user_id, 0) as grouped_user_id,
                COUNT(*) as log_count,
                MAX(COALESCE(occurred_at, created_at)) as last_occurred_at,
                MAX(id) as latest_log_id
            ")
            ->groupBy('report_date', 'grouped_session_id', 'device_id', 'grouped_user_id')
            ->orderByDesc('last_occurred_at')
            ->limit(10)
            ->get();

        $recentLatestLogs = DeviceLog::with('user')
            ->whereIn('id', $recentSessionRows->pluck('latest_log_id')->filter()->all())
            ->get()
            ->keyBy('id');

        $sessions = $recentSessionRows->map(function ($row) use ($recentLatestLogs) {
            $latestLog = $recentLatestLogs->get((int) $row->latest_log_id);

            return [
                'report_date' => (string) $row->report_date,
                'session_id' => $row->grouped_session_id === 'sem_sessao' ? '' : (string) $row->grouped_session_id,
                'device_id' => (string) $row->device_id,
                'grouped_user_id' => (int) $row->grouped_user_id,
                'log_count' => (int) $row->log_count,
                'last_occurred_at' => $row->last_occurred_at,
                'latest_log_id' => (int) $row->latest_log_id,
                'last_message' => Str::limit((string) ($latestLog->message ?? ''), 140),
                'user_email' => (string) ($latestLog?->user?->email ?? ''),
            ];
        })->values();

        return response()->json([
            'ok' => true,
            'server_time' => now()->toDateTimeString(),
            'new_count' => $newCount,
            'newest_id' => $newestId,
            'latest_at' => $latestAt,
            'summary' => [
                'logs_last_5m' => (int) $logsLastFiveMinutes,
                'active_sessions_15m' => (int) ($activeSessionsRow->total ?? 0),
            ],
            'sessions' => $sessions,
        ]);
    }

    private function applyDeviceLogFilters($query, Request $request)
    {
        $deviceId = trim((string) $request->query('device_id', ''));
        if ($deviceId !== '') {
            $query->where('device_id', 'like', '%' . strtoupper($deviceId) . '%');
        }

        $userEmail = trim((string) $request->query('user_email', ''));
        if ($userEmail !== '') {
            $query->whereHas('user', function ($userQuery) use ($userEmail) {
                $userQuery->where('email', 'like', '%' . $userEmail . '%');
            });
        }

        $sessionId = trim((string) $request->query('session_id', ''));
        if ($sessionId !== '') {
            if ($sessionId === '__empty__') {
                $query->where(function ($builder) {
                    $builder->whereNull('session_id')
                        ->orWhereRaw("TRIM(COALESCE(session_id, '')) = ''");
                });
            } else {
                $query->where('session_id', 'like', '%' . $sessionId . '%');
            }
        }

        $source = trim((string) $request->query('source', ''));
        if ($source !== '') {
            $query->where('source', $source);
        }

        $level = trim((string) $request->query('level', ''));
        if ($level !== '') {
            $query->where('level', $level);
        }

        $appVersion = trim((string) $request->query('app_version', ''));
        if ($appVersion !== '') {
            if ($appVersion === 'desconhecida') {
                $query->where(function ($versionQuery) {
                    $versionQuery->whereNull('app_version')
                        ->orWhereRaw("TRIM(COALESCE(app_version, '')) = ''");
                });
            } else {
                $query->where('app_version', $appVersion);
            }
        }

        $text = trim((string) $request->query('text', ''));
        if ($text !== '') {
            $query->where('message', 'like', '%' . $text . '%');
        }

        $from = trim((string) $request->query('from', ''));
        $to = trim((string) $request->query('to', ''));

        $fromStart = null;
        $toEnd = null;

        try {
            if ($from !== '') {
                $fromStart = Carbon::parse($from)->startOfDay();
            }
        } catch (\Throwable) {
            $fromStart = null;
        }

        try {
            if ($to !== '') {
                $toEnd = Carbon::parse($to)->endOfDay();
            }
        } catch (\Throwable) {
            $toEnd = null;
        }

        $this->applyDeviceLogDateRangeFilter($query, $fromStart, $toEnd);

        return $query;
    }

    private function applyDeviceLogDayFilter($query, string $day): void
    {
        try {
            $start = Carbon::parse($day)->startOfDay();
            $end = Carbon::parse($day)->endOfDay();
        } catch (\Throwable) {
            return;
        }

        $this->applyDeviceLogDateRangeFilter($query, $start, $end);
    }

    private function applyDeviceLogDateRangeFilter($query, ?Carbon $fromStart, ?Carbon $toEnd): void
    {
        if ($fromStart) {
            $query->where(function ($builder) use ($fromStart) {
                $builder->where('occurred_at', '>=', $fromStart)
                    ->orWhere(function ($fallback) use ($fromStart) {
                        $fallback->whereNull('occurred_at')
                            ->where('created_at', '>=', $fromStart);
                    });
            });
        }

        if ($toEnd) {
            $query->where(function ($builder) use ($toEnd) {
                $builder->where('occurred_at', '<=', $toEnd)
                    ->orWhere(function ($fallback) use ($toEnd) {
                        $fallback->whereNull('occurred_at')
                            ->where('created_at', '<=', $toEnd);
                    });
            });
        }
    }

    private function applyDeviceLogSinceFilter($query, Carbon $since)
    {
        return $query->where(function ($builder) use ($since) {
            $builder->where('occurred_at', '>=', $since)
                ->orWhere(function ($fallback) use ($since) {
                    $fallback->whereNull('occurred_at')
                        ->where('created_at', '>=', $since);
                });
        });
    }

    /**
     * @return array{latest_version:?string,versions:array<int,string>,checked_at:?string,source_url:string}
     */
    private function fetchNpShopHomebrewReleaseVersions(): array
    {
        $sourceUrl = 'https://github.com/NPShop/NPShopSwitch/releases/latest';

        return Cache::remember('admin:npshop-homebrew:github-releases', now()->addMinutes(15), function () use ($sourceUrl) {
            $summary = [
                'latest_version' => null,
                'versions' => [],
                'checked_at' => now()->toDateTimeString(),
                'source_url' => $sourceUrl,
            ];

            try {
                $response = \Illuminate\Support\Facades\Http::withHeaders([
                    'Accept' => 'application/vnd.github+json',
                    'User-Agent' => 'NPShop Admin',
                ])->timeout(10)->get('https://api.github.com/repos/NPShop/NPShopSwitch/releases', [
                    'per_page' => 12,
                ]);

                if (!$response->successful()) {
                    return $summary;
                }

                $versions = collect($response->json())
                    ->map(function ($release) {
                        $tag = trim((string) ($release['tag_name'] ?? ''));
                        $name = trim((string) ($release['name'] ?? ''));
                        $candidate = ltrim($tag !== '' ? $tag : $name, "vV \t\n\r\0\x0B");

                        return preg_match('/^\d+\.\d+\.\d+$/', $candidate) === 1 ? $candidate : null;
                    })
                    ->filter()
                    ->unique()
                    ->sort(fn ($left, $right) => version_compare($right, $left))
                    ->values()
                    ->all();

                $summary['versions'] = $versions;
                $summary['latest_version'] = $versions[0] ?? null;

                return $summary;
            } catch (\Throwable $e) {
                Log::warning('Nao foi possivel consultar releases do NPShopHomebrew no GitHub.', [
                    'error' => $e->getMessage(),
                ]);

                return $summary;
            }
        });
    }

    public function deviceErrorShow($id)
    {
        $deviceError = DeviceError::with('user')->findOrFail($id);
        return view('admin.device-errors.show', compact('deviceError'));
    }
}
