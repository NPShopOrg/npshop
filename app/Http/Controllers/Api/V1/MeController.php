<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Game;
use App\Models\Post;
use App\Models\Save;
use App\Models\User;
use App\Services\GamerProgressService;
use App\Services\Saves\SaveAchievementAggregator;
use App\Services\Social\SocialActivityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MeController extends ApiController
{
    /** Usuário autenticado. */
    public function user(Request $request)
    {
        $u = $request->user();
        return response()->json([
            'ok' => true,
            'user' => [
                'id' => (int) $u->id,
                'name' => (string) $u->name,
                'email' => $u->email,
                'avatar_url' => $u->avatar_url ?? null,
            ],
        ]);
    }

    /** Revoga o token atual (logout do app). */
    public function logout(Request $request)
    {
        $token = $request->user()?->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return response()->json(['ok' => true]);
    }

    /** Biblioteca do usuário (jogos vinculados por titleid). */
    public function library(Request $request)
    {
        $tids = DB::table('user_titles')
            ->where('user_id', $request->user()->id)
            ->orderByDesc(DB::raw('COALESCE(updated_at, created_at)'))
            ->pluck('titleid')
            ->map(fn ($t) => strtoupper(trim((string) $t)))
            ->filter()->unique()->values();

        if ($tids->isEmpty()) {
            return response()->json(['ok' => true, 'data' => []]);
        }

        $games = Game::query()
            ->whereIn(DB::raw('UPPER(TRIM(titleid))'), $tids->all())
            ->where('status', 'active')
            ->get()
            ->unique(fn ($g) => strtoupper(trim((string) $g->titleid)))
            ->values();

        return response()->json(['ok' => true, 'data' => $this->gameList($games)]);
    }

    /** Perfil público unificado (nível, conquistas, badges, atividade). */
    public function profile(
        User $user,
        SaveAchievementAggregator $aggregator,
        GamerProgressService $progress,
        SocialActivityService $social
    ) {
        $libraryCount = (int) DB::table('user_titles')->where('user_id', $user->id)->count();
        $savesCount = (int) Save::query()->where('user_id', $user->id)->distinct('title_id')->count('title_id');
        $badges = rescue(fn () => $user->badges()->where('is_active', true)->orderByDesc('priority')->get(), collect());
        $rollup = $aggregator->forUser((int) $user->id);
        $achievements = (int) ($rollup['totals']['game_achievements_earned'] ?? 0)
            + (int) ($rollup['totals']['platform_achievements_earned'] ?? 0);

        $level = $progress->build([
            'games' => $libraryCount,
            'saves' => $savesCount,
            'shared' => $achievements,
            'consoles' => (int) rescue(fn () => $user->consoles()->count(), 0),
            'badges' => $badges->count(),
        ]);

        return response()->json([
            'ok' => true,
            'profile' => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'avatar_url' => $user->avatar_url ?? null,
                'level' => $level['level'] ?? 1,
                'rank' => $level['rank_name'] ?? 'Rookie',
                'xp_percent' => $level['xp_percent'] ?? 0,
                'stats' => [
                    'library' => $libraryCount,
                    'saves' => $savesCount,
                    'achievements' => $achievements,
                    'badges' => $badges->count(),
                    'followers' => (int) rescue(fn () => $user->followers()->count(), 0),
                    'following' => (int) rescue(fn () => $user->following()->count(), 0),
                    'posts' => (int) Post::where('user_id', $user->id)->count(),
                ],
                'badges' => $badges->map(fn ($b) => [
                    'name' => $b->name,
                    'icon' => $b->icon,
                    'color' => $b->color,
                ])->values(),
                'recent_achievements' => array_map(fn ($a) => [
                    'title' => $a['title'] ?? '',
                    'tier' => $a['tier'] ?? 'bronze',
                    'game' => $a['game_name'] ?? '',
                ], array_slice($rollup['recent'] ?? [], 0, 8)),
                'activity' => $this->normalizeActivity($social->forActor($user, 10)),
            ],
        ]);
    }

    private function normalizeActivity(array $events): array
    {
        return array_map(fn ($e) => [
            'type' => $e['type'] ?? 'post',
            'text' => $e['text'] ?? '',
            'game' => $e['game']['title'] ?? null,
            'at' => optional($e['at'] ?? null)?->toIso8601String(),
        ], $events);
    }
}
