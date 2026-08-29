<?php

namespace App\Http\Controllers;

use App\Models\Game;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DiscoverController extends Controller
{
    /**
     * Loja / Descoberta 2.0 (estilo Steam): trilhas de em alta, novidades,
     * recomendados por gênero, coleções e "porque você jogou X".
     */
    public function index()
    {
        $user = Auth::user();
        $hasRetro = Schema::hasTable('retro_game_metadata');

        $ownedTitleIds = collect();
        if ($user) {
            $ownedTitleIds = DB::table('user_titles')
                ->where('user_id', $user->id)
                ->pluck('titleid')
                ->map(fn ($t) => strtoupper(trim((string) $t)))
                ->filter()
                ->unique()
                ->values();
        }

        $trending = $this->trending();

        $rails = [];
        $rails[] = ['key' => 'trending', 'title' => __('Em alta'), 'icon' => 'bi-fire', 'games' => $trending];
        $rails[] = ['key' => 'new', 'title' => __('Novidades no catálogo'), 'icon' => 'bi-stars', 'games' => $this->newest()];

        // Spotlight estilo eShop: destaques com key art (banner). Cai pros trending se faltar arte.
        $featured = $trending->filter(fn ($g) => filled($g->banner))->take(5)->values();
        if ($featured->count() < 3) {
            $featured = $trending->take(5)->values();
        }

        // Charts "Mais baixados" com ranking.
        $charts = $this->charts();

        $topGenres = [];
        if ($hasRetro && $ownedTitleIds->isNotEmpty()) {
            $genreRows = DB::table('retro_game_metadata')
                ->whereIn(DB::raw('UPPER(TRIM(titleid))'), $ownedTitleIds->all())
                ->whereNotNull('genre')
                ->pluck('genre');
            $topGenres = $this->topGenres($genreRows, 3);
        }

        $recommended = collect();
        if (!empty($topGenres)) {
            $recommended = $this->byGenre($topGenres[0], $ownedTitleIds);
            if ($recommended->isNotEmpty()) {
                array_splice($rails, 2, 0, [[
                    'key' => 'recommended',
                    'title' => __('Recomendados pra você'),
                    'icon' => 'bi-magic',
                    'games' => $recommended,
                ]]);
            }
        }

        // Coleções por gênero (personalizadas ou padrão).
        $collectionGenres = !empty($topGenres)
            ? $topGenres
            : ['Adventure', 'RPG', 'Platform', 'Racing'];
        $collections = [];
        foreach (array_slice($collectionGenres, 0, 3) as $genre) {
            $games = $this->byGenre($genre, collect());
            if ($games->count() >= 4) {
                $collections[] = ['title' => $genre, 'games' => $games];
            }
        }

        // "Porque você jogou X"
        $because = null;
        if ($hasRetro && $ownedTitleIds->isNotEmpty()) {
            $because = $this->becauseYouPlayed($ownedTitleIds);
        }

        return view('discover.index', compact('rails', 'collections', 'because', 'featured', 'charts'));
    }

    /** Mais baixados (chart), com a contagem para o ranking. */
    private function charts(): Collection
    {
        return $this->catalogBase()
            ->leftJoinSub($this->downloadStats(), 'ds', 'ds.file_id', '=', 'games.titleid')
            ->select('games.*', DB::raw('COALESCE(ds.c, 0) as dl_count'))
            ->orderByDesc(DB::raw('COALESCE(ds.c, 0)'))
            ->orderByDesc('games.id')
            ->limit(30)->get()
            ->unique(fn ($g) => strtoupper(trim((string) $g->titleid)))
            ->take(10)->values();
    }

    private function catalogBase()
    {
        // Gate ÚNICO de visibilidade = Game::scopeVisible (status=active + is_active).
        // game_shares DEIXOU de ser requisito de visibilidade (idem GameShareController,
        // LEFT JOIN) — jogos publicados via pipeline/contrib não criam share e sumiam
        // da Descoberta. Agora todo jogo visível no B2 é descobrível.
        return Game::query()
            ->visible()
            ->where('games.storage_provider', 'b2');
    }

    private function downloadStats()
    {
        return DB::table('download_grants')
            ->select('file_id', DB::raw('COUNT(*) as c'))
            ->whereIn('status', ['active', 'completed'])
            ->groupBy('file_id');
    }

    private function trending(): Collection
    {
        return $this->catalogBase()
            ->leftJoinSub($this->downloadStats(), 'ds', 'ds.file_id', '=', 'games.titleid')
            ->select('games.*')
            ->orderByDesc(DB::raw('COALESCE(ds.c, 0)'))
            ->orderByDesc('games.id')
            ->limit(40)->get()
            ->unique(fn ($g) => strtoupper(trim((string) $g->titleid)))
            ->take(15)->values();
    }

    private function newest(): Collection
    {
        return $this->catalogBase()
            ->select('games.*')
            ->orderByDesc('games.created_at')
            ->orderByDesc('games.id')
            ->limit(40)->get()
            ->unique(fn ($g) => strtoupper(trim((string) $g->titleid)))
            ->take(15)->values();
    }

    private function byGenre(string $genre, Collection $excludeTitleIds): Collection
    {
        $genre = trim($genre);
        if ($genre === '') {
            return collect();
        }

        $q = $this->catalogBase()
            ->join('retro_game_metadata as rm', 'rm.titleid', '=', 'games.titleid')
            ->leftJoinSub($this->downloadStats(), 'ds', 'ds.file_id', '=', 'games.titleid')
            ->where('rm.genre', 'like', '%' . str_replace('%', '\\%', $genre) . '%')
            ->select('games.*')
            ->orderByDesc(DB::raw('COALESCE(ds.c, 0)'))
            ->orderByDesc('games.id');

        if ($excludeTitleIds->isNotEmpty()) {
            $q->whereNotIn(DB::raw('UPPER(TRIM(games.titleid))'), $excludeTitleIds->all());
        }

        return $q->limit(40)->get()
            ->unique(fn ($g) => strtoupper(trim((string) $g->titleid)))
            ->take(15)->values();
    }

    /**
     * @return array<string,mixed>|null
     */
    private function becauseYouPlayed(Collection $ownedTitleIds): ?array
    {
        $seed = Game::query()
            ->join('retro_game_metadata as rm', 'rm.titleid', '=', 'games.titleid')
            ->whereIn(DB::raw('UPPER(TRIM(games.titleid))'), $ownedTitleIds->all())
            ->whereNotNull('rm.genre')
            ->whereRaw("TRIM(rm.genre) <> ''")
            ->select('games.*', 'rm.genre as seed_genre')
            ->orderByDesc('games.id')
            ->first();

        if (!$seed) {
            return null;
        }

        $genres = $this->topGenres(collect([$seed->seed_genre]), 1);
        if (empty($genres)) {
            return null;
        }

        $games = $this->byGenre($genres[0], $ownedTitleIds);
        if ($games->isEmpty()) {
            return null;
        }

        return ['seed' => $seed, 'genre' => $genres[0], 'games' => $games];
    }

    /**
     * Explode/conta gêneros e retorna os mais frequentes.
     *
     * @return array<int,string>
     */
    private function topGenres(Collection $genreStrings, int $limit): array
    {
        $counts = [];
        foreach ($genreStrings as $raw) {
            foreach (preg_split('/\s*[,\/|]\s*/', (string) $raw) as $g) {
                $g = trim($g);
                if ($g !== '') {
                    $counts[$g] = ($counts[$g] ?? 0) + 1;
                }
            }
        }
        arsort($counts);

        return array_slice(array_keys($counts), 0, $limit);
    }
}
