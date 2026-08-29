<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Post;
use App\Models\Save;
use App\Models\User;
use App\Services\GamerProgressService;
use App\Services\Saves\SaveAchievementAggregator;
use App\Services\Social\SocialActivityService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PlayerProfileController extends Controller
{
    /**
     * Perfil público unificado do jogador (identidade + progresso + social).
     */
    public function show(
        User $user,
        SaveAchievementAggregator $aggregator,
        GamerProgressService $progress,
        SocialActivityService $social
    ) {
        $viewer = Auth::user();
        $isSelf = $viewer && (int) $viewer->id === (int) $user->id;
        $isFollowing = $viewer && !$isSelf
            && $viewer->following()->where('user_id', $user->id)->exists();
        $isPrivate = (bool) ($user->social_profile_private ?? false) && !$isSelf && !$isFollowing;

        $user->loadMissing('primaryBadge');

        $libraryCount = (int) DB::table('user_titles')->where('user_id', $user->id)->count();
        $savesCount = (int) Save::query()->where('user_id', $user->id)->distinct('title_id')->count('title_id');
        $badges = rescue(fn () => $user->badges()->where('is_active', true)->orderByDesc('priority')->get(), collect());
        $consolesCount = (int) rescue(fn () => $user->consoles()->count(), 0);
        $followersCount = (int) rescue(fn () => $user->followers()->count(), 0);
        $followingCount = (int) rescue(fn () => $user->following()->count(), 0);
        $postsCount = (int) Post::where('user_id', $user->id)->count();
        $accountDays = $user->created_at ? (int) $user->created_at->diffInDays(now()) : 0;

        $rollup = $aggregator->forUser((int) $user->id);
        $achievementsEarned = (int) ($rollup['totals']['game_achievements_earned'] ?? 0)
            + (int) ($rollup['totals']['platform_achievements_earned'] ?? 0);

        $level = $progress->build([
            'games' => $libraryCount,
            'saves' => $savesCount,
            'shared' => $achievementsEarned,
            'consoles' => $consolesCount,
            'badges' => $badges->count(),
        ]);

        $data = [
            'profileUser' => $user,
            'isSelf' => $isSelf,
            'isFollowing' => $isFollowing,
            'isPrivate' => $isPrivate,
            'level' => $level,
            'stats' => [
                'library' => $libraryCount,
                'saves' => $savesCount,
                'achievements' => $achievementsEarned,
                'badges' => $badges->count(),
                'followers' => $followersCount,
                'following' => $followingCount,
                'posts' => $postsCount,
                'account_days' => $accountDays,
            ],
            'badges' => $badges,
        ];

        if (!$isPrivate) {
            $data['recentAchievements'] = array_slice($rollup['recent'] ?? [], 0, 8);
            $data['libraryGames'] = $this->libraryHighlights($user);
            $data['activity'] = $social->forActor($user, 10);
            $data['friends'] = $this->friendAvatars($user);
        }

        return view('player.profile', $data);
    }

    private function libraryHighlights(User $user)
    {
        $titleIds = DB::table('user_titles')
            ->where('user_id', $user->id)
            ->orderByDesc(DB::raw('COALESCE(updated_at, created_at)'))
            ->limit(24)
            ->pluck('titleid')
            ->map(fn ($t) => strtoupper(trim((string) $t)))
            ->filter()
            ->unique()
            ->take(10)
            ->values();

        if ($titleIds->isEmpty()) {
            return collect();
        }

        return Game::query()
            ->whereIn(DB::raw('UPPER(TRIM(titleid))'), $titleIds->all())
            ->where('status', 'active')
            ->get()
            ->unique(fn ($g) => strtoupper(trim((string) $g->titleid)))
            ->take(10)
            ->values();
    }

    private function friendAvatars(User $user)
    {
        $ids = rescue(fn () => $user->following()->limit(60)->pluck('user_id')->all(), []);
        if (empty($ids)) {
            return collect();
        }

        return User::query()->whereIn('id', $ids)->inRandomOrder()->limit(12)->get(['id', 'name', 'avatar']);
    }
}
