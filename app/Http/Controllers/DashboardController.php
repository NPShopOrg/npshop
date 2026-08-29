<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\GameDlc;
use App\Models\GameFolder;
use App\Models\GameUpdate;
use App\Models\SupportTicket;
use App\Models\Post;
use App\Models\Save;
use App\Models\TinfoilUser;
use App\Models\User;
use App\Models\Utility;
use App\Models\Donation;
use App\Models\DeviceCode;
use App\Models\ConsoleState;
use App\Models\MarketplaceOffer;
use App\Services\Storage\B2StorageProvider;
use App\Services\GamerProgressService;
use App\Services\DonationTransparencyService;
use App\Services\TinfoilDrmService;
use App\Support\AdminGovernance;
use App\Support\StorageProviderCatalog;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        GamerProgressService $gamerProgressService,
        DonationTransparencyService $donationTransparencyService
    )
    {
        if ($this->looksLikeTinfoilRequest($request) || $this->isAuthenticatedTinfoilClient($request)) {
            return $this->tinfoilIndex($request);
        }

        // Lógica para navegadores
        if (\Auth::check()) {
            $user = \Auth::user();
            $user->load([
                'badges' => fn($q) => $q->where('is_active', true)->orderByDesc('priority'),
                'primaryBadge',
            ]);
            $isPremiumDonor = $user->hasReachedAnnualSupport();
            $canUseSysmoduleQueue = $user->hasReachedAnnualSupport();
            $sysmoduleQueueDevices = $canUseSysmoduleQueue
                ? DeviceCode::query()
                    ->where('user_id', (int) $user->id)
                    ->whereNull('deleted_at')
                    ->whereIn('status', ['approved', 'active', 'enabled', 'ok'])
                    ->orderByDesc('updated_at')
                    ->get(['device_id', 'console_name', 'switch_model'])
                : collect();

            $hasGameConsoleColumn = Schema::hasColumn('games', 'console');

            $baseQuery = Game::query()
                ->where(function ($visibility) use ($user) {
                    $visibility->where('games.user_id', $user->id)
                        ->orWhereExists(function ($linked) use ($user) {
                            $linked->select(DB::raw(1))
                                ->from('user_titles')
                                ->whereColumn('user_titles.titleid', 'games.titleid')
                                ->where('user_titles.user_id', $user->id);
                        });
                });

            if ($hasGameConsoleColumn) {
                $baseQuery->where('games.console', 'Switch');
            }

            $jogosCount = (clone $baseQuery)->count();
            $update = GameUpdate::whereIn('base_title_id', (clone $baseQuery)->select('titleid'))->count();
            $dlc = GameDlc::whereIn('base_title_id', (clone $baseQuery)->select('titleid'))->count();
            // Compartilhamento pessoal foi descontinuado; mantido em 0 para a gamificação.
            $sharedCount = 0;

            $saves = Save::where('user_id', $user->id)->distinct('title_id')->count('title_id');
            $gamefolders = GameFolder::where('user_id', $user->id)->get();

            // Soma de tamanhos via SQL Sum para performance extrema
            $totalSizeBase    = (clone $baseQuery)->sum('fileSize');
            $totalSizeUpdates = GameUpdate::whereIn('base_title_id', (clone $baseQuery)->select('titleid'))->sum('fileSize');
            $totalSizeDlcs    = GameDlc::whereIn('base_title_id', (clone $baseQuery)->select('titleid'))->sum('fileSize');
            $totalSize        = (float)$totalSizeBase + (float)$totalSizeUpdates + (float)$totalSizeDlcs;

            $consoleCount = $user->consoles()->count();

            // Atividade recente (Leva apenas 6)
            $recentGames = (clone $baseQuery)->orderByDesc('created_at')->take(6)->get();
            $jogos = $recentGames;
            $popularGames = collect();
            $recentCatalogGames = collect();

            try {
                $baseTitles = DB::table('games as gb')
                    ->selectRaw('UPPER(TRIM(gb.titleid)) as normalized_titleid, MAX(gb.id) as representative_game_id, COUNT(*) as library_count')
                    ->whereNotNull('gb.titleid')
                    ->when($hasGameConsoleColumn, fn ($query) => $query->where('gb.console', 'Switch'))
                    ->groupBy(DB::raw('UPPER(TRIM(gb.titleid))'));

                $saveStats = Schema::hasTable('saves')
                    ? DB::table('saves as sv')
                        ->selectRaw('UPPER(TRIM(sv.title_id)) as normalized_titleid, COUNT(*) as saves_count')
                        ->groupBy(DB::raw('UPPER(TRIM(sv.title_id))'))
                    : DB::query()->selectRaw("'' as normalized_titleid, 0 as saves_count")->whereRaw('1=0');

                $shareStats = Schema::hasTable('game_shares')
                    ? DB::table('game_shares as gs')
                        ->join('games as gsh', 'gsh.id', '=', 'gs.game_id')
                        ->where('gs.is_active', true)
                        ->when($hasGameConsoleColumn, fn ($query) => $query->where('gsh.console', 'Switch'))
                        ->selectRaw('UPPER(TRIM(gsh.titleid)) as normalized_titleid, COUNT(*) as shares_count')
                        ->groupBy(DB::raw('UPPER(TRIM(gsh.titleid))'))
                    : DB::query()->selectRaw("'' as normalized_titleid, 0 as shares_count")->whereRaw('1=0');

                $downloadStats = DB::table('download_grants as dg')
                    ->selectRaw('UPPER(TRIM(dg.file_id)) as normalized_titleid, COUNT(*) as downloads_count')
                    ->whereIn('dg.status', ['active', 'completed'])
                    ->groupBy(DB::raw('UPPER(TRIM(dg.file_id))'));


                $popularGames = DB::table('games as g')
                    ->joinSub($baseTitles, 'bt', fn ($join) => $join->on('bt.representative_game_id', '=', 'g.id'))
                    ->leftJoinSub($downloadStats, 'dls', fn ($join) => $join->on('dls.normalized_titleid', '=', 'bt.normalized_titleid'))
                    ->leftJoinSub($saveStats, 'svs', fn ($join) => $join->on('svs.normalized_titleid', '=', 'bt.normalized_titleid'))
                    ->leftJoinSub($shareStats, 'shs', fn ($join) => $join->on('shs.normalized_titleid', '=', 'bt.normalized_titleid'))
                    ->select('g.*')
                    ->addSelect(DB::raw('COALESCE(bt.library_count, 0) as library_count'))
                    ->addSelect(DB::raw('COALESCE(dls.downloads_count, 0) as downloads_count'))
                    ->addSelect(DB::raw('COALESCE(svs.saves_count, 0) as saves_count'))
                    ->addSelect(DB::raw('COALESCE(shs.shares_count, 0) as shares_count'))
                    ->addSelect(DB::raw('(
                        (COALESCE(dls.downloads_count, 0) * 5) +
                        (COALESCE(svs.saves_count, 0) * 3) +
                        (COALESCE(shs.shares_count, 0) * 2) +
                        COALESCE(bt.library_count, 0)
                    ) as popularity_score'))
                    ->orderByDesc('popularity_score')
                    ->orderByDesc('downloads_count')
                    ->orderByDesc('saves_count')
                    ->orderByDesc('shares_count')
                    ->orderByDesc('library_count')
                    ->orderByDesc('g.created_at')
                    ->limit(6)
                    ->get();
            } catch (\Throwable $e) {
                report($e);
                $popularGames = Game::query()->from('games as g')
                    ->select('g.*')
                    ->whereNotNull('g.titleid')
                    ->when($hasGameConsoleColumn, fn ($query) => $query->where('g.console', 'Switch'))
                    ->orderByRaw('UPPER(TRIM(g.titleid))')
                    ->orderByDesc('g.created_at')
                    ->orderByDesc('updated_at')
                    ->limit(6)
                    ->get()
                    ->unique(fn ($game) => strtoupper(trim((string) ($game->titleid ?? ''))))
                    ->take(6)
                    ->values();
            }

            try {
                if (Schema::hasTable('games_catalog')) {
                    $catalogRepresentatives = DB::table('games as gcg')
                        ->selectRaw('UPPER(TRIM(gcg.titleid)) as normalized_titleid, MAX(gcg.id) as representative_game_id')
                        ->whereNotNull('gcg.titleid')
                        ->when($hasGameConsoleColumn, fn ($query) => $query->where('gcg.console', 'Switch'))
                        ->groupBy(DB::raw('UPPER(TRIM(gcg.titleid))'));

                    $recentCatalogGames = DB::table('games_catalog as gc')
                        ->joinSub($catalogRepresentatives, 'cr', fn ($join) => $join->on('cr.normalized_titleid', '=', DB::raw('UPPER(TRIM(gc.titleid))')))
                        ->join('games as g', 'g.id', '=', 'cr.representative_game_id')
                        ->select('g.*')
                        ->addSelect(DB::raw('COALESCE(gc.first_seen_at, gc.created_at) as catalog_added_at'))
                        ->orderByRaw('COALESCE(gc.first_seen_at, gc.created_at) DESC')
                        ->limit(6)
                        ->get();
                }
            } catch (\Throwable $e) {
                report($e);
                $recentCatalogGames = collect();
            }

            $recentSaves = Save::where('user_id', $user->id)
                ->orderByDesc('updated_at')
                ->take(6)
                ->get(['id', 'title_id', 'game_name', 'slot_name', 'size_bytes', 'device_id', 'updated_at', 'created_at']);

            $recentConsoles = DeviceCode::where('user_id', $user->id)
                ->whereNull('deleted_at')
                ->orderByDesc('updated_at')
                ->take(3)
                ->get([
                    'id',
                    'device_id',
                    'serial',
                    'status',
                    'console_name',
                    'switch_model',
                    'joycon_left_color',
                    'joycon_right_color',
                    'is_switch_lite',
                    'is_switch_oled',
                    'updated_at',
                    'created_at',
                ]);

            $recentConsoleStates = ConsoleState::query()
                ->whereIn('device_id', $recentConsoles->pluck('device_id')->filter()->all())
                ->get([
                    'device_id',
                    'firmware_version',
                    'installed_games',
                    'installed_saves',
                    'accounts',
                    'storage_stats',
                    'software_versions',
                    'system_metadata',
                    'last_seen_at',
                    'report_at',
                ])
                ->keyBy('device_id');

            $iconDefaults = [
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

            $colorProfiles = [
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

            $recentConsoles = $recentConsoles->map(function ($console) use ($recentConsoleStates, $iconDefaults, $colorProfiles) {
                $state = $recentConsoleStates->get((string) $console->device_id);
                $meta = is_array($state?->system_metadata) ? $state->system_metadata : [];
                $versions = is_array($state?->software_versions) ? $state->software_versions : [];
                $storageStats = is_array($state?->storage_stats) ? $state->storage_stats : [];
                $accounts = is_array($state?->accounts) ? $state->accounts : [];
                $installedSaves = is_array($state?->installed_saves) ? $state->installed_saves : [];
                $installedGames = is_array($state?->installed_games) ? $state->installed_games : [];
                $consoleName = trim((string) ($meta['console_name'] ?? $console->console_name ?? ''));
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

                $accountsCount = (int) ($meta['accounts_count'] ?? count($accounts));
                $savesCount = (int) ($meta['installed_saves_count'] ?? count($installedSaves));
                $gamesCount = (int) ($meta['installed_games_count'] ?? count($installedGames));
                $versionApp = trim((string) ($versions['app'] ?? ($meta['versions']['app'] ?? '')));
                $versionHos = trim((string) ($versions['hos'] ?? ($meta['versions']['hos'] ?? ($meta['hos_version'] ?? ''))));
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
                $console->telemetry_platform = trim((string) ($meta['platform'] ?? ''));
                $console->telemetry_region = trim((string) ($meta['region'] ?? ''));
                $console->telemetry_mode = trim((string) ($meta['mode'] ?? ''));
                $console->telemetry_cfw = trim((string) ($meta['cfw'] ?? ''));
                $console->telemetry_cfw_version = trim((string) ($meta['cfw_version'] ?? ''));
                $console->telemetry_model = trim((string) ($meta['model'] ?? ''));
                $console->telemetry_battery_percent = trim((string) ($meta['battery_percent'] ?? ''));
                $console->telemetry_docked = $meta['is_docked'] ?? null;
                $console->telemetry_account_name = trim((string) ($meta['account_display_name'] ?? ''));
                $console->telemetry_report_at = $state?->report_at;

                return $console;
            })->values();

            $feedItems = collect()
                ->concat($recentGames->map(function ($game) {
                    return [
                        'type' => 'game',
                        'icon' => 'package',
                        'color' => 'primary',
                        'title' => $game->title ?: $game->filename,
                        'subtitle' => __('Jogo adicionado na biblioteca'),
                        'meta' => $game->fileSize,
                        'happened_at' => $game->created_at,
                        'route' => route('game.index'),
                    ];
                }))
                ->concat($recentSaves->map(function ($save) {
                    $title = trim((string) ($save->game_name ?: $save->title_id));

                    return [
                        'type' => 'save',
                        'icon' => 'save',
                        'color' => 'success',
                        'title' => $title !== '' ? $title : __('Save sem nome'),
                        'subtitle' => $save->slot_name ? __('Slot: :slot', ['slot' => $save->slot_name]) : __('Save sincronizado'),
                        'meta' => $save->size_bytes,
                        'happened_at' => $save->updated_at ?: $save->created_at,
                        'route' => route('save.index'),
                    ];
                }))
                ->concat($recentConsoles->map(function ($console) {
                    $deviceLabel = $console->serial ?: $console->device_id;

                    return [
                        'type' => 'console',
                        'icon' => 'monitor',
                        'color' => 'warning',
                        'title' => __('Console :id', ['id' => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::limit((string) $deviceLabel, 16, '...'))]),
                        'subtitle' => __('Status: :status', ['status' => ucfirst((string) $console->status)]),
                        'meta' => null,
                        'happened_at' => $console->updated_at ?: $console->created_at,
                        'route' => route('devices.index'),
                    ];
                }))
                ->sortByDesc(fn ($item) => $item['happened_at'])
                ->take(12)
                ->values();

            // Donation transparency (single source of truth used in public/internal views)
            $donationSnapshot = $donationTransparencyService->monthlySnapshot();
            $goal = (float) ($donationSnapshot['target_display'] ?? 0);
            $donationTotal = (float) ($donationSnapshot['raised'] ?? 0);
            $supportersCount = (int) ($donationSnapshot['supporters'] ?? 0);
            $donationPercent = (float) ($donationSnapshot['progress_percent'] ?? 0);
            $donationCarryoverIn = (float) ($donationSnapshot['carryover_in'] ?? 0);
            $donationCarryoverNote = (string) ($donationSnapshot['carryover_note'] ?? '');
            $donationBaseGoal = (float) ($donationSnapshot['base_goal'] ?? $goal);
            $donationCostBreakdown = $donationTransparencyService->costBreakdown();
            $donationCosts = (array) ($donationCostBreakdown['components'] ?? []);
            $donationCostTotal = (float) ($donationCostBreakdown['total'] ?? $donationBaseGoal);
            $isSupporter = \App\Models\Donation::where('user_id', $user->id)
                ->where('status', 'approved')
                ->whereBetween('paid_at', [now()->subMonths(12), now()])
                ->exists();
            $shouldShowAds = (bool) config('services.adsense.enabled', false) && !$isSupporter;
            $announcementPosts = collect();
            try {
                if (Schema::hasTable('posts')) {
                    $announcementPosts = Post::query()
                        ->with('user:id,name')
                        ->where('is_announcement', true)
                        ->where(function ($q) use ($user) {
                            $q->where('is_public', true)
                                ->orWhere('user_id', $user->id);
                        })
                        ->latest('created_at')
                        ->limit(6)
                        ->get(['id', 'user_id', 'title', 'body', 'created_at']);
                }
            } catch (\Throwable $e) {
                report($e);
                $announcementPosts = collect();
            }

            $earnedBadges = collect($user->badges ?? [])->take(8)->values();
            $earnedBadgesCount = collect($user->badges ?? [])->count();
            $gamerProgress = $gamerProgressService->build([
                'games' => (int) $jogosCount,
                'saves' => (int) $saves,
                'shared' => (int) $sharedCount,
                'consoles' => (int) $consoleCount,
                'badges' => (int) $earnedBadgesCount,
            ]);

            $featuredOffers = MarketplaceOffer::query()
                ->where('is_active', true)
                ->where(function ($query) {
                    $query->whereIn('provider', ['mercadolivre', 'amazon', 'rakuten'])
                        ->orWhere('meta->source', 'official_marketplace_api')
                        ->orWhere('meta->source', 'rakuten_api')
                        ->orWhere('meta->source', 'automated_search');
                })
                ->orderByRaw('CASE WHEN price_amount IS NOT NULL THEN 0 ELSE 1 END')
                ->orderByDesc('updated_at')
                ->limit(6)
                ->get();

            $canOperateSupportTickets = AdminGovernance::canAccessDomain($user, 'support');
            $supportTicketSummary = [
                'pending_support' => 0,
                'pending_user' => 0,
                'urgent_pending_support' => 0,
            ];

            if ($canOperateSupportTickets && Schema::hasTable('support_tickets')) {
                $supportTicketSummary['pending_support'] = SupportTicket::query()
                    ->realTickets()
                    ->where('status', SupportTicket::STATUS_PENDING_SUPPORT)
                    ->count();
                $supportTicketSummary['pending_user'] = SupportTicket::query()
                    ->realTickets()
                    ->where('status', SupportTicket::STATUS_PENDING_USER)
                    ->count();
                $supportTicketSummary['urgent_pending_support'] = SupportTicket::query()
                    ->realTickets()
                    ->where('status', SupportTicket::STATUS_PENDING_SUPPORT)
                    ->where('priority', SupportTicket::PRIORITY_URGENT)
                    ->count();
            }

            $socialFeed = app(\App\Services\Social\SocialActivityService::class)->feedFor($user, 25);

            // Destaques (spotlight eShop) — jogos do catálogo COM key art (banner).
            $featured = \App\Models\Game::query()
                ->where('games.status', 'active')
                ->where('games.is_active', 1)
                ->where('games.storage_provider', 'b2')
                ->where('games.console', 'Switch')
                ->whereNotNull('games.banner')->where('games.banner', '!=', '')
                // game_shares não é mais requisito de visibilidade (backbone deprecado).
                ->inRandomOrder()->limit(6)->get()
                ->unique(fn ($g) => strtoupper(trim((string) $g->titleid)))
                ->take(5)->values();

            return view('home', compact(
                'featured',
                'jogos',
                'jogosCount',
                'update',
                'dlc',
                'sharedCount',
                'gamefolders',
                'saves',
                'totalSize',
                'consoleCount',
                'consoleCount',
                'recentGames',
                'popularGames',
                'recentCatalogGames',
                'recentSaves',
                'recentConsoles',
                'feedItems',
                'socialFeed',
                'donationTotal',
                'donationPercent',
                'supportersCount',
                'goal',
                'donationCarryoverIn',
                'donationCarryoverNote',
                'donationBaseGoal',
                'donationCosts',
                'donationCostTotal',
                'isSupporter',
                'shouldShowAds',
                'announcementPosts',
                'earnedBadges',
                'earnedBadgesCount',
                'gamerProgress',
                'featuredOffers',
                'isPremiumDonor',
                'canUseSysmoduleQueue',
                'sysmoduleQueueDevices',
                'canOperateSupportTickets',
                'supportTicketSummary'
            ));
        } else {
            $jogos = Game::all();
            return view('layouts.landing', compact('jogos'));
        }
    }

    public function tinfoilIndex(Request $request)
    {
        // [modelo torrent] Entrega Tinfoil desativada: responde um indice VAZIO e
        // valido em vez de erro, para o cliente mostrar a mensagem em vez de uma
        // falha de conexao. Nao mexe no middleware tinfoil.auth, que tambem guarda
        // a home e os endpoints de download do app.
        if (!config('features.tinfoil_delivery_enabled')) {
            return app(TinfoilDrmService::class)->responseFromPayload([
                'files' => [],
                'directories' => [],
                'success' => 'O catalogo do NPShop nao e mais servido por Tinfoil. Use o app NPShop no console.',
            ], 'index.tfl');
        }

        $looksLikeTinfoil = $this->looksLikeTinfoilRequest($request);
        $authenticatedTinfoilClient = $this->isAuthenticatedTinfoilClient($request);
        if (!$looksLikeTinfoil && !$authenticatedTinfoilClient) {
            Log::warning('[TINFOIL FLOW] index_blocked', [
                'reason' => 'invalid_tinfoil_request',
                'path' => $request->path(),
                'ip' => $request->ip(),
                'user_agent' => (string) $request->userAgent(),
            ]);
            return response()->json(['error' => 'invalid_tinfoil_request'], 403);
        }

        $tu = TinfoilUser::query()
            ->where('id', (int) optional($request->attributes->get('tinfoil_access'))->id)
            ->where('active', true)
            ->first();

        if (!$tu) {
            Log::warning('[TINFOIL FLOW] index_blocked', [
                'reason' => 'tinfoil_access_not_found',
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);
            return response()->json(['error' => 'Not found'], 404);
        }

        $tinfoilOwner = User::find($tu->user_id);
        if (!$tinfoilOwner || !$tinfoilOwner->hasReachedAnnualSupport()) {
            Log::warning('[TINFOIL FLOW] index_blocked', [
                'reason' => 'premium_required',
                'tinfoil_user_id' => (int) $tu->id,
                'owner_user_id' => (int) $tu->user_id,
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);
            return response()->json(['error' => 'premium_required'], 403);
        }

        $ownerUser = Auth::user();
        if (!$ownerUser) {
            Log::warning('[TINFOIL FLOW] index_blocked', [
                'reason' => 'owner_not_found',
                'tinfoil_user_id' => (int) $tu->id,
                'owner_user_id' => (int) $tu->user_id,
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);
            return response()->json(['error' => 'owner_not_found'], 404);
        }

        if (!$ownerUser->hasReachedAnnualSupport()) {
            Log::warning('[TINFOIL FLOW] index_blocked', [
                'reason' => 'premium_required_authenticated_owner',
                'tinfoil_user_id' => (int) $tu->id,
                'owner_user_id' => (int) $ownerUser->id,
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);
            return response()->json(['error' => 'premium_required'], 403);
        }

        // ------------------------------------------------------------
        // 4) Carrega EXCLUSIVAMENTE biblioteca premium
        // ------------------------------------------------------------
        $games = Game::query()
            ->where(function ($premium) {
                // Biblioteca premium = jogos em storage premium visíveis. game_shares
                // deixou de ser requisito (jogos via pipeline/contrib não criam share).
                $premium->whereIn('storage_provider', StorageProviderCatalog::premium());
            })
            ->whereNotNull('filename')
            ->whereNotNull('fileSize')
            ->where('status', 'active')
            
            ->with(['updates', 'dlcs', 'gameData'])
            ->orderBy('id', 'ASC') // ordem estável / recorrente
            ->when(Schema::hasColumn('games', 'console'), fn ($query) => $query->where('console', 'Switch'))
            ->get();

        $files = [];
        $titledb = [];

        foreach ($games as $g) {
            $baseTitleId = strtoupper((string) $g->titleid);
            $baseFilename = $this->normalizeTinfoilFilename(
                rawFilename: (string) $g->filename,
                titleId: $baseTitleId,
                fallbackLabel: (string) ($g->title ?: "game_{$g->id}")
            );

            // Base Game
            $baseDirectUrl = $this->resolveTinfoilDirectBunnyUrl(
                $ownerUser,
                (string) $g->url,
                route('download.game', ['id' => $g->id])
            );
            $files[] = [
                'url'  => $this->withTinfoilFilename($baseDirectUrl, $baseFilename),
                'size' => (int) $g->fileSize,
            ];

            if ($baseTitleId !== '') {
                $titledb[$baseTitleId] = array_filter([
                    'id' => $baseTitleId,
                    'name' => (string) ($g->title ?: $g->filename ?: $baseTitleId),
                    'size' => (int) $g->fileSize,
                    'description' => (string) ($g->gameData?->description ?: ''),
                ], fn($value) => !($value === '' || $value === null));
            }

            // Updates
            foreach ($g->updates as $u) {
                $updateTitleId = strtoupper((string) ($u->program_id ?: $g->titleid));
                $updateFilename = $this->normalizeTinfoilFilename(
                    rawFilename: (string) $u->filename,
                    titleId: $updateTitleId,
                    fallbackLabel: (string) (($g->title ?: "update_{$u->id}") . ' Update')
                );

                $files[] = [
                    'url'  => $this->withTinfoilFilename(
                        $this->resolveTinfoilDirectBunnyUrl(
                            $ownerUser,
                            (string) $u->url,
                            route('download.update', ['id' => $u->id])
                        ),
                        $updateFilename
                    ),
                    'size' => (int) $u->fileSize,
                ];
            }

            // DLCs
            foreach ($g->dlcs as $d) {
                $dlcTitleId = strtoupper((string) ($d->program_id ?: $g->titleid));
                $dlcFilename = $this->normalizeTinfoilFilename(
                    rawFilename: (string) $d->filename,
                    titleId: $dlcTitleId,
                    fallbackLabel: (string) (($g->title ?: "dlc_{$d->id}") . ' DLC')
                );

                $files[] = [
                    'url'  => $this->withTinfoilFilename(
                        $this->resolveTinfoilDirectBunnyUrl(
                            $ownerUser,
                            (string) $d->url,
                            route('download.dlc', ['id' => $d->id])
                        ),
                        $dlcFilename
                    ),
                    'size' => (int) $d->fileSize,
                ];
            }
        }

        $payload = [
            'files'       => $files,
            'directories' => [],
            'titledb'     => (object) $titledb,
            'success'     => 'Bem vindo à NPShop',
        ];

        Log::info('[TINFOIL FLOW] index_ok', [
            'tinfoil_user_id' => (int) $tu->id,
            'owner_user_id' => (int) $ownerUser->id,
            'files_count' => count($files),
            'titledb_count' => count($titledb),
            'path' => $request->path(),
            'ip' => $request->ip(),
        ]);

        return app(TinfoilDrmService::class)->responseFromPayload($payload, 'index.tfl');
    }

    private function looksLikeTinfoilRequest(Request $request): bool
    {
        $headersIn = [
            'uid' => $request->header('UID'),
            'uauth' => $request->header('UAUTH'),
            'hauth' => $request->header('HAUTH'),
            'version' => $request->header('Version'),
            'revision' => $request->header('Revision'),
            'stream' => $request->header('Stream'),
        ];

        $isHex = fn($s, $min = 1) => is_string($s) && preg_match('/^[A-Fa-f0-9]{' . $min . ',}$/', $s);

        return !empty($headersIn['uid'])
            && !empty($headersIn['uauth'])
            && $isHex($headersIn['uauth'], 16)
            && (empty($headersIn['hauth']) || $isHex($headersIn['hauth'], 16))
            && (empty($headersIn['version']) || is_numeric($headersIn['version']))
            && (empty($headersIn['revision']) || is_numeric($headersIn['revision']))
            && (empty($headersIn['stream']) || $headersIn['stream'] === '1');
    }

    private function isAuthenticatedTinfoilClient(Request $request): bool
    {
        $access = $request->attributes->get('tinfoil_access');
        return $access instanceof TinfoilUser;
    }

    private function withTinfoilFilename(string $url, string $filename): string
    {
        $filename = trim($filename);
        if ($filename === '') {
            return $url;
        }

        return $url . '#' . $filename;
    }

    private function resolveTinfoilDirectBunnyUrl(User $ownerUser, string $fileId, string $fallbackUrl): string
    {
        $fileId = trim($fileId);
        if ($fileId === '') {
            return $fallbackUrl;
        }

        try {
            $direct = app(B2StorageProvider::class)->generateCdnUrl($fileId)
                ?: app(B2StorageProvider::class)->temporaryOriginUrl($fileId);
            if (is_string($direct) && trim($direct) !== '') {
                return $direct;
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $fallbackUrl;
    }

    private function normalizeTinfoilFilename(string $rawFilename, string $titleId, string $fallbackLabel): string
    {
        $titleId = strtoupper(trim($titleId));
        $filename = trim($rawFilename);

        if ($filename === '') {
            $label = trim($fallbackLabel) !== '' ? $fallbackLabel : 'file';
            $filename = $label . '.nsp';
        }

        $filename = str_replace(['\\', '/'], '_', $filename);
        $filename = preg_replace('/[\r\n\t]/', ' ', $filename) ?? $filename;
        $filename = str_replace('#', '_', $filename);
        $filename = Str::ascii($filename);
        $filename = preg_replace('/[^A-Za-z0-9\.\-\_\(\)\[\] ]/', '_', $filename) ?? $filename;
        $filename = preg_replace('/\s+/', ' ', $filename) ?? $filename;
        $filename = trim($filename);

        if ($titleId !== '' && preg_match('/^[A-F0-9]{16}$/', $titleId) && !preg_match('/\[' . preg_quote($titleId, '/') . '\]/i', $filename)) {
            $dotPos = strrpos($filename, '.');
            if ($dotPos !== false) {
                $name = substr($filename, 0, $dotPos);
                $ext = substr($filename, $dotPos);
                $filename = $name . ' [' . $titleId . ']' . $ext;
            } else {
                $filename .= ' [' . $titleId . '].nsp';
            }
        }

        return $filename;
    }

    private function resolveDashboardConsoleModel(DeviceCode $console): string
    {
        if ((bool) $console->is_switch_lite || strcasecmp((string) ($console->switch_model ?? ''), 'Lite') === 0) {
            return 'Lite';
        }

        if ((bool) $console->is_switch_oled || strcasecmp((string) ($console->switch_model ?? ''), 'OLED') === 0) {
            return 'OLED';
        }

        return 'Nintendo Switch';
    }

    private function buildDashboardConsoleImage(DeviceCode $console): string
    {
        $defaults = [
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

        $profiles = [
            'Gray' => ['main' => '7c818e', 'sub' => '2a2e36'],
            'Neon Blue' => ['main' => '0ab9e6', 'sub' => '001e1e'],
            'Neon Red' => ['main' => 'ff3c28', 'sub' => '1e0a0a'],
            'Neon Yellow' => ['main' => 'f5e31b', 'sub' => '302a00'],
            'Neon Pink' => ['main' => 'ff3278', 'sub' => '28001e'],
            'Neon Green' => ['main' => '1edc00', 'sub' => '002800'],
            'White' => ['main' => 'f5f5f5', 'sub' => 'b8bec8'],
            'Pastel Purple' => ['main' => 'c8b6ff', 'sub' => '3b3454'],
            'Pastel Green' => ['main' => 'b8f2d6', 'sub' => '25453a'],
            'Splatoon Green' => ['main' => '1edc00', 'sub' => '002800'],
            'Splatoon Pink' => ['main' => 'ff3278', 'sub' => '28001e'],
            'Lite Coral' => ['main' => 'ff7a7a', 'sub' => '7a2f2f'],
            'Lite Turquoise' => ['main' => '39d0c8', 'sub' => '124f4b'],
            'Lite Yellow' => ['main' => 'ffd447', 'sub' => '4b3608'],
            'Lite Blue' => ['main' => '4b76ff', 'sub' => '111d4d'],
        ];

        $isLite = (bool) $console->is_switch_lite || strcasecmp((string) ($console->switch_model ?? ''), 'Lite') === 0;
        $isOled = (bool) $console->is_switch_oled || strcasecmp((string) ($console->switch_model ?? ''), 'OLED') === 0;
        $leftKey = trim((string) ($console->joycon_left_color ?? '')) ?: 'Neon Blue';
        $rightKey = trim((string) ($console->joycon_right_color ?? '')) ?: 'Neon Red';

        if ($isLite) {
            $leftKey = $profiles[$leftKey] ?? null ? $leftKey : 'Gray';
            $rightKey = $leftKey;
        }

        $left = $profiles[$leftKey] ?? $profiles['Neon Blue'];
        $right = $profiles[$rightKey] ?? $profiles['Neon Red'];

        $params = $defaults;
        $params['pc'] = $isLite ? 'HDH' : ($isOled ? 'HEG' : 'HAC');
        $params['lcMain'] = $left['main'];
        $params['lcSub'] = $left['sub'];
        $params['rcMain'] = $right['main'];
        $params['rcSub'] = $right['sub'];

        if ($isLite) {
            $params['hmsMain'] = $left['main'];
            $params['hmsSub'] = $left['sub'];
        }

        return 'https://wb.lp1.chameleon.srv.nintendo.net/img?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    public function privacy(): \Illuminate\Contracts\View\View
    {
        return view('site.privacy');
    }

    public function terms(): \Illuminate\Contracts\View\View
    {
        return view('site.terms');
    }

    public function howItWorks(): \Illuminate\Contracts\View\View
    {
        return view('site.how-it-works');
    }

    public function security(): \Illuminate\Contracts\View\View
    {
        return view('site.security');
    }

    public function faq(): \Illuminate\Contracts\View\View
    {
        return view('site.faq');
    }

    public function transparency(DonationTransparencyService $donationTransparencyService): \Illuminate\Contracts\View\View
    {
        $statement = $donationTransparencyService->fullHistory();
        $months = collect((array) ($statement['months'] ?? []))
            ->sortByDesc('month_key')
            ->values();

        $selectedMonth = trim((string) request('month', now()->format('Y-m')));
        $selectedRow = $months->firstWhere('month_key', $selectedMonth);
        if (!is_array($selectedRow)) {
            $selectedRow = $months->first();
            $selectedMonth = (string) ($selectedRow['month_key'] ?? now()->format('Y-m'));
        }

        $monthStart = Carbon::createFromFormat('Y-m', $selectedMonth)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $donations = Donation::query()
            ->where('status', 'approved')
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$monthStart, $monthEnd])
            ->orderBy('paid_at')
            ->get(['id', 'amount', 'currency', 'paid_at']);

        $openingBalanceDisplay = -1 * (float) (($selectedRow['carryover_in'] ?? 0));
        $ledger = [[
            'happened_at' => $monthStart->copy()->setTime(0, 0, 0),
            'description' => 'Saldo inicial do mês',
            'entry_type' => 'opening',
            'credit' => 0.0,
            'debit' => 0.0,
            'balance_after' => $openingBalanceDisplay,
        ]];

        $costEntries = [
            ['label' => 'Custo mensal: Storage', 'amount' => (float) ($selectedRow['storage'] ?? 0), 'minute' => 1],
            ['label' => 'Custo mensal: Egress', 'amount' => (float) ($selectedRow['egress'] ?? 0), 'minute' => 2],
            ['label' => 'Custo mensal: VPS', 'amount' => (float) ($selectedRow['vps'] ?? 0), 'minute' => 3],
            ['label' => 'Custo mensal: Manutenção', 'amount' => (float) ($selectedRow['maintenance'] ?? 0), 'minute' => 4],
            ['label' => 'Custo mensal: Suporte', 'amount' => (float) ($selectedRow['support'] ?? 0), 'minute' => 5],
        ];

        foreach ($costEntries as $entry) {
            if ((float) $entry['amount'] <= 0) {
                continue;
            }
            $ledger[] = [
                'happened_at' => $monthStart->copy()->setTime(0, (int) $entry['minute'], 0),
                'description' => (string) $entry['label'],
                'entry_type' => 'debit',
                'credit' => 0.0,
                'debit' => (float) $entry['amount'],
                'balance_after' => 0.0,
            ];
        }

        foreach ($donations as $donation) {
            $ledger[] = [
                'happened_at' => optional($donation->paid_at)->copy() ?: $monthStart->copy(),
                'description' => 'Doação aprovada',
                'entry_type' => 'credit',
                'credit' => (float) ($donation->amount ?? 0),
                'debit' => 0.0,
                'balance_after' => 0.0,
            ];
        }

        usort($ledger, function (array $left, array $right): int {
            $leftAt = $left['happened_at'] instanceof Carbon ? $left['happened_at']->timestamp : 0;
            $rightAt = $right['happened_at'] instanceof Carbon ? $right['happened_at']->timestamp : 0;

            if ($leftAt === $rightAt) {
                return strcmp((string) ($left['description'] ?? ''), (string) ($right['description'] ?? ''));
            }

            return $leftAt <=> $rightAt;
        });

        $running = $openingBalanceDisplay;
        foreach ($ledger as $idx => $item) {
            if ($idx === 0 && (($item['entry_type'] ?? '') === 'opening')) {
                $ledger[$idx]['balance_after'] = $running;
                continue;
            }

            if (($item['entry_type'] ?? '') === 'credit') {
                $running += (float) ($item['credit'] ?? 0);
            } elseif (($item['entry_type'] ?? '') === 'debit') {
                $running -= (float) ($item['debit'] ?? 0);
            }

            $ledger[$idx]['balance_after'] = $running;
        }

        $entryFilter = trim((string) request('entry', 'all'));
        $allowedFilters = ['all', 'credit', 'debit'];
        if (!in_array($entryFilter, $allowedFilters, true)) {
            $entryFilter = 'all';
        }

        $filteredLedger = collect($ledger)
            ->filter(function (array $row) use ($entryFilter) {
                if ($entryFilter === 'all') {
                    return true;
                }

                return ($row['entry_type'] ?? '') === $entryFilter;
            })
            ->values();

        $perPage = 10;
        $page = max(1, (int) request('page', 1));
        $total = $filteredLedger->count();
        $items = $filteredLedger->slice(($page - 1) * $perPage, $perPage)->values()->all();
        $ledgerPaginator = new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => request()->url(),
            'query' => request()->query(),
        ]);

        $monthSummary = [
            'month_key' => $selectedMonth,
            'month_label' => (string) ($selectedRow['month_label'] ?? $monthStart->format('m/Y')),
            'opening_balance_display' => $openingBalanceDisplay,
            'cost_total' => (float) ($selectedRow['base_goal'] ?? 0),
            'raised_total' => (float) ($selectedRow['raised'] ?? 0),
            'estimated_cost' => (float) ($selectedRow['target_display'] ?? 0),
            'ending_balance_display' => -1 * (float) ($selectedRow['balance_after'] ?? 0),
        ];

        return view('site.transparency', [
            'months' => $months,
            'selectedMonth' => $selectedMonth,
            'entryFilter' => $entryFilter,
            'ledger' => $ledgerPaginator,
            'monthSummary' => $monthSummary,
        ]);
    }

    public function switchHub(): \Illuminate\Contracts\View\View
    {
        return view('site.switch-hub');
    }

    public function switchHistory(): \Illuminate\Contracts\View\View
    {
        return view('site.switch-history');
    }

    public function switchStats(): \Illuminate\Contracts\View\View
    {
        return view('site.switch-stats');
    }

    public function switchSafeLinks(): \Illuminate\Contracts\View\View
    {
        return view('site.switch-safe-links');
    }

    public function tools(): \Illuminate\Contracts\View\View
    {
        return view()->exists('site.tools')
            ? view('site.tools')
            : view('site.switch-hub');
    }

    public function guideNspForNro(): \Illuminate\Contracts\View\View|\Illuminate\Http\RedirectResponse
    {
        return view()->exists('site.guide-nsp-for-nro')
            ? view('site.guide-nsp-for-nro')
            : redirect()->route('tutorials.switch');
    }

    public function guideRetroarchRomSetup(): \Illuminate\Contracts\View\View|\Illuminate\Http\RedirectResponse
    {
        return view()->exists('site.guide-retroarch-rom-setup')
            ? view('site.guide-retroarch-rom-setup')
            : redirect()->route('tutorials.switch.app');
    }

    public function ideas(): \Illuminate\Contracts\View\View
    {
        return view()->exists('site.ideas')
            ? view('site.ideas')
            : view('site.how-it-works');
    }

    public function usePolicy(): \Illuminate\Contracts\View\View
    {
        return view()->exists('site.use-policy')
            ? view('site.use-policy')
            : view('site.terms');
    }

}
