<?php

namespace App\Http\Controllers;

use App\Exceptions\QuotaExceededException;
use App\Models\Cheat;
use App\Models\DeviceCode;
use App\Models\DownloadGrant;
use App\Models\Game;
use App\Models\GameData;
use App\Models\GameDlc;
use App\Models\GamePurchaseLink;
use App\Models\GameUpdate;
use App\Models\Setting;
use App\Models\SysmoduleInstallJob;
use App\Models\User;
use App\Services\BandwidthQuotaService;
use App\Services\ConsoleStateIngestor;
use App\Services\DeviceAuth;
use App\Services\DownloadAuthorizationService;
use App\Services\GameMirrorService;
use App\Services\Storage\B2StorageProvider;
use App\Services\Storage\GoogleDriveProvider;
use App\Services\Storage\OneDriveProvider;
use App\Services\HbModPackService;
use App\Support\AdminGovernance;
use App\Support\HbErrorCatalog;
use App\Support\StorageProviderCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class GameController extends Controller
{
    private const LIBRARY_SORTS = ['relevance', 'title_asc', 'title_desc', 'recent', 'updated_desc', 'release_year_desc', 'size_desc'];
    private const AGE_RATING_OPTIONS = ['', 'L', '10+', '12+', '14+', '16+', '18+'];
    private const PERSONAL_LIBRARY_PROVIDERS = ['google', 'onedrive'];


    public function __construct(
        private DeviceAuth                   $deviceAuth,
        private ConsoleStateIngestor         $consoleStateIngestor,
        private GameMirrorService            $mirrorService,
        private BandwidthQuotaService        $bandwidthQuotaService,
        private DownloadAuthorizationService $downloadAuthorizationService
    )
    {
    }

    public function index(Request $request)
    {
        $ownerUser = auth()->user();
        abort_if(!$ownerUser, 401);
        $isPremiumDonor = $ownerUser->hasReachedAnnualSupport();
        $canUseSysmoduleQueue = $ownerUser->hasReachedAnnualSupport();
        $googleConnected = !empty($ownerUser->google_token);
        $oneDriveConnected = !empty($ownerUser->onedrive_token);
        $sysmoduleQueueDevices = $canUseSysmoduleQueue
            ? DeviceCode::query()
                ->where('user_id', (int)$ownerUser->id)
                ->whereNull('deleted_at')
                ->whereIn('status', ['approved', 'active', 'enabled', 'ok'])
                ->orderByDesc('updated_at')
                ->get(['device_id', 'console_name', 'switch_model'])
            : collect();

        /*
        |--------------------------------------------------------------------------
        | SCHEMA CACHE
        |--------------------------------------------------------------------------
        */
        $hasGameConsoleColumn = cache()->rememberForever(
            'schema_games_has_console',
            fn() => Schema::hasColumn('games', 'console')
        );

        $hasEshopTable = cache()->rememberForever(
            'schema_has_eshop_titles',
            fn() => Schema::hasTable('eshop_titles')
        );

        /*
        |--------------------------------------------------------------------------
        | BASE QUERY
        |--------------------------------------------------------------------------
        */

        // [colecao pessoal] A tela Jogos mostra a COLECAO do usuario: os titulos
        // que ele marcou como "tenho" (user_titles), resolvidos contra o catalogo.
        //
        // Nao filtra mais por games.user_id + provider pessoal: o import de arquivo
        // por Drive/OneDrive saiu (essas contas viraram exclusivas de saves), entao
        // aquela query nao tinha mais como retornar nada.
        //
        // Vinculo por TITLEID, nao por games.id: o catalogo pode trocar a linha de
        // um titulo (re-import, torrent novo) e a colecao tem de sobreviver a isso.
        $q = Game::query()
            ->visible()
            ->whereExists(function ($linked) use ($ownerUser) {
                $linked->select(DB::raw(1))
                    ->from('user_titles')
                    ->whereColumn('user_titles.titleid', 'games.titleid')
                    ->where('user_titles.user_id', $ownerUser->id);
            });

        // Uma linha por titleid: o catalogo pode ter varias (base/regioes) e a
        // colecao deve listar o titulo uma vez so.
        $q->whereIn('games.id', function ($sub) use ($ownerUser) {
            $sub->from('games')
                ->selectRaw('MIN(id)')
                ->where('status', 'active')
                ->where('is_active', 1)
                ->whereNull('deleted_at')
                ->whereIn('titleid', function ($t) use ($ownerUser) {
                    $t->from('user_titles')->select('titleid')->where('user_id', $ownerUser->id);
                })
                ->groupBy('titleid');
        });

        /*
        |--------------------------------------------------------------------------
        | CONSOLE FILTER
        |--------------------------------------------------------------------------
        */

        $console = trim((string)$request->query('console', ''));
        $searchRaw = trim((string)$request->query('q', ''));

        if ($console === '' && $searchRaw === '') {
            if ($hasGameConsoleColumn && $this->userHasSwitchGames($ownerUser->id)) {
                $console = 'Switch';
            }
        }

        if ($console && $hasGameConsoleColumn) {
            $aliases = $this->expandConsoleAliases($console);
            $normalizedAliases = $this->normalizeConsoleAliasTokens($aliases);

            $q->where(function ($consoleScope) use ($aliases, $normalizedAliases) {
                $consoleScope->whereIn(DB::raw('LOWER(TRIM(console))'), $aliases);
                if (!empty($normalizedAliases)) {
                    $consoleScope->orWhereIn($this->normalizedConsoleSqlExpr(), $normalizedAliases);
                }
            });
        }

        /*
        |--------------------------------------------------------------------------
        | SEARCH
        |--------------------------------------------------------------------------
        */

        $defaultSort = $searchRaw !== '' ? 'relevance' : 'title_asc';
        $activeSort = $this->normalizeLibrarySort((string)$request->query('sort', $defaultSort));

        if ($searchRaw) {
            $this->applyAaaSearch($q, $searchRaw);
        }

        /*
        |--------------------------------------------------------------------------
        | LETTER FILTER
        |--------------------------------------------------------------------------
        */

        $letters = array_merge(['#'], range('A', 'Z'));

        $letter = strtoupper(substr((string)$request->query('letter', ''), 0, 1));
        $activeLetter = in_array($letter, $letters) ? $letter : null;

        if ($activeLetter) {

            $base = "LEFT(COALESCE(NULLIF(title,''), filename,''),1)";

            if ($activeLetter === '#') {
                $q->whereRaw("($base = '' OR $base REGEXP '^[^A-Za-z]')");
            } else {
                $q->whereRaw("UPPER($base) = ?", [$activeLetter]);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | GENRE / YEAR (mantém mas reduz custo)
        |--------------------------------------------------------------------------
        */

        $selectedGenres = $this->selectedGenresFromRequest($request);
        $includeMatureCategory = $this->requestIncludesMatureCategory($request);
        $activeGenre = count($selectedGenres) === 1 ? $selectedGenres[0] : '';
        $activeYear = (int)$request->query('year', 0);
        $activeYearRange = $this->normalizeYearRange((string)$request->query('year_range', ''));
        $activeSizeBucket = $this->normalizeSizeBucket((string)$request->query('size_bucket', ''));
        $activeAgeRating = $this->normalizeAgeRatingFilter((string) $request->query('age_rating', ''));
        $activeEshop = strtolower(trim((string)$request->query('eshop', '')));
        if (!in_array($activeEshop, ['br', 'missing', 'priced'], true)) {
            $activeEshop = null;
        }

        if ($activeEshop !== null && $hasEshopTable) {
            if ($activeEshop === 'br') {
                $q->whereExists(function ($eshop) {
                    $eshop->select(DB::raw(1))
                        ->from('eshop_titles')
                        ->whereColumn('eshop_titles.nsuid', 'games.eshop_nsuid')
                        ->whereRaw("UPPER(TRIM(COALESCE(eshop_titles.region, ''))) = 'BR'");
                });
            } elseif ($activeEshop === 'priced') {
                $q->whereExists(function ($eshop) {
                    $eshop->select(DB::raw(1))
                        ->from('eshop_titles')
                        ->whereColumn('eshop_titles.nsuid', 'games.eshop_nsuid')
                        ->whereRaw("UPPER(TRIM(COALESCE(eshop_titles.region, ''))) = 'BR'")
                        ->where(function ($price) {
                            $price->whereNotNull('eshop_titles.price_discount')
                                ->orWhereNotNull('eshop_titles.price_base');
                        });
                });
            } else {
                $q->where(function ($missing) {
                    $missing->whereNull('games.eshop_nsuid')
                        ->orWhereRaw("TRIM(COALESCE(games.eshop_nsuid, '')) = ''")
                        ->orWhereNotExists(function ($eshop) {
                            $eshop->select(DB::raw(1))
                                ->from('eshop_titles')
                                ->whereColumn('eshop_titles.nsuid', 'games.eshop_nsuid')
                                ->whereRaw("UPPER(TRIM(COALESCE(eshop_titles.region, ''))) = 'BR'");
                        });
                });
            }
        }

        $this->applyMatureCategoryFilter($q, $includeMatureCategory);

        $genreFacetQuery = clone $q;
        if ($activeYear > 0) {
            $genreFacetQuery->whereHas('retroMetadata', fn($r) => $r->where('release_year', $activeYear));
        }
        $this->applyYearRangeFilter($genreFacetQuery, $activeYearRange);
        $this->applySizeBucketFilter($genreFacetQuery, $activeSizeBucket);

        $availableGenres = $this->buildGenreFacets($genreFacetQuery, $includeMatureCategory);

        $yearFacetQuery = clone $q;
        $this->applyGenreFilter($yearFacetQuery, $selectedGenres);
        $this->applySizeBucketFilter($yearFacetQuery, $activeSizeBucket);

        $availableYears = $yearFacetQuery
            ->join('retro_game_metadata as rm', 'rm.titleid', '=', 'games.titleid')
            ->selectRaw('rm.release_year as release_year')
            ->whereNotNull('rm.release_year')
            ->where('rm.release_year', '>', 0)
            ->groupBy('rm.release_year')
            ->orderByDesc('rm.release_year')
            ->limit(40)
            ->pluck('release_year');

        $this->applyGenreFilter($q, $selectedGenres);

        if ($activeYear) {
            $q->whereHas('retroMetadata', fn($r) => $r->where('release_year', $activeYear)
            );
        }

        $this->applyYearRangeFilter($q, $activeYearRange);
        $this->applySizeBucketFilter($q, $activeSizeBucket);
        $this->applyAgeRatingFilter($q, $activeAgeRating);

        /*
        |--------------------------------------------------------------------------
        | SHARE STATUS
        |--------------------------------------------------------------------------
        */

        $shareStatus = null;

        /*
        |--------------------------------------------------------------------------
        | SOURCE FILTER
        |--------------------------------------------------------------------------
        */

        // [colecao pessoal] O filtro por FONTE perdeu sentido: a colecao aponta para
        // o catalogo, que hoje tem um provider so. Mantido como null para a view
        // continuar renderizando o chip "todos" sem quebrar.
        $sourceFilter = null;

        if ($activeSort !== 'relevance') {
            $this->applyLibrarySort($q, $activeSort);
        } elseif ($searchRaw === '') {
            $this->applyLibrarySort($q, 'title_asc');
        }

        /*
        |--------------------------------------------------------------------------
        | LOAD RELATIONS
        |--------------------------------------------------------------------------
        */

        $games = $q->with([
            'gameData',
            'retroMetadata',
            'purchaseLinks'
        ])
            ->withCount([
                'brokenReports as open_broken_reports_count' => fn($r) => $r->whereNull('validated_at'),
                'brokenReports as confirmed_broken_reports_count' => fn($r) => $r->where('is_valid', true),
            ])
            ->paginate(24);

        $baseTitleIds = $games->getCollection()
            ->pluck('titleid')
            ->filter(fn($titleId) => trim((string)$titleId) !== '')
            ->map(fn($titleId) => strtoupper(trim((string)$titleId)))
            ->unique()
            ->values();

        // Progresso de save por título (selos nos cards da biblioteca).
        $saveProgressByTitle = collect();
        if ($baseTitleIds->isNotEmpty()) {
            $saveProgressByTitle = \App\Models\Save::query()
                ->where('user_id', $ownerUser->id)
                ->whereIn(DB::raw('UPPER(TRIM(title_id))'), $baseTitleIds->all())
                ->whereNotNull('progress_percent')
                ->selectRaw('UPPER(TRIM(title_id)) as tid, MAX(progress_percent) as progress')
                ->groupBy('tid')
                ->pluck('progress', 'tid');
        }

        $updatesByBaseTitle = collect();
        $dlcsByBaseTitle = collect();

        if ($baseTitleIds->isNotEmpty()) {
            $updatesQuery = GameUpdate::query()
                ->whereIn(DB::raw('UPPER(TRIM(base_title_id))'), $baseTitleIds->all())
                ->orderBy('base_title_id')
                ->orderByDesc('version_int');
            $updatesByBaseTitle = $updatesQuery
                ->get()
                ->groupBy(fn($update) => strtoupper(trim((string)($update->base_title_id ?? ''))));

            $dlcsQuery = GameDlc::query()
                ->whereIn(DB::raw('UPPER(TRIM(base_title_id))'), $baseTitleIds->all())
                ->orderBy('base_title_id')
                ->orderBy('program_id');
            $dlcsByBaseTitle = $dlcsQuery
                ->get()
                ->groupBy(fn($dlc) => strtoupper(trim((string)($dlc->base_title_id ?? ''))));
        }

        /*
        |--------------------------------------------------------------------------
        | DEDUPLICAÇÃO
        |--------------------------------------------------------------------------
        */

        $games->getCollection()->transform(function ($game) use ($updatesByBaseTitle, $dlcsByBaseTitle) {
            $normalizedTitleId = strtoupper(trim((string)($game->titleid ?? '')));

            $game->setRelation(
                'updates',
                $updatesByBaseTitle
                    ->get($normalizedTitleId, collect())
                    ->sortByDesc('version_int')
                    ->unique('version_int')
                    ->values()
            );

            $game->setRelation(
                'dlcs',
                $dlcsByBaseTitle
                    ->get($normalizedTitleId, collect())
                    ->unique('program_id')
                    ->values()
            );

            return $game;

        });

        $this->backfillAgeRatingsFromMetadata($games->getCollection());

        /*
        |--------------------------------------------------------------------------
        | TITLE IDS
        |--------------------------------------------------------------------------
        */

        $titleIds = $games->pluck('titleid')->unique()->values();

        /*
        |--------------------------------------------------------------------------
        | MIRROR META (QUERY MAIS LEVE)
        |--------------------------------------------------------------------------
        */

        $mirrorMetaByTitleId = [];

        if ($titleIds->isNotEmpty()) {

            $rows = DB::table('game_shares')
                ->join('games', 'games.id', '=', 'game_shares.game_id')
                ->whereIn('games.titleid', $titleIds)
                ->where('game_shares.is_active', true)
                ->groupBy('games.titleid')
                ->selectRaw('
                games.titleid,
                COUNT(game_shares.id) as mirrors_count
            ')
                ->get();

            foreach ($rows as $r) {

                $mirrorMetaByTitleId[$r->titleid] = [
                    'mirrors_count' => (int)$r->mirrors_count,
                    'providers' => []
                ];

            }
        }

        /*
        |--------------------------------------------------------------------------
        | CHEATS (SEM eager pesado)
        |--------------------------------------------------------------------------
        */

        $cheatsByTitleId = Cheat::whereIn('titleid', $titleIds)
            ->get()
            ->groupBy('titleid');

        /*
        |--------------------------------------------------------------------------
        | CONSOLE TABS
        |--------------------------------------------------------------------------
        */

        $allConsoles = ['Switch' => 'Switch'];
        $consoleLabels = ['Switch' => 'Switch'];

        if ($hasGameConsoleColumn) {

            $consoles = Game::where('user_id', $ownerUser->id)
                ->where('status', 'active')
                ->distinct()
                ->pluck('console');

            foreach ($consoles as $c) {

                $label = $this->humanConsoleLabel($c);

                $allConsoles[$c] = $c;
                $consoleLabels[$c] = $label;

            }

        }

        /*
        |--------------------------------------------------------------------------
        | VIEW
        |--------------------------------------------------------------------------
        */

        return response()->view('game.index', [
            'games' => $games,
            'saveProgressByTitle' => $saveProgressByTitle,
            'allConsoles' => $allConsoles,
            'consoleLabels' => $consoleLabels,
            'letters' => $letters,
            'activeLetter' => $activeLetter,
            'cheatsByTitleId' => $cheatsByTitleId,
            'mirrorMetaByTitleId' => $mirrorMetaByTitleId,
            'shareStatus' => $shareStatus,
            'sourceFilter' => $sourceFilter,
            'activeGenre' => $activeGenre,
            'activeYear' => $activeYear,
            'selectedGenres' => $selectedGenres,
            'activeYearRange' => $activeYearRange,
            'activeSizeBucket' => $activeSizeBucket,
            'activeAgeRating' => $activeAgeRating,
            'activeEshop' => $activeEshop,
            'includeMatureCategory' => $includeMatureCategory,
            'activeSort' => $activeSort,
            'availableGenres' => $availableGenres,
            'availableYears' => $availableYears,
            'ageRatingOptions' => self::AGE_RATING_OPTIONS,
            'sortOptions' => $this->librarySortOptions(),
            'yearRangeOptions' => $this->yearRangeOptions(),
            'sizeBucketOptions' => $this->sizeBucketOptions(),
            'googleConnected' => $googleConnected,
            'oneDriveConnected' => $oneDriveConnected,
            'isPremiumDonor' => $isPremiumDonor,
            'canUseSysmoduleQueue' => $canUseSysmoduleQueue,
            'sysmoduleQueueDevices' => $sysmoduleQueueDevices,
        ], 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => 'Fri, 01 Jan 1990 00:00:00 GMT',
        ]);
    }

    public function create()
    {
        return redirect()
            ->route('game.index')
            ->with('info', 'A criação manual de jogo foi descontinuada. Use a importação pela tela Jogos.');
    }

    public function store(Request $request)
    {
        return redirect()
            ->route('game.index')
            ->with('error', 'A criação manual de jogo não está disponível nesta versão.');
    }

    public function show(Request $request, $id)
    {
        $game = Game::findOrFail($id);

        return $this->detailPage($request, $game);
    }

    public function edit(Request $request, $id)
    {
        $game = Game::findOrFail($id);

        return $this->detailPage($request, $game);
    }

    public function update(Request $request, $id)
    {
        return redirect()
            ->route('game.index')
            ->with('error', 'A atualização direta de jogo não está disponível nesta versão.');
    }

    public function hbindexdebug(Request $request)
    {
        return $this->hbindex($request);
    }

    public function hbindexCommunity(Request $request)
    {
        $request->attributes->set('hb_library_mode', 'community');
        return $this->hbindex($request);
    }

    public function hbindexPremium(Request $request)
    {
        $request->attributes->set('hb_library_mode', 'premium');
        return $this->hbindex($request);
    }

    public function ticketCommunity(Request $request)
    {
        $request->attributes->set('hb_library_mode', 'community');
        return $this->ticket($request);
    }

    public function ticketPremium(Request $request)
    {
        $request->attributes->set('hb_library_mode', 'premium');
        return $this->ticket($request);
    }

    private function resolveHbLibraryMode(Request $request, User $user): string
    {
        // [modelo torrent] O console SEMPRE ve o catalogo COMPARTILHADO.
        //
        // Duas coisas se resolvem aqui:
        //
        // 1. BUG que isto conserta: o modo padrao era 'personal' e 'community' era
        //    remapeado para 'personal'. Como 'personal' aponta para google/onedrive
        //    e nao ha nenhum jogo nesses providers, TODO usuario sem apoio anual via
        //    a loja VAZIA no console -- inclusive em /premium/games, que caia em
        //    'personal' quando hasReachedAnnualSupport() era falso. So doador via
        //    catalogo, o que contradiz a biblioteca gratuita para todos.
        //
        // 2. A biblioteca PESSOAL (import de Google Drive/OneDrive) volta a existir
        //    no site e nao pode vazar para o console. Cortar aqui, na ORIGEM, e mais
        //    seguro que esconder na apresentacao: o payload nunca chega a montar com
        //    providers pessoais, entao nenhuma tela nova do app consegue furar.
        //
        // $request/$user seguem na assinatura porque os chamadores passam, mas nao
        // ha mais decisao a tomar: o catalogo e o mesmo para todo mundo.
        unset($request, $user);

        return 'community';
    }

    private function providersForLibraryMode(string $libraryMode): array
    {
        return match (strtolower(trim($libraryMode))) {
            'premium' => StorageProviderCatalog::premium(),
            'community' => StorageProviderCatalog::community(),
            default => $this->personalLibraryProviders(),
        };
    }

    private function personalLibraryProviders(): array
    {
        return self::PERSONAL_LIBRARY_PROVIDERS;
    }

    private function isPersonalStorageProvider(?string $provider): bool
    {
        return in_array(
            StorageProviderCatalog::normalize((string) $provider),
            $this->personalLibraryProviders(),
            true
        );
    }

    private function communityLibraryMinAppVersion(): string
    {
        return (string) config('homebrew.community_min_app_version', '2.5.1');
    }

    private function communityLibraryVersionGateResult(array $auth): ?array
    {
        $appVersion = DeviceAuth::normalizeAppVersion((string)($auth['app_version'] ?? ''));
        $minimum = $this->communityLibraryMinAppVersion();
        if ($appVersion !== null && DeviceAuth::compareAppVersions($appVersion, $minimum) >= 0) {
            return null;
        }

        return [
            'ok' => false,
            'error' => 'app_version_not_supported',
            'code' => 426,
            'app_version' => $appVersion,
            'min_app_version' => $minimum,
        ];
    }

    public function detailModal(Request $request, Game $game)
    {
        $viewerId = (int)$request->user()->id;
        $isOwner = (int)$game->user_id === $viewerId;
        $isLinked = DB::table('user_titles')
            ->where('user_id', $viewerId)
            ->where('titleid', (string)$game->titleid)
            ->exists();

        abort_unless($isOwner || $isLinked, 403);

        $game->loadMissing(['updates', 'dlcs', 'gameData', 'retroMetadata', 'purchaseLinks']);

        return view('partials.modals.game_detail', [
            'game' => $game,
            'consoleLabel' => $this->humanConsoleLabel((string)($game->console ?: 'Switch')),
            'providerLabelMap' => [
                'google' => 'Google',
                'onedrive' => 'OneDrive',
                'b2' => 'B2',
                'local' => 'Local',
            ],
            'canManageManualPurchaseLinks' => $isOwner
                && AdminGovernance::canAccessRoute($request->user(), 'game.purchase-links.store'),
            'canManageAgeRating' => AdminGovernance::canAccessDomain($request->user(), 'catalog'),
            'ageRatingOptions' => self::AGE_RATING_OPTIONS,
        ]);
    }

    public function detailPage(Request $request, Game $game)
    {
        $viewerId = (int)$request->user()->id;
        $isOwner = (int)$game->user_id === $viewerId;
        $isLinked = DB::table('user_titles')
            ->where('user_id', $viewerId)
            ->where('titleid', (string)$game->titleid)
            ->exists();

        abort_unless($isOwner || $isLinked, 403);

        $game->loadMissing(['updates', 'dlcs', 'gameData', 'retroMetadata', 'purchaseLinks']);

        return view('shares.game_detail_page', [
            'game' => $game,
            'backRoute' => 'game.index',
            'backLabel' => __('Jogos'),
            'isPremium' => false,
            'isPremiumDonor' => true,
            'hasGame' => true,
            'firstShare' => null,
            'consoleLabel' => $this->humanConsoleLabel((string)($game->console ?: 'Switch')),
            'providerLabelMap' => [
                'google' => 'Google',
                'onedrive' => 'OneDrive',
                'b2' => 'B2',
                'local' => 'Local',
            ],
            'canManageManualPurchaseLinks' => $isOwner
                && AdminGovernance::canAccessRoute($request->user(), 'game.purchase-links.store'),
            'canManageAgeRating' => AdminGovernance::canAccessDomain($request->user(), 'catalog'),
            'ageRatingOptions' => self::AGE_RATING_OPTIONS,
        ]);
    }

    public function updateAgeRating(Request $request, Game $game)
    {
        abort_unless(AdminGovernance::canAccessDomain($request->user(), 'catalog'), 403, 'Sem permissão para atualizar classificação etária.');

        $validated = $request->validate([
            'age_rating' => ['nullable', 'string', 'max:8'],
        ]);

        $ageRating = $this->normalizeAgeRating((string) ($validated['age_rating'] ?? ''));

        $game->age_rating = $ageRating;
        $game->save();

        GameData::query()
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [strtoupper(trim((string) $game->titleid))])
            ->update(['age_rating' => $ageRating]);

        return redirect()
            ->back()
            ->with('success', __('Classificação etária atualizada com sucesso.'));
    }

    public function storePurchaseLink(Request $request, Game $game)
    {
        abort_unless((int)$game->user_id === (int)$request->user()->id, 403);
        abort_unless(AdminGovernance::canAccessRoute($request->user(), 'game.purchase-links.store'), 403, 'Sem permissão para gerenciar links manuais de oferta.');

        $validated = $request->validate([
            'provider' => ['required', 'string', 'max:32'],
            'label' => ['required', 'string', 'max:120'],
            'url' => ['required', 'url', 'max:2048'],
            'region' => ['nullable', 'string', 'max:8'],
            'currency' => ['nullable', 'string', 'max:8'],
            'price_amount' => ['nullable', 'numeric', 'min:0'],
            'compare_at_amount' => ['nullable', 'numeric', 'min:0'],
            'is_affiliate' => ['nullable', 'boolean'],
        ]);

        $provider = strtolower(trim((string)$validated['provider']));
        $region = strtoupper(trim((string)($validated['region'] ?? $game->eshop_region ?? ''))) ?: null;
        $url = trim((string)$validated['url']);
        $requestedAffiliate = (bool)($validated['is_affiliate'] ?? false);

        [$url, $meta, $warning, $effectiveIsAffiliate] = $this->preparePurchaseLinkForSave(
            provider: $provider,
            url: $url,
            region: $region,
            requestedAffiliate: $requestedAffiliate
        );

        $existingLink = GamePurchaseLink::query()
            ->where('titleid', (string)$game->titleid)
            ->where('provider', $provider)
            ->where('region', $region)
            ->first();

        $meta = array_merge((array)($existingLink?->meta ?? []), $meta);

        GamePurchaseLink::updateOrCreate(
            [
                'titleid' => (string)$game->titleid,
                'provider' => $provider,
                'region' => $region,
            ],
            [
                'label' => trim((string)$validated['label']),
                'url' => $url,
                'currency' => strtoupper(trim((string)($validated['currency'] ?? ''))) ?: null,
                'price_amount' => $validated['price_amount'] ?? null,
                'compare_at_amount' => $validated['compare_at_amount'] ?? null,
                'is_affiliate' => $effectiveIsAffiliate,
                'is_active' => true,
                'last_checked_at' => now(),
                'last_http_status' => null,
                'meta' => $meta,
            ]
        );

        $response = redirect()
            ->back()
            ->with('success', __('Link de compra salvo com sucesso.'));

        if ($warning !== null) {
            $response->with('warning', $warning);
        }

        return $response;
    }

    public function destroyPurchaseLink(Request $request, Game $game, GamePurchaseLink $purchaseLink)
    {
        abort_unless((int)$game->user_id === (int)$request->user()->id, 403);
        abort_unless((string)$purchaseLink->titleid === (string)$game->titleid, 404);
        abort_unless(AdminGovernance::canAccessRoute($request->user(), 'game.purchase-links.destroy'), 403, 'Sem permissão para gerenciar links manuais de oferta.');

        $purchaseLink->delete();

        return redirect()
            ->back()
            ->with('success', __('Link de compra removido com sucesso.'));
    }

    private function preparePurchaseLinkForSave(
        string  $provider,
        string  $url,
        ?string $region,
        bool    $requestedAffiliate
    ): array
    {
        $originalUrl = $url;
        $meta = [
            'affiliate_url' => $url,
        ];
        $warning = null;
        $isAffiliate = $requestedAffiliate;
        $query = [];

        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));

        if ($provider === 'amazon') {
            if (substr_count(strtolower($url), 'tag=') > 1) {
                throw ValidationException::withMessages([
                    'url' => __('O link da Amazon possui tag duplicada. Salve apenas a URL final com um unico parametro tag.'),
                ]);
            }

            $tag = trim((string)($query['tag'] ?? ''));
            $expectedTag = trim((string)config('services.affiliates.marketplaces.amazon.affiliate_code', ''));

            if ($tag === '') {
                throw ValidationException::withMessages([
                    'url' => __('O link final da Amazon precisa conter o parametro tag. Use sua tracking ID ativa (:tag).', [
                        'tag' => $expectedTag !== '' ? $expectedTag : 'npshop0d-20',
                    ]),
                ]);
            }

            if ($expectedTag !== '' && strcasecmp($tag, $expectedTag) !== 0) {
                throw ValidationException::withMessages([
                    'url' => __('A tracking ID da Amazon esta incorreta. Esperado: :tag.', ['tag' => $expectedTag]),
                ]);
            }

            $isAffiliate = true;

            if (($region ?? '') === 'BR' && $host !== '' && !str_ends_with($host, 'amazon.com.br')) {
                $warning = __('O link da Amazon para regiao BR deveria apontar para amazon.com.br para evitar perda de atribuicao.');
            }
        }

        if ($provider === 'mercadolivre') {
            $originalHost = strtolower((string)parse_url($url, PHP_URL_HOST));
            $url = $this->normalizeMercadoLivreAffiliateUrl($url);
            $expectedCode = trim((string)config('services.affiliates.marketplaces.mercadolivre.affiliate_code', ''));
            $containsCode = $expectedCode !== '' && str_contains($url, $expectedCode);
            $isAffiliate = $requestedAffiliate || $containsCode;

            if ($originalHost === 'meli.la' && $url === $originalUrl) {
                $warning = __('O encurtador meli.la bloqueia validacao server-side. Prefira salvar a URL final oficial /social/... gerada pelo Mercado Livre.');
            } elseif ($expectedCode !== '' && !$containsCode) {
                $warning = __('O link do Mercado Livre foi salvo sem a etiqueta oficial :code. Gere o link pelo painel oficial para nao perder atribuicao.', [
                    'code' => $expectedCode,
                ]);
            }
        }

        if ($warning !== null) {
            $meta['tracking_warning'] = $warning;
        }

        if ($url !== $originalUrl) {
            $meta['canonical_url'] = $originalUrl;
            $meta['affiliate_url'] = $url;
        }

        return [$url, $meta, $warning, $isAffiliate];
    }

    private function normalizeMercadoLivreAffiliateUrl(string $url): string
    {
        $currentUrl = trim($url);
        $host = strtolower((string)parse_url($currentUrl, PHP_URL_HOST));

        if ($host === 'meli.la') {
            $resolved = $this->resolveShortUrl($currentUrl, 2);
            if ($resolved !== null) {
                $currentUrl = $resolved;
            }
        }

        $parts = parse_url($currentUrl);
        if ($parts === false) {
            return $currentUrl;
        }

        $host = strtolower((string)($parts['host'] ?? ''));
        $path = (string)($parts['path'] ?? '');

        if (str_contains($host, 'mercadolivre.com.br') && str_starts_with($path, '/social/')) {
            return nps_affiliate_merge_query('https://www.mercadolivre.com.br' . $path, $this->parseUrlQuery($currentUrl));
        }

        return $currentUrl;
    }

    private function resolveShortUrl(string $url, int $maxHops = 2): ?string
    {
        $currentUrl = $url;

        for ($hop = 0; $hop < $maxHops; $hop++) {
            try {
                $response = Http::timeout(10)
                    ->withoutRedirecting()
                    ->withHeaders([
                        'User-Agent' => 'NPShop link normalizer/1.0',
                    ])
                    ->get($currentUrl);
            } catch (\Throwable $e) {
                Log::warning('Failed to resolve affiliate short URL', [
                    'url' => $currentUrl,
                    'error' => $e->getMessage(),
                ]);

                return null;
            }

            if (!$response->redirect()) {
                return $currentUrl;
            }

            $location = trim((string)$response->header('Location', ''));
            if ($location === '') {
                return $currentUrl;
            }

            $currentUrl = str_starts_with($location, 'http')
                ? $location
                : rtrim((string)preg_replace('#/+$#', '', $currentUrl), '/') . '/' . ltrim($location, '/');
        }

        return $currentUrl;
    }

    private function parseUrlQuery(string $url): array
    {
        $query = [];
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }

    public function hbindex(Request $req)
    {
        // 1) Auth do device
        $auth = $this->deviceAuth->check($req, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 400);
        }

        $ownerUser = $auth['user'];
        if (!$ownerUser instanceof User) {
            return response()->json(['error' => 'device_user_not_found'], 403);
        }
        $deviceId = (string)($auth['device_id'] ?? '');
        $deviceAgeRatingMax = $this->deviceAgeRatingMax($deviceId);
        $hasGameConsoleColumn = Schema::hasColumn('games', 'console');

        $libraryMode = $this->resolveHbLibraryMode($req, $ownerUser);
        $hasPremiumAccess = $ownerUser->hasReachedAnnualSupport();
        $includePremiumLibrary = $libraryMode === 'premium';
        $allowedProviders = $this->providersForLibraryMode($libraryMode);
        if ($libraryMode === 'community') {
            $versionGate = $this->communityLibraryVersionGateResult($auth);
            if ($versionGate !== null) {
                return response()->json(DeviceAuth::errorPayload($versionGate), $versionGate['code'] ?? 426);
            }
        }

        // 2) Filtros
        $searchRaw = trim((string)$req->query('q', ''));
        $normalizedSearchRaw = $this->normalizeSearch($searchRaw);
        $hasSearchInput = $normalizedSearchRaw !== '';
        // Buscas textuais curtas causam full scan e travam o MySQL sob concorrência.
        $hasSearch = mb_strlen($normalizedSearchRaw, 'UTF-8') >= 3
            || (bool) preg_match('/^[0-9a-fA-F]{4,}/', $searchRaw);
        $consoleFilter = (string)$req->query('console', '');
        $titleIdsRaw = trim((string)$req->query('title_ids', ''));
        $titleIdSingle = trim((string)$req->query('title_id', ''));
        $titleIdsFilter = collect(array_filter(explode(',', $titleIdsRaw)))
            ->map(fn($value) => nps_normalize_titleid((string)$value))
            ->filter()
            ->unique()
            ->values()
            ->all();
        if (empty($titleIdsFilter) && $titleIdSingle !== '') {
            $single = nps_normalize_titleid($titleIdSingle);
            if ($single !== null) {
                $titleIdsFilter = [$single];
            }
        }
        if ($hasSearch) {
            // Quando houver busca textual, nao restringir por title_ids.
            $titleIdsFilter = [];
        }
        $page = max(1, (int)$req->query('page', 1));
        $perPage = max(1, min((int)$req->query('per_page', 100), 200));
        if ($hasSearch) {
            $perPage = min($perPage, 25);
        }
        $wantsPaginatedResponse = $req->has('page') || $req->has('per_page');

        // Milestone 3.0.0: ordenação do catálogo (NRO). title_asc (alfabético, default),
        // title_desc, recent (recém-adicionado = games.created_at), release_desc
        // (lançamentos = titledb.release_date). Aplicado no paginateByDistinctTitleId.
        $sortRaw = strtolower(trim((string)$req->query('sort', '')));
        $activeSort = in_array($sortRaw, ['title_asc', 'title_desc', 'recent', 'release_desc'], true)
            ? $sortRaw : 'title_asc';

        // Milestone 3.0.0: filtro por gênero (titledb.categories, JSON array). Vazio = sem filtro.
        $activeGenre = trim((string)$req->query('genre', ''));

        $catalogVersion = \App\Services\Catalog\CatalogCacheVersion::current();
        $cacheKey = "hb_idx_v25_cv{$catalogVersion}_{$ownerUser->id}_{$consoleFilter}_" . md5($this->normalizeSearch($searchRaw)) .
            '_tids_' . md5(json_encode($titleIdsFilter)) . "_sort_{$activeSort}_genre_" . md5(strtolower($activeGenre)) .
            "_p{$page}_pp{$perPage}_mode_{$libraryMode}_" . md5(json_encode($allowedProviders)) . '_dev_' . $deviceId . '_ar_' . ($deviceAgeRatingMax ?: 'none');

        $buildHbIndexPayload = function () use (
            $ownerUser, $consoleFilter, $searchRaw, $hasSearchInput, $hasSearch, $page, $perPage, $includePremiumLibrary, $deviceId, $hasGameConsoleColumn, $titleIdsFilter, $deviceAgeRatingMax, $allowedProviders, $libraryMode, $hasPremiumAccess, $activeSort, $activeGenre
        ) {
            if ($hasSearchInput && !$hasSearch) {
                return [
                    'consoles' => [],
                    'library_mode' => $libraryMode,
                    'items' => [],
                    'pagination' => [
                        'current_page' => $page,
                        'per_page' => $perPage,
                        'last_page' => 1,
                        'total' => 0,
                        'has_more_pages' => false,
                    ],
                ];
            }

            $buildQuery = function (
                bool $premiumOnly,
                bool $applyConsoleFilter = true,
                bool $applyAgeCapFilter = true
            ) use ($ownerUser, $includePremiumLibrary, $consoleFilter, $searchRaw, $hasSearch, $titleIdsFilter, $deviceAgeRatingMax, $allowedProviders, $libraryMode, $activeGenre) {

                $q = Game::query()
                    ->select(['id', 'title', 'titleid', 'fileSize', 'storage_provider', 'console', 'image', 'banner', 'user_id', 'status'])
                    ->visible()
                    ->whereNotNull('titleid');
                if (!empty($titleIdsFilter)) {
                    $q->whereIn(DB::raw('UPPER(TRIM(titleid))'), $titleIdsFilter);
                }

                // ===== ORIGEM =====
                if ($premiumOnly && $includePremiumLibrary) {
                    $q->whereIn('storage_provider', $allowedProviders);
                } elseif ($libraryMode === 'community') {
                    $q->whereIn('storage_provider', ['b2']);
                } elseif ($libraryMode === 'personal') {
                    $q->where('games.user_id', $ownerUser->id)
                        ->whereIn('storage_provider', $allowedProviders);
                } else {
                    $q->whereIn('storage_provider', $allowedProviders);
                }

                // ===== CONSOLE =====
                if ($applyConsoleFilter && !empty($consoleFilter)) {
                    $aliases = $this->expandConsoleAliases($consoleFilter);
                    $normalizedAliases = $this->normalizeConsoleAliasTokens($aliases);
                    $q->where(function ($consoleScope) use ($aliases, $normalizedAliases) {
                        $consoleScope->whereIn(DB::raw('LOWER(TRIM(console))'), $aliases);
                        if (!empty($normalizedAliases)) {
                            $consoleScope->orWhereIn($this->normalizedConsoleSqlExpr(), $normalizedAliases);
                        }

                        // Compatibilidade: biblioteca antiga pode ter jogos de Switch com console vazio/nulo.
                        if (in_array('switch', $aliases, true)) {
                            $consoleScope->orWhereNull('console')
                                ->orWhereRaw("TRIM(COALESCE(console, '')) = ''");
                        }
                    });
                }

                // ===== GÊNERO (titledb.categories, JSON array — match exato case-insensitive) =====
                if ($activeGenre !== '') {
                    $q->whereExists(function ($sub) use ($activeGenre) {
                        $sub->select(DB::raw(1))
                            ->from('titledb_entries as td_g')
                            ->whereColumn('td_g.titleid', 'games.titleid')
                            ->whereNotNull('td_g.categories')
                            ->whereRaw("JSON_SEARCH(LOWER(td_g.categories), 'one', ?) IS NOT NULL", [strtolower($activeGenre)]);
                    });
                }

                // ===== BUSCA AAA =====
                if ($hasSearch) {
                    $this->applyAaaSearch($q, $searchRaw);
                } else {
                    $q->orderByRaw($this->sqlNorm('title') . ' ASC');
                }

                if ($applyAgeCapFilter) {
                    $this->applyAgeRatingCapFilter($q, $deviceAgeRatingMax);
                }

                return $q;
            };

            $paginateByDistinctTitleId = function (\Illuminate\Database\Eloquent\Builder $query) use ($page, $perPage, $hasSearch, $activeSort) {
                $offset = max(0, ($page - 1) * $perPage);

                // Paginação no SQL para busca e listagem. Carregar milhares de linhas para
                // deduplicar em PHP deixava requests concorrentes presos por minutos no MySQL.
                $normSql = 'UPPER(TRIM(games.titleid))';
                $normExpr = DB::raw($normSql);
                $sortExpr = $this->sqlNorm('games.title');
                // Ordenação por titleid-distinto: agrega (MIN/MAX) pois há N linhas por
                // titleid (providers). title = alfabético; recent = mais recente no acervo;
                // release_desc = data de lançamento (titledb), tie-break alfabético.
                switch ($activeSort) {
                    case 'title_desc':
                        $orderExpr = "MIN($sortExpr) DESC";
                        break;
                    case 'recent':
                        $orderExpr = "MAX(games.created_at) DESC, MAX(games.id) DESC";
                        break;
                    case 'release_desc':
                        // games.titleid e titledb.titleid são ambos lowercase+trim e
                        // indexados → LEFT JOIN direto (rápido). Subquery correlacionada
                        // aqui trava o MySQL sob concorrência.
                        $orderExpr = "MAX(td_sort.release_date) DESC, MIN($sortExpr) ASC";
                        break;
                    case 'title_asc':
                    default:
                        $orderExpr = "MIN($sortExpr) ASC";
                        break;
                }

                $searchResultCap = 200;
                $total = null;
                if (!$hasSearch) {
                    $total = (int) (clone $query)
                        ->select(DB::raw('COUNT(DISTINCT UPPER(TRIM(games.titleid))) as cnt'))
                        ->value('cnt');
                }

                $pageLimit = $perPage;
                if ($hasSearch) {
                    $remaining = max(0, $searchResultCap - $offset);
                    $pageLimit = min($perPage, $remaining);
                }

                if ($pageLimit <= 0) {
                    $pageTitleIds = collect();
                    $hasMorePages = false;
                    $total = $searchResultCap;
                } else {
                    $pluckQuery = (clone $query)
                        ->selectRaw($normSql . ' as normalized_titleid')
                        ->groupBy($normExpr);
                    if ($activeSort === 'release_desc') {
                        // Subquery com coluna aliasada (jtid) p/ NÃO colidir com games.id /
                        // games.titleid — titledb_entries tem AMBAS, e a query base usa
                        // colunas não-qualificadas (select id, whereNotNull titleid) →
                        // join direto dava 1052 "Column ... ambiguous" (HTTP 500).
                        $pluckQuery->leftJoin(
                            DB::raw('(SELECT titleid AS jtid, release_date FROM titledb_entries) as td_sort'),
                            'td_sort.jtid', '=', 'games.titleid'
                        );
                    }
                    $pageTitleIds = collect(
                        $pluckQuery
                        ->orderByRaw($orderExpr)
                        ->limit($hasSearch ? $pageLimit + 1 : $pageLimit)
                        ->offset($offset)
                        ->pluck('normalized_titleid')
                    )->values();

                    $hasMorePages = false;
                    if ($hasSearch && $pageTitleIds->count() > $pageLimit) {
                        $hasMorePages = ($offset + $pageLimit) < $searchResultCap;
                        $pageTitleIds = $pageTitleIds->take($pageLimit)->values();
                    }
                }

                if ($hasSearch) {
                    $seen = $offset + $pageTitleIds->count();
                    $total = $hasMorePages ? min($searchResultCap, $seen + 1) : $seen;
                }

                $lastPage = max(1, (int)ceil((int) $total / max(1, $perPage)));

                return [
                    'title_ids' => $pageTitleIds,
                    'total' => (int) $total,
                    'last_page' => $lastPage,
                    'has_more_pages' => $hasSearch ? $hasMorePages : $page < $lastPage,
                ];
            };

            // =========================
            // BUSCA: PRIORIDADE PREMIUM
            // =========================
            $sourceQuery = null;
            $pagination = null;
            $attempts = [];

            if ($hasSearch) {
                if ($includePremiumLibrary) {
                    $attempts[] = [true, true, true];
                }

                // Busca normal na biblioteca ativa.
                $attempts[] = [false, true, true];
                // Fallback 1: sem filtro de console.
                $attempts[] = [false, false, true];
                // Fallback 2: sem filtro de console e sem cap etario.
                $attempts[] = [false, false, false];
            } else {
                $attempts[] = [false, true, true];
            }

            foreach ($attempts as [$attemptPremiumOnly, $attemptConsole, $attemptAgeCap]) {
                $sourceQuery = $buildQuery(
                    (bool) $attemptPremiumOnly,
                    (bool) $attemptConsole,
                    (bool) $attemptAgeCap
                );
                $pagination = $paginateByDistinctTitleId($sourceQuery);

                if (((int)($pagination['total'] ?? 0)) > 0) {
                    break;
                }
            }

            $pageTitleIds = collect($pagination['title_ids'] ?? [])->values();
            $rows = collect();
            if ($pageTitleIds->isNotEmpty()) {
                $rows = (clone $sourceQuery)
                    ->with([
                        'updates',
                        'dlcs',
                        'retroMetadata'
                    ])
                    ->whereIn(DB::raw('UPPER(TRIM(games.titleid))'), $pageTitleIds->all())
                    ->get();
            }

            $selectedByTitleId = $rows
                ->groupBy(fn($row) => nps_normalize_titleid((string)($row->titleid ?? '')) ?? '')
                ->map(function ($group) use ($includePremiumLibrary, $ownerUser, $allowedProviders, $libraryMode, $hasPremiumAccess) {
                    $hasB2 = $group->contains(fn($candidate) => StorageProviderCatalog::normalize((string)($candidate->storage_provider ?? '')) === 'b2');
                    $packSelection = function ($selectedItem) use ($hasB2, $libraryMode) {
                        $provider = StorageProviderCatalog::normalize((string)($selectedItem->storage_provider ?? ''));
                        if ($libraryMode === 'personal') {
                            return [
                                'item' => $selectedItem,
                                'has_mm' => false,
                                'has_b2' => $provider === 'b2',
                            ];
                        }

                        return [
                            'item' => $selectedItem,
                            'has_mm' => false,
                            'has_b2' => $hasB2,
                        ];
                    };

                    if ($libraryMode === 'premium' && ($includePremiumLibrary || $hasPremiumAccess)) {
                        $premium = $group
                            ->filter(fn($candidate) => in_array(
                                StorageProviderCatalog::normalize((string)($candidate->storage_provider ?? '')),
                                StorageProviderCatalog::premium(),
                                true
                            ))
                            ->sortBy(fn($candidate) => StorageProviderCatalog::premiumPriority((string)($candidate->storage_provider ?? '')))
                            ->first();

                        if ($premium) {
                            return $packSelection($premium);
                        }
                    }

                    if ($libraryMode === 'community') {
                        $communityPreferred = $group
                            ->filter(fn($candidate) => StorageProviderCatalog::normalize((string)($candidate->storage_provider ?? '')) === 'b2')
                            ->first();
                        if ($communityPreferred) {
                            return $packSelection($communityPreferred);
                        }

                    }

                    // Depois prioridade jogo próprio
                    $own = $group->firstWhere('user_id', $ownerUser->id);
                    if ($own) {
                        return $packSelection($own);
                    }

                    // Depois qualquer ativo
                    return $packSelection($group->first());
                });

            $items = $pageTitleIds
                ->map(function ($titleId) use ($selectedByTitleId) {
                    $selected = $selectedByTitleId->get((string)$titleId);
                    if (!is_array($selected) || !isset($selected['item'])) {
                        return null;
                    }

                    return (object) [
                        'item' => $selected['item'],
                        'has_mm' => (bool)($selected['has_mm'] ?? false),
                        'has_b2' => (bool)($selected['has_b2'] ?? false),
                    ];
                })
                ->filter()
                ->values();

            $normalizedItemTitleIds = $items
                ->map(fn($entry) => nps_normalize_titleid((string)($entry->item->titleid ?? '')))
                ->filter()
                ->unique()
                ->values();
            if ($hasSearch) {
                $cheatStatusByTitle = [];
                $translationStatusByTitle = [];
            } else {
                try {
                    $cheatStatusByTitle = app(\App\Services\SwitchCheatResolver::class)
                        ->statusMany($normalizedItemTitleIds->all());
                } catch (\Throwable $e) {
                    Log::warning('hbindex_cheat_status_resolution_failed', [
                        'user_id' => (int) $ownerUser->id,
                        'device_id' => (string) $deviceId,
                        'error' => $e->getMessage(),
                    ]);
                    $cheatStatusByTitle = [];
                }

                try {
                    $translationStatusByTitle = app(\App\Services\SwitchTranslationResolver::class)
                        ->statusMany($normalizedItemTitleIds->all());
                } catch (\Throwable $e) {
                    Log::warning('hbindex_translation_status_resolution_failed', [
                        'user_id' => (int) $ownerUser->id,
                        'device_id' => (string) $deviceId,
                        'error' => $e->getMessage(),
                    ]);
                    $translationStatusByTitle = [];
                }
            }

            $data = $items->map(function ($entry) use ($deviceId, $hasSearch, $hasGameConsoleColumn, $ownerUser, $cheatStatusByTitle, $translationStatusByTitle, $libraryMode, $allowedProviders, $hasPremiumAccess) {
                $g = $entry->item;
                $hasMm = (bool)($entry->has_mm ?? false);
                $hasB2 = (bool)($entry->has_b2 ?? false);
                $provider = StorageProviderCatalog::normalize((string)($g->storage_provider ?? ''));
                $isPremiumItem = $libraryMode === 'premium'
                    && StorageProviderCatalog::normalize((string)($g->storage_provider ?? '')) === 'b2';
                $isPersonalItem = $libraryMode === 'personal';
                $isPremiumTeaser = false;
                $isCommunityItem = $libraryMode === 'community';
                $badgeLabel = $isPremiumItem ? 'Premium' : ($isPersonalItem ? 'Pessoal' : 'Comunitária');
                $badgeTone = $isPremiumItem ? 'gold' : ($isPersonalItem ? 'sky' : 'silver');
                $personalOwnerId = $libraryMode === 'personal' ? (int) $ownerUser->id : null;

                // Biblioteca premium continua restrita; links premium para downloads ficam liberados.
                $preferPremiumProviders = $libraryMode === 'premium';
                $updateItems = $this->serializeHbUpdates($g->updates, $deviceId, $preferPremiumProviders, $allowedProviders, $personalOwnerId);
                $dlcItems = $this->serializeHbDlcs($g->dlcs, $deviceId, $preferPremiumProviders, $allowedProviders, $personalOwnerId);
                $latestUpd = $updateItems[0] ?? null;

                $assets = nps_resolve_game_assets(
                    titleId: (string)$g->titleid,
                    console: (string)(($hasGameConsoleColumn ? $g->console : null) ?: 'Switch'),
                    image: (string)($g->image ?? ''),
                    banner: (string)($g->banner ?? '')
                );
                $normalizedTitleId = nps_normalize_titleid((string)($g->titleid ?? '')) ?? '';
                $baseCheatStatus = is_string($normalizedTitleId) && $normalizedTitleId !== ''
                    ? (array)($cheatStatusByTitle[$normalizedTitleId] ?? [])
                    : [];
                $baseTranslationStatus = is_string($normalizedTitleId) && $normalizedTitleId !== ''
                    ? (array)($translationStatusByTitle[$normalizedTitleId] ?? [])
                    : [];
                $cheatBuilds = collect($baseCheatStatus['available_build_ids'] ?? [])
                    ->filter(fn($buildId) => is_string($buildId) && trim($buildId) !== '')
                    ->values()
                    ->all();
                $translationBuilds = collect($baseTranslationStatus['available_build_ids'] ?? [])
                    ->filter(fn($buildId) => is_string($buildId) && trim($buildId) !== '')
                    ->values()
                    ->all();
                $hasBuildlessTranslation = (bool)($baseTranslationStatus['has_buildless_translation'] ?? false);
                $hasCheatsAvailable = (bool)($baseCheatStatus['ok'] ?? false) && !empty($cheatBuilds);
                $hasTranslationsAvailable = (bool)($baseTranslationStatus['ok'] ?? false)
                    && (!empty($translationBuilds) || $hasBuildlessTranslation);
                $resolvedTitle = $hasSearch
                    ? (string)($g->title ?? $g->titleid ?? '')
                    : Game::resolveTitleByTitleId(
                        (string)($g->titleid ?? ''),
                        (string)($g->title ?? '')
                    );
                $basePackageFormat = $this->inferHbPackageFormat($g, (string)($g->storage_provider ?? ''));

                return [
                    'title' => $resolvedTitle,
                    'titleid' => (string)$g->titleid,
                    'image' => $assets['image'],
                    'banner' => $assets['banner'],
                    'console' => $this->humanConsoleLabel((string)(($hasGameConsoleColumn ? $g->console : null) ?: 'Switch')),
                    'base' => [
                        'id' => (int)$g->id,
                        'filename' => (string)$g->filename,
                        'package_format' => $basePackageFormat,
                        'is_nsz' => $basePackageFormat === 'nsz',
                        'url' => $this->buildHbDownloadUrl("/download/game/{$g->id}", $deviceId),
                        'size' => $this->resolvePublishedSize('game', $g),
                    ],
                    'update' => $latestUpd,
                    'updates' => $updateItems,
                    'dlcs' => $dlcItems,
                    'has_updates_available' => !empty($updateItems),
                    'available_updates_count' => count($updateItems),
                    'has_dlcs_available' => !empty($dlcItems),
                    'available_dlcs_count' => count($dlcItems),
                    'has_cheats_available' => $hasCheatsAvailable,
                    'available_cheat_builds_count' => count($cheatBuilds),
                    'has_translations_available' => $hasTranslationsAvailable,
                    'available_translation_builds_count' => count($translationBuilds),
                    'has_buildless_translation' => $hasBuildlessTranslation,
                    'library_badge' => [
                        'label' => $badgeLabel,
                        'tone' => $badgeTone,
                    ],
                    'is_premium_item' => $isPremiumItem,
                    'is_community_item' => $isCommunityItem,
                    'premium_only' => $isPremiumTeaser,
                    'can_access' => true,
                    'access_notice' => null,
                ];
            });

            // Abas de console.
            //
            // Em BUSCA, lista só os consoles que realmente têm resultado pra query —
            // aba vazia na busca é ruído: o usuário navega por elas e não acha nada.
            // Reusa o mesmo $buildQuery da busca SEM o filtro de console (senão só
            // sobraria a aba atual) e agrupa por console. Roda dentro do payload
            // cacheado, então é uma query a mais por (query, página), não por request.
            $searchScopedConsoles = ($hasGameConsoleColumn && $hasSearch)
                ? (clone $buildQuery(false, false, true))
                    ->select('games.console')
                    ->distinct()
                    ->pluck('console')
                    ->map(fn($c) => $this->humanConsoleLabel((string) ($c ?: 'Switch')))
                    ->unique()
                    ->values()
                    ->all()
                : null;

            // Fora da busca: todos os consoles da biblioteca.
            $consolesList = $searchScopedConsoles ?? ($hasGameConsoleColumn
                ? Game::query()
                    ->select('console')
                    ->where('status', 'active')
                    ->where(function ($sub) use ($ownerUser, $includePremiumLibrary, $libraryMode) {
                        if ($libraryMode === 'community') {
                            $sub->where('storage_provider', 'b2');
                            return;
                        }

                        if ($libraryMode === 'personal') {
                            $sub->where('games.user_id', $ownerUser->id)
                                ->whereIn('games.storage_provider', $this->personalLibraryProviders());
                            return;
                        }

                        $sub->whereExists(function ($linked) use ($ownerUser) {
                            $linked->select(DB::raw(1))
                                ->from('user_titles')
                                ->whereColumn('user_titles.titleid', 'games.titleid')
                                ->where('user_titles.user_id', $ownerUser->id);
                        });
                        if ($includePremiumLibrary) {
                            $sub->orWhere(function ($premiumSub) {
                                $premiumSub->whereIn('storage_provider', StorageProviderCatalog::premium());
                            });
                        }
                    })
                    ->distinct()
                    ->pluck('console')
                    ->map(fn($c) => $this->humanConsoleLabel((string)($c ?: 'Switch')))
                    ->unique()
                    ->values()
                    ->all()
                : []);

            return [
                'consoles' => $consolesList,
                'library_mode' => $libraryMode,
                'items' => $data->all(),
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'last_page' => (int)($pagination['last_page'] ?? 1),
                    'total' => (int)($pagination['total'] ?? 0),
                    'has_more_pages' => (bool)($pagination['has_more_pages'] ?? false),
                ],
            ];
        };

        try {
            $respData = Cache::get($cacheKey);
            if (!is_array($respData)) {
                $respData = Cache::lock('hb_idx_lock:' . md5($cacheKey), 30)->block(10, function () use ($cacheKey, $buildHbIndexPayload) {
                    $cached = Cache::get($cacheKey);
                    if (is_array($cached)) {
                        return $cached;
                    }

                    $payload = $buildHbIndexPayload();
                    Cache::put($cacheKey, $payload, now()->addMinutes(5));

                    return $payload;
                });
            }
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            Log::warning('hbindex_cache_lock_timeout', [
                'user_id' => (int) $ownerUser->id,
                'device_id' => (string) $deviceId,
                'cache_key' => $cacheKey,
                'error' => $e->getMessage(),
            ]);
            $respData = Cache::get($cacheKey);
            if (!is_array($respData)) {
                $respData = [
                    'consoles' => [],
                    'library_mode' => $libraryMode,
                    'items' => [],
                    'pagination' => [
                        'current_page' => $page,
                        'per_page' => $perPage,
                        'last_page' => 1,
                        'total' => 0,
                        'has_more_pages' => false,
                    ],
                    'cache_pending' => true,
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('hbindex_cache_read_write_failed', [
                'user_id' => (int) $ownerUser->id,
                'device_id' => (string) $deviceId,
                'cache_key' => $cacheKey,
                'error' => $e->getMessage(),
            ]);
            $respData = $buildHbIndexPayload();
        }

        if (is_array($respData)) {
            $respData['libraries'] = $this->hbLibraryStatusPayload();
        }

        $finalOutput = $this->sanitizeUtf8ForJson($respData);

        return response()->json($finalOutput, 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function hbuserPremiumLibrary(Request $req)
    {
        // 1️⃣ Auth via device
        $auth = $this->deviceAuth->check($req, needApproved: true);

        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 401);
        }

        /** @var \App\Models\User $user */
        $user = $auth['user'];

        if (!$user) {
            return response()->json([
                'error' => 'user_not_found'
            ], 404);
        }

        // 2️⃣ Ler estado enviado pelo Switch
        $enabled = $req->boolean('enabled');

        // 3️⃣ Aplicar regra de negócio via model
        // Só persiste a preferência se o usuário tem acesso premium; caso contrário, restaura null
        // para que o padrão dinâmico (ligado ao ganhar premium) seja respeitado.
        $isPremiumEligible = $user->hasReachedAnnualSupport();
        if ($isPremiumEligible) {
            $finalState = $user->setPremiumLibraryOnConsole($enabled);
        } else {
            $user->show_premium_library_on_console = null;
            $user->save();
            $finalState = null;
        }

        // 4️⃣ Resposta consistente
        return response()->json([
            'ok' => true,
            'premium_library_enabled' => $isPremiumEligible,
            'premium_library_active' => $user->isPremiumLibraryActiveOnConsole(),
            'preference_saved' => $finalState,
            'preference_requested' => $enabled,
        ]);
    }

    public function hbLibraryStatus(Request $req)
    {
        $auth = $this->deviceAuth->check($req, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 401);
        }

        return response()->json(
            $this->hbLibraryStatusPayload(),
            200,
            [],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    private function hbLibraryStatusPayload(): array
    {
        $communityEnabled = true;
        $communityProviders = ['b2'];
        $premiumProviders = ['b2'];
        $communityActive = $communityEnabled && !empty($communityProviders);
        $communityMinVersion = $this->communityLibraryMinAppVersion();

        return [
            'community' => [
                'active' => $communityActive,
                'providers' => $communityProviders,
                'providers_count' => count($communityProviders),
                'visibility_label' => 'Comunitario',
                'min_app_version' => $communityMinVersion,
                'notice' => "Catálogo comunitário disponível no app {$communityMinVersion}+. Use a tela Jogos para importar seus próprios arquivos.",
            ],
            'premium' => [
                'active' => !empty($premiumProviders),
                'providers' => $premiumProviders,
                'providers_count' => count($premiumProviders),
                'visibility_label' => 'Premium',
            ],
            'community_libraries_active' => $communityActive,
        ];
    }

    private function buildHbDownloadUrl(string $path, string $deviceId): string
    {
        // Normaliza legado: clientes antigos podem montar /download/{id}/{type},
        // mas a rota canônica é /download/{type}/{id}.
        if (preg_match('#^/download/(\d+)/(game|update|dlc)(\?.*)?$#i', $path, $m)) {
            $id = (string)$m[1];
            $type = strtolower((string)$m[2]);
            $query = (string)($m[3] ?? '');
            $path = "/download/{$type}/{$id}{$query}";
        }

        $url = url($path);
        if ($deviceId === '') return $url;

        $separator = str_contains($url, '?') ? '&' : '?';
        return $url . $separator . 'device_id=' . rawurlencode($deviceId);
    }

    private function inferHbContentTitleId(object $model): string
    {
        $candidates = [
            (string)($model->program_id ?? ''),
            (string)($model->titleid ?? ''),
            (string)($model->filename ?? ''),
            (string)($model->url ?? ''),
            (string)($model->base_title_id ?? ''),
        ];

        foreach ($candidates as $candidate) {
            $decoded = strtoupper(rawurldecode($candidate));
            if (preg_match('/(?<![A-F0-9])([A-F0-9]{16})(?![A-F0-9])/', $decoded, $matches)) {
                return $matches[1];
            }
        }

        return '';
    }

    private function hbCanonicalBaseTitleId(?string $titleId): ?string
    {
        $normalized = nps_normalize_titleid((string)$titleId);
        if ($normalized === null) {
            return null;
        }

        // Patch title IDs end with ...800; canonical base ends with ...000.
        if (preg_match('/^0100[0-9A-F]{9}800$/', $normalized) === 1) {
            return substr_replace($normalized, '000', -3);
        }

        // DLC containers/program IDs use odd nibble before the last 3 hex chars.
        // Canonical base is derived by zeroing last 3 chars and decrementing that nibble.
        if (preg_match('/^0100[0-9A-F]{8}[13579BDF][0-9A-F]{3}$/', $normalized) === 1) {
            $dlcBase = substr_replace($normalized, '000', -3);
            $nibble = substr($dlcBase, 12, 1);
            $value = hexdec($nibble);
            if ($value <= 0) {
                return $dlcBase;
            }

            $baseNibble = strtoupper(dechex($value - 1));
            return substr_replace($dlcBase, $baseNibble, -4, 1);
        }

        return $normalized;
    }

    private function hbDlcContainerTitleIdFromBase(?string $baseTitleId): ?string
    {
        $normalized = nps_normalize_titleid((string)$baseTitleId);
        if ($normalized === null) {
            return null;
        }

        if (preg_match('/^0100[0-9A-F]{8}[02468ACE]000$/', $normalized) !== 1) {
            return null;
        }

        $nibble = substr($normalized, 12, 1);
        $value = hexdec($nibble);
        if ($value >= 15) {
            return null;
        }

        $containerNibble = strtoupper(dechex($value + 1));
        return substr_replace($normalized, $containerNibble, -4, 1);
    }

    private function hbDlcLookupBaseTitleIds(iterable $baseTitleIds): array
    {
        $lookup = [];

        foreach (collect($baseTitleIds)->map(fn($id) => nps_normalize_titleid((string)$id))->filter() as $baseTitleId) {
            $lookup[$baseTitleId] = true;
            $container = $this->hbDlcContainerTitleIdFromBase($baseTitleId);
            if ($container !== null) {
                $lookup[$container] = true;
            }
        }

        return array_keys($lookup);
    }

    private function normalizeHbDlcBaseTitle(object $dlc): object
    {
        $rawBaseTitleId = (string)($dlc->base_title_id ?? '');
        $fallbackProgramId = (string)($dlc->program_id ?? '');
        $canonicalBaseTitleId = $this->hbCanonicalBaseTitleId($rawBaseTitleId !== '' ? $rawBaseTitleId : $fallbackProgramId);
        if ($canonicalBaseTitleId !== null) {
            $dlc->base_title_id = $canonicalBaseTitleId;
        }

        return $dlc;
    }

    private function hbAccessibleBaseTitleIds(User $user, bool $includePremiumLibrary, ?iterable $restrictTo = null): \Illuminate\Support\Collection
    {
        $query = Game::query()
            ->where('status', 'active')
            ->where(function ($sub) use ($user, $includePremiumLibrary) {
                $sub->whereExists(function ($linked) use ($user) {
                    $linked->select(DB::raw(1))
                        ->from('user_titles')
                        ->whereColumn('user_titles.titleid', 'games.titleid')
                        ->where('user_titles.user_id', $user->id);
                });

                if ($includePremiumLibrary) {
                    $sub->orWhere(function ($premiumSub) {
                        $premiumSub->whereIn('storage_provider', StorageProviderCatalog::premium());
                    });
                }
            });

        $normalizedRestriction = collect($restrictTo)
            ->map(fn($titleId) => nps_normalize_titleid((string)$titleId))
            ->filter()
            ->unique()
            ->values();
        if ($normalizedRestriction->isNotEmpty()) {
            $query->whereIn(DB::raw('UPPER(TRIM(titleid))'), $normalizedRestriction->all());
        }

        return $query->pluck('titleid')
            ->map(fn($titleId) => nps_normalize_titleid((string)$titleId))
            ->filter()
            ->unique()
            ->values();
    }

    private function normalizeHbLabel(?string $value): string
    {
        $decoded = rawurldecode((string)$value);
        return trim($decoded);
    }

    private function inferHbFilename(object $model): string
    {
        $filename = $this->normalizeHbLabel((string)($model->filename ?? ''));
        if ($filename !== '') {
            return $filename;
        }

        $path = (string)parse_url((string)($model->url ?? ''), PHP_URL_PATH);
        return $this->normalizeHbLabel(basename($path));
    }

    private function inferHbPackageFormat(object $model, ?string $provider = null): string
    {
        $filename = strtolower(trim($this->inferHbFilename($model)));
        if ($filename !== '' && preg_match('/\.(nsp|nsz)$/i', $filename, $matches)) {
            return strtolower((string)($matches[1] ?? ''));
        }

        $path = strtolower(trim((string)parse_url((string)($model->url ?? ''), PHP_URL_PATH)));
        if ($path !== '' && preg_match('/\.(nsp|nsz)$/i', $path, $matches)) {
            return strtolower((string)($matches[1] ?? ''));
        }

        $normalizedProvider = StorageProviderCatalog::normalize((string)$provider);
        if ($normalizedProvider === 'b2') {
            return 'nsp';
        }

        return 'unknown';
    }

    private function inferHbVersionLabel(object $update): string
    {
        $version = trim((string)($update->version ?? ''));
        if ($version !== '') {
            return $version;
        }

        $candidate = $this->inferHbFilename($update) . ' ' . $this->normalizeHbLabel((string)($update->url ?? ''));
        if (preg_match('/\bv(\d+)\b/i', $candidate, $matches)) {
            return 'v' . $matches[1];
        }

        return '';
    }

    private function inferHbVersionInt(object $update): int
    {
        $versionInt = (int)($update->version_int ?? 0);
        if ($versionInt > 0) {
            return $versionInt;
        }

        $candidate = $this->inferHbVersionLabel($update);
        if (preg_match('/(\d+)/', $candidate, $matches)) {
            return (int)$matches[1];
        }

        return 0;
    }

    private function inferHbPathVersionInts(object $update): array
    {
        $candidate = implode(' ', array_filter([
            $this->inferHbFilename($update),
            rawurldecode((string)parse_url((string)($update->url ?? ''), PHP_URL_PATH)),
        ], fn($part) => trim((string)$part) !== ''));

        if (!preg_match_all('/(?:^|[\[(_\s\/.-])v(\d{5,10})(?=[\]\s_.-]|$)/i', $candidate, $matches)) {
            return [];
        }

        $versions = [];
        foreach ($matches[1] as $version) {
            $versionInt = (int)$version;
            if ($versionInt > 0) {
                $versions[$versionInt] = $versionInt;
            }
        }

        return array_values($versions);
    }

    private function hbUpdateMatchesDeclaredVersion(object $update): bool
    {
        $declaredVersionInt = $this->inferHbVersionInt($update);
        if ($declaredVersionInt <= 0) {
            return false;
        }

        $pathVersionInts = $this->inferHbPathVersionInts($update);
        if ($pathVersionInts === []) {
            return true;
        }

        foreach ($pathVersionInts as $pathVersionInt) {
            if ($pathVersionInt !== $declaredVersionInt) {
                return false;
            }
        }

        return true;
    }

    private function hbUpdateDedupKey(object $update): string
    {
        $titleId = $this->inferHbContentTitleId($update);
        $versionInt = $this->inferHbVersionInt($update);
        $filename = strtolower(trim($this->inferHbFilename($update)));

        return implode('|', [$titleId, $versionInt, $filename]);
    }

    private function hbDlcDedupKey(object $dlc): string
    {
        $titleId = $this->inferHbContentTitleId($dlc);
        $baseTitleId = strtoupper(trim((string)($dlc->base_title_id ?? '')));
        if ($titleId !== '') {
            return implode('|', [$baseTitleId, $titleId]);
        }

        $filename = strtolower(trim($this->inferHbFilename($dlc)));
        return implode('|', [$baseTitleId, $filename]);
    }

    private function isHbDownloadableModel(object $model): bool
    {
        return trim((string)($model->url ?? '')) !== '';
    }

    private function isHbValidUpdate(object $update): bool
    {
        return $this->isHbDownloadableModel($update)
            && trim((string)($update->base_title_id ?? '')) !== ''
            && $this->inferHbContentTitleId($update) !== ''
            && $this->inferHbVersionInt($update) > 0
            && $this->hbUpdateMatchesDeclaredVersion($update);
    }

    private function isHbValidDlc(object $dlc): bool
    {
        return $this->isHbDownloadableModel($dlc)
            && trim((string)($dlc->base_title_id ?? '')) !== ''
            && $this->inferHbContentTitleId($dlc) !== '';
    }

    /** @var array<string,array{image:string,banner:string}> */
    private array $hbBaseAssetsCache = [];

    /**
     * Arte do jogo BASE de um update/DLC. Update e DLC (AddOnContent) não têm
     * Control NCA, então NUNCA têm ícone próprio — a regra é repetir o ícone do
     * base. Memoizado por base_title_id (poucos por request; evita N queries).
     *
     * @return array{image:string,banner:string}
     */
    private function hbBaseAssets(string $baseTitleId): array
    {
        $key = strtoupper(trim($baseTitleId));
        if ($key === '') {
            return ['image' => '', 'banner' => ''];
        }
        if (isset($this->hbBaseAssetsCache[$key])) {
            return $this->hbBaseAssetsCache[$key];
        }
        $base = Game::query()
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$key])
            ->first(['titleid', 'console', 'image', 'banner']);
        $assets = nps_resolve_game_assets(
            titleId: $key,
            console: (string) (($base->console ?? null) ?: 'Switch'),
            image: (string) ($base->image ?? ''),
            banner: (string) ($base->banner ?? '')
        );

        return $this->hbBaseAssetsCache[$key] = [
            'image'  => (string) ($assets['image'] ?? ''),
            'banner' => (string) ($assets['banner'] ?? ''),
        ];
    }

    private function serializeHbUpdate(object $update, string $deviceId): array
    {
        $contentTitleId = $this->inferHbContentTitleId($update);
        $filename = $this->inferHbFilename($update);
        $version = $this->inferHbVersionLabel($update);
        $versionInt = $this->inferHbVersionInt($update);
        $packageFormat = $this->inferHbPackageFormat($update, (string)($update->storage_provider ?? ''));
        $cheatBuildId = app(\App\Services\SwitchCheatResolver::class)
            ->buildIdForVersion((string)($update->base_title_id ?? ''), $versionInt);
        $baseAssets = $this->hbBaseAssets((string)($update->base_title_id ?? ''));

        return [
            'id' => (int)($update->id ?? 0),
            'content_type' => 'update',
            'titleid' => $contentTitleId,
            'program_id' => $contentTitleId,
            'base_title_id' => (string)($update->base_title_id ?? ''),
            'filename' => $filename,
            'name' => (string)($version !== '' ? $version : $filename),
            'version' => $version,
            'version_int' => $versionInt,
            'package_format' => $packageFormat,
            'is_nsz' => $packageFormat === 'nsz',
            'cheat_build_id' => $cheatBuildId,
            'url' => $this->buildHbDownloadUrl("/download/update/{$update->id}", $deviceId),
            'size' => $this->resolvePublishedSize('update', $update),
            // Update não tem Control NCA → sem ícone próprio: repete a arte do base.
            'image' => $baseAssets['image'],
            'banner' => $baseAssets['banner'],
        ];
    }

    private function serializeHbDlc(object $dlc, string $deviceId): array
    {
        $contentTitleId = $this->inferHbContentTitleId($dlc);
        $filename = $this->inferHbFilename($dlc);
        $packageFormat = $this->inferHbPackageFormat($dlc, (string)($dlc->storage_provider ?? ''));
        $name = $this->normalizeHbLabel((string)($dlc->title ?? $dlc->name ?? ''));
        if ($name === '') {
            $name = $filename;
        }

        $baseAssets = $this->hbBaseAssets((string)($dlc->base_title_id ?? ''));

        return [
            'id' => (int)($dlc->id ?? 0),
            'content_type' => 'dlc',
            'titleid' => $contentTitleId,
            'program_id' => $contentTitleId,
            'base_title_id' => (string)($dlc->base_title_id ?? ''),
            'filename' => $filename,
            'name' => $name,
            'package_format' => $packageFormat,
            'is_nsz' => $packageFormat === 'nsz',
            'url' => $this->buildHbDownloadUrl("/download/dlc/{$dlc->id}", $deviceId),
            'size' => $this->resolvePublishedSize('dlc', $dlc),
            // DLC não tem Control NCA → sem ícone próprio: repete a arte do base.
            'image' => $baseAssets['image'],
            'banner' => $baseAssets['banner'],
        ];
    }

    private function serializeHbUpdates(
        iterable $updates,
        string $deviceId,
        bool $preferPremiumProviders = false,
        array $explicitAllowedProviders = [],
        ?int $ownerUserId = null
    ): array
    {
        return $this->orderedHbUpdates($updates, $preferPremiumProviders, true, $explicitAllowedProviders, $ownerUserId)
            ->map(fn($update) => $this->serializeHbUpdate($update, $deviceId))
            ->values()
            ->all();
    }

    private function serializeHbDlcs(
        iterable $dlcs,
        string $deviceId,
        bool $preferPremiumProviders = false,
        array $explicitAllowedProviders = [],
        ?int $ownerUserId = null
    ): array
    {
        return $this->orderedHbDlcs($dlcs, $preferPremiumProviders, true, $explicitAllowedProviders, $ownerUserId)
            ->map(fn($dlc) => $this->serializeHbDlc($dlc, $deviceId))
            ->values()
            ->all();
    }

    private function hbProviderPriority(?string $provider, bool $preferPremiumProviders): int
    {
        $normalized = StorageProviderCatalog::normalize($provider);

        if ($preferPremiumProviders) {
            return match ($normalized) {
                'b2' => 0,
                default => 5,
            };
        }

        return match ($normalized) {
            'google' => 0,
            'onedrive' => 1,
            'b2' => 2,
            default => 5,
        };
    }

    private function orderedHbUpdates(
        iterable $updates,
        bool     $preferPremiumProviders = false,
        bool     $respectUnavailableCache = true,
        array    $explicitAllowedProviders = [],
        ?int     $ownerUserId = null
    ): \Illuminate\Support\Collection
    {
        $normalizedExplicitProviders = collect($explicitAllowedProviders)
            ->map(fn($provider) => StorageProviderCatalog::normalize((string)$provider))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return collect($updates)
            ->filter(fn($update) => $this->isHbValidUpdate($update))
            ->filter(fn($update) => $ownerUserId === null || (int) ($update->user_id ?? 0) === $ownerUserId)
            ->filter(function ($update) use ($preferPremiumProviders, $normalizedExplicitProviders) {
                $provider = strtolower(trim((string)($update->storage_provider ?? '')));
                $allowedProviders = !empty($normalizedExplicitProviders)
                    ? $normalizedExplicitProviders
                    : ($preferPremiumProviders
                    ? StorageProviderCatalog::premium()
                    : StorageProviderCatalog::community());

                return in_array($provider, $allowedProviders, true);
            })
            ->filter(fn($update) => !$respectUnavailableCache || !$this->isHbTemporarilyUnavailable('update', (int)($update->id ?? 0)))
            ->sort(function ($left, $right) use ($preferPremiumProviders) {
                $versionCmp = $this->inferHbVersionInt($right) <=> $this->inferHbVersionInt($left);
                if ($versionCmp !== 0) {
                    return $versionCmp;
                }

                $providerCmp = $this->hbProviderPriority(
                        (string)($left->storage_provider ?? ''),
                        $preferPremiumProviders
                    ) <=> $this->hbProviderPriority(
                        (string)($right->storage_provider ?? ''),
                        $preferPremiumProviders
                    );
                if ($providerCmp !== 0) {
                    return $providerCmp;
                }

                return (int)($right->id ?? 0) <=> (int)($left->id ?? 0);
            })
            ->unique(fn($update) => $this->hbUpdateDedupKey($update))
            ->values();
    }

    private function orderedHbDlcs(
        iterable $dlcs,
        bool     $preferPremiumProviders = false,
        bool     $respectUnavailableCache = true,
        array    $explicitAllowedProviders = [],
        ?int     $ownerUserId = null
    ): \Illuminate\Support\Collection
    {
        $normalizedExplicitProviders = collect($explicitAllowedProviders)
            ->map(fn($provider) => StorageProviderCatalog::normalize((string)$provider))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return collect($dlcs)
            ->filter(fn($dlc) => $this->isHbValidDlc($dlc))
            ->filter(fn($dlc) => $ownerUserId === null || (int) ($dlc->user_id ?? 0) === $ownerUserId)
            ->filter(function ($dlc) use ($preferPremiumProviders, $normalizedExplicitProviders) {
                $provider = strtolower(trim((string)($dlc->storage_provider ?? '')));
                $allowedProviders = !empty($normalizedExplicitProviders)
                    ? $normalizedExplicitProviders
                    : ($preferPremiumProviders
                    ? StorageProviderCatalog::premium()
                    : StorageProviderCatalog::community());

                return in_array($provider, $allowedProviders, true);
            })
            ->filter(fn($dlc) => !$respectUnavailableCache || !$this->isHbTemporarilyUnavailable('dlc', (int)($dlc->id ?? 0)))
            ->sort(function ($left, $right) use ($preferPremiumProviders) {
                $providerCmp = $this->hbProviderPriority(
                        (string)($left->storage_provider ?? ''),
                        $preferPremiumProviders
                    ) <=> $this->hbProviderPriority(
                        (string)($right->storage_provider ?? ''),
                        $preferPremiumProviders
                    );
                if ($providerCmp !== 0) {
                    return $providerCmp;
                }

                return (int)($right->id ?? 0) <=> (int)($left->id ?? 0);
            })
            ->unique(fn($dlc) => $this->hbDlcDedupKey($dlc))
            ->values();
    }

    private function isHbTemporarilyUnavailable(string $type, int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        return (bool)Cache::get($this->hbUnavailableContentCacheKey($type, $id), false);
    }

    private function hbUnavailableContentCacheKey(string $type, int $id): string
    {
        return 'hb:content:unavailable:' . strtolower(trim($type)) . ':' . $id;
    }

    private function fetchB2GamePayloadByBaseTitleId(string $baseTitleId): ?array
    {
        $titleId = nps_normalize_titleid($baseTitleId);
        if ($titleId === null) {
            return null;
        }

        return null;
    }

    private function extractPathFromUrl(?string $url): string
    {
        return (string)parse_url((string)$url, PHP_URL_PATH);
    }

    private function resolveApiStorageProviderFromUrl(?string $url, string $fallback = 'b2'): string
    {
        return 'b2';
    }

    private function inferProgramIdFromPayload(array $item): string
    {
        $id = nps_normalize_titleid((string)($item['id'] ?? ''));
        if ($id !== null) {
            return $id;
        }

        $source = rawurldecode((string)($item['url'] ?? '') . ' ' . (string)($item['name'] ?? ''));
        if (preg_match('/([A-F0-9]{16})/i', $source, $matches)) {
            return strtoupper($matches[1]);
        }

        return '';
    }

    private function inferVersionIntFromPayload(array $item): int
    {
        $source = rawurldecode((string)($item['url'] ?? '') . ' ' . (string)($item['name'] ?? ''));
        if (preg_match('/\bv(\d+)\b/i', $source, $matches)) {
            return (int)$matches[1];
        }

        return 0;
    }

    private function inferSizeBytesFromPayload(array $item): int
    {
        $size = trim((string)($item['size'] ?? ''));
        if ($size === '') {
            return 0;
        }

        if (!preg_match('/([\d\.]+)\s*(KB|MB|GB)/i', $size, $matches)) {
            return 0;
        }

        $value = (float)$matches[1];
        $unit = strtoupper($matches[2]);

        return match ($unit) {
            'KB' => (int)round($value * 1024),
            'MB' => (int)round($value * 1024 * 1024),
            'GB' => (int)round($value * 1024 * 1024 * 1024),
            default => 0,
        };
    }

    private function inferDisplayNameFromPayload(array $item): string
    {
        $name = trim((string)($item['name'] ?? ''));
        if ($name !== '') {
            return $name;
        }

        $path = $this->extractPathFromUrl((string)($item['url'] ?? ''));
        $filename = rawurldecode(basename($path));
        $filename = preg_replace('/\.[A-Za-z0-9]{2,5}$/', '', $filename) ?: $filename;
        $filename = preg_replace('/\[[^\]]+\]/', ' ', $filename) ?: $filename;
        return trim((string)preg_replace('/\s+/', ' ', $filename));
    }

    private function syncB2ChildrenByBaseTitleIds(iterable $baseTitleIds): void
    {
        foreach (collect($baseTitleIds)->map(fn($id) => nps_normalize_titleid((string)$id))->filter()->unique() as $titleId) {
            $payload = $this->fetchB2GamePayloadByBaseTitleId((string)$titleId);
            if (!is_array($payload)) {
                continue;
            }

            $baseTitleId = nps_normalize_titleid((string)data_get($payload, 'game.id')) ?? $titleId;

            foreach ((array)($payload['updates'] ?? []) as $update) {
                if (!is_array($update)) {
                    continue;
                }

                $programId = $this->inferProgramIdFromPayload($update);
                $versionInt = $this->inferVersionIntFromPayload($update);
                $path = $this->extractPathFromUrl((string)($update['url'] ?? ''));
                $storageProvider = $this->resolveApiStorageProviderFromUrl((string)($update['url'] ?? ''), 'b2');
                $persistPath = $storageProvider === 'b2' ? ltrim($path, '/') : $path;

                if ($programId === '' || $persistPath === '') {
                    continue;
                }

                $sizeBytes = $this->inferSizeBytesFromPayload($update);

                $row = GameUpdate::firstOrNew([
                    'base_title_id' => $baseTitleId,
                    'program_id' => $programId,
                    'version_int' => $versionInt,
                    'storage_provider' => $storageProvider,
                ]);

                $row->forceFill([
                    'filename' => basename($persistPath),
                    'url' => $persistPath,
                    'drive_file_id' => $persistPath,
                    'bunny_url' => $persistPath,
                    'fileSize' => $sizeBytes,
                    'size_bytes' => $sizeBytes,
                    'version' => '[v' . $versionInt . ']',
                ])->save();
            }

            foreach ((array)($payload['dlcs'] ?? []) as $dlc) {
                if (!is_array($dlc)) {
                    continue;
                }

                $programId = $this->inferProgramIdFromPayload($dlc);
                $path = $this->extractPathFromUrl((string)($dlc['url'] ?? ''));
                $storageProvider = $this->resolveApiStorageProviderFromUrl((string)($dlc['url'] ?? ''), 'b2');
                $persistPath = $storageProvider === 'b2' ? ltrim($path, '/') : $path;
                if ($programId === '' || $persistPath === '') {
                    continue;
                }

                $sizeBytes = $this->inferSizeBytesFromPayload($dlc);

                $row = GameDlc::firstOrNew([
                    'base_title_id' => $baseTitleId,
                    'program_id' => $programId,
                    'storage_provider' => $storageProvider,
                ]);

                $row->forceFill([
                    'filename' => basename($persistPath),
                    'url' => $persistPath,
                    'drive_file_id' => $persistPath,
                    'bunny_url' => $persistPath,
                    'fileSize' => $sizeBytes,
                    'size_bytes' => $sizeBytes,
                    'name' => $this->inferDisplayNameFromPayload($dlc),
                ])->save();
            }
        }
    }

    private function userHasSwitchGames(int $userId): bool
    {
        return Game::query()
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->whereRaw('LOWER(TRIM(console)) = ?', ['switch'])
            ->exists();
    }

    private function resolvePublishedSize(string $entityType, object $model): int
    {
        $dbSize = (int)($model->fileSize ?? 0);
        if ($dbSize > 0) {
            return $dbSize;
        }

        return max(0, (int)($model->size_bytes ?? 0));
    }

    private function expandConsoleAliases(string $console): array
    {
        $key = strtolower(trim($console));
        if ($key === '') return [];

        $aliases = [
            'switch' => ['switch'],
            'gb' => ['gb', 'game boy', 'gameboy'],
            'game boy' => ['game boy', 'gb', 'gameboy'],
            'gameboy' => ['gameboy', 'game boy', 'gb'],
            'gameboy color' => ['gameboy color', 'game boy color', 'gbc'],
            'game boy color' => ['game boy color', 'gameboy color', 'gbc'],
            'gbc' => ['gbc', 'game boy color', 'gameboy color'],
            'gameboy advance' => ['gameboy advance', 'game boy advance', 'gba'],
            'game boy advance' => ['game boy advance', 'gameboy advance', 'gba'],
            'gba' => ['gba', 'game boy advance', 'gameboy advance'],
        ];

        return array_values(array_unique($aliases[$key] ?? [$key]));
    }

    private function normalizedConsoleSqlExpr(): \Illuminate\Database\Query\Expression
    {
        return DB::raw("LOWER(REPLACE(REPLACE(REPLACE(REPLACE(TRIM(COALESCE(console, '')), ' ', ''), '-', ''), '_', ''), '.', ''))");
    }

    private function normalizeConsoleAliasTokens(array $aliases): array
    {
        return collect($aliases)
            ->map(fn($alias) => strtolower((string)$alias))
            ->map(fn($alias) => preg_replace('/[^a-z0-9]/', '', $alias) ?? '')
            ->filter(fn($alias) => $alias !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function humanConsoleLabel(string $console): string
    {
        $value = trim($console);
        if ($value === '') return 'Switch';

        return match (strtolower($value)) {
            'gb', 'game boy', 'gameboy' => 'GameBoy',
            'gbc', 'game boy color', 'gameboy color' => 'Game Boy Color',
            'gba', 'game boy advance', 'gameboy advance' => 'Game Boy Advance',
            default => $value,
        };
    }

    public function ticket(Request $req)
    {
        $auth = $this->deviceAuth->check($req, needApproved: true);
        if (!$auth['ok']) {
            return $this->hbErrorResponse((string)$auth['error'], $auth['code'] ?? 400, DeviceAuth::errorPayload($auth));
        }
        $requester = $auth['user'];
        if (!$requester) {
            return $this->hbErrorResponse('user_not_found', 404);
        }
        $libraryMode = $this->resolveHbLibraryMode($req, $requester);
        $allowedProviders = $this->providersForLibraryMode($libraryMode);
        // Download NAO tem mais gate de premium. Enquanto a distribuição era nossa
        // (B2), liberar o catálogo custava banda por download e por isso dependia de
        // assinatura. Com torrent os bytes não passam por nós, então o custo sumiu e
        // a trava perdeu o motivo. Premium hoje vale por serviço online e save nativo
        // — que têm gate próprio, em outro caminho (online-access / OlscSave).
        $effectiveAllowedProviders = array_values(array_unique(array_merge(
            $allowedProviders,
            StorageProviderCatalog::premium()
        )));
        $preferPremium = $libraryMode === 'premium';
        if ($libraryMode === 'community') {
            $versionGate = $this->communityLibraryVersionGateResult($auth);
            if ($versionGate !== null) {
                return $this->hbErrorResponse((string)$versionGate['error'], (int)($versionGate['code'] ?? 426), DeviceAuth::errorPayload($versionGate));
            }
        }

        [$type, $id] = $this->resolveTicketTarget($req);
        if (!$type || !$id) {
            Log::warning('hb_ticket_invalid_target', [
                'device_id' => (string)($auth['device_id'] ?? ''),
                'type_input' => (string)$req->input('type', ''),
                'id_input' => (string)$req->input('id', ''),
                'download_url_input' => (string)$req->input('download_url', ''),
                'content_type' => (string)$req->header('Content-Type', ''),
                'raw_body' => (string)$req->getContent(),
            ]);
            $directTicket = $this->buildSysmoduleDirectTicketPayload($req, $auth);
            if ($directTicket !== null) {
                return response()->json(
                    $this->normalizeTicketSuccessPayload($directTicket),
                    200,
                    [],
                    JSON_UNESCAPED_SLASHES
                );
            }

            return $this->hbErrorResponse('invalid_ticket_target', 400);
        }

        $model = match ($type) {
            'game' => Game::find($id),
            'update' => GameUpdate::find($id),
            'dlc' => GameDlc::find($id),
            default => null,
        };

        if (!$model) {
            return $this->hbErrorResponse('file_not_found', 404);
        }

        $baseGame = $this->resolveHbBaseGameForRequest($type, $model, $requester);
        if (!$baseGame) {
            return $this->hbErrorResponse('game_not_found', 404);
        }

        $hasAccess = $this->canRequesterAccessHbGame($requester, $baseGame);
        if (!$hasAccess) {
            return $this->hbErrorResponse('forbidden', 403);
        }

        $owner = $this->resolveOwnerForDownloadable($type, $model, $baseGame);
        $effectiveModel = $model;
        $effectiveBase = $baseGame;

        if (!$owner || !$this->ownerHasRefreshToken($owner, (string)($model->storage_provider ?: $baseGame->storage_provider ?: 'google'))) {
            [$fallbackModel, $fallbackBase, $fallbackOwner] = $this->resolveMirrorTicketFallback(
                $type,
                $model,
                $baseGame,
                $preferPremium
            );
            if ($fallbackModel && $fallbackBase && $fallbackOwner) {
                $effectiveModel = $fallbackModel;
                $effectiveBase = $fallbackBase;
                $owner = $fallbackOwner;
            }
        }

        if (!$owner) {
            return $this->hbErrorResponse('owner_not_found', 404);
        }

        $fileId = (string)($effectiveModel->url ?: $effectiveModel->drive_file_id);
        if ($fileId === '') {
            [$fallbackModel, $fallbackBase, $fallbackOwner] = $this->resolveMirrorTicketFallback(
                $type,
                $effectiveModel,
                $effectiveBase,
                $preferPremium
            );

            if ($fallbackModel && $fallbackBase && $fallbackOwner) {
                $effectiveModel = $fallbackModel;
                $effectiveBase = $fallbackBase;
                $owner = $fallbackOwner;
                $fileId = (string)($effectiveModel->url ?: $effectiveModel->drive_file_id);
            }

            if ($fileId === '') {
                [$titleFallbackModel, $titleFallbackBase, $titleFallbackOwner] = $this->resolveTitleIdMirrorFallback(
                    $type,
                    $effectiveModel,
                    $effectiveBase,
                    $preferPremium
                );

                if ($titleFallbackModel && $titleFallbackBase && $titleFallbackOwner) {
                    $effectiveModel = $titleFallbackModel;
                    $effectiveBase = $titleFallbackBase;
                    $owner = $titleFallbackOwner;
                    $fileId = (string)($effectiveModel->url ?: $effectiveModel->drive_file_id);
                }
            }

            if ($fileId === '') {
                Log::warning('hb_ticket_missing_file_id_after_fallback', [
                    'device_id' => (string)($auth['device_id'] ?? ''),
                    'type' => $type,
                    'id' => (int)$id,
                    'title_id' => (string)($this->inferHbContentTitleId($effectiveModel) ?: ($effectiveBase->titleid ?? '')),
                    'provider' => strtolower(trim((string)($effectiveModel->storage_provider ?: $effectiveBase->storage_provider ?: ''))),
                ]);
                return $this->hbErrorResponse('missing_file_id', 422);
            }
        }

        $provider = (string)($effectiveModel->storage_provider ?: $effectiveBase->storage_provider ?: 'google');
        $providerNormalized = strtolower(trim((string)$provider));

        // Todo o catálogo é B2. Não há mais distinção de provider por modo de biblioteca.

        if (!in_array($providerNormalized, $effectiveAllowedProviders, true)) {
            [$premiumModel, $premiumBase, $premiumOwner] = $this->resolveMirrorTicketFallback(
                $type,
                $effectiveModel,
                $effectiveBase,
                $preferPremium
            );

            if ($premiumModel && $premiumBase && $premiumOwner) {
                $premiumProvider = strtolower(trim((string)($premiumModel->storage_provider ?: $premiumBase->storage_provider ?: '')));
                if (in_array($premiumProvider, $effectiveAllowedProviders, true)) {
                    $effectiveModel = $premiumModel;
                    $effectiveBase = $premiumBase;
                    $owner = $premiumOwner;
                    $provider = (string)($effectiveModel->storage_provider ?: $effectiveBase->storage_provider ?: 'google');
                    $fileId = (string)($effectiveModel->url ?: $effectiveModel->drive_file_id);
                }
            }
        }

        // Se for premium e existir versão B2 ativa, força B2
        // ======================================================
// PREMIUM FORCE LOGIC (corrigido e otimizado)
// ======================================================

        if ($preferPremium && (int)$baseGame->user_id !== (int)$requester->id) {

            $currentProvider = strtolower((string)$provider);

            // Se já for premium storage, NÃO faz lookup de mirror
            if (!in_array($currentProvider, $effectiveAllowedProviders, true)) {

                $premiumMirror = $this->mirrorService
                    ->activeMirrorsByTitleId((string)$baseGame->titleid, null, 5, $effectiveAllowedProviders)
                    ->first(fn($share) => in_array(
                        strtolower((string)$share->game->storage_provider),
                        $effectiveAllowedProviders,
                        true
                    )
                    );

                if ($premiumMirror && $premiumMirror->game) {

                    $mirrorBase = $premiumMirror->game;
                    $candidate = $this->resolveMirrorContentCandidate($mirrorBase, $type, $model);

                    if ($candidate && !empty($candidate->url)) {

                        $effectiveModel = $candidate;
                        $provider = strtolower((string)$candidate->storage_provider);
                        $fileId = (string)$candidate->url;
                    }
                }
            }
        }

        $providerNormalized = strtolower(trim((string)$provider));
        if (!in_array($providerNormalized, $effectiveAllowedProviders, true)) {
            [$fallbackModel, $fallbackBase, $fallbackOwner] = $this->resolveMirrorTicketFallback(
                $type,
                $effectiveModel,
                $effectiveBase,
                $preferPremium
            );

            if ($fallbackModel && $fallbackBase && $fallbackOwner) {
                $effectiveModel = $fallbackModel;
                $effectiveBase = $fallbackBase;
                $owner = $fallbackOwner;
                $provider = (string)($effectiveModel->storage_provider ?: $effectiveBase->storage_provider ?: 'google');
                $fileId = (string)($effectiveModel->url ?: $effectiveModel->drive_file_id);
            }
        }

        if ($fileId === '') {
            [$titleFallbackModel, $titleFallbackBase, $titleFallbackOwner] = $this->resolveTitleIdMirrorFallback(
                $type,
                $effectiveModel,
                $effectiveBase,
                $preferPremium
            );

            if ($titleFallbackModel && $titleFallbackBase && $titleFallbackOwner) {
                $effectiveModel = $titleFallbackModel;
                $effectiveBase = $titleFallbackBase;
                $owner = $titleFallbackOwner;
                $provider = (string)($effectiveModel->storage_provider ?: $effectiveBase->storage_provider ?: 'google');
                $fileId = (string)($effectiveModel->url ?: $effectiveModel->drive_file_id);
            }
        }

        if ($fileId === '') {
            Log::warning('hb_ticket_missing_file_id_final_guard', [
                'device_id' => (string)($auth['device_id'] ?? ''),
                'type' => $type,
                'id' => (int)$id,
                'title_id' => (string)($this->inferHbContentTitleId($effectiveModel) ?: ($effectiveBase->titleid ?? '')),
                'provider' => strtolower(trim((string)($effectiveModel->storage_provider ?: $effectiveBase->storage_provider ?: ''))),
            ]);
            return $this->hbErrorResponse('missing_file_id', 422);
        }

        $providerNormalizedForAvailability = strtolower(trim((string)$provider));
        $packageFormat = $this->inferHbPackageFormat($effectiveModel, $providerNormalizedForAvailability);

        // ── Título servido por TORRENT ────────────────────────────────────────
        // Atalho ANTES das guardas de B2: o pacote vem do swarm, não do nosso
        // storage, então nada do caminho B2 se aplica — nem a regra de que
        // provider=b2 só aceita .nsp (torrent entrega .nsz o tempo todo, e o
        // NcaWriter descomprime). Sem isto o ticket morre em 422 antes mesmo de
        // saber que existe torrent.
        $torrentTicket = $this->buildTorrentOnlyTicket($effectiveModel, $effectiveBase, $packageFormat);
        if ($torrentTicket !== null) {
            return response()->json(
                $this->normalizeTicketSuccessPayload($torrentTicket),
                200, [], JSON_UNESCAPED_SLASHES
            );
        }

        if ($providerNormalizedForAvailability === 'b2' && $packageFormat !== 'nsp') {
            Log::warning('hb_ticket_invalid_b2_package_format', [
                'device_id' => (string)($auth['device_id'] ?? ''),
                'type' => $type,
                'id' => (int)$id,
                'provider' => $providerNormalizedForAvailability,
                'package_format' => $packageFormat,
            ]);
            return $this->hbErrorResponse('invalid_package_format', 422);
        }

        // B2 suporta todos os formatos; nenhum bloqueio adicional necessário aqui.

        if (!in_array($providerNormalizedForAvailability, $effectiveAllowedProviders, true)) {
            Log::warning('hb_ticket_library_provider_guard_blocked_invalid_source', [
                'device_id' => (string)($auth['device_id'] ?? ''),
                'type' => $type,
                'id' => (int)$id,
                'provider' => $providerNormalizedForAvailability,
                'library_mode' => $libraryMode,
                'allowed_providers' => $effectiveAllowedProviders,
                'title_id' => (string)($this->inferHbContentTitleId($effectiveModel) ?: ($effectiveBase->titleid ?? '')),
            ]);
            return $this->hbErrorResponse('file_not_found_anywhere', 404);
        }

        // Probe universal: Valida o link independente do provedor (B2, WD, GDrive, OneDrive, etc)
        if (!$this->isTicketSourceAccessible($owner, $providerNormalizedForAvailability, $fileId, $effectiveModel)) {
            Log::warning('hb_ticket_source_missing_or_broken', [
                'device_id' => (string)($auth['device_id'] ?? ''),
                'provider' => $providerNormalizedForAvailability,
                'file_id' => $fileId,
                'type' => $type,
                'id' => $id,
                'info' => 'Source probe failed; attempting mirror fallback.'
            ]);

            [$fallbackModel, $fallbackBase, $fallbackOwner] = $this->resolveMirrorTicketFallback(
                $type,
                $effectiveModel,
                $effectiveBase,
                $preferPremium
            );

            if ($fallbackModel && $fallbackBase && $fallbackOwner) {
                $effectiveModel = $fallbackModel;
                $effectiveBase = $fallbackBase;
                $owner = $fallbackOwner;
                $provider = (string)($effectiveModel->storage_provider ?: $effectiveBase->storage_provider ?: 'google');
                $providerNormalizedForAvailability = strtolower(trim((string)$provider));
                $fileId = (string)($effectiveModel->url ?: $effectiveModel->drive_file_id);
            } else {
                $errorCode = match ($providerNormalizedForAvailability) {
                    'google' => 'gdrive_file_not_found',
                    'onedrive' => 'onedrive_file_not_found',
                    default => 'file_not_found',
                };

                return $this->hbErrorResponse($errorCode, 404);
            }
        }


        $deviceId = (string)($auth['device_id'] ?? '');
        $consistencyError = $this->enforceTicketInstallSourceConsistency(
            $deviceId,
            $type,
            $effectiveModel,
            $effectiveBase,
            $providerNormalizedForAvailability,
            $libraryMode
        );
        if ($consistencyError !== null) {
            return $consistencyError;
        }

        $fileSizeBytes = $this->resolvePublishedSize($type, $effectiveModel);
        $providerNormalized = strtolower(trim((string)$provider));
        $shouldEnforceBandwidth = true;
        $grantMeta = $this->buildTicketGrantMeta(
            $requester,
            $deviceId,
            $fileId,
            $fileSizeBytes,
            $shouldEnforceBandwidth
        );
        if (isset($grantMeta['__error'])) {
            return $this->hbErrorResponse((string)$grantMeta['__error'], (int)($grantMeta['__status'] ?? 429));
        }
        $dlcModMeta = $this->buildDlcModMeta($type, $effectiveModel, $effectiveBase, $auth);

        if (in_array($providerNormalized, ['b2'], true)) {
            if ($provider === 'b2') {
                $b2Path = (string)$effectiveModel->url;
                if ($b2Path === '') {
                    return $this->hbErrorResponse('missing_b2_path', 422);
                }
                $b2SignedTtl = $this->resolvePremiumSignedUrlTtlSeconds($fileSizeBytes, 'b2');
                $signedSource = $this->resolvePremiumSignedLinkSource();

                try {
                    /** @var B2StorageProvider $b2Provider */
                    $b2Provider = app(B2StorageProvider::class);
                    $signed = $b2Provider->generateLocalUrl($b2Path, $b2SignedTtl)
                        ?? ($signedSource === 'b2'
                            ? $b2Provider->temporaryOriginUrl($b2Path, $b2SignedTtl)
                            : $b2Provider->generateCdnUrl($b2Path, $b2SignedTtl));
                    Log::debug('FINAL_DOWNLOAD_URL', [
                        'flow' => 'hb_ticket_b2',
                        'provider' => 'b2',
                        'signed_source' => $signedSource,
                        'download_type' => $type,
                        'download_id' => (int)$id,
                        'path' => $b2Path,
                        'url' => $signed,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('hb_ticket_download_resolution_failed', [
                        'device_id' => (string)($auth['device_id'] ?? ''),
                        'title_id' => (string)($this->inferHbContentTitleId($effectiveModel) ?: ($effectiveBase->titleid ?? '')),
                        'task_id' => trim((string)$req->input('task_id', '')),
                        'provider' => 'b2',
                        'signed_ttl_seconds' => $b2SignedTtl,
                        'error' => $e->getMessage(),
                    ]);
                    return $this->hbErrorResponse('download_resolution_failed', 422);
                }

                $isCommunityMode = $libraryMode === 'community';
                $ticketPayload = [
                    'ok' => true,
                    // Premium AUTORITATIVO do usuário — o app usa isto pra decidir
                    // o cap (não o catálogo nem config local). Premium = sem cap.
                    'premium_user' => $requester->hasReachedAnnualSupport(),
                    'provider' => $isCommunityMode ? 'community' : 'b2',
                    'library_mode' => $libraryMode,
                    'package_format' => $packageFormat,
                    'is_nsz' => $packageFormat === 'nsz',
                    'direct' => true,
                    'requires_proxy' => false,
                    'download_url' => $signed,
                ];
                $manifestHints = $this->buildBunnyManifestMetaPathHints($type, $effectiveModel, $effectiveBase, $b2Path);
                $manifestPayload = $this->buildBunnyInstallManifestForTicket($b2Path, $manifestHints, $requester, 'b2');
                if (is_array($manifestPayload)) {
                    $ticketPayload = array_merge($ticketPayload, $manifestPayload);
                } else {
                    // Sem manifest bunny (meta.json) → serve o manifest v3 (chunk)
                    // pra o app baixar por chunk. Essencial pros chunkados que
                    // tiveram o NSP deletado (download_url=NSP daria 404).
                    $v3Manifest = $this->buildV3ChunkManifestForTicket($b2Path);
                    if ($v3Manifest) {
                        // Mantém o download_url — o app EXIGE url não-vazia, senão
                        // dá download_internal_error → "Rede fraca". O manifest
                        // dirige o chunk install; o NSP é só fallback.
                        $ticketPayload = array_merge($ticketPayload, $v3Manifest);
                    }
                }
                // --- OVERRIDE CANÔNICO (games/<baseTid>.json) ---------------------
                // Fonte única de verdade: se o índice canônico diz que o raw NSP foi
                // deletado (0-byte), aponta o download_url pro manifest de chunk — NUNCA
                // pro .nsp morto (que dava 404 → loop "erro/processando", ex.: Zelda
                // Echoes). Ausente → comportamento inalterado (rollout gradual seguro).
                try {
                    $canon = $this->readCanonicalTitle((string)($effectiveBase->titleid ?? ''));
                    if (is_array($canon) && is_array($canon['resolver'] ?? null)) {
                        $hint = null;
                        if ($type === 'dlc') {
                            $dlcTid = strtoupper((string)($this->inferHbContentTitleId($effectiveModel) ?: ''));
                            $hint = $canon['resolver']['dlcs'][$dlcTid]
                                ?? ($canon['resolver']['dlcs'][strtolower($dlcTid)] ?? null);
                        } else {
                            $hint = $canon['resolver'][$type] ?? null;
                        }
                        if (is_array($hint)) {
                            $ticketPayload['canonical_flow'] = (string)($hint['flow'] ?? '');
                            if (($hint['download_url_target'] ?? '') === 'chunk_manifest') {
                                $chunkUrl = $ticketPayload['chunk_manifest_url'] ?? null;
                                if (is_string($chunkUrl) && $chunkUrl !== '') {
                                    $ticketPayload['download_url'] = $chunkUrl;
                                    $ticketPayload['raw_nsp_unusable'] = true;
                                }
                            }
                            if (($hint['issue'] ?? '') === 'manifest_truncated') {
                                $ticketPayload['manifest_repairing'] = true;
                            }
                            Log::debug('FINAL_DOWNLOAD_URL', [
                                'flow' => 'canonical_override',
                                'download_type' => $type,
                                'download_id' => (int)$id,
                                'title_id' => (string)($effectiveBase->titleid ?? ''),
                                'canonical_flow' => $ticketPayload['canonical_flow'] ?? null,
                                'download_url' => $ticketPayload['download_url'] ?? null,
                            ]);
                        }
                    }
                } catch (\Throwable $e) {
                    // canônico ausente/erro → comportamento inalterado
                }
                // [modelo torrent] SEM cap de velocidade. A biblioteca e gratuita
                // para todos e nao existe mais distincao premium/comunitaria: os
                // bytes vem do swarm, nao de banda nossa, entao limitar so piorava
                // a experiencia sem economizar nada. O premium foi realocado para
                // os testes de servidores online.
                return response()->json($this->normalizeTicketSuccessPayload(
                    $ticketPayload + $dlcModMeta + $grantMeta
                ), 200, [], JSON_UNESCAPED_SLASHES);
            }
        }

        if (in_array($provider, StorageProviderCatalog::premium(), true)) {
            if ($provider === 'b2') {
                $b2Path = (string)$effectiveModel->url;
                if ($b2Path === '') {
                    return $this->hbErrorResponse('missing_b2_path', 422);
                }
                $b2SignedTtl = $this->resolvePremiumSignedUrlTtlSeconds($fileSizeBytes, 'b2');
                $signedSource = $this->resolvePremiumSignedLinkSource();

                try {
                    /** @var B2StorageProvider $b2Provider */
                    $b2Provider = app(B2StorageProvider::class);
                    $signed = $b2Provider->generateLocalUrl($b2Path, $b2SignedTtl)
                        ?? ($signedSource === 'b2'
                            ? $b2Provider->temporaryOriginUrl($b2Path, $b2SignedTtl)
                            : $b2Provider->generateCdnUrl($b2Path, $b2SignedTtl));
                    Log::debug('FINAL_DOWNLOAD_URL', [
                        'flow' => 'hb_ticket_b2',
                        'provider' => 'b2',
                        'signed_source' => $signedSource,
                        'download_type' => $type,
                        'download_id' => (int)$id,
                        'path' => $b2Path,
                        'url' => $signed,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('hb_ticket_download_resolution_failed', [
                        'device_id' => (string)($auth['device_id'] ?? ''),
                        'title_id' => (string)($this->inferHbContentTitleId($effectiveModel) ?: ($effectiveBase->titleid ?? '')),
                        'task_id' => trim((string)$req->input('task_id', '')),
                        'provider' => 'b2',
                        'signed_ttl_seconds' => $b2SignedTtl,
                        'error' => $e->getMessage(),
                    ]);
                    return $this->hbErrorResponse('download_resolution_failed', 422);
                }

                $isCommunityMode = $libraryMode === 'community';
                $fallbackPayload = [
                    'ok' => true,
                    'premium_user' => $requester->hasReachedAnnualSupport(),
                    'provider' => $isCommunityMode ? 'community' : 'b2',
                    'library_mode' => $libraryMode,
                    'direct' => true,
                    'requires_proxy' => false,
                    'download_url' => $signed,
                ];
                $manifestHints = $this->buildBunnyManifestMetaPathHints($type, $effectiveModel, $effectiveBase, $b2Path);
                $manifestPayload = $this->buildBunnyInstallManifestForTicket($b2Path, $manifestHints, $requester, 'b2');
                if (is_array($manifestPayload)) {
                    $fallbackPayload = array_merge($fallbackPayload, $manifestPayload);
                } else {
                    $v3Manifest = $this->buildV3ChunkManifestForTicket($b2Path);
                    if ($v3Manifest) {
                        // Mantém o download_url (o app exige url não-vazia).
                        $fallbackPayload = array_merge($fallbackPayload, $v3Manifest);
                    }
                }
                // [modelo torrent] SEM cap de velocidade — ver comentario acima.
                return response()->json($this->normalizeTicketSuccessPayload(
                    $fallbackPayload + $dlcModMeta + $grantMeta
                ), 200, [], JSON_UNESCAPED_SLASHES);
            }

        }

        // Fallback heurístico: IDs compostos do OneDrive costumam vir como "driveId!itemId".
        if (str_contains($fileId, '!') && $provider !== 'onedrive') {
            $provider = 'onedrive';
        }

        if ($provider === 'onedrive') {
            $tokenData = json_decode((string)$owner->onedrive_token, true) ?: [];
            $refreshToken = (string)($tokenData['refresh_token'] ?? '');

            return response()->json($this->normalizeTicketSuccessPayload([
                    'ok' => true,
                    'provider' => 'onedrive',
                    'file_id' => $fileId,
                    'filename' => (string)($effectiveModel->filename ?? "file_{$fileId}"),
                    'onedrive_api_url' => "https://graph.microsoft.com/v1.0/me/drive/items/{$fileId}/content",
                    'oauth' => [
                        'token_endpoint' => 'https://login.microsoftonline.com/common/oauth2/v2.0/token',
                        'client_id' => (string) config('services.onedrive.client_id', ''),
                        'client_secret' => (string) config('services.onedrive.client_secret', ''),
                        'refresh_token' => $refreshToken,
                        'scope' => 'Files.ReadWrite.All offline_access User.Read',
                    ],
                    'download_url' => $this->buildHbDownloadUrl("/download/{$type}/{$id}", (string)($auth['device_id'] ?? '')),
                    'legacy_oauth_removed' => false,
                ] + $dlcModMeta + $grantMeta));
        }

        if ($provider !== 'google') {
            return response()->json($this->normalizeTicketSuccessPayload([
                    'ok' => true,
                    'provider' => $provider,
                    'file_id' => $fileId,
                    'filename' => (string)($effectiveModel->filename ?? "file_{$fileId}"),
                ] + $dlcModMeta + $grantMeta));
        }

        return response()->json(
            $this->normalizeTicketSuccessPayload(
                $this->buildGoogleTicketPayload($owner, $effectiveModel, $fileId, $type, $id, $auth, $dlcModMeta + $grantMeta)
            )
        );
    }

    private function normalizeWdDownloadUrl(?string $rawUrl): ?string
    {
        $candidate = trim((string)$rawUrl);
        if ($candidate === '') {
            return null;
        }

        if (filter_var($candidate, FILTER_VALIDATE_URL) !== false) {
            return $candidate;
        }

        $encoded = preg_replace_callback(
            '/[^A-Za-z0-9\-._~:\/?#\[\]@!$&\'()*+,;=%]/',
            static fn(array $m): string => rawurlencode($m[0]),
            $candidate
        );

        if (!is_string($encoded) || $encoded === '') {
            return null;
        }

        return filter_var($encoded, FILTER_VALIDATE_URL) !== false ? $encoded : null;
    }

    private function buildGoogleTicketPayload(User $owner, object $effectiveModel, string $fileId, string $type, int $id, array $auth, array $grantMeta): array
    {
        $tokenData = json_decode((string)$owner->google_token, true) ?: [];
        $refreshToken = (string)($tokenData['refresh_token'] ?? '');
        $googleApiUrl = "https://www.googleapis.com/drive/v3/files/{$fileId}?alt=media&supportsAllDrives=true&acknowledgeAbuse=true";
        $fallbackUrl = $this->buildHbDownloadUrl("/download/{$type}/{$id}", (string)($auth['device_id'] ?? ''));
        $hasUsableGoogleToken = $refreshToken !== '';

        if (!$hasUsableGoogleToken) {
            return [
                    'ok' => true,
                    'provider' => 'proxy',
                    'direct' => true,
                    'download_url' => $fallbackUrl,
                    'direct_url' => $fallbackUrl,
                    'fallback_url' => $fallbackUrl,
                    'requires_proxy' => false,
                    'legacy_oauth_removed' => true,
                ] + $grantMeta;
        }

        return [
                'ok' => true,
                'provider' => 'google',
                'file_id' => $fileId,
                'filename' => (string)($effectiveModel->filename ?? "file_{$fileId}"),
                'google_api_url' => $googleApiUrl,
                'fallback_url' => $fallbackUrl,
                'download_url' => $fallbackUrl,
                'direct_url' => $fallbackUrl,
                'direct' => true,
                'requires_proxy' => false,
                'oauth' => [
                    'token_endpoint' => 'https://oauth2.googleapis.com/token',
                    'client_id' => (string) config('services.google.client_id', ''),
                    'client_secret' => (string) config('services.google.client_secret', ''),
                    'refresh_token' => $refreshToken,
                    'scope' => 'https://www.googleapis.com/auth/drive',
                ],
                'legacy_oauth_removed' => false,
            ] + $grantMeta;
    }

    private function buildTicketGrantMeta(
        User   $requester,
        string $deviceId,
        string $fileId,
        int    $fileSizeBytes,
        bool   $enforceBandwidth = true
    ): array
    {
        if (!$enforceBandwidth) {
            return [
                'bandwidth_exempt' => true,
            ];
        }

        try {
            $grant = $this->downloadAuthorizationService->authorizeDownload(
                $requester,
                $deviceId,
                $fileId,
                max(0, $fileSizeBytes)
            );
        } catch (QuotaExceededException $e) {
            // Nunca bloqueia download por franquia: segue com velocidade reduzida.
            return [
                'bandwidth_reduced_mode' => true,
                'bandwidth_notice' => 'O download irá continuar com velocidade reduzida devido ao fim da franquia.',
                'bandwidth_exempt' => true,
            ];
        } catch (\Throwable $e) {
            Log::warning('Ticket grant issuance failed.', [
                'user_id' => (int)$requester->id,
                'device_id' => $deviceId,
                'file_id' => $fileId,
                'error' => $e->getMessage(),
            ]);

            return [
                '__error' => 'download_internal_error',
                '__status' => 500,
            ];
        }

        return [
            'grant_id' => (string)($grant['grant_uuid'] ?? ''),
            'accounting_endpoint' => url('/api/hb/downloads/report'),
            'quota_endpoint' => url('/api/hb/downloads/quota'),
            'bytes_expected' => max(0, $fileSizeBytes),
        ];
    }

    private function buildDlcModMeta(string $type, object $model, Game $baseGame, array $auth): array
    {
        if ($type !== 'dlc') {
            return [
                'requires_mod_install' => false,
                'required_mod_packs' => [],
            ];
        }

        try {
            $packs = app(HbModPackService::class)->requiredForDlc(
                baseTitleId: (string)($model->base_title_id ?? $baseGame->titleid ?? ''),
                dlcProgramId: (string)($model->program_id ?? ''),
                buildId: null,
                appVersion: (string)($auth['app_version'] ?? '')
            );
        } catch (\Throwable $e) {
            Log::warning('hb_ticket_dlc_mod_lookup_failed', [
                'base_title_id' => (string)($model->base_title_id ?? $baseGame->titleid ?? ''),
                'dlc_program_id' => (string)($model->program_id ?? ''),
                'error' => $e->getMessage(),
            ]);

            $packs = [];
        }

        return [
            'requires_mod_install' => !empty($packs),
            'required_mod_packs' => array_values($packs),
        ];
    }

    private function hbErrorResponse(string $error, int $status, array $meta = []): \Illuminate\Http\JsonResponse
    {
        $code = HbErrorCatalog::normalizeCode($error);

        return response()->json(HbErrorCatalog::decorate(array_merge([
            'ok' => false,
            'error' => $code,
        ], $meta), $status), $status);
    }

    private function enforceTicketInstallSourceConsistency(
        string $deviceId,
        string $type,
        object $effectiveModel,
        Game $effectiveBase,
        string $provider,
        string $libraryMode
    ): ?\Illuminate\Http\JsonResponse {
        $deviceId = strtoupper(trim($deviceId));
        $provider = strtolower(trim($provider));
        if ($deviceId === '' || $provider === '') {
            return null;
        }

        $baseTitleId = $this->resolveInstallBaseTitleId($type, $effectiveModel, $effectiveBase);
        if ($baseTitleId === '') {
            return null;
        }

        $modeKey = strtolower(trim($libraryMode));
        $cacheKey = 'hb:install:source:' . $deviceId . ':' . $modeKey . ':' . $baseTitleId;
        $previous = Cache::get($cacheKey);
        if (is_array($previous)) {
            $previousProvider = strtolower(trim((string) ($previous['provider'] ?? '')));
            if ($previousProvider !== '' && $previousProvider !== $provider) {
                Log::warning('hb_ticket_mixed_install_source_blocked', [
                    'device_id' => $deviceId,
                    'base_title_id' => $baseTitleId,
                    'type' => $type,
                    'provider_current' => $provider,
                    'provider_previous' => $previousProvider,
                    'library_mode' => $libraryMode,
                    'previous_library_mode' => (string) ($previous['library_mode'] ?? ''),
                ]);

                return $this->hbErrorResponse('mixed_install_source', 409, [
                    'base_title_id' => $baseTitleId,
                    'provider_current' => $provider,
                    'provider_previous' => $previousProvider,
                ]);
            }
        }

        Cache::put($cacheKey, [
            'provider' => $provider,
            'library_mode' => $libraryMode,
            'type' => $type,
            'updated_at' => now()->toIso8601String(),
        ], now()->addHours(12));

        return null;
    }

    private function resolveInstallBaseTitleId(string $type, object $effectiveModel, Game $effectiveBase): string
    {
        $normalizedType = strtolower(trim($type));
        $candidate = match ($normalizedType) {
            'update', 'dlc' => (string) ($effectiveModel->base_title_id ?? ''),
            default => (string) ($effectiveModel->titleid ?? $effectiveBase->titleid ?? ''),
        };

        return (string) (nps_normalize_titleid($candidate) ?? '');
    }

    private function normalizeTicketSuccessPayload(array $payload): array
    {
        $downloadUrl = (string)($payload['download_url'] ?? $payload['direct_url'] ?? $payload['fallback_url'] ?? '');
        $downloadUrl = $this->decorateClientTicketDownloadUrl($downloadUrl);
        // grant_id is an accounting UUID, not a credential accepted by the
        // storage/CDN. Sending it as Bearer makes otherwise public B2/CDN URLs
        // return 401. Only forward an explicit provider access token.
        $authorizationToken = $payload['authorization_token'] ?? null;

        $normalized = array_merge([
            'ok' => true,
            'code' => 'ok',
            'message' => 'ok',
            'authorization_token' => $authorizationToken,
        ], $payload);

        $normalized['download_url'] = $downloadUrl !== '' ? $downloadUrl : null;
        if (!array_key_exists('authorization_token', $normalized)) {
            $normalized['authorization_token'] = $authorizationToken;
        }

        // Transporte por torrent. Injetado AQUI porque este normalizador é o ponto
        // único por onde passam os 7 retornos de sucesso do ticket — colocar em cada
        // um deixaria caminhos de fora. Ausência dos campos = cliente segue no fluxo
        // antigo, então isto é aditivo.
        $this->attachTorrentToTicket($normalized);

        return $normalized;
    }

    /**
     * Monta o ticket de um título cuja fonte é TORRENT, ou null se não houver.
     *
     * Devolve um payload mínimo: o cliente só precisa de `torrent_url` para entrar
     * no TorrentNSP. `download_url` vai preenchido porque o app EXIGE url não-vazia
     * (vazia vira download_internal_error / "Rede fraca"), mas ela nunca é usada
     * quando há torrent — serve de sentinela.
     */
    private function buildTorrentOnlyTicket(object $model, object $base, string $packageFormat): ?array
    {
        $titleId = strtoupper(trim((string)($this->inferHbContentTitleId($model) ?: ($base->titleid ?? ''))));
        if (!preg_match('/^[0-9A-F]{16}$/', $titleId)) {
            return null;
        }

        $payload = ['title_id' => $titleId];
        $this->attachTorrentToTicket($payload);

        if (empty($payload['torrent_url'])) {
            return null;   // sem torrent publicado: segue o fluxo normal
        }

        $fmt = $packageFormat !== '' && $packageFormat !== 'unknown' ? $packageFormat : 'nsz';

        return $payload + [
            'ok' => true,
            'provider' => 'torrent',
            'storage_provider' => 'torrent',
            'package_format' => $fmt,
            'is_nsz' => $fmt === 'nsz',
            'direct' => true,
            'requires_proxy' => false,
            'download_url' => $payload['torrent_url'],
            'premium_user' => true,
        ];
    }

    /**
     * Anexa ao ticket o torrent publicado para aquele título, se houver.
     *
     * O cliente usa `torrent_url` como chave: presente => TorrentNSP (stream-install
     * direto do swarm); ausente => caminho antigo. `torrent_file` diz QUAL arquivo de
     * dentro do torrent instalar, já que um torrent costuma trazer base+update+DLC.
     */
    private function attachTorrentToTicket(array &$payload): void
    {
        $titleId = strtoupper(trim((string)($payload['title_id'] ?? '')));
        if (!preg_match('/^[0-9A-F]{16}$/', $titleId)) {
            return;
        }

        try {
            $file = \App\Models\GameTorrentFile::query()
                ->where('game_torrent_files.is_active', true)
                ->whereRaw('UPPER(TRIM(title_id)) = ?', [$titleId])
                ->whereHas('torrent', fn ($t) => $t->visible())
                ->with('torrent')
                ->orderByDesc('id')
                ->first();

            if (!$file || !$file->torrent) {
                return;
            }

            $payload['torrent_url'] = route('hb.torrent.file', ['id' => $file->game_torrent_id]);
            $payload['torrent_file'] = $file->path;
            $payload['torrent_infohash'] = $file->torrent->info_hash;
            $payload['torrent_size'] = (int) $file->size_bytes;
            if ($magnet = $file->torrent->resolveMagnet()) {
                $payload['torrent_magnet'] = $magnet;
            }

            // Trackers extras vão pelo TICKET, não dentro do .torrent: alterar o
            // arquivo exigiria re-serializar bencode e arriscaria mudar o infohash.
            // O cliente junta com os que já vêm no metainfo.
            $extra = array_values(array_filter(
                (array) config('torrent.extra_trackers', []),
                fn ($t) => is_string($t) && $t !== ''
            ));
            if ($extra !== []) {
                $payload['torrent_trackers'] = $extra;
            }
        } catch (\Throwable $e) {
            // Torrent é aditivo: qualquer falha aqui NÃO pode derrubar o ticket,
            // senão um erro no repositório de torrent quebraria todo download.
            Log::warning('ticket_torrent_attach_failed', [
                'title_id' => $titleId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function decorateClientTicketDownloadUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return $url;
        }

        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        $path = (string)parse_url($url, PHP_URL_PATH);

        // Ajuste de compatibilidade para cliente legado:
        // ele interpreta "ticket inválido" quando download_url == input literal.
        // Mantemos o mesmo endpoint, apenas com query extra neutra.
        if (
            $host !== '' &&
            nps_host_matches_public_base($url) &&
            str_contains($path, '/download/')
        ) {
            $separator = str_contains($url, '?') ? '&' : '?';
            return $url . $separator . '_tk=' . now()->timestamp;
        }

        return $url;
    }

    private function buildSysmoduleDirectTicketPayload(Request $req, array $auth): ?array
    {
        $deviceId = strtoupper(trim((string)($auth['device_id'] ?? '')));
        if ($deviceId === '') {
            return null;
        }

        $taskId = trim((string)$req->input('task_id', ''));
        $downloadUrl = trim((string)$req->input('download_url', ''));

        if ($taskId === '' && $downloadUrl === '') {
            return null;
        }

        $query = SysmoduleInstallJob::query()
            ->where('device_id', $deviceId);

        if ($taskId !== '') {
            $query->where('task_id', $taskId);
        } else {
            $query->where(function ($inner) use ($downloadUrl) {
                $inner->where('download_url', $downloadUrl)
                    ->orWhere('resolved_url', $downloadUrl);
            });
        }

        $job = $query->latest('id')->first();
        $resolvedUrl = trim((string)($job?->resolved_url ?? ''));
        $rawUrl = trim((string)($job?->download_url ?? ''));
        $effectiveUrl = $resolvedUrl !== '' ? $resolvedUrl : ($rawUrl !== '' ? $rawUrl : $downloadUrl);

        if ($effectiveUrl === '') {
            return null;
        }

        $payload = [
            'ok' => true,
            'provider' => $this->inferSysmoduleTicketProvider($effectiveUrl),
            'download_url' => $effectiveUrl,
            'authorization_token' => $job?->authorization_token,
            'task_id' => $job?->task_id,
            'version' => $job ? (int)$job->version : null,
            'direct' => true,
            'requires_proxy' => false,
        ];

        return $payload;
    }

    private function inferSysmoduleTicketProvider(string $url): string
    {
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        $appHost = strtolower((string)parse_url((string)config('app.url'), PHP_URL_HOST));

        if ($appHost !== '' && $host === $appHost) {
            return 'npshop';
        }

        if (str_contains($host, 'onedrive') || str_contains($host, 'sharepoint') || str_contains($host, '1drv.ms')) {
            return 'onedrive';
        }

        return $host !== '' ? $host : 'remote';
    }

    private function clientSupportsManifestInstall(Request $request, array $auth = []): bool
    {
        $clientVersion = trim((string)(
        $request->input('client_version', '')
            ?: ($auth['app_version'] ?? '')
            ?: $request->header('X-App-Version', '')
                ?: $request->header('Version', '')
        ));

        $normalized = DeviceAuth::normalizeAppVersion($clientVersion);
        if ($normalized === null) {
            return false;
        }

        return DeviceAuth::compareAppVersions($normalized, '2.3.0') >= 0;
    }

    private function buildBunnyManifestMetaPathHints(string $type, object $model, Game $baseGame, string $bunnyPath): array
    {
        $hints = [];

        $normalizeTitleId = static function ($value): ?string {
            $id = strtoupper(trim((string)$value));
            return preg_match('/^[A-F0-9]{16}$/', $id) === 1 ? $id : null;
        };

        $baseTitleId = $normalizeTitleId($model->base_title_id ?? null)
            ?? $normalizeTitleId($baseGame->titleid ?? null)
            ?? $normalizeTitleId($model->titleid ?? null);
        $programId = $normalizeTitleId($model->program_id ?? null)
            ?? $normalizeTitleId($model->titleid ?? null);

        if ($baseTitleId !== null) {
            $basePathId = strtolower($baseTitleId);
            $programPathId = $programId !== null ? strtolower($programId) : null;
            if ($type === 'game') {
                $hints[] = "npshoptitles/{$basePathId}/meta.json";
            } elseif ($type === 'update') {
                $hints[] = "npshoptitles/{$basePathId}/update/meta.json";
            } elseif ($type === 'dlc' && $programPathId !== null) {
                $hints[] = "npshoptitles/{$basePathId}/dlc/{$programPathId}/meta.json";
            }
        }

        $normalizedPath = ltrim((string)parse_url($bunnyPath, PHP_URL_PATH), '/');
        if ($normalizedPath === '') {
            $normalizedPath = ltrim($bunnyPath, '/');
        }

        if (preg_match('#^(games/[A-F0-9]{16}/(?:base|updates(?:/[A-F0-9]{16})?|dlcs/[A-F0-9]{16}))/[^/]+\.nsp$#i', $normalizedPath, $m) === 1) {
            $hints[] = $m[1] . '/meta.json';
        } elseif (preg_match('#^(games/[A-F0-9]{16}/base/meta\.json)$#i', $normalizedPath, $m) === 1) {
            $hints[] = $m[1];
        } elseif (preg_match('#^(games/[A-F0-9]{16}/updates(?:/[A-F0-9]{16})?/meta\.json)$#i', $normalizedPath, $m) === 1) {
            $hints[] = $m[1];
        } elseif (preg_match('#^(games/[A-F0-9]{16}/dlcs/[A-F0-9]{16}/meta\.json)$#i', $normalizedPath, $m) === 1) {
            $hints[] = $m[1];
        }

        if (preg_match('#^(npshoptitles/[A-F0-9]{16}/meta\.json)$#i', $normalizedPath, $m) === 1) {
            $hints[] = $m[1];
        } elseif (preg_match('#^(npshoptitles/[A-F0-9]{16}/update/meta\.json)$#i', $normalizedPath, $m) === 1) {
            $hints[] = $m[1];
        } elseif (preg_match('#^(npshoptitles/[A-F0-9]{16}/dlc/[A-F0-9]{16}/meta\.json)$#i', $normalizedPath, $m) === 1) {
            $hints[] = $m[1];
        } elseif (preg_match('#^(npshoptitles/[A-F0-9]{16}/update)/contents/[^/]+$#i', $normalizedPath, $m) === 1) {
            $hints[] = $m[1] . '/meta.json';
        } elseif (preg_match('#^(npshoptitles/[A-F0-9]{16}/dlc/[A-F0-9]{16})/contents/[^/]+$#i', $normalizedPath, $m) === 1) {
            $hints[] = $m[1] . '/meta.json';
        } elseif (preg_match('#^(npshoptitles/[A-F0-9]{16})/contents/[^/]+$#i', $normalizedPath, $m) === 1) {
            $hints[] = $m[1] . '/meta.json';
        }

        $hints = array_values(array_unique(array_filter(array_map(
            static fn($path) => strtolower(trim((string)$path, '/')),
            $hints
        ))));

        return $hints;
    }

    /**
     * Manifest v3 (chunk) derivado do caminho do NSP no B2: games/<TID>/<ct>/<file>.nsp
     * → games/<TID>/<ct>/{install.json,manifest.json}. Serve o download por chunk
     * (DirectNCA) — essencial pros chunkados que tiveram o NSP deletado. Otimista:
     * o app tenta o manifest e cai no download_url (NSP) se der 404 (não-chunkado).
     *
     * @return array{manifest_url:string,chunk_manifest_url:string,titleid:string,content_type:string}|null
     */
    private function buildV3ChunkManifestForTicket(string $b2Path): ?array
    {
        $path = ltrim((string) parse_url($b2Path, PHP_URL_PATH), '/');
        if ($path === '') {
            $path = ltrim($b2Path, '/');
        }
        // Mapeia o path do NSP fonte (do catálogo) para o path CANÔNICO dos chunks.
        // ATENÇÃO: os url do catálogo diferem do path de chunk:
        //   base : games/{baseTid}/base/...            → games/{baseTid}/base
        //   update: games/{baseTid}/updates/{updTid}/… → games/{baseTid}/update   (titleid = base)
        //   dlc  : games/{baseTid}/dlcs/{dlcTid}/…      → games/{dlcTid}/dlc       (titleid = do DLC!)
        // Sem esse mapeamento o update/dlc caíam no NSP (que foi deletado) → 404
        // → loop de "resolvendo e erro".
        if (preg_match('#^games/[0-9A-Fa-f]{16}/dlcs/([0-9A-Fa-f]{16})/#i', $path, $m)) {
            $tid = strtoupper($m[1]);   // titleid DO DLC (subpasta)
            $type = 'dlc';
        } elseif (preg_match('#^games/([0-9A-Fa-f]{16})/updates/#i', $path, $m)) {
            $tid = strtoupper($m[1]);   // titleid BASE
            $type = 'update';
        } elseif (preg_match('#^games/([0-9A-Fa-f]{16})/(base|update|dlc)/#i', $path, $m)) {
            $tid = strtoupper($m[1]);   // já canônico
            $type = strtolower($m[2]);
        } else {
            return null;
        }
        $dir = "games/{$tid}/{$type}";
        $base = $this->v3ChunkDownloadBase();
        $result = [
            'manifest_url'       => "{$base}/{$dir}/install.json",
            'chunk_manifest_url' => "{$base}/{$dir}/manifest.json",
            'titleid'            => strtoupper($tid),
            'content_type'       => $type,
        ];

        // Embute o install.json INLINE (install_manifest) — o app usa direto e
        // habilita DirectNca (captureNcaMetadataJson lê o contents[]) SEM ter
        // que buscar o install.json do CDN. Esse fetch estava falhando no
        // console (timeout sob carga) → nca_metadata_json vazio → installNSP →
        // NSP 404 → "Preparando" + Erro. Inline elimina essa dependência.
        $inline = $this->fetchV3InstallJson($tid, $type);
        if (is_array($inline)) {
            // O app usa install_manifest.title_id SÓ pra derivar o path dos chunks
            // (games/<TID>/<type>/). Os chunks de UPDATE ficam sob o titleid BASE,
            // mas o install.json traz o title_id do próprio update → o app montava
            // games/{updateTid}/update/ (404) → loop "resolvendo e erro". Força o
            // title_id pra base ($tid já é a base p/ update) só p/ o probe acertar.
            // (DLC não precisa: chunks ficam sob o titleid do próprio DLC.)
            if ($type === 'update') {
                $inline['title_id'] = strtoupper($tid);
            }
            $result['install_manifest'] = $inline;
        }

        return $result;
    }

    /**
     * Busca o install.json v3 do B2 (server-side, cacheado) pra embutir inline
     * no ticket. Fonte = B2 nativo (f005), confiável a partir da VPS e sem o
     * rate-limit do Cloudflare. Retorna null (app cai no manifest_url) em falha.
     *
     * @return array<string,mixed>|null
     */
    private function fetchV3InstallJson(string $titleId, string $contentType): ?array
    {
        $tid = strtolower($titleId);
        $cacheKey = "v3:install_json:{$tid}:{$contentType}";
        $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }
        $url = "https://f005.backblazeb2.com/file/npshop/games/{$titleId}/{$contentType}/install.json";
        try {
            // Resiliente: install.json é pequeno mas o fetch (VPS→B2) às vezes estoura
            // 8s sob carga → install_manifest vazio no ticket → o app cai no legacy
            // (NSP cru já deletado) → "BufferDataRange failed (offset=0 size=16)".
            // Retry + timeout maior mata essa classe de erro; o resultado cacheia 12h.
            $resp = \Illuminate\Support\Facades\Http::timeout(15)
                ->retry(3, 300, throw: false)
                ->get($url);
            if ($resp->successful()) {
                $j = $resp->json();
                if (is_array($j) && isset($j['contents']) && is_array($j['contents']) && $j['contents'] !== []) {
                    // install.json é IMUTÁVEL (chunks imutáveis) → cache longo (30d). O
                    // warmer (nps:warm-install-json) pré-popula isto pra que o ticket
                    // NUNCA dependa de um fetch B2 ao vivo (que estoura sob carga → o
                    // app cai no legado → NSP cru deletado → BufferDataRange 404).
                    \Illuminate\Support\Facades\Cache::put($cacheKey, $j, now()->addDays(30));
                    return $j;
                }
            }
        } catch (\Throwable $e) {
            // Silencioso: o app ainda tem manifest_url + o fallback install-manifest.
        }
        return null;
    }

    /**
     * Base de download dos chunks v3. Default = URL NATIVA de download público
     * do B2 (f<cluster>.backblazeb2.com) — o bucket é público, então o console
     * baixa os chunks DIRETO do B2 (banda do Backblaze), sem passar pelo
     * Cloudflare (que sofre rate-limit/origin-pull sob a carga dos chunk
     * workers). Override via config homebrew.chunk_download_base.
     */
    /**
     * Índice CANÔNICO por título: games/<BASE_TID>.json (fonte única de verdade).
     * O gerador (online/tools/gen_canonical_all.py) lê os manifests/install/chunks
     * já no B2 e emite `resolver.<comp>` com {flow, download_url_target, ...}. O
     * resolver de download usa isso p/ NÃO adivinhar (chunk vs raw-nsp deletado).
     * Ausente => null => comportamento inalterado (rollout gradual seguro).
     */
    private static array $canonicalTitleCache = [];
    private function readCanonicalTitle(string $baseTid): ?array
    {
        $tid = strtoupper(trim($baseTid));
        if ($tid === '' || !preg_match('/^[0-9A-F]{16}$/', $tid)) {
            return null;
        }
        if (array_key_exists($tid, self::$canonicalTitleCache)) {
            return self::$canonicalTitleCache[$tid];
        }
        $result = null;
        try {
            $url = rtrim($this->v3ChunkDownloadBase(), '/') . "/games/{$tid}.json";
            $resp = Http::timeout(4)->get($url);
            if ($resp->ok()) {
                $j = $resp->json();
                if (is_array($j)) {
                    $result = $j;
                }
            }
        } catch (\Throwable $e) {
            $result = null;
        }
        self::$canonicalTitleCache[$tid] = $result;
        return $result;
    }

    private function v3ChunkDownloadBase(): string
    {
        // Default = CDN configurado: os chunk workers aquecem o
        // cache lá, então o console pega cache hit. Override via
        // homebrew.chunk_download_base (ex.: B2 nativo f005.backblazeb2.com).
        $configured = trim((string) config('homebrew.chunk_download_base', ''));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }
        return nps_cdn_base_url();
    }

    /**
     * @param array<int,string> $metaPathHints
     * @return array{install_manifest:array<string,mixed>,manifest_url:?string}|null
     */
    private function buildBunnyInstallManifestForTicket(string $bunnyPath, array $metaPathHints = [], ?User $requester = null, string $storageProvider = 'bunny'): ?array
    {
        $normalizedPath = ltrim((string)parse_url($bunnyPath, PHP_URL_PATH), '/');
        if ($normalizedPath === '') {
            $normalizedPath = ltrim($bunnyPath, '/');
        }

        $metaCandidates = [];
        if (str_contains($normalizedPath, '/contents/')) {
            $metaFromPath = preg_replace('#/contents/[^/]+$#', '/meta.json', $normalizedPath);
            if (is_string($metaFromPath) && $metaFromPath !== '') {
                $metaCandidates[] = strtolower(trim($metaFromPath, '/'));
            }
        }
        foreach ($metaPathHints as $hint) {
            $metaCandidates[] = strtolower(trim((string)$hint, '/'));
        }
        $metaCandidates = array_values(array_unique(array_filter($metaCandidates)));

        if ($metaCandidates === []) {
            return null;
        }

        $storageProvider = strtolower(trim($storageProvider));
        $objectStorage = app(B2StorageProvider::class);
        $ttl = max(60, (int)config('homebrew.manifest_link_ttl_seconds', 3600));

        foreach ($metaCandidates as $metaPath) {
            if (
                $metaPath === ''
                || (!str_starts_with($metaPath, 'npshoptitles/') && !str_starts_with($metaPath, 'games/'))
            ) {
                continue;
            }

            $cacheKey = 'hb:ticket:manifest:v2:' . $storageProvider . ':' . md5($metaPath);
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }

            $localMetaPath = storage_path('app/nca-metadata/' . ltrim($metaPath, '/'));
            $metaRaw = is_file($localMetaPath)
                ? (string) file_get_contents($localMetaPath)
                : $objectStorage->readFile($metaPath, 2 * 1024 * 1024);
            if (!is_string($metaRaw) || trim($metaRaw) === '') {
                continue;
            }

            $meta = json_decode($metaRaw, true);
            if (!is_array($meta)) {
                continue;
            }

            $schemaVersion = max(1, (int)($meta['schema_version'] ?? 1));
            $contentKind = strtolower(trim((string)($meta['content_kind'] ?? ($meta['type'] ?? ''))));
            $titleId = strtoupper(trim((string)($meta['title_id'] ?? ($meta['self_titleid'] ?? ''))));
            $baseTitleId = strtoupper(trim((string)($meta['base_title_id'] ?? ($meta['base_titleid'] ?? ''))));
            $contentsRaw = is_array($meta['contents'] ?? null) ? $meta['contents'] : [];
            if ($contentsRaw !== []) {
                $contents = [];
                foreach ($contentsRaw as $index => $content) {
                    if (!is_array($content)) {
                        continue;
                    }

                    $filename = trim((string)($content['filename'] ?? ($content['name'] ?? '')));
                    $contentId = strtolower(trim((string)($content['content_id'] ?? '')));
                    $offset = (int)($content['offset'] ?? -1);
                    $size = (int)($content['size'] ?? 0);
                    $sha256 = strtolower(trim((string)($content['sha256'] ?? '')));
                    $type = trim((string)($content['type'] ?? 'Unknown')) ?: 'Unknown';

                    if ($filename === '' || !str_ends_with(strtolower($filename), '.nca')) {
                        continue;
                    }
                    if (preg_match('/^[a-f0-9]{32}$/', $contentId) !== 1) {
                        if (preg_match('/^([a-f0-9]{32})(?:\.cnmt)?\.nca$/i', basename($filename), $m) === 1) {
                            $contentId = strtolower((string)$m[1]);
                        }
                    }
                    if (
                        preg_match('/^[a-f0-9]{32}$/', $contentId) !== 1
                        || $offset < 0
                        || $size <= 0
                        || ($sha256 !== '' && preg_match('/^[a-f0-9]{64}$/', $sha256) !== 1)
                    ) {
                        continue;
                    }

                    $contents[] = [
                        'filename' => $filename,
                        'content_id' => $contentId,
                        'offset' => $offset,
                        'size' => $size,
                        'sha256' => $sha256,
                        'type' => $type,
                        'order' => isset($content['order']) ? max(0, (int)$content['order']) : $index,
                    ];
                }

                if ($contents !== []) {
                    $expectedSize = array_reduce(
                        $contents,
                        static fn(int $carry, array $item): int => $carry + max(0, (int)($item['size'] ?? 0)),
                        0
                    );

                    usort($contents, static function (array $a, array $b): int {
                        return ((int)($a['order'] ?? PHP_INT_MAX) <=> (int)($b['order'] ?? PHP_INT_MAX))
                            ?: ((int)$a['offset'] <=> (int)$b['offset']);
                    });

                    $result = [
                        'install_manifest' => [
                            'schema_version' => $schemaVersion,
                            'content_kind' => $contentKind !== '' ? $contentKind : null,
                            'title_id' => preg_match('/^[A-F0-9]{16}$/', $titleId) === 1 ? $titleId : null,
                            'base_title_id' => preg_match('/^[A-F0-9]{16}$/', $baseTitleId) === 1 ? $baseTitleId : null,
                            'version' => $meta['version'] ?? null,
                            'nsp_size' => max(0, (int)($meta['nsp_size'] ?? 0)),
                            'expected_size' => max(1, $expectedSize),
                            'contents' => $contents,
                        ],
                        'manifest_url' => null,
                    ];

                    Cache::put($cacheKey, $result, now()->addMinutes(5));

                    return $result;
                }
            }
            $filesRaw = is_array($meta['files'] ?? null) ? $meta['files'] : [];
            if ($filesRaw === []) {
                continue;
            }

            $baseDir = trim(dirname($metaPath), '/');
            $resolvedFiles = [];
            foreach ($filesRaw as $file) {
                if (!is_array($file)) {
                    continue;
                }

                $name = trim((string)($file['name'] ?? ''));
                if ($name === '') {
                    $sourcePath = trim((string)($file['path'] ?? ''));
                    if ($sourcePath !== '') {
                        $name = basename($sourcePath);
                    }
                }
                if ($name === '') {
                    continue;
                }
                $lower = strtolower($name);
                if (!str_ends_with($lower, '.nca') && !str_ends_with($lower, '.cnmt.nca')) {
                    continue;
                }

                $contentPath = $baseDir . '/contents/' . ltrim($name, '/');
                $size = max(0, (int)($file['size'] ?? ($file['size_bytes'] ?? ($file['expected_size'] ?? 0))));
                if ($size <= 0 && $requester) {
                    try {
                        $metaFile = $objectStorage->getFileMeta($requester, $contentPath);
                        $size = max(0, (int)($metaFile?->size ?? 0));
                    } catch (\Throwable) {
                        $size = 0;
                    }
                }
                if ($size <= 0) {
                    continue;
                }

                try {
                    $resolvedUrl = $objectStorage->temporaryDownloadUrl($contentPath, $ttl);
                } catch (\Throwable) {
                    continue;
                }

                $resolvedFiles[] = [
                    'name' => $name,
                    'kind' => trim((string)($file['kind'] ?? (str_ends_with($lower, '.cnmt.nca') ? 'cnmt' : 'nca'))) ?: 'nca',
                    'url' => $resolvedUrl,
                    'download_url' => $resolvedUrl,
                    'resolved_url' => $resolvedUrl,
                    'size' => $size,
                    'size_bytes' => $size,
                    'authorization_token' => '',
                    'sha256' => trim((string)($file['sha256'] ?? '')) ?: null,
                    'order' => max(0, (int)($file['order'] ?? 0)),
                ];
            }

            if ($resolvedFiles === []) {
                continue;
            }

            usort($resolvedFiles, static function (array $a, array $b): int {
                return ((int)$a['order'] <=> (int)$b['order']) ?: strcmp((string)$a['name'], (string)$b['name']);
            });

            $expectedSize = array_reduce(
                $resolvedFiles,
                static fn(int $carry, array $item): int => $carry + max(0, (int)($item['size'] ?? 0)),
                0
            );

            $result = [
                'install_manifest' => [
                    'schema_version' => $schemaVersion,
                    'content_kind' => $contentKind !== '' ? $contentKind : null,
                    'title_id' => preg_match('/^[A-F0-9]{16}$/', $titleId) === 1 ? $titleId : null,
                    'base_title_id' => preg_match('/^[A-F0-9]{16}$/', $baseTitleId) === 1 ? $baseTitleId : null,
                    'expected_size' => max(1, $expectedSize),
                    'files' => $resolvedFiles,
                ],
                'manifest_url' => null,
            ];

            Cache::put($cacheKey, $result, now()->addMinutes(5));

            return $result;
        }

        return null;
    }

    private function friendlyHbErrorMessage(string $error): string
    {
        return HbErrorCatalog::userMessage($error);
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function sanitizeUtf8ForJson($value)
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->sanitizeUtf8ForJson($item);
            }
            return $value;
        }

        if (!is_string($value)) {
            return $value;
        }

        if (preg_match('//u', $value) === 1) {
            return $value;
        }

        if (function_exists('iconv')) {
            $fixed = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
            if ($fixed !== false && preg_match('//u', $fixed) === 1) {
                return $fixed;
            }
        }

        return @mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    }

    private function resolveTicketTarget(Request $req): array
    {
        $type = (string)$req->input('type', '');
        $id = (int)$req->input('id', 0);
        if (in_array($type, ['game', 'update', 'dlc'], true) && $id > 0) {
            return [$type, $id];
        }

        $downloadUrl = (string)$req->input('download_url', '');
        if ($downloadUrl === '') {
            return [null, 0];
        }

        if (preg_match('#/download/game/(\d+)#', $downloadUrl, $m)) {
            return ['game', (int)$m[1]];
        }
        if (preg_match('#/download/update/(\d+)#', $downloadUrl, $m)) {
            return ['update', (int)$m[1]];
        }
        if (preg_match('#/download/dlc/(\d+)#', $downloadUrl, $m)) {
            return ['dlc', (int)$m[1]];
        }
        if (preg_match('#/download/(\d+)/(game|update|dlc)(?:[/?#]|$)#i', $downloadUrl, $m)) {
            return [strtolower((string)$m[2]), (int)$m[1]];
        }

        return [null, 0];
    }

    private function resolveHbBaseGameForRequest(string $type, object $model, ?User $requester = null): ?Game
    {
        if ($type === 'game') {
            return $model instanceof Game ? $model : null;
        }

        $baseTitleId = $this->hbCanonicalBaseTitleId((string)($model->base_title_id ?? ''))
            ?? strtoupper(trim((string)($model->base_title_id ?? '')));
        $fallback = $model->game;

        if ($baseTitleId === '') {
            return $fallback;
        }

        $preferredProvider = strtolower(trim((string)($model->storage_provider ?? '')));
        $premiumMode = $requester?->isPremiumLibraryActiveOnConsole() ?? false;

        $candidates = Game::query()
            ->withExists([
                'shares as has_active_share' => fn($share) => $share->where('is_active', true),
            ])
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$baseTitleId])
            ->where('status', 'active')
            ->get();

        return $this->chooseHbBaseGameCandidate(
            $candidates,
            $preferredProvider,
            $premiumMode,
            $requester
        ) ?: $fallback;
    }

    private function chooseHbBaseGameCandidate(iterable $candidates, string $preferredProvider, bool $premiumMode, ?User $requester = null): ?Game
    {
        $sorted = collect($candidates)
            ->sortByDesc(function (Game $candidate) use ($requester, $preferredProvider, $premiumMode) {
                $provider = strtolower(trim((string)($candidate->storage_provider ?? '')));
                $score = 0;

                if ($requester && (int)$candidate->user_id === (int)$requester->id) {
                    $score += 16;
                }

                if ($preferredProvider !== '' && $provider === $preferredProvider) {
                    $score += 8;
                }

                if (!empty($candidate->has_active_share)) {
                    $score += 4;
                }

                if ($premiumMode && in_array($provider, StorageProviderCatalog::premium(), true)) {
                    $score += 2;
                }

                return $score;
            })
            ->values();

        foreach ($sorted as $candidate) {
            if (!$requester || $this->canRequesterAccessHbGame($requester, $candidate)) {
                return $candidate;
            }
        }

        return $sorted->first();
    }

    private function canRequesterAccessHbGame(User $requester, Game $baseGame): bool
    {
        if ((int)$baseGame->user_id === (int)$requester->id) {
            return true;
        }

        $provider = strtolower(trim((string)($baseGame->storage_provider ?? '')));
        if ($this->isPersonalStorageProvider($provider)) {
            return false;
        }

        // B2 é o único storage: acessível a todos (community com speed limit, premium sem).
        if ($provider === 'b2') {
            return true;
        }

        $titleId = nps_normalize_titleid((string)($baseGame->titleid ?? ''));
        if ($titleId !== null && DB::table('user_titles')
            ->where('user_id', (int)$requester->id)
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
            ->exists()) {
            return true;
        }

        // Usa canAccessPremiumLibraryOnConsole (hasReachedAnnualSupport) em vez de
        // isPremiumLibraryActiveOnConsole para que usuários premium com toggle desligado
        // ainda possam acessar conteúdo premium (B2).
        if ($requester->canAccessPremiumLibraryOnConsole()) {
            if (in_array($provider, StorageProviderCatalog::premium(), true)) {
                return true;
            }
        }

        return false;
    }

    private function resolveOwnerForDownloadable(string $type, $model, Game $baseGame): ?User
    {
        if ($type === 'game') {
            $ownerId = (int)($model->user_id ?? 0);

            return $ownerId > 0 ? User::find($ownerId) : null;
        }

        $ownerId = (int)($model->user_id ?? 0);
        if ($ownerId <= 0) {
            $ownerId = (int)($baseGame->user_id ?? 0);
        }

        return $ownerId > 0 ? User::find($ownerId) : null;
    }

    private function ownerHasRefreshToken(User $owner, string $provider): bool
    {
        $provider = strtolower(trim($provider)) ?: 'google';

        if (in_array($provider, ['b2', 'local'], true)) {
            return true;
        }

        if ($provider === 'onedrive') {
            $tokenData = json_decode((string)$owner->onedrive_token, true) ?: [];
            return !empty($tokenData['refresh_token']);
        }

        $tokenData = json_decode((string)$owner->google_token, true) ?: [];
        return !empty($tokenData['refresh_token']);
    }

    private function isTicketSourceAccessible(User $owner, string $provider, string $fileId, $model = null): bool
    {
        $provider = strtolower(trim($provider)) ?: 'google';
        if ($fileId === '') {
            return false;
        }

        if ($provider === 'google') {
            return app(GoogleDriveProvider::class)->fileExists($owner, $fileId);
        }
        if ($provider === 'onedrive') {
            return app(OneDriveProvider::class)->fileExists($owner, $fileId);
        }


        if ($provider === 'local') {
            if (filter_var($fileId, FILTER_VALIDATE_URL)) {
                return Cache::remember('url_probe:' . md5($fileId), now()->addMinutes(1440), function () use ($fileId, $provider) {
                    try {
                        $res = Http::timeout(3)->head($fileId);
                        if (!$res->successful()) {
                            Log::warning('hb_ticket_mirror_check_failed', [
                                'provider' => $provider,
                                'url' => $fileId,
                                'status' => $res->status(),
                                'reason' => 'http_not_successful'
                            ]);
                        }
                        return $res->successful();
                    } catch (\Throwable $e) {
                        return true; // Falha na sonda (timeout) não bloqueia o mirror
                    }
                });
            }
        }


        return true;
    }


    private function pickPreferredMirrorContent(iterable $candidates, string $preferredProvider)
    {
        $preferredProvider = strtolower(trim($preferredProvider));

        $items = collect($candidates)
            ->filter(fn($candidate) => !empty($candidate?->url))
            ->values();

        if ($items->isEmpty()) {
            return null;
        }

        if ($preferredProvider !== '') {
            $exact = $items->first(
                fn($candidate) => strtolower(trim((string)($candidate->storage_provider ?? ''))) === $preferredProvider
            );
            if ($exact) {
                return $exact;
            }
        }

        if (in_array($preferredProvider, StorageProviderCatalog::premium(), true)) {
            $premium = $items->first(
                fn($candidate) => in_array(
                    strtolower(trim((string)($candidate->storage_provider ?? ''))),
                    StorageProviderCatalog::premium(),
                    true
                )
            );
            if ($premium) {
                return $premium;
            }
        }

        return $items->first();
    }

    private function resolveMirrorContentCandidate(Game $mirrorBase, string $type, $model)
    {
        $preferredProvider = (string)($mirrorBase->storage_provider ?? '');

        return match ($type) {
            'game' => $mirrorBase,
            'update' => $this->resolveUpdateMirrorContentCandidate($mirrorBase, $model, $preferredProvider),
            'dlc' => $this->pickPreferredMirrorContent(
                $mirrorBase->dlcs()
                    ->where('program_id', (string)($model->program_id ?? ''))
                    ->get(),
                $preferredProvider
            ),
            default => null,
        };
    }

    private function resolveUpdateMirrorContentCandidate(Game $mirrorBase, $model, string $preferredProvider)
    {
        $targetVersionInt = (int)($model->version_int ?? 0);
        $targetVersion = (string)($model->version ?? '');
        $targetProgramId = (string)($model->program_id ?? '');

        $exactByVersionInt = $this->pickPreferredMirrorContent(
            $mirrorBase->updates()
                ->where('version_int', $targetVersionInt)
                ->get(),
            $preferredProvider
        );
        if ($exactByVersionInt) {
            return $exactByVersionInt;
        }

        $exactByVersion = $this->pickPreferredMirrorContent(
            $mirrorBase->updates()
                ->where('version', $targetVersion)
                ->get(),
            $preferredProvider
        );
        if ($exactByVersion) {
            return $exactByVersion;
        }

        if ($targetProgramId !== '') {
            return $this->pickPreferredMirrorContent(
                $mirrorBase->updates()
                    ->where('program_id', $targetProgramId)
                    ->orderByDesc('version_int')
                    ->get(),
                $preferredProvider
            );
        }

        return null;
    }

    private function resolveMirrorTicketFallback(string $type, $model, Game $baseGame, bool $preferPremium = false): array
    {
        $titleId = (string)($baseGame->titleid ?? '');
        if ($titleId === '') {
            return [null, null, null];
        }

        $providerSets = $preferPremium
            ? [StorageProviderCatalog::premium()]
            : [
                \App\Services\GameMirrorService::COMMUNITY_PROVIDERS,
                StorageProviderCatalog::premium(),
            ];

        foreach ($providerSets as $providers) {
            $mirrors = $this->mirrorService->activeMirrorsByTitleId(
                $titleId,
                null,
                8,
                $providers,
                ['game']
            );
            foreach ($mirrors as $share) {
                $mirrorBase = $share->game;
                if (!$mirrorBase || (string)$mirrorBase->status !== 'active') {
                    continue;
                }

                $mirrorModel = $this->resolveMirrorContentCandidate($mirrorBase, $type, $model);
                if (!$mirrorModel) {
                    continue;
                }

                $owner = User::find($mirrorBase->user_id);
                if (!$owner) {
                    continue;
                }

                $provider = (string)($mirrorModel->storage_provider ?: $mirrorBase->storage_provider ?: 'google');
                if (!$this->ownerHasRefreshToken($owner, $provider)) {
                    continue;
                }

                $candidateFileId = (string)($mirrorModel->url ?: $mirrorModel->drive_file_id);
                try {
                    if (!$this->isTicketSourceAccessible($owner, $provider, $candidateFileId, $mirrorModel)) {
                        continue;
                    }
                } catch (\Throwable $e) {
                    Log::warning('hb_ticket_mirror_probe_failed', [
                        'provider' => strtolower(trim((string)$provider)),
                        'game_id' => (int)($mirrorModel->id ?? 0),
                        'file_id' => $candidateFileId,
                        'error' => $e->getMessage(),
                    ]);
                    // erro transitório de probe não deve descartar candidato
                }

                return [$mirrorModel, $mirrorBase, $owner];
            }
        }

        return [null, null, null];
    }

    private function resolveTitleIdMirrorFallback(string $type, $model, Game $baseGame, bool $preferPremium = false): array
    {
        $titleId = nps_normalize_titleid((string)($baseGame->titleid ?? ''));
        if ($titleId === null) {
            return [null, null, null];
        }

        $query = Game::query()
            ->where('status', 'active')
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
            ->whereRaw("TRIM(COALESCE(url, '')) <> ''");

        if ($preferPremium) {
            $query->whereIn('storage_provider', StorageProviderCatalog::premium());
        }

        $candidates = $query->get()
            ->sortBy(function (Game $candidate) use ($preferPremium) {
                $provider = StorageProviderCatalog::normalize((string)($candidate->storage_provider ?? ''));
                $premiumWeight = in_array($provider, StorageProviderCatalog::premium(), true) ? 0 : 1;
                $premiumPriority = StorageProviderCatalog::premiumPriority($provider);

                if ($preferPremium) {
                    return [$premiumWeight, $premiumPriority, (int)$candidate->id];
                }

                return [$premiumWeight, (int)$candidate->id];
            })
            ->values();

        foreach ($candidates as $candidate) {
            $owner = User::find((int)$candidate->user_id);
            if (!$owner) {
                continue;
            }

            $provider = (string)($candidate->storage_provider ?: 'google');
            if (!$this->ownerHasRefreshToken($owner, $provider)) {
                continue;
            }

            $pickedModel = $this->resolveMirrorContentCandidate($candidate, $type, $model);
            if (!$pickedModel) {
                continue;
            }

            $pickedFileId = (string)($pickedModel->url ?: $pickedModel->drive_file_id);
            if ($pickedFileId === '') {
                continue;
            }

            return [$pickedModel, $candidate, $owner];
        }

        return [null, null, null];
    }

    private function hbRequestedBaseTitleIds(Request $request): array
    {
        $rawValues = [];
        foreach (['title_ids', 'title_id'] as $key) {
            $value = $request->query($key, $request->input($key, ''));
            if (is_array($value)) {
                $rawValues = array_merge($rawValues, $value);
                continue;
            }

            $rawValues = array_merge($rawValues, explode(',', (string) $value));
        }

        return collect($rawValues)
            ->map(fn ($titleId) => $this->hbCanonicalBaseTitleId((string) $titleId))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function hbUpdates(Request $req)
    {
        $auth = $this->deviceAuth->check($req, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 400);
        }

        $user = $auth['user'];
        if (!$user instanceof User) {
            return response()->json(['error' => 'device_user_not_found'], 403);
        }
        $deviceId = (string)($auth['device_id'] ?? '');
        $isPremium = $user->isPremiumLibraryActiveOnConsole();
        $requestedBaseTitleIds = $this->hbRequestedBaseTitleIds($req);

        if ($isPremium && $req->boolean('refresh_catalog', false)) {
            $premiumBaseTitleIds = empty($requestedBaseTitleIds)
                ? Game::query()
                    ->where('status', 'active')
                    ->whereIn('storage_provider', StorageProviderCatalog::premium())
                    ->pluck('titleid')
                    ->all()
                : $requestedBaseTitleIds;

            $this->syncB2ChildrenByBaseTitleIds($premiumBaseTitleIds);
        }

        $updates = GameUpdate::query()
            ->with(['game'])
            ->whereHas('game', function ($g) use ($user, $isPremium) {
                $g->where('status', 'active')
                    ->where(function ($sub) use ($user, $isPremium) {
                        $sub->whereExists(function ($linked) use ($user) {
                            $linked->select(DB::raw(1))
                                ->from('user_titles')
                                ->whereColumn('user_titles.titleid', 'games.titleid')
                                ->where('user_titles.user_id', $user->id);
                        });

                        if ($isPremium) {
                            $sub->orWhere(function ($premiumSub) {
                                $premiumSub->whereIn('storage_provider', StorageProviderCatalog::premium());
                            });
                        }
                    });
            });

        if (!empty($requestedBaseTitleIds)) {
            $updates->whereIn(DB::raw('UPPER(TRIM(base_title_id))'), $requestedBaseTitleIds);
        }

        $limit = max(1, min((int) $req->query('limit', 500), 2000));

        $result = $updates
            ->orderBy('base_title_id')
            ->orderByDesc('version_int')
            ->limit($limit)
            ->get()
            ->pipe(fn($items) => collect($this->serializeHbUpdates($items, $deviceId, true)));

        return response()->json($result);
    }

    public function hbDlcs(Request $req)
    {
        $auth = $this->deviceAuth->check($req, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 400);
        }

        $user = $auth['user'];
        if (!$user instanceof User) {
            return response()->json(['error' => 'device_user_not_found'], 403);
        }
        $deviceId = (string)($auth['device_id'] ?? '');
        $isPremium = $user->isPremiumLibraryActiveOnConsole();
        $requestedBaseTitleIds = $this->hbRequestedBaseTitleIds($req);

        if ($isPremium && $req->boolean('refresh_catalog', false)) {
            $premiumBaseTitleIds = empty($requestedBaseTitleIds)
                ? Game::query()
                    ->where('status', 'active')
                    ->whereIn('storage_provider', StorageProviderCatalog::premium())
                    ->pluck('titleid')
                    ->all()
                : $requestedBaseTitleIds;

            $this->syncB2ChildrenByBaseTitleIds($premiumBaseTitleIds);
        }

        $accessibleBaseTitleIds = $this->hbAccessibleBaseTitleIds(
            $user,
            $isPremium,
            empty($requestedBaseTitleIds) ? null : $requestedBaseTitleIds
        );
        $dlcLookupTitleIds = $this->hbDlcLookupBaseTitleIds($accessibleBaseTitleIds);

        if (empty($dlcLookupTitleIds)) {
            return response()->json([]);
        }

        $allowedBaseTitleSet = array_fill_keys($accessibleBaseTitleIds->all(), true);
        $dlcs = GameDlc::query()
            ->whereIn(DB::raw('UPPER(TRIM(base_title_id))'), $dlcLookupTitleIds)
            ->get()
            ->map(fn($dlc) => $this->normalizeHbDlcBaseTitle($dlc))
            ->filter(fn($dlc) => isset($allowedBaseTitleSet[strtoupper(trim((string)($dlc->base_title_id ?? '')))]))
            ->values();

        $result = $dlcs
            ->pipe(fn($items) => collect($this->serializeHbDlcs($items, $deviceId, true)));

        return response()->json($result);
    }

    public function hbUpdatesStatus(Request $request)
    {
        return $this->hbContentSectionStatus($request, 'updates');
    }

    public function hbDlcsStatus(Request $request)
    {
        return $this->hbContentSectionStatus($request, 'dlcs');
    }

    private function hbContentSectionStatus(Request $request, string $section)
    {
        $section = $section === 'dlcs' ? 'dlcs' : 'updates';
        $cacheKey = 'hb:content-section:' . $section . ':' . md5(json_encode([
            'device' => (string) $request->headers->get('X-Device-ID', ''),
            'app' => (string) $request->headers->get('X-App-Version', ''),
            'payload' => $request->all(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $cached = Cache::remember($cacheKey, now()->addSeconds(30), function () use ($request, $section) {
            $inner = $request->duplicate(
                $request->query->all(),
                array_merge($request->request->all(), ['response_mode' => 'full']),
                $request->attributes->all(),
                $request->cookies->all(),
                $request->files->all(),
                $request->server->all()
            );
            $inner->headers->replace($request->headers->all());

            $response = $this->hbContentStatus($inner);
            $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : 200;
            $payload = method_exists($response, 'getData') ? $response->getData(true) : [];
            if ($status !== 200 || !is_array($payload)) {
                return ['status' => $status, 'payload' => $payload];
            }

            $rows = collect($payload['data'] ?? [])->map(function (array $row) use ($section) {
                $base = [
                    'title_id' => $row['title_id'] ?? null,
                    'base_title_id' => $row['base_title_id'] ?? ($row['title_id'] ?? null),
                    'requested_title_id' => $row['requested_title_id'] ?? ($row['title_id'] ?? null),
                ];

                if ($section === 'dlcs') {
                    return $base + [
                        'dlcs_pending' => (int) ($row['dlcs_pending'] ?? 0),
                        'has_dlcs_available' => (bool) ($row['has_dlcs_available'] ?? false),
                        'pending_dlcs' => $row['pending_dlcs'] ?? [],
                        'dlcs' => $row['dlcs'] ?? [],
                        'content_status' => [
                            'installed_content_ids' => $row['content_status']['installed_content_ids'] ?? [],
                            'available_dlc_ids' => $row['content_status']['available_dlc_ids'] ?? [],
                            'pending_dlc_ids' => $row['content_status']['pending_dlc_ids'] ?? [],
                        ],
                    ];
                }

                return $base + [
                    'has_update' => (bool) ($row['has_update'] ?? false),
                    'has_updates_available' => (bool) ($row['has_updates_available'] ?? false),
                    'pending_update' => $row['pending_update'] ?? null,
                    'update' => $row['update'] ?? null,
                    'updates' => $row['updates'] ?? [],
                    'content_status' => [
                        'installed_update_version_int' => $row['content_status']['installed_update_version_int'] ?? 0,
                        'latest_update_version_int' => $row['content_status']['latest_update_version_int'] ?? 0,
                    ],
                ];
            })->values()->all();

            return ['status' => 200, 'payload' => [
                'ok' => true,
                'section' => $section,
                'count' => count($rows),
                'data' => $rows,
                'bandwidth_quota' => $payload['bandwidth_quota'] ?? null,
                'cache_ttl_seconds' => 30,
            ]];
        });

        return response()->json($cached['payload'] ?? [], (int) ($cached['status'] ?? 200));
    }

    public function hbContentStatus(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth, true), $auth['code'] ?? 400);
        }
        $responseMode = strtolower(trim((string)$request->input('response_mode', 'full')));
        $processedOnly = $responseMode === 'processed' || $request->boolean('processed_only');
        // Always evaluate cheats/translations for installed titles in this endpoint.
        // This prevents transient client flags from hiding available modules.
        $includeCheats = true;
        $includeTranslations = true;
        $includeMods = true;

        $payload = $request->validate([
            'titles' => 'required|array|max:200',
            'titles.*.title_id' => 'required|string|size:16',
            'titles.*.active_build_id' => 'nullable|string|max:32',
            'titles.*.local_build_ids' => 'nullable|array',
            'titles.*.local_build_ids.*' => 'nullable|string|max:32',
            'titles.*.installed_update_version_int' => 'nullable|integer|min:0',
            'titles.*.installed_update_version' => 'nullable|string|max:64',
            'titles.*.installed_content_ids' => 'nullable|array',
            'titles.*.installed_content_ids.*' => 'nullable|string|size:16',
            'titles.*.installed_dlc_ids' => 'nullable|array',
            'titles.*.installed_dlc_ids.*' => 'nullable|string|size:16',
            'titles.*.active_translation_build_id' => 'nullable|string|max:32',
            'titles.*.local_translation_build_ids' => 'nullable|array',
            'titles.*.local_translation_build_ids.*' => 'nullable|string|max:32',
            'titles.*.local_translation_installed' => 'nullable|boolean',
            'titles.*.local_mod_installed' => 'nullable|boolean',
            'titles.*.selected_mod_id' => 'nullable|string|max:128',
            'titles.*.local_pack_versions' => 'nullable|array|max:64',
            'titles.*.local_pack_versions.*' => 'nullable|string|max:64',
        ]);

        $user = $auth['user'];
        if (!$user instanceof User) {
            return response()->json(['error' => 'device_user_not_found'], 403);
        }
        $deviceId = (string)($auth['device_id'] ?? '');
        $includePremiumLibrary = $user->isPremiumLibraryActiveOnConsole();
        $bandwidthQuota = $this->hbBandwidthQuotaPayloadForUser($user);

        $requestedTitles = collect($payload['titles'])
            ->map(function (array $item) {
                $requestedTitleId = nps_normalize_titleid($item['title_id'] ?? null);
                if (!$requestedTitleId) {
                    return null;
                }

                $titleId = $this->hbCanonicalBaseTitleId($requestedTitleId);
                if (!$titleId) {
                    return null;
                }

                $activeBuildId = null;
                $rawActiveBuild = strtoupper(trim((string)($item['active_build_id'] ?? '')));
                if (preg_match('/([A-F0-9]{16})/', $rawActiveBuild, $matches)) {
                    $activeBuildId = $matches[1];
                }

                $localBuildIds = collect($item['local_build_ids'] ?? [])
                    ->map(function ($buildId) {
                        $raw = strtoupper(trim((string)$buildId));
                        return preg_match('/([A-F0-9]{16})/', $raw, $matches) ? $matches[1] : null;
                    })
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                $installedUpdateVersionInt = (int)($item['installed_update_version_int'] ?? 0);
                if ($installedUpdateVersionInt <= 0) {
                    $rawInstalledUpdateVersion = strtoupper(trim((string)($item['installed_update_version'] ?? '')));
                    if (preg_match('/(\d+)/', $rawInstalledUpdateVersion, $matches)) {
                        $installedUpdateVersionInt = (int)$matches[1];
                    }
                }

                $installedContentIds = collect(array_merge(
                    (array)($item['installed_content_ids'] ?? []),
                    (array)($item['installed_dlc_ids'] ?? [])
                ))
                    ->map(fn($contentId) => nps_normalize_titleid($contentId))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                $activeTranslationBuildId = null;
                $rawActiveTranslationBuild = strtoupper(trim((string)($item['active_translation_build_id'] ?? '')));
                if (preg_match('/([A-F0-9]{16})/', $rawActiveTranslationBuild, $matches)) {
                    $activeTranslationBuildId = $matches[1];
                }
                $localTranslationBuildIds = collect($item['local_translation_build_ids'] ?? [])
                    ->map(function ($buildId) {
                        $raw = strtoupper(trim((string)$buildId));
                        return preg_match('/([A-F0-9]{16})/', $raw, $matches) ? $matches[1] : null;
                    })
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                $localTranslationInstalled = (bool)($item['local_translation_installed'] ?? false);
                $localPackVersions = collect($item['local_pack_versions'] ?? [])
                    ->map(fn($version) => trim((string)$version))
                    ->filter(fn($version) => $version !== '')
                    ->unique()
                    ->values()
                    ->all();
                $localModInstalled = (bool)($item['local_mod_installed'] ?? false);
                $selectedModId = trim((string)($item['selected_mod_id'] ?? ''));

                return [
                    'requested_title_id' => $requestedTitleId,
                    'title_id' => $titleId,
                    'active_build_id' => $activeBuildId,
                    'local_build_ids' => $localBuildIds,
                    'installed_update_version_int' => $installedUpdateVersionInt,
                    'installed_content_ids' => $installedContentIds,
                    'active_translation_build_id' => $activeTranslationBuildId,
                    'local_translation_build_ids' => $localTranslationBuildIds,
                    'local_translation_installed' => $localTranslationInstalled,
                    'local_pack_versions' => $localPackVersions,
                    'local_mod_installed' => $localModInstalled,
                    'selected_mod_id' => $selectedModId,
                ];
            })
            ->filter()
            ->values();

        if ($requestedTitles->isEmpty()) {
            return response()->json([
                'ok' => true,
                'count' => 0,
                'data' => [],
                'bandwidth_quota' => $bandwidthQuota,
            ]);
        }

        $titleIds = $requestedTitles->pluck('title_id')->unique()->values();
        $titleNameByBaseTitleId = Game::query()
            ->whereIn(DB::raw('UPPER(TRIM(titleid))'), $titleIds->all())
            ->pluck('title', 'titleid')
            ->mapWithKeys(function ($title, $titleId) {
                $normalized = nps_normalize_titleid((string) $titleId);
                if ($normalized === null) {
                    return [];
                }
                $resolvedTitle = Game::resolveTitleByTitleId((string) $titleId, (string) $title);
                return [$normalized => trim($resolvedTitle) !== '' ? $resolvedTitle : null];
            })
            ->all();

        $updates = GameUpdate::query()
            ->whereIn(DB::raw('UPPER(TRIM(base_title_id))'), $titleIds->all())
            ->orderBy('base_title_id')
            ->orderByDesc('version_int')
            ->get()
            ->groupBy(fn($update) => strtoupper(trim((string)($update->base_title_id ?? ''))))
            ->map(fn($group) => $this->orderedHbUpdates($group, true, false));

        // Last-resort fallback: if scoped lookup still misses installed titles,
        // fetch by base_title_id directly to avoid hiding eligible updates.
        $missingUpdateTitleIds = $titleIds
            ->filter(fn($titleId) => !$updates->has($titleId))
            ->values();
        if ($missingUpdateTitleIds->isNotEmpty()) {
            $unscopedFallbackUpdates = GameUpdate::query()
                ->whereIn(DB::raw('UPPER(TRIM(base_title_id))'), $missingUpdateTitleIds->all())
                ->orderByDesc('version_int')
                ->get()
                ->groupBy(fn($update) => strtoupper(trim((string)($update->base_title_id ?? ''))))
                ->map(fn($group) => $this->orderedHbUpdates($group, true, false));
            foreach ($missingUpdateTitleIds as $titleId) {
                if ($unscopedFallbackUpdates->has($titleId)) {
                    $updates->put($titleId, $unscopedFallbackUpdates->get($titleId));
                }
            }
        }

        // Deterministic comparison for installed content:
        // use requested installed titles directly as canonical base set.
        $effectiveTitleIds = $titleIds->unique()->values();
        $dlcLookupTitleIds = $this->hbDlcLookupBaseTitleIds($effectiveTitleIds);
        $allowedBaseTitleSet = array_fill_keys($effectiveTitleIds->all(), true);
        $dlcs = GameDlc::query()
            ->whereIn(DB::raw('UPPER(TRIM(base_title_id))'), $dlcLookupTitleIds)
            ->get()
            ->map(fn($dlc) => $this->normalizeHbDlcBaseTitle($dlc))
            ->filter(fn($dlc) => isset($allowedBaseTitleSet[strtoupper(trim((string)($dlc->base_title_id ?? '')))]))
            ->groupBy(fn($dlc) => strtoupper(trim((string)($dlc->base_title_id ?? ''))))
            ->map(fn($group) => $this->orderedHbDlcs($group, true, false));

        $resolver = app(\App\Services\SwitchCheatResolver::class);
        $translationResolver = app(\App\Services\SwitchTranslationResolver::class);
        $cheatStatusByTitle = $includeCheats
            ? $resolver->statusMany($titleIds->all())
            : [];
        $translationStatusByTitle = $includeTranslations
            ? $translationResolver->statusMany($titleIds->all())
            : [];
        $modStatusPayload = $includeMods
            ? app(HbModPackService::class)->status(
                titles: $requestedTitles->map(fn($item) => [
                    'title_id' => $item['title_id'],
                    'active_build_id' => $item['active_build_id'],
                    'local_pack_versions' => $item['local_pack_versions'] ?? [],
                ])->values()->all(),
                appVersion: (string)($auth['app_version'] ?? '')
            )
            : ['data' => []];
        $modStatusByTitle = collect($modStatusPayload['data'] ?? [])->keyBy('title_id')->all();
        $data = [];

        foreach ($requestedTitles as $item) {
            $titleId = $item['title_id'];
            $requestedTitleId = (string) ($item['requested_title_id'] ?? $titleId);
            $updateItems = $updates->get($titleId, collect());
            $latestUpdate = $updateItems->first();
            $dlcItems = $dlcs->get($titleId, collect());
            $serializedUpdates = $updateItems->map(fn($update) => $this->serializeHbUpdate($update, $deviceId))->values();
            $serializedDlcs = $dlcItems->map(fn($d) => $this->serializeHbDlc($d, $deviceId))->values();
            $installedUpdateVersionInt = (int)($item['installed_update_version_int'] ?? 0);
            $latestUpdateVersionInt = $latestUpdate ? $this->inferHbVersionInt($latestUpdate) : 0;
            $hasInstalledUpdateInfo = $installedUpdateVersionInt > 0;
            $hasUpdatePending = $latestUpdateVersionInt > 0
                && (
                $hasInstalledUpdateInfo
                    ? $latestUpdateVersionInt > $installedUpdateVersionInt
                    : $updateItems->isNotEmpty()
                );
            $availableDlcProgramIds = $dlcItems
                ->map(fn($dlc) => strtoupper(trim((string)($this->inferHbContentTitleId($dlc)))))
                ->filter()
                ->unique()
                ->values();
            $installedContentIds = collect((array)($item['installed_content_ids'] ?? []))
                ->map(fn($contentId) => strtoupper(trim((string)$contentId)))
                ->filter()
                ->unique()
                ->values();
            $dlcsPendingCount = $installedContentIds->isNotEmpty()
                ? $availableDlcProgramIds->diff($installedContentIds)->count()
                : $availableDlcProgramIds->count();
            $hasPendingContent = $hasUpdatePending || $dlcsPendingCount > 0;
            $pendingDlcIds = $installedContentIds->isNotEmpty()
                ? $availableDlcProgramIds->diff($installedContentIds)->values()->all()
                : $availableDlcProgramIds->values()->all();
            $pendingDlcs = $serializedDlcs->filter(function (array $dlc) use ($pendingDlcIds) {
                $programId = strtoupper(trim((string)($dlc['program_id'] ?? $dlc['titleid'] ?? '')));
                return in_array($programId, $pendingDlcIds, true);
            })->values();
            $pendingUpdate = $hasUpdatePending ? $serializedUpdates->first() : null;

            $row = [
                // NPShopSwitch SceneInstalledGames usa `title_id` como chave base.
                // Manter canônico evita perder o match quando o request vier com update/DLC id.
                'title_id' => $titleId,
                'base_title_id' => $titleId,
                'requested_title_id' => $requestedTitleId,
                'has_update' => $hasUpdatePending,
                'has_updates_available' => $updateItems->isNotEmpty(),
                'dlcs_pending' => (int)$dlcsPendingCount,
                'has_dlcs_available' => $dlcItems->isNotEmpty(),
                'has_pending_content' => $hasPendingContent,
                'pending_update' => $pendingUpdate,
                'pending_dlcs' => $pendingDlcs->values()->all(),
                'content_status' => [
                    'installed_update_version_int' => $installedUpdateVersionInt,
                    'latest_update_version_int' => $latestUpdateVersionInt,
                    'installed_content_ids' => $installedContentIds->values()->all(),
                    'available_dlc_ids' => $availableDlcProgramIds->values()->all(),
                    'pending_dlc_ids' => $pendingDlcIds,
                ],
            ];

            if ($includeCheats) {
                $baseCheatStatus = $cheatStatusByTitle[$titleId] ?? [
                    'ok' => false,
                    'error' => 'no_cheats_found',
                    'title_id' => $titleId,
                    'title' => null,
                    'available_build_ids' => [],
                    'latest_build_id' => null,
                ];
                $resolvedCheats = $resolver->statusFromBase($baseCheatStatus, $item['active_build_id'], true);
                $availableBuildIds = collect($resolvedCheats['available_build_ids'] ?? [])
                    ->map(function ($buildId) {
                        $raw = strtoupper(trim((string)$buildId));
                        return preg_match('/([A-F0-9]{16})/', $raw, $matches) ? $matches[1] : null;
                    })
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                $hasCheatsAvailable = (bool)($resolvedCheats['ok'] ?? false) && !empty($availableBuildIds);
                $localBuildIds = $item['local_build_ids'];
                $missingBuildIds = array_values(array_diff($availableBuildIds, $localBuildIds));
                $hasAnyCompatibleInstalled = !empty(array_intersect($availableBuildIds, $localBuildIds));
                $hasExactAvailable = $item['active_build_id'] !== null && in_array($item['active_build_id'], $availableBuildIds, true);
                $hasExactInstalled = $item['active_build_id'] !== null && in_array($item['active_build_id'], $localBuildIds, true);

                $row['cheats'] = [
                    'title' => ($resolvedCheats['title'] ?? null) ?: ($titleNameByBaseTitleId[$titleId] ?? null),
                    'ok' => (bool)($resolvedCheats['ok'] ?? false),
                    'active_build_id' => $item['active_build_id'],
                    'selected_build_id' => $resolvedCheats['selected_build_id'] ?? ($availableBuildIds[0] ?? null),
                    'latest_build_id' => $resolvedCheats['latest_build_id'] ?? null,
                    'available_build_ids' => $availableBuildIds,
                    'local_build_ids' => $localBuildIds,
                    'missing_build_ids' => $missingBuildIds,
                    'has_cheats_available' => $hasCheatsAvailable,
                    'has_exact_available' => $hasExactAvailable,
                    'has_exact_installed' => $item['active_build_id'] === null ? $hasAnyCompatibleInstalled : $hasExactInstalled,
                    'has_cheat_update' => $hasCheatsAvailable
                        ? ($item['active_build_id'] === null
                            ? !$hasAnyCompatibleInstalled
                            : (!empty($missingBuildIds) || ($hasExactAvailable && !$hasExactInstalled)))
                        : false,
                    'match_type' => $resolvedCheats['match_type'] ?? null,
                    'error' => $resolvedCheats['error'] ?? null,
                ];
            }

            if ($includeTranslations) {
                $activeTranslationBuildId = $item['active_translation_build_id'];
                $localTranslationBuildIds = $item['local_translation_build_ids'];
                $localTranslationInstalled = (bool)($item['local_translation_installed'] ?? false);
                $baseTranslationStatus = $translationStatusByTitle[$titleId] ?? [
                    'ok' => false,
                    'error' => 'no_translations_found',
                    'title_id' => $titleId,
                    'available_build_ids' => [],
                    'has_buildless_translation' => false,
                    'available_variants' => [],
                    'has_dubbing_variant' => false,
                ];
                $resolvedTranslations = $translationResolver->statusFromBase($baseTranslationStatus, $activeTranslationBuildId, true);
                $availableTranslationBuildIds = collect($resolvedTranslations['available_build_ids'] ?? [])
                    ->map(function ($buildId) {
                        $raw = strtoupper(trim((string)$buildId));
                        return preg_match('/([A-F0-9]{16})/', $raw, $matches) ? $matches[1] : null;
                    })
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                $hasBuildlessTranslation = (bool)($resolvedTranslations['has_buildless_translation'] ?? false);
                $hasTrackedLocalTranslationBuilds = !empty($localTranslationBuildIds);
                $hasLocalTranslationInstallation = $localTranslationInstalled || $hasTrackedLocalTranslationBuilds;
                $hasAnyCompatibleTranslationInstalled = !empty(array_intersect($availableTranslationBuildIds, $localTranslationBuildIds));
                $missingTranslationBuildIds = array_values(array_diff($availableTranslationBuildIds, $localTranslationBuildIds));
                $hasExactTranslationAvailable = $activeTranslationBuildId !== null && in_array($activeTranslationBuildId, $availableTranslationBuildIds, true);
                $hasExactTranslationInstalled = $activeTranslationBuildId !== null && in_array($activeTranslationBuildId, $localTranslationBuildIds, true);
                $hasTranslationsAvailable = (bool)($resolvedTranslations['ok'] ?? false)
                    && (!empty($availableTranslationBuildIds) || $hasBuildlessTranslation);
                $hasTranslationUpdate = $hasTranslationsAvailable
                    ? ($hasBuildlessTranslation
                        ? !$hasLocalTranslationInstallation
                        : ($hasTrackedLocalTranslationBuilds
                            ? ($activeTranslationBuildId === null
                                ? !$hasAnyCompatibleTranslationInstalled
                                : (!empty($missingTranslationBuildIds) || ($hasExactTranslationAvailable && !$hasExactTranslationInstalled)))
                            : !$hasLocalTranslationInstallation))
                    : false;

                $row['translations'] = [
                    'title' => ($resolvedTranslations['title'] ?? null) ?: ($titleNameByBaseTitleId[$titleId] ?? null),
                    'ok' => (bool)($resolvedTranslations['ok'] ?? false),
                    'active_build_id' => $activeTranslationBuildId,
                    'selected_build_id' => $resolvedTranslations['selected_build_id'] ?? null,
                    'latest_build_id' => $resolvedTranslations['latest_build_id'] ?? null,
                    'available_build_ids' => $availableTranslationBuildIds,
                    'local_build_ids' => $localTranslationBuildIds,
                    'missing_build_ids' => $missingTranslationBuildIds,
                    'local_installed' => $localTranslationInstalled,
                    'has_translations_available' => $hasTranslationsAvailable,
                    'has_buildless_translation' => $hasBuildlessTranslation,
                    'has_translation_update' => $hasTranslationUpdate,
                    'match_type' => $resolvedTranslations['match_type'] ?? null,
                    'available_variants' => $resolvedTranslations['available_variants'] ?? [],
                    'has_dubbing_variant' => (bool)($resolvedTranslations['has_dubbing_variant'] ?? false),
                    'error' => $resolvedTranslations['error'] ?? null,
                ];
            }

            if ($includeMods) {
                $baseModStatus = $modStatusByTitle[$titleId] ?? [
                    'ok' => false,
                    'error' => 'no_mod_packs_found',
                    'title_id' => $titleId,
                    'active_build_id' => $item['active_build_id'],
                    'available_pack_versions' => [],
                    'local_pack_versions' => $item['local_pack_versions'] ?? [],
                    'missing_pack_versions' => [],
                    'has_mod_packs_available' => false,
                    'has_mod_pack_update' => false,
                    'packs' => [],
                ];
                $packs = collect($baseModStatus['packs'] ?? [])->values()->all();
                $selectedPack = $packs[0] ?? null;
                $hasModPacksAvailable = (bool)($baseModStatus['has_mod_packs_available'] ?? false);
                $hasModPackUpdate = (bool)($baseModStatus['has_mod_pack_update'] ?? false);
                $localModInstalled = (bool)($item['local_mod_installed'] ?? false);
                $selectedModId = trim((string)($item['selected_mod_id'] ?? ''));
                if ($selectedModId === '' && is_array($selectedPack)) {
                    $selectedModId = (string)($selectedPack['slug'] ?? $selectedPack['id'] ?? '');
                }

                $row['has_mod_packs_available'] = $hasModPacksAvailable;
                $row['has_mods'] = $hasModPacksAvailable;
                $row['has_mod_pack_update'] = $hasModPackUpdate;
                $row['has_mod_update'] = $hasModPackUpdate;
                $row['local_mod_installed'] = $localModInstalled;
                $row['mod_installed'] = $localModInstalled;
                $row['selected_mod_id'] = $selectedModId;
                $row['selected_mod_name'] = is_array($selectedPack) ? (string)($selectedPack['name'] ?? '') : '';
                $row['selected_mod_version'] = is_array($selectedPack) ? (string)($selectedPack['version'] ?? '') : '';
                $row['packs'] = $packs;
                $row['mods'] = [
                    'ok' => (bool)($baseModStatus['ok'] ?? false),
                    'error' => $baseModStatus['error'] ?? null,
                    'active_build_id' => $baseModStatus['active_build_id'] ?? ($item['active_build_id'] ?? null),
                    'available_pack_versions' => $baseModStatus['available_pack_versions'] ?? [],
                    'local_pack_versions' => $baseModStatus['local_pack_versions'] ?? ($item['local_pack_versions'] ?? []),
                    'missing_pack_versions' => $baseModStatus['missing_pack_versions'] ?? [],
                    'has_mod_packs_available' => $hasModPacksAvailable,
                    'has_mod_pack_update' => $hasModPackUpdate,
                    'local_installed' => $localModInstalled,
                    'selected_mod_id' => $row['selected_mod_id'],
                    'selected_mod_name' => $row['selected_mod_name'],
                    'selected_mod_version' => $row['selected_mod_version'],
                    'packs' => $packs,
                ];
            }

            if (!$processedOnly) {
                $row['update'] = $latestUpdate ? $this->serializeHbUpdate($latestUpdate, $deviceId) : null;
                $row['updates'] = $serializedUpdates->values()->all();
                $row['dlcs'] = $serializedDlcs->values()->all();
                $row['available_updates_count'] = $updateItems->count();
                $row['available_dlcs_count'] = $dlcItems->count();
            }

            $data[] = $row;
        }

        return response()->json([
            'ok' => true,
            'count' => count($data),
            'data' => $data,
            'bandwidth_quota' => $bandwidthQuota,
        ]);
    }

    public function stream(Request $req, string $fileId)
    {
        $auth = $this->deviceAuth->check($req, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 400);
        }

        $requester = $auth['user'];
        if (!$requester) {
            return response()->json(['error' => 'user_not_found'], 404);
        }

        /*
        |--------------------------------------------------------------------------
        | 1️⃣ Resolver entidade REAL primeiro (determinístico)
        |--------------------------------------------------------------------------
        */

        $entity = Game::where('url', $fileId)->first();
        $entityType = 'game';

        if (!$entity) {
            $entity = GameUpdate::where('url', $fileId)->first();
            $entityType = 'update';
        }

        if (!$entity) {
            $entity = GameDlc::where('url', $fileId)->first();
            $entityType = 'dlc';
        }

        if (!$entity) {
            return $this->hbErrorResponse('file_not_found', 404);
        }

        $baseGame = $this->resolveHbBaseGameForRequest($entityType, $entity, $requester);

        if (!$baseGame) {
            return $this->hbErrorResponse('game_not_found', 404);
        }

        /*
        |--------------------------------------------------------------------------
        | 2️⃣ Permissão
        |--------------------------------------------------------------------------
        */

        $hasAccess = $this->canRequesterAccessHbGame($requester, $baseGame);

        if (!$hasAccess) {
            return $this->hbErrorResponse('forbidden', 403);
        }

        /*
        |--------------------------------------------------------------------------
        | 3️⃣ Resolver owner real
        |--------------------------------------------------------------------------
        */

        $owner = null;

        if (!$owner) {
            $owner = User::find($baseGame->user_id);
        }

        if (!$owner) {
            return $this->hbErrorResponse('owner_not_found', 404);
        }

        /*
        |--------------------------------------------------------------------------
        | 4️⃣ Provider REAL da entidade (não do base)
        |--------------------------------------------------------------------------
        */

        $providerName = strtolower(
            (string)($entity->storage_provider ?: $baseGame->storage_provider ?: 'google')
        );


        if ($providerName === 'b2') {
            $path = (string)$entity->url;
            $signedSource = $this->resolvePremiumSignedLinkSource();

            if ($path === '') {
                return $this->hbErrorResponse('missing_b2_path', 422);
            }

            try {
                /** @var B2StorageProvider $b2Provider */
                $b2Provider = app(B2StorageProvider::class);
                if ($signedSource === 'b2') {
                    $signedUrl = $b2Provider->temporaryOriginUrl($path, $this->resolvePremiumSignedUrlTtlSeconds($knownSize, 'b2'));
                } else {
                    $signedUrl = $b2Provider->generateCdnUrl($path);
                }
                Log::debug('FINAL_DOWNLOAD_URL', [
                    'flow' => 'hb_download_b2',
                    'provider' => 'b2',
                    'signed_source' => $signedSource,
                    'entity_type' => $entityType,
                    'entity_id' => (int)($entity->id ?? 0),
                    'path' => $path,
                    'url' => $signedUrl,
                ]);
            } catch (\Throwable $e) {
                \Log::error('B2 signed URL generation failed', [
                    'path' => $path,
                    'error' => $e->getMessage()
                ]);

                return $this->hbErrorResponse('signed_url_generation_failed', 500);
            }

            return response()->json([
                'ok' => true,
                'provider' => 'b2',
                'direct' => true,
                'download_url' => $signedUrl,
            ], 200, [], JSON_UNESCAPED_SLASHES);
        }

        /*
        |--------------------------------------------------------------------------
        | 7️⃣ (removido) Premium lock
        |--------------------------------------------------------------------------
        |
        | Existia para forçar quem era premium a baixar pelo B2 (o mirror pago), e
        | devolvia 403 `premium_requires_b2` em qualquer outro provider. Com o gate
        | de premium fora do download, TODO usuário passa no antigo `isPremium...`,
        | e manter isso bloquearia a biblioteca pessoal (google/onedrive) de todo
        | mundo. Sem cobrança por download, a trava não protege mais nada.
        */

        /*
        |--------------------------------------------------------------------------
        | 8️⃣ Outros providers
        |--------------------------------------------------------------------------
        */

        $provider = match ($providerName) {
            'onedrive' => app(OneDriveProvider::class),
            default => app(GoogleDriveProvider::class),
        };

        $titleLabel = (string)($baseGame->title ?? $baseGame->titleid ?? $fileId);

        telemetry()->trackStreamStart($providerName, $titleLabel);

        analytics()->track('stream_start', [
            'file_id' => $fileId,
            'provider' => $providerName,
            'game_id' => $baseGame->id,
        ]);

        return $provider->streamFile($owner, $req, $fileId, null);
    }

    public function hbUserStats(Request $req)
    {
        // 1. Auth check
        $auth = $this->deviceAuth->check($req, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 401);
        }

        $user = $auth['user'];
        if (!$user) {
            return response()->json(['error' => 'user_not_found'], 404);
        }

        // Support updating premium library preference via user-stats call (requested by user).
        // Only persist the preference when the user has active premium access.
        $hasPremiumForToggle = $user->hasReachedAnnualSupport();
        if ($req->has('premium_library_active') || $req->has('show_premium_library_on_console') || $req->has('premium_library_preference')) {
            if ($hasPremiumForToggle) {
                $incomingField = $req->has('premium_library_active') ? 'premium_library_active'
                    : ($req->has('show_premium_library_on_console') ? 'show_premium_library_on_console' : 'premium_library_preference');
                $incomingValue = $req->boolean($incomingField);
                // Só persiste false se o usuário já definiu explicitamente uma preferência (não nula).
                // Preferência nula significa "nunca configurada" = premium ativo por padrão.
                // Aceitar false quando nula derrubaria o premium de usuários que acabaram de assinar
                // mas cujo app ainda reporta o estado anterior (community library).
                if ($incomingValue || $user->show_premium_library_on_console !== null) {
                    $user->setPremiumLibraryOnConsole($incomingValue);
                }
            } else {
                $user->show_premium_library_on_console = null;
                $user->save();
            }
        }

        // Ingest telemetry headers sent by the Switch app during user-stats call.
        $this->consoleStateIngestor->ingestFromHeaders(
            $req,
            $user,
            (string)($auth['device_id'] ?? '')
        );

        // 2. Coleta de estatísticas
        $savesCount = (int)\App\Models\Save::where('user_id', $user->id)->count();
        // Sum pode retornar string em alguns drivers, força float
        $savesSize = (float)\App\Models\Save::where('user_id', $user->id)->sum('size_bytes');

        $progressAgg = \DB::table('saves')
            ->where('user_id', $user->id)
            ->whereNotNull('progress_percent')
            ->selectRaw('COUNT(*) as tracked, AVG(progress_percent) as avg_progress, MAX(progress_percent) as max_progress')
            ->first();

        // Tenta obter a data do último save como "última sincronização"
        $lastSave = \App\Models\Save::where('user_id', $user->id)->latest('updated_at')->first();
        $lastSync = $lastSave ? $lastSave->updated_at->format('d/m/Y H:i') : 'Nunca';

        $completedGames = \DB::table('saves')
            ->where('user_id', $user->id)
            ->whereNotNull('progress_percent')
            ->select('title_id')
            ->groupBy('title_id')
            ->havingRaw('MAX(progress_percent) >= 90')
            ->get()
            ->count();

        $recentProgress = \DB::table('saves')
            ->where('user_id', $user->id)
            ->whereNotNull('progress_percent')
            ->orderByDesc('progress_updated_at')
            ->limit(5)
            ->get(['title_id', 'game_name', 'progress_percent', 'progress_updated_at']);

        // Contagem de jogos (base) na biblioteca do usuário
        $gamesCount = (int)\App\Models\Game::where('user_id', $user->id)
            ->count();

        // TOTAL DOWNLOADS: Se houver tabela de logs, use-a. Caso contrário, count de jogos como proxy.
        // Assumindo por enquanto que `total_downloads` é o número de jogos na biblioteca.
        $totalDownloads = $gamesCount;

        $hasApprovedSupportLast12Months = \App\Models\Donation::where('user_id', $user->id)
            ->where('status', 'approved')
            ->whereBetween('paid_at', [now()->subMonths(12), now()])
            ->exists();
        $isSupporter = $user->hasReachedAnnualSupport();

        $bandwidthQuota = $this->hbBandwidthQuotaPayloadForUser($user);

        $recommendedFwVersion = trim((string) env('HBS_RECOMMENDED_FW_VERSION', ''));
        $recommendedCfwVersion = trim((string) env('HBS_RECOMMENDED_CFW_VERSION', ''));
        $localFwVersion = trim((string) $req->header('X-Console-Firmware', ''));
        $localCfwVersion = trim((string) $req->header('X-Console-CFW-Version', ''));
        $versionOutdated = static function (string $local, string $recommended): bool {
            if ($recommended === '') {
                return false;
            }
            if ($local === '') {
                return true;
            }
            $normalize = static function (string $value): string {
                if (preg_match('/(\d+(?:\.\d+){1,3})/', $value, $m)) {
                    return $m[1];
                }
                return trim($value);
            };
            return version_compare($normalize($local), $normalize($recommended), '<');
        };
        $fwRecommended = $versionOutdated($localFwVersion, $recommendedFwVersion);
        $cfwRecommended = $versionOutdated($localCfwVersion, $recommendedCfwVersion);

        // 3. Resposta enriquecida
        return response()->json([
            'fwrecommended' => $fwRecommended,
            'cfwrecommended' => $cfwRecommended,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar_url' => $user->avatar_url,
                'is_authorized' => true,
                'type' => $user->type,
                'is_supporter' => $isSupporter,
                'has_approved_support_last_12_months' => $hasApprovedSupportLast12Months,
                'premium_library_enabled' => $isSupporter,
                'premium_library_active' => $user->isPremiumLibraryActiveOnConsole(),
                'premium_library_preference' => (bool)($user->show_premium_library_on_console ?? true),
            ],
            'stats' => [
                'saves_cloud_count' => $savesCount,
                'saves_cloud_size' => $savesSize,       // Envia como number (float)
                'total_games' => $gamesCount,
                'total_downloads' => $totalDownloads,
                'saves_progress_tracked' => (int)($progressAgg->tracked ?? 0),
                'saves_progress_avg_percent' => (float)($progressAgg->avg_progress ?? 0),
                'saves_progress_best_percent' => (int)($progressAgg->max_progress ?? 0),
                'games_completed_estimate' => (int)$completedGames,
                'recent_progress' => $recentProgress,
                'last_sync' => $lastSync,
                'server_time' => now()->toDateTimeString(),
                'fwrecommended' => $fwRecommended,
                'cfwrecommended' => $cfwRecommended,
                'recommended_fw_version' => $recommendedFwVersion,
                'recommended_cfw_version' => $recommendedCfwVersion,
                'bandwidth_quota' => $bandwidthQuota,
            ],
            'config' => [
                'theme_accent' => '#E60012', // Nintendo Red
                'support_url' => route('donate.public'),
                'motd' => 'Bem-vindo ao NPShop Switch! Explore seu catálogo pessoal e sincronize seus saves com a nuvem.',
            ]
        ]);
    }

    private function hbBandwidthQuotaPayloadForUser(User $user): array
    {
        $windowKey = now()->format('Y-m');
        $usageWindow = \App\Models\UsageWindow::query()
            ->where('user_id', (int)$user->id)
            ->where('window_key', $windowKey)
            ->first();

        $quotaLimit = max(0, (int)($usageWindow->bytes_limit ?? 0));
        $quotaUsed = max(0, (int)($usageWindow->bytes_used ?? 0));
        $quotaRemaining = max(0, $quotaLimit - $quotaUsed);
        $bonusRemaining = $this->bandwidthQuotaService->activeCreditBytes((int)$user->id);
        $quotaUsedPct = $quotaLimit > 0 ? round(($quotaUsed / $quotaLimit) * 100, 2) : 0.0;
        $downloadedMonth = (int)\App\Models\DownloadGrant::query()
            ->where('user_id', (int)$user->id)
            ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('bytes_accounted');
        $fairUse = $this->bandwidthQuotaService->fairUsePolicy();

        return [
            'window_key' => $windowKey,
            'fair_use' => [
                'enabled' => (bool)($fairUse['enabled'] ?? true),
                'numerator' => (int)($fairUse['numerator'] ?? 1),
                'denominator' => (int)($fairUse['denominator'] ?? 10),
            ],
            'monthly_downloaded_bytes' => $downloadedMonth,
            'monthly_quota_debit_by_policy_bytes' => $this->bandwidthQuotaService->quotaDebitForDownloadedBytes($downloadedMonth),
            'monthly_limit_bytes' => $quotaLimit,
            'monthly_used_bytes' => $quotaUsed,
            'monthly_remaining_bytes' => $quotaRemaining,
            'bonus_remaining_bytes' => $bonusRemaining,
            'total_remaining_bytes' => $quotaRemaining + $bonusRemaining,
            'monthly_used_pct' => $quotaUsedPct,
        ];
    }
