<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\PostComment;
use App\Models\PushSubscription;
use App\Models\SocialAdSlot;
use App\Models\UserFollow;
use App\Models\UserPostView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SocialAdminController extends Controller
{
    public function index(Request $request)
    {
        $range = max(7, min(90, (int) $request->integer('days', 30)));
        $since = now()->subDays($range);

        $metrics = [
            'posts_total' => Post::query()->count(),
            'posts_period' => Post::query()->where('created_at', '>=', $since)->count(),
            'engagement_total' => (int) Post::query()->sum(DB::raw('like_count + comment_count + share_count')),
            'views_period' => (int) UserPostView::query()->where('last_seen_at', '>=', $since)->sum('seen_count'),
            'follows_period' => UserFollow::query()->where('created_at', '>=', $since)->count(),
            'reposts_period' => Post::query()->whereNotNull('reposted_post_id')->where('created_at', '>=', $since)->count(),
            'ads_active' => SocialAdSlot::query()->active()->count(),
            'ads_impressions_period' => (int) SocialAdSlot::query()->sum('impression_count'),
            'ads_clicks_period' => (int) SocialAdSlot::query()->sum('click_count'),
            'push_devices' => PushSubscription::query()->count(),
            'push_devices_recent' => PushSubscription::query()->where('last_seen_at', '>=', $since)->count(),
        ];

        $metrics['engagement_rate'] = $metrics['views_period'] > 0
            ? round(($metrics['engagement_total'] / $metrics['views_period']) * 100, 2)
            : 0.0;
        $metrics['ads_ctr'] = $metrics['ads_impressions_period'] > 0
            ? round(($metrics['ads_clicks_period'] / $metrics['ads_impressions_period']) * 100, 2)
            : 0.0;

        $dailyFeed = collect(range(0, $range - 1))
            ->map(function (int $offset) use ($since) {
                $date = $since->copy()->startOfDay()->addDays($offset);
                $next = $date->copy()->endOfDay();

                return [
                    'date' => $date->format('d/m'),
                    'posts' => Post::query()->whereBetween('created_at', [$date, $next])->count(),
                    'likes' => (int) Post::query()->whereBetween('created_at', [$date, $next])->sum('like_count'),
                    'comments' => (int) Post::query()->whereBetween('created_at', [$date, $next])->sum('comment_count'),
                    'shares' => (int) Post::query()->whereBetween('created_at', [$date, $next])->sum('share_count'),
                    'views' => (int) UserPostView::query()->whereBetween('last_seen_at', [$date, $next])->sum('seen_count'),
                ];
            });

        $topCreators = Post::query()
            ->join('users', 'users.id', '=', 'posts.user_id')
            ->groupBy('users.id', 'users.name')
            ->select([
                'users.id',
                'users.name',
                DB::raw('COUNT(posts.id) as posts_total'),
                DB::raw('COALESCE(SUM(posts.like_count),0) as likes_total'),
                DB::raw('COALESCE(SUM(posts.comment_count),0) as comments_total'),
                DB::raw('COALESCE(SUM(posts.share_count),0) as shares_total'),
                DB::raw('(COALESCE(SUM(posts.like_count),0) + COALESCE(SUM(posts.comment_count),0) * 2 + COALESCE(SUM(posts.share_count),0) * 3) as score_total'),
            ])
            ->where('posts.created_at', '>=', $since)
            ->orderByDesc('score_total')
            ->limit(8)
            ->get();

        $contactableCreators = Post::query()
            ->join('users', 'users.id', '=', 'posts.user_id')
            ->whereNotNull('users.phone')
            ->where('users.phone', '!=', '')
            ->where('posts.created_at', '>=', $since)
            ->groupBy('users.id', 'users.name', 'users.phone')
            ->select([
                'users.id',
                'users.name',
                'users.phone',
                DB::raw('COUNT(posts.id) as posts_total'),
            ])
            ->orderByDesc('posts_total')
            ->limit(8)
            ->get();

        $topPosts = Post::query()
            ->with(['user', 'repostedPost.user'])
            ->where('created_at', '>=', $since)
            ->orderByRaw('(like_count + comment_count * 2 + share_count * 3) desc')
            ->limit(8)
            ->get();

        $adSlots = SocialAdSlot::query()
            ->orderByDesc('is_active')
            ->orderBy('frequency')
            ->orderByDesc('updated_at')
            ->get();

        return view('admin.social.dashboard', [
            'range' => $range,
            'metrics' => $metrics,
            'dailyFeed' => $dailyFeed,
            'topCreators' => $topCreators,
            'contactableCreators' => $contactableCreators,
            'topPosts' => $topPosts,
            'adSlots' => $adSlots,
        ]);
    }

    public function storeAd(Request $request): RedirectResponse
    {
        $data = $this->validateAd($request);
        SocialAdSlot::query()->create($data);

        return back()->with('success', 'Campanha social criada.');
    }

    public function updateAd(Request $request, SocialAdSlot $ad): RedirectResponse
    {
        $data = $this->validateAd($request);
        $ad->update($data);

        return back()->with('success', 'Campanha social atualizada.');
    }

    public function destroyAd(SocialAdSlot $ad): RedirectResponse
    {
        $ad->delete();

        return back()->with('success', 'Campanha social removida.');
    }

    public function click(SocialAdSlot $ad)
    {
        abort_if(!$ad->is_active, 404);

        $ad->increment('click_count');

        return redirect()->away($ad->target_url);
    }

    private function validateAd(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'headline' => 'required|string|max:120',
            'cta_label' => 'nullable|string|max:40',
            'body' => 'nullable|string|max:1000',
            'image_url' => 'nullable|url|max:2048',
            'target_url' => 'required|url|max:2048',
            'frequency' => 'nullable|integer|min:2|max:24',
            'is_active' => 'nullable|boolean',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
        ]);

        $data['cta_label'] = trim((string) ($data['cta_label'] ?? '')) ?: 'Saiba mais';
        $data['frequency'] = (int) ($data['frequency'] ?? 6);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        $data['starts_at'] = !empty($data['starts_at']) ? Carbon::parse($data['starts_at']) : null;
        $data['ends_at'] = !empty($data['ends_at']) ? Carbon::parse($data['ends_at']) : null;

        return $data;
    }
}
