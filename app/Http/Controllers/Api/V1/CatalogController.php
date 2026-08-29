<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Game;
use App\Services\Discovery\GameDiscoveryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CatalogController extends ApiController
{
    public function __construct(private GameDiscoveryService $discovery)
    {
    }

    /** Trilhas de descoberta (estilo Steam). */
    public function discover()
    {
        $userId = (int) Auth::id();
        $owned = $userId > 0 ? $this->discovery->ownedTitleIds($userId) : collect();
        $topGenres = $this->discovery->topGenresForUser($owned, 3);

        $rails = [
            ['key' => 'trending', 'title' => 'Em alta', 'games' => $this->gameList($this->discovery->trending())],
            ['key' => 'new', 'title' => 'Novidades', 'games' => $this->gameList($this->discovery->newest())],
        ];

        if (!empty($topGenres)) {
            $rec = $this->discovery->byGenre($topGenres[0], $owned);
            if ($rec->isNotEmpty()) {
                $rails[] = ['key' => 'recommended', 'title' => 'Recomendados pra você', 'games' => $this->gameList($rec)];
            }
        }

        $genres = !empty($topGenres) ? $topGenres : ['Adventure', 'RPG', 'Platform'];
        foreach (array_slice($genres, 0, 3) as $g) {
            $list = $this->discovery->byGenre($g, collect());
            if ($list->count() >= 4) {
                $rails[] = ['key' => 'genre:' . $g, 'title' => $g, 'games' => $this->gameList($list)];
            }
        }

        return response()->json(['ok' => true, 'rails' => $rails]);
    }

    /** Catálogo paginado/buscável. */
    public function games(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->query('page', 1));

        $query = $this->discovery->catalogBase()->select('games.*')->orderByDesc('games.id');
        if ($q !== '') {
            $like = '%' . str_replace('%', '\\%', $q) . '%';
            $query->where(function ($w) use ($like) {
                $w->where('games.title', 'like', $like)->orWhere('games.titleid', 'like', $like);
            });
        }

        $games = $query->limit(40)->offset(($page - 1) * 40)->get()
            ->unique(fn ($g) => strtoupper(trim((string) $g->titleid)))->values();

        return response()->json([
            'ok' => true,
            'page' => $page,
            'data' => $this->gameList($games),
        ]);
    }

    /** Detalhe do jogo (estilo eShop). */
    public function game(string $titleId)
    {
        $tid = strtoupper(trim($titleId));
        $game = Game::with(['updates', 'dlcs', 'gameData', 'retroMetadata'])
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$tid])
            ->where('status', 'active')
            ->orderByDesc('id')
            ->first();

        if (!$game) {
            return response()->json(['ok' => false, 'error' => 'not_found'], 404);
        }

        $detail = nps_resolve_detail_metadata(
            $game->gameData,
            $game->retroMetadata,
            $game->title,
            (string) $game->titleid,
            (string) ($game->eshop_nsuid ?? ''),
            (string) ($game->eshop_region ?? ''),
            (string) ($game->console ?? 'Switch')
        );

        $updates = $game->updates;
        $dlcs = $game->dlcs;
        $baseSize = (int) ($game->fileSize ?? 0);
        $upSize = (int) $updates->sum('size_bytes');
        $dlcSize = (int) $dlcs->sum('size_bytes');
        $nsw = $game->nswpediaMetadata ?? null;

        // game_shares deixou de ser requisito: conta as fontes visíveis do título
        // (status active + is_active), inclusive as publicadas via pipeline/contrib
        // que não criam share.
        $sources = (int) DB::table('games')
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$tid])
            ->where('status', 'active')
            ->where('is_active', 1)
            ->distinct()->count(DB::raw("LOWER(TRIM(COALESCE(NULLIF(storage_provider, ''), 'b2')))"));

        return response()->json([
            'ok' => true,
            'game' => $this->gameArray($game) + [
                'description' => $detail['description'] ?? null,
                'genre' => data_get($detail, 'genre'),
                'publisher' => data_get($detail, 'publisher'),
                'developer' => data_get($detail, 'developer'),
                'release_year' => data_get($detail, 'release_year'),
                'rating' => data_get($detail, 'rating'),
                'screenshots' => array_values((array) ($detail['screenshots'] ?? [])),
                'banner' => $game->banner_url ?? null,
                'total_size' => $baseSize + $upSize + $dlcSize,
                'base_size' => $baseSize,
                'updates_count' => $updates->count(),
                'updates_size' => $upSize,
                'dlcs_count' => $dlcs->count(),
                'dlcs_size' => $dlcSize,
                'sources' => $sources,
                'required_firmware' => $nsw->required_firmware ?? null,
                'version' => $nsw->version ?? null,
            ],
        ]);
    }
}