// ============================================================
// ✅ NORMALIZAÇÃO/AAA SEARCH HELPERS (precisam estar no Controller)
// ============================================================

    private function normalizeSearch(string $q): string
    {
        $q = trim($q);
        if ($q === '') return '';

        // lower
        $q = mb_strtolower($q, 'UTF-8');

        // remove acentos (se intl existir, melhor)
        if (class_exists(\Transliterator::class)) {
            $tr = \Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC');
            if ($tr) {
                $q = $tr->transliterate($q);
            }
        } else {
            $q = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $q) ?: $q;
            $q = mb_strtolower($q, 'UTF-8');
        }

        // unifica separadores e remove pontuação
        $q = preg_replace('/[_\-]+/u', ' ', $q) ?? $q;
        $q = preg_replace('/[^\pL\pN\s]+/u', ' ', $q) ?? $q;

        // colapsa espaços
        $q = preg_replace('/\s+/u', ' ', $q) ?? $q;

        return trim($q);
    }

    /**
     * Expr SQL para normalizar campo (case + accent insensitive).
     * utf8mb4_0900_ai_ci: accent-insensitive, MySQL 8.0+.
     */
    private function sqlNorm(string $colSql): string
    {
        return "LOWER(CONVERT($colSql USING utf8mb4)) COLLATE utf8mb4_0900_ai_ci";
    }

    /**
     * Aplica busca AAA:
     * - normaliza query e tokeniza
     * - tokens em AND (cada token precisa aparecer em title/filename/titleid)
     * - ranking: exact/prefix/contains
     */
    private function applyAaaSearch(\Illuminate\Database\Eloquent\Builder $q, string $searchRaw): void
    {
        // normalize + tokens vem de App\Support\GameSearch — MESMO codigo que a busca
        // do pipeline usa, pra as duas nao divergirem (foi o que fez "Digimon Time
        // Stranger" achar aqui e nao no pipeline).
        $search = \App\Support\GameSearch::normalize($searchRaw);
        if ($search === '') return;

        $tokens = \App\Support\GameSearch::tokens($search);
        if (!$tokens) {
            return; // termo muito curto: sem busca, sem full scan
        }

        $titleN = $this->sqlNorm('games.title');
        $tidN = $this->sqlNorm('games.titleid');
        $hasFilenameColumn = Schema::hasColumn('games', 'filename');
        $fileN = $hasFilenameColumn ? $this->sqlNorm('games.filename') : null;

        // FULLTEXT quando todos os tokens têm ≥3 chars e a busca não parece um titleid hex.
        // innodb_ft_min_token_size=3; abaixo disso recai em LIKE.
        $isLikelyTitleIdSearch = (bool) preg_match('/^[0-9a-fA-F]{4,}/', $search);
        $allTokensFulltextable = !$isLikelyTitleIdSearch
            && $tokens !== []
            && min(array_map(fn($t) => mb_strlen($t, 'UTF-8'), $tokens)) >= 3;

        if ($allTokensFulltextable) {
            // Boolean mode: +token* significa "começa com token" (prefix) — bem mais rápido que LIKE.
            $boolExpr = implode(' ', array_map(fn($t) => '+' . $t . '*', $tokens));
            $ftCols = $hasFilenameColumn ? 'games.title, games.filename' : 'games.title';
            $q->whereRaw("MATCH($ftCols) AGAINST (? IN BOOLEAN MODE)", [$boolExpr]);
        } else {
            // Fallback LIKE para termos curtos ou buscas de titleid.
            foreach ($tokens as $t) {
                $tokenEscaped = str_replace('%', '\\%', $t);
                $like = '%' . $tokenEscaped . '%';
                $q->where(function ($s) use ($titleN, $fileN, $tidN, $like) {
                    $s->whereRaw("$titleN LIKE ?", [$like])
                        ->orWhereRaw("$tidN LIKE ?", [$like]);
                    if ($fileN !== null) {
                        $s->orWhereRaw("$fileN LIKE ?", [$like]);
                    }
                });
            }
        }

        $likeAll = '%' . str_replace('%', '\\%', $search) . '%';
        $prefixAll = str_replace('%', '\\%', $search) . '%';
        $exactAll = str_replace('%', '\\%', $search);

        if ($fileN !== null) {
            $rankSql = "
            CASE
                WHEN $titleN = ? THEN 0
                WHEN $titleN LIKE ? THEN 1
                WHEN $titleN LIKE ? THEN 2
                WHEN $fileN  = ? THEN 3
                WHEN $fileN  LIKE ? THEN 4
                WHEN $fileN  LIKE ? THEN 5
                WHEN $tidN   LIKE ? THEN 6
                ELSE 99
            END
        ";

            $q->orderByRaw($rankSql, [
                $exactAll,
                $prefixAll,
                $likeAll,
                $exactAll,
                $prefixAll,
                $likeAll,
                $likeAll,
            ]);
        } else {
            $rankSql = "
            CASE
                WHEN $titleN = ? THEN 0
                WHEN $titleN LIKE ? THEN 1
                WHEN $titleN LIKE ? THEN 2
                WHEN $tidN   LIKE ? THEN 3
                ELSE 99
            END
        ";

            $q->orderByRaw($rankSql, [
                $exactAll,
                $prefixAll,
                $likeAll,
                $likeAll,
            ]);
        }

        $q->orderByDesc('games.updated_at');
        $q->orderByDesc('games.id');
    }

    private function downloadPopularityOrderSql(): string
    {
        return "(SELECT COUNT(*) FROM download_grants dg " .
            "WHERE dg.status IN ('active','completed') " .
            "AND UPPER(TRIM(dg.file_id)) = UPPER(TRIM(games.titleid)))";
    }

    private function normalizeLibrarySort(string $sort): string
    {
        $sort = strtolower(trim($sort));

        return in_array($sort, self::LIBRARY_SORTS, true) ? $sort : 'title_asc';
    }

    private function librarySortOptions(): array
    {
        return [
            'relevance' => __('Relevância'),
            'title_asc' => __('Nome A-Z'),
            'title_desc' => __('Nome Z-A'),
            'recent' => __('Adicionados recente'),
            'updated_desc' => __('Atualizados recente'),
            'release_year_desc' => __('Lançamento'),
            'size_desc' => __('Maior tamanho'),
        ];
    }

    private function applyLibrarySort(\Illuminate\Database\Eloquent\Builder $q, string $sort): void
    {
        $q->reorder();

        switch ($sort) {
            case 'title_desc':
                $q->orderByRaw($this->sqlNorm('title') . ' DESC');
                return;
            case 'recent':
                $q->orderByDesc('games.created_at')
                    ->orderByDesc('games.id');
                return;
            case 'updated_desc':
                $q->orderByDesc('games.updated_at')
                    ->orderByDesc('games.id');
                return;
            case 'release_year_desc':
                $q->orderByRaw('(SELECT MAX(rgm.release_year) FROM retro_game_metadata rgm WHERE rgm.titleid = games.titleid) DESC')
                    ->orderByRaw($this->sqlNorm('title'));
                return;
            case 'size_desc':
                $q->orderByDesc(DB::raw('CAST(COALESCE(games.fileSize, 0) AS UNSIGNED)'))
                    ->orderByRaw($this->sqlNorm('title'));
                return;
            case 'relevance':
                return;
            case 'title_asc':
            default:
                $q->orderByRaw($this->sqlNorm('title'));
                return;
        }
    }

    private function selectedGenresFromRequest(Request $request): array
    {
        $raw = $request->input('genres', []);
        if (!is_array($raw)) {
            $raw = [];
        }

        $single = trim((string)$request->query('genre', ''));
        if ($single !== '') {
            $raw[] = $single;
        }

        return collect($raw)
            ->map(fn($genre) => trim((string)$genre))
            ->filter()
            ->unique()
            ->take(6)
            ->values()
            ->all();
    }

    private function requestIncludesMatureCategory(Request $request): bool
    {
        $raw = strtolower(trim((string)$request->query('include_mature', '0')));
        return in_array($raw, ['1', 'true', 'on', 'yes'], true);
    }

    private function applyMatureCategoryFilter(\Illuminate\Database\Eloquent\Builder $q, bool $includeMatureCategory): void
    {
        if ($includeMatureCategory) {
            return;
        }

        $q->where(function ($safeQuery) {
            $safeQuery->whereRaw("COALESCE(TRIM(games.age_rating), '') <> '18+'")
                ->where(function ($metaSafe) {
                    $metaSafe->whereDoesntHave('retroMetadata')
                        ->orWhereHas('retroMetadata', function ($retro) {
                            $retro->where(function ($meta) {
                                foreach ($this->matureGenreKeywords() as $keyword) {
                                    $meta->whereRaw('LOWER(COALESCE(genre, "")) NOT LIKE ?', ['%' . $keyword . '%']);
                                }
                            });
                        });
                });
        });
    }

    private function applyGenreFilter(\Illuminate\Database\Eloquent\Builder $q, array $genres): void
    {
        if ($genres === []) {
            return;
        }

        $q->where(function ($genreQuery) use ($genres) {
            foreach ($genres as $genre) {
                $genreQuery->orWhereHas('retroMetadata', function ($retro) use ($genre) {
                    $retro->where('genre', 'like', '%' . str_replace('%', '\\%', $genre) . '%');
                });
            }
        });
    }

    private function buildGenreFacets(\Illuminate\Database\Eloquent\Builder $q, bool $includeMatureCategory = true)
    {
        $rows = $q
            ->join('retro_game_metadata as rm', 'rm.titleid', '=', 'games.titleid')
            ->whereNotNull('rm.genre')
            ->whereRaw("TRIM(rm.genre) <> ''")
            ->distinct()
            ->get([
                'games.titleid',
                DB::raw('rm.genre as genre'),
            ]);

        $counts = [];
        foreach ($rows as $row) {
            $titleId = strtoupper(trim((string)($row->titleid ?? '')));
            if ($titleId === '') {
                continue;
            }

            foreach ($this->explodeGenres((string)($row->genre ?? '')) as $genre) {
                if (!$includeMatureCategory && $this->isMatureGenre($genre)) {
                    continue;
                }
                $counts[$genre] ??= [];
                $counts[$genre][$titleId] = true;
            }
        }

        return collect($counts)
            ->map(fn(array $titles, string $genre) => (object)[
                'genre' => $genre,
                'games_count' => count($titles),
            ])
            ->sort(function ($a, $b) {
                $countCmp = $b->games_count <=> $a->games_count;
                if ($countCmp !== 0) {
                    return $countCmp;
                }

                return strnatcasecmp((string)$a->genre, (string)$b->genre);
            })
            ->take(40)
            ->values();
    }

    private function explodeGenres(string $genreString): array
    {
        return collect(preg_split('/\s*[,\/|]\s*/', $genreString))
            ->map(fn($genre) => trim((string)$genre))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function isMatureGenre(string $genre): bool
    {
        $normalized = strtolower(trim($genre));
        if ($normalized === '') {
            return false;
        }

        foreach ($this->matureGenreKeywords() as $keyword) {
            if (str_contains($normalized, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function matureGenreKeywords(): array
    {
        return [
            'adult',
            'adults only',
            '18+',
            '18 plus',
            'mature',
            'horror',
            'terror',
            'erotic',
            'sexual',
            'nsfw',
            'gore',
            'violent',
            'violence',
        ];
    }

    private function backfillAgeRatingsFromMetadata($games): void
    {
        foreach ($games as $game) {
            $current = strtoupper(trim((string) ($game->age_rating ?? '')));
            if ($current !== '') {
                continue;
            }

            $inferred = $this->inferAgeRatingFromMetadata($game);
            if ($inferred === null) {
                continue;
            }

            $game->age_rating = $inferred;
            $game->save();

            GameData::query()
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [strtoupper(trim((string) $game->titleid))])
                ->where(function ($query) {
                    $query->whereNull('age_rating')
                        ->orWhereRaw("TRIM(COALESCE(age_rating, '')) = ''");
                })
                ->update(['age_rating' => $inferred]);
        }
    }

    private function inferAgeRatingFromMetadata(Game $game): ?string
    {
        $rawStored = strtoupper(trim((string) data_get($game->gameData, 'age_rating')));
        if ($rawStored !== '' && in_array($rawStored, self::AGE_RATING_OPTIONS, true)) {
            return $rawStored;
        }

        $numeric = (int) data_get($game->gameData, 'rating', 0);
        if ($numeric >= 18) return '18+';
        if ($numeric >= 16) return '16+';
        if ($numeric >= 14) return '14+';
        if ($numeric >= 12) return '12+';
        if ($numeric >= 10) return '10+';
        if ($numeric > 0 && $numeric < 10) return 'L';

        $genre = strtolower(trim((string) data_get($game->retroMetadata, 'genre', '')));
        if ($genre !== '' && $this->isMatureGenre($genre)) {
            return '18+';
        }

        return null;
    }

    private function normalizeAgeRating(string $value): ?string
    {
        $normalized = strtoupper(trim($value));
        if ($normalized === '') {
            return null;
        }

        if ($normalized === 'LIVRE') {
            $normalized = 'L';
        }

        if (!in_array($normalized, self::AGE_RATING_OPTIONS, true)) {
            throw ValidationException::withMessages([
                'age_rating' => __('Classificação etária inválida.'),
            ]);
        }

        return $normalized;
    }

    private function deviceAgeRatingMax(string $deviceId): ?string
    {
        $normalizedDeviceId = strtoupper(trim($deviceId));
        if ($normalizedDeviceId === '') {
            return null;
        }

        $value = (string) DeviceCode::query()
            ->whereRaw('UPPER(TRIM(device_id)) = ?', [$normalizedDeviceId])
            ->value('age_rating_max');

        $value = strtoupper(trim($value));
        if ($value === '') {
            return null;
        }

        return in_array($value, self::AGE_RATING_OPTIONS, true) ? $value : null;
    }

    private function normalizeAgeRatingFilter(string $value): ?string
    {
        $normalized = strtoupper(trim($value));
        if ($normalized === '') {
            return null;
        }

        return in_array($normalized, self::AGE_RATING_OPTIONS, true) && $normalized !== ''
            ? $normalized
            : null;
    }

    private function ageRatingRank(string $rating): int
    {
        return match (strtoupper(trim($rating))) {
            'L' => 0,
            '10+' => 10,
            '12+' => 12,
            '14+' => 14,
            '16+' => 16,
            '18+' => 18,
            default => 0,
        };
    }

    private function applyAgeRatingCapFilter(\Illuminate\Database\Eloquent\Builder $q, ?string $maxAgeRating): void
    {
        if ($maxAgeRating === null) {
            return;
        }

        $cap = $this->ageRatingRank($maxAgeRating);
        $q->whereRaw(
            "CASE UPPER(TRIM(COALESCE(games.age_rating, ''))) " .
            "WHEN '18+' THEN 18 WHEN '16+' THEN 16 WHEN '14+' THEN 14 " .
            "WHEN '12+' THEN 12 WHEN '10+' THEN 10 WHEN 'L' THEN 0 ELSE 0 END <= ?",
            [$cap]
        );
    }

    private function applyAgeRatingFilter(\Illuminate\Database\Eloquent\Builder $q, ?string $ageRating): void
    {
        if ($ageRating === null) {
            return;
        }

        $cap = $this->ageRatingRank($ageRating);
        $q->where(function ($ageQuery) use ($cap) {
            $ageQuery->whereRaw(
                "(CASE UPPER(TRIM(COALESCE(games.age_rating, ''))) " .
                "WHEN '18+' THEN 18 WHEN '16+' THEN 16 WHEN '14+' THEN 14 " .
                "WHEN '12+' THEN 12 WHEN '10+' THEN 10 WHEN 'L' THEN 0 ELSE 0 END) <= ?",
                [$cap]
            )->orWhereHas('gameData', function ($meta) use ($cap) {
                    $meta->whereRaw(
                        "(CASE UPPER(TRIM(COALESCE(age_rating, ''))) " .
                        "WHEN '18+' THEN 18 WHEN '16+' THEN 16 WHEN '14+' THEN 14 " .
                        "WHEN '12+' THEN 12 WHEN '10+' THEN 10 WHEN 'L' THEN 0 ELSE 0 END) <= ?",
                        [$cap]
                    );
                });
        });
    }

    private function normalizeYearRange(string $range): ?string
    {
        $range = trim($range);
        $options = array_keys($this->yearRangeOptions());

        return in_array($range, $options, true) ? $range : null;
    }

    private function yearRangeOptions(): array
    {
        $currentYear = (int)now()->year;

        return [
            '2023_' . $currentYear => __('2023 até hoje'),
            '2020_2022' => __('2020 a 2022'),
            '2015_2019' => __('2015 a 2019'),
            '2010_2014' => __('2010 a 2014'),
            '2000_2009' => __('2000 a 2009'),
            '1990_1999' => __('1990 a 1999'),
            '1980_1989' => __('1980 a 1989'),
            'before_1980' => __('Antes de 1980'),
        ];
    }

    private function applyYearRangeFilter(\Illuminate\Database\Eloquent\Builder $q, ?string $range): void
    {
        if ($range === null) {
            return;
        }

        if ($range === 'before_1980') {
            $q->whereHas('retroMetadata', fn($retro) => $retro->where('release_year', '<', 1980));
            return;
        }

        [$from, $to] = array_pad(explode('_', $range, 2), 2, null);
        $fromYear = (int)$from;
        $toYear = (int)$to;
        if ($fromYear <= 0 || $toYear <= 0) {
            return;
        }

        $q->whereHas('retroMetadata', fn($retro) => $retro->whereBetween('release_year', [$fromYear, $toYear]));
    }

    private function normalizeSizeBucket(string $bucket): ?string
    {
        $bucket = trim($bucket);
        $options = array_keys($this->sizeBucketOptions());

        return in_array($bucket, $options, true) ? $bucket : null;
    }

    private function sizeBucketOptions(): array
    {
        return [
            'under_4gb' => __('Até 4 GB'),
            '4_8gb' => __('4 a 8 GB'),
            '8_16gb' => __('8 a 16 GB'),
            '16gb_plus' => __('16+ GB'),
        ];
    }

    private function applySizeBucketFilter(\Illuminate\Database\Eloquent\Builder $q, ?string $bucket): void
    {
        if ($bucket === null) {
            return;
        }

        $gb = 1024 * 1024 * 1024;

        match ($bucket) {
            'under_4gb' => $q->whereRaw('CAST(COALESCE(games.fileSize, 0) AS UNSIGNED) < ?', [4 * $gb]),
            '4_8gb' => $q->whereRaw('CAST(COALESCE(games.fileSize, 0) AS UNSIGNED) BETWEEN ? AND ?', [4 * $gb, (8 * $gb) - 1]),
            '8_16gb' => $q->whereRaw('CAST(COALESCE(games.fileSize, 0) AS UNSIGNED) BETWEEN ? AND ?', [8 * $gb, (16 * $gb) - 1]),
            '16gb_plus' => $q->whereRaw('CAST(COALESCE(games.fileSize, 0) AS UNSIGNED) >= ?', [16 * $gb]),
            default => null,
        };
    }

    private function resolvePremiumSignedUrlTtlSeconds(int $fileSizeBytes, string $provider): int
    {
        $provider = strtolower(trim($provider));
        $defaultTtl = match ($provider) {
            'bunny' => 86400, // 24h
            'b2' => 86400,    // 24h
            default => 86400, // 24h
        };

        $configuredTtl = (int)config("services.{$provider}.download_ttl_seconds", $defaultTtl);
        $ttl = max(3600, min(86400, $configuredTtl));

        return $ttl;
    }

    private function resolvePremiumSignedLinkSource(): string
    {
        // 'cdn' routes downloads through the configured community CDN
        // instead of B2's S3 origin endpoint. B2 direct throttles and drops
        // long connections, which caused download speeds to collapse (54 → 10
        // Mbps) with repeated network_retry_exhausted interrupts. Override via
        // PREMIUM_SIGNED_LINK_SOURCE=b2 to fall back to the S3 origin path.
        return (string) env('PREMIUM_SIGNED_LINK_SOURCE', 'cdn');
    }

    public function destroy($id)
    {
        $user = auth()->user();
        abort_if(!$user, 401);

        $game = Game::findOrFail($id);
        $userId = (int)$user->id;

        if ((int)$game->user_id === $userId) {
            $game->delete();

            return redirect()->back()->with('success', 'Jogo removido do seu catalogo de jogos.');
        }

        $titleId = nps_normalize_titleid((string)($game->titleid ?? ''));
        $detached = 0;
        if ($titleId !== null) {
            $detached = DB::table('user_titles')
                ->where('user_id', $userId)
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
                ->delete();
        }

        if ($detached > 0) {
            return redirect()->back()->with('success', 'Jogo removido do seu catalogo de jogos.');
        }

        abort(403);

    }
}
