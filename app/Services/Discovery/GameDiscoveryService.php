<?php

namespace App\Services\Discovery;

use App\Models\Game;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lógica de descoberta do catálogo (em alta, novidades, por gênero, recomendados),
 * reutilizável por web e API. Base = catálogo B2 com share ativo.
 */
class GameDiscoveryService
{
    public function catalogBase()
    {
        // game_shares NÃO é mais requisito de visibilidade (idem GameShareController/
        // DiscoverController): jogos publicados via pipeline/contrib não criam share.
        // Gate único = Game::scopeVisible (status=active + is_active).
        return Game::query()
            ->visible()
            ->where('games.storage_provider', 'b2');
    }

    public function downloadStats()
    {
        return DB::table('download_grants')
            ->select('file_id', DB::raw('COUNT(*) as c'))
            ->whereIn('status', ['active', 'completed'])
            ->groupBy('file_id');
    }

    public function trending(int $limit = 15): Collection
    {
        return $this->dedupe(
            $this->catalogBase()
                ->leftJoinSub($this->downloadStats(), 'ds', 'ds.file_id', '=', 'games.titleid')
                ->select('games.*')
                ->orderByDesc(DB::raw('COALESCE(ds.c, 0)'))
                ->orderByDesc('games.id')
                ->limit($limit * 3)->get(),
            $limit
        );
    }

    public function newest(int $limit = 15): Collection
    {
        return $this->dedupe(
            $this->catalogBase()
                ->select('games.*')
                ->orderByDesc('games.created_at')
                ->orderByDesc('games.id')
                ->limit($limit * 3)->get(),
            $limit
        );
    }

    public function byGenre(string $genre, Collection $excludeTitleIds, int $limit = 15): Collection
    {
        $genre = trim($genre);
        if ($genre === '' || !Schema::hasTable('retro_game_metadata')) {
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

        return $this->dedupe($q->limit($limit * 3)->get(), $limit);
    }

    /**
     * @return array<int,string>
     */
    public function topGenresForUser(Collection $ownedTitleIds, int $limit = 3): array
    {
        if ($ownedTitleIds->isEmpty() || !Schema::hasTable('retro_game_metadata')) {
            return [];
        }
        $rows = DB::table('retro_game_metadata')
            ->whereIn(DB::raw('UPPER(TRIM(titleid))'), $ownedTitleIds->all())
            ->whereNotNull('genre')
            ->pluck('genre');

        $counts = [];
        foreach ($rows as $raw) {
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

    public function ownedTitleIds(int $userId): Collection
    {
        return DB::table('user_titles')
            ->where('user_id', $userId)
            ->pluck('titleid')
            ->map(fn ($t) => strtoupper(trim((string) $t)))
            ->filter()
            ->unique()
            ->values();
    }

    private function dedupe(Collection $games, int $limit): Collection
    {
        return $games
            ->unique(fn ($g) => strtoupper(trim((string) $g->titleid)))
            ->take($limit)
            ->values();
    }
}
