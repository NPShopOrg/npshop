<?php

namespace App\Http\Controllers;

use App\Jobs\SendDiscordAnnouncementJob;
use App\Models\NintendoAccount;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\PostCommentLike;
use App\Models\PostLike;
use App\Models\PostMedia;
use App\Models\PushSubscription;
use App\Models\SocialAdSlot;
use App\Models\User;
use App\Models\UserAnnouncementRead;
use App\Models\UserFollow;
use App\Models\UserFollowPreference;
use App\Models\UserBlock;
use App\Models\UserMute;
use App\Models\UserPostView;
use App\Models\UserPushNotification;
use App\Services\Storage\B2StorageProvider;
use App\Services\UserBadgeService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PostController extends Controller
{
    protected function canEditPost(Post $post): bool
    {
        return $this->canDeletePost($post);
    }

    protected function canDeletePost(Post $post): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }

        return $user->isSuperAdmin() || (int) $post->user_id === (int) $user->id;
    }

    protected function canViewPost(Post $post): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }

        if ((int) $post->user_id === (int) $user->id) {
            return true;
        }

        if ((bool) $post->is_announcement || (bool) $post->is_admin_broadcast) {
            return true;
        }

        if ((bool) optional($post->user)->isSuperAdmin()) {
            return true;
        }

        if ($post->user && !$post->user->canBeViewedBy($user)) {
            return false;
        }

        if ((bool) $post->is_public) {
            return true;
        }

        return $user->following()->where('user_id', (int) $post->user_id)->exists();
    }

    protected function canViewProfile(User $owner, ?User $viewer = null): bool
    {
        $viewer = $viewer ?: Auth::user();

        return $owner->canBeViewedBy($viewer);
    }

    protected function canManageAnnouncement(Post $post): bool
    {
        $user = Auth::user();
        if (!$user || !$user->canCreateAnnouncements()) {
            return false;
        }

        return $user->isSuperAdmin() || (int) $post->user_id === (int) $user->id;
    }

    protected function canResendDiscord(Post $post): bool
    {
        $user = Auth::user();

        if (!$user || !$user->isSuperAdmin()) {
            return false;
        }

        return (bool) $post->is_announcement || (bool) $post->is_admin_broadcast;
    }

    public function index(Request $request)
    {
        $perPage = 10;
        $currentUser = Auth::user();
        $followIds = $currentUser->following()->pluck('user_id')->toArray();
        $mutedUserIds = $currentUser->mutes()->pluck('muted_user_id')->toArray();
        $mode = $request->query('mode', 'all');
        $includeSeen = $request->boolean('seen', false);

        $feedQuery = Post::with([
            'user',
            'mediaItems',
            'repostedPost.user',
            'repostedPost.mediaItems',
            'comments.user',
            'comments.likes',
            'comments.replies.user',
            'comments.replies.likes',
            'likes',
        ]);
        $visibleAuthorIds = collect($followIds)
            ->prepend((int) $currentUser->id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $feedQuery->whereHas('user', function ($query) use ($visibleAuthorIds) {
            $query->where(function ($visibility) use ($visibleAuthorIds) {
                $visibility->where('social_profile_private', false)
                    ->orWhereIn('users.id', $visibleAuthorIds)
                    ->orWhere('type', 'super admin');
            });
        });
        if ($mutedUserIds !== []) {
            $feedQuery->whereNotIn('posts.user_id', $mutedUserIds);
        }

        if ($mode === 'for_you') {
            [$authorWeights, $keywordWeights] = $this->buildPersonalizationSignals((int) $currentUser->id, $followIds);
            $forYouScoreSql = $this->buildForYouScoreSql($authorWeights, $keywordWeights);

            $feedQuery
                ->select('posts.*')
                ->selectRaw($forYouScoreSql['sql'], $forYouScoreSql['bindings'])
                ->where('posts.is_public', true)
                ->where('posts.user_id', '!=', (int) $currentUser->id)
                ->orderByDesc('for_you_score')
                ->orderByDesc('posts.created_at');
            if (!$includeSeen) {
                $seenPostIds = UserPostView::query()
                    ->where('user_id', (int) $currentUser->id)
                    ->where('last_seen_at', '>=', now()->subDays(30))
                    ->pluck('post_id')
                    ->all();
                if ($seenPostIds !== []) {
                    $feedQuery->whereNotIn('posts.id', $seenPostIds);
                }
            }
        } elseif ($mode === 'discover') {
            $feedQuery
                ->select('posts.*')
                ->selectRaw('(posts.like_count * 2 + posts.comment_count * 3 + GREATEST(0, 14 - TIMESTAMPDIFF(DAY, posts.created_at, NOW()))) as discover_score')
                ->where('posts.is_public', true)
                ->where('posts.user_id', '!=', (int) $currentUser->id)
                ->whereNotIn('posts.user_id', $followIds === [] ? [0] : $followIds)
                ->orderByDesc('discover_score')
                ->orderByDesc('posts.created_at');
            if (!$includeSeen) {
                $seenPostIds = UserPostView::query()
                    ->where('user_id', (int) $currentUser->id)
                    ->where('last_seen_at', '>=', now()->subDays(30))
                    ->pluck('post_id')
                    ->all();
                if ($seenPostIds !== []) {
                    $feedQuery->whereNotIn('posts.id', $seenPostIds);
                }
            }
        } else {
            $feedQuery
                ->latest()
                ->where(fn ($query) => $query->where('is_public', true)
                    ->orWhere('user_id', $currentUser->id)
                    ->orWhereIn('user_id', $followIds)
                    ->orWhere('is_admin_broadcast', true)
                    ->orWhere('is_announcement', true)
                    ->orWhereHas('user', fn ($q) => $q->where('type', 'super admin')));

            if ($mode === 'following') {
                $feedQuery->where(function ($query) use ($followIds, $currentUser) {
                    $query->where('user_id', $currentUser->id)
                        ->orWhereIn('user_id', $followIds);
                });
            }

            if ($mode === 'admin') {
                $feedQuery->where(function ($query) {
                    $query->where('is_admin_broadcast', true)
                        ->orWhere('is_announcement', true)
                        ->orWhereHas('user', fn ($q) => $q->where('type', 'super admin'));
                });
            }
        }

        if ($request->filled('q')) {
            $term = '%' . $request->query('q') . '%';
            $feedQuery->where(function ($q) use ($term) {
                $q->where('title', 'like', $term)
                    ->orWhere('body', 'like', $term);
            });
        }

        $feed = $feedQuery->paginate($perPage)->withQueryString();
        $feed->setCollection($this->filterDuplicateFeedItems($feed->getCollection()));
        $this->trackFeedViews((int) $currentUser->id, $feed->getCollection());

        $suggested = User::query()
            ->where('id', '!=', $currentUser->id)
            ->whereDoesntHave('blocks', fn ($q) => $q->where('blocked_user_id', $currentUser->id))
            ->whereDoesntHave('blockedBy', fn ($q) => $q->where('user_id', $currentUser->id))
            ->whereDoesntHave('mutedBy', fn ($q) => $q->where('user_id', $currentUser->id))
            ->whereDoesntHave('followers', fn ($q) => $q->where('follower_id', $currentUser->id))
            ->withCount([
                'followers as followers_total',
                'followers as mutual_followers_count' => fn ($q) => $q->whereIn('follower_id', $followIds === [] ? [0] : $followIds),
            ])
            ->orderByDesc('mutual_followers_count')
            ->orderByDesc('followers_total')
            ->orderByDesc('id')
            ->take(6)
            ->get();

        $topLiked = Post::query()
            ->public()
            ->with('user')
            ->where(function ($query) {
                $query->where('is_admin_broadcast', true)
                    ->orWhere('is_announcement', true)
                    ->orWhereHas('user', fn ($q) => $q->where('type', 'super admin'));
            })
            ->orderByDesc('like_count')
            ->limit(6)
            ->get();

        $badgeUserIds = collect([$currentUser->id])
            ->merge($feed->getCollection()->pluck('user_id'))
            ->merge($feed->getCollection()->flatMap(fn ($post) => $post->comments->pluck('user_id')))
            ->merge($feed->getCollection()->flatMap(fn ($post) => $post->comments->flatMap(fn ($c) => $c->replies->pluck('user_id'))))
            ->merge($suggested->pluck('id'))
            ->merge($topLiked->pluck('user_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        app(UserBadgeService::class)->syncUsersByIds($badgeUserIds);

        $feed->getCollection()->load([
            'user.badges',
            'user.primaryBadge',
            'mediaItems',
            'repostedPost.user.badges',
            'repostedPost.user.primaryBadge',
            'repostedPost.mediaItems',
            'comments.user.badges',
            'comments.user.primaryBadge',
            'comments.likes',
            'comments.replies.user.badges',
            'comments.replies.user.primaryBadge',
            'comments.replies.likes',
        ]);
        $suggested->load([
            'badges' => fn ($q) => $q->where('is_active', true)->orderByDesc('priority'),
            'primaryBadge',
        ]);
        $topLiked->load(['user.badges', 'user.primaryBadge']);

        $topBadgeUsersWeek = User::query()
            ->join('user_badges as ub', 'ub.user_id', '=', 'users.id')
            ->join('badges as b', 'b.id', '=', 'ub.badge_id')
            ->where('b.is_active', true)
            ->where('ub.earned_at', '>=', now()->subDays(7))
            ->groupBy('users.id', 'users.name', 'users.avatar', 'users.social_avatar', 'users.use_social_avatar', 'users.primary_badge_id')
            ->orderByDesc(DB::raw('COUNT(ub.id)'))
            ->orderByDesc(DB::raw('COALESCE(SUM(b.priority),0)'))
            ->select([
                'users.*',
                DB::raw('COUNT(ub.id) as week_badges_count'),
                DB::raw('COALESCE(SUM(b.priority),0) as week_badges_score'),
            ])
            ->limit(5)
            ->get();

        if ($topBadgeUsersWeek->isEmpty()) {
            $topBadgeUsersWeek = User::query()
                ->join('user_badges as ub', 'ub.user_id', '=', 'users.id')
                ->join('badges as b', 'b.id', '=', 'ub.badge_id')
                ->where('b.is_active', true)
                ->groupBy('users.id', 'users.name', 'users.avatar', 'users.social_avatar', 'users.use_social_avatar', 'users.primary_badge_id')
                ->orderByDesc(DB::raw('COUNT(ub.id)'))
                ->orderByDesc(DB::raw('COALESCE(SUM(b.priority),0)'))
                ->select([
                    'users.*',
                    DB::raw('COUNT(ub.id) as week_badges_count'),
                    DB::raw('COALESCE(SUM(b.priority),0) as week_badges_score'),
                ])
                ->limit(5)
                ->get();
        }

        $topBadgeUsersWeek->load([
            'badges' => fn ($q) => $q->where('is_active', true)->orderByDesc('priority'),
            'primaryBadge',
        ]);

        $topSocialUsersWeek = User::query()
            ->leftJoin('posts as p', function ($join) {
                $join->on('p.user_id', '=', 'users.id')
                    ->where('p.created_at', '>=', now()->subDays(7))
                    ->where('p.is_public', true);
            })
            ->groupBy('users.id', 'users.name', 'users.avatar', 'users.social_avatar', 'users.use_social_avatar', 'users.primary_badge_id')
            ->select([
                'users.*',
                DB::raw('COUNT(DISTINCT p.id) as week_posts_count'),
                DB::raw('COALESCE(SUM(p.like_count),0) as week_likes_received'),
                DB::raw('COALESCE(SUM(p.comment_count),0) as week_comments_received'),
                DB::raw('(COALESCE(SUM(p.like_count),0) * 2 + COALESCE(SUM(p.comment_count),0) * 3 + COUNT(DISTINCT p.id) * 4) as week_engagement_score'),
            ])
            ->orderByDesc('week_engagement_score')
            ->orderByDesc('week_likes_received')
            ->limit(5)
            ->get();

        $topSocialUsersWeek->load([
            'badges' => fn ($q) => $q->where('is_active', true)->orderByDesc('priority'),
            'primaryBadge',
        ]);

        $followingCount = $currentUser->following()->count();
        $followersCount = $currentUser->followers()->count();
        $adSlots = SocialAdSlot::query()->active()->orderBy('frequency')->get();
        $feedItems = $this->buildFeedItems($feed->getCollection(), $adSlots);
        $hasPushSubscription = PushSubscription::query()
            ->where('user_id', (int) $currentUser->id)
            ->exists();
        $pendingIncomingFollowRequests = UserFollow::query()->pending()
            ->with('follower')
            ->where('user_id', (int) $currentUser->id)
            ->latest('id')
            ->limit(6)
            ->get();
        $pendingOutgoingFollowRequests = UserFollow::query()->pending()
            ->where('follower_id', (int) $currentUser->id)
            ->with('user')
            ->latest('id')
            ->limit(6)
            ->get();
        $adminSignalMetrics = null;
        if ($currentUser->isSuperAdmin()) {
            $adminSignalMetrics = $this->buildAdminSignalMetrics();
        }

        if ($request->boolean('fragment')) {
            return response()->json([
                'html' => view('posts.partials.feed_items', [
                    'feedItems' => $feedItems,
                ])->render(),
                'next_page_url' => $this->stripFragmentFlag($feed->nextPageUrl()),
            ]);
        }

        return view('posts.index', [
            'feed' => $feed,
            'feedItems' => $feedItems,
            'topLiked' => $topLiked,
            'myPosts' => $currentUser->posts()->take(5)->get(),
            'suggestedUsers' => $suggested,
            'mode' => $mode,
            'followingCount' => $followingCount,
            'followersCount' => $followersCount,
            'hasPushSubscription' => $hasPushSubscription,
            'pendingIncomingFollowRequests' => $pendingIncomingFollowRequests,
            'pendingOutgoingFollowRequests' => $pendingOutgoingFollowRequests,
            'topBadgeUsersWeek' => $topBadgeUsersWeek,
            'topSocialUsersWeek' => $topSocialUsersWeek,
            'adminSignalMetrics' => $adminSignalMetrics,
            'includeSeen' => $includeSeen,
        ]);
    }

    public function create()
    {
        return view('posts.create');
    }

    public function store(Request $request)
    {
        $postPolicy = $this->resolveRateLimitPolicy(Auth::user(), 'post.create');
        if (!$this->checkActionRateLimit((int) Auth::id(), 'post.create', $postPolicy['max'], $postPolicy['minutes'])) {
            return back()->withErrors([
                'title' => 'Limite temporário atingido. Aguarde alguns minutos antes de publicar outro post.',
            ]);
        }

        $data = $request->validate([
            'title' => 'required|string',
            'body' => 'required|string',
            'is_public' => 'nullable|boolean',
            'is_announcement' => 'nullable|boolean',
            'media' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:8192',
            'media_files' => 'nullable|array|max:6',
            'media_files.*' => 'image|mimes:jpg,jpeg,png,webp,gif|max:8192',
        ]);

        $user = Auth::user();
        $isSuperAdmin = $user->isSuperAdmin();
        $isAnnouncement = $user->canCreateAnnouncements()
            ? (bool) data_get($data, 'is_announcement', false)
            : false;

        $mediaUrls = [];
        try {
            $mediaUrls = $this->uploadPostMediaBatch($request, $user);
        } catch (\Throwable $exception) {
            return back()->withInput()->withErrors([
                'media' => 'Falha no upload da imagem. Tente novamente.',
            ]);
        }

        $post = $user->posts()->create([
            'title' => $data['title'],
            'body' => $data['body'],
            'is_public' => data_get($data, 'is_public', true),
            'is_announcement' => $isAnnouncement,
            'is_admin_broadcast' => $isSuperAdmin,
            'media_url' => $mediaUrls[0] ?? null,
        ]);
        $this->syncPostMediaItems($post, $user, $mediaUrls, false);

        $ignoredMentions = $this->dispatchMentionNotifications($data['body'], $user, $post, null, null);
        $this->notifyFollowersAboutNewPost($post);

        return back()
            ->with('success', 'Post publicado no mural.')
            ->with('warning', $ignoredMentions > 0 ? 'Algumas menções foram ignoradas por falta de permissão.' : null);
    }

    public function show(Post $post)
    {
        $post->load([
            'user.badges',
            'user.primaryBadge',
            'mediaItems',
            'comments.user.badges',
            'comments.user.primaryBadge',
            'comments.likes',
            'comments.replies.user.badges',
            'comments.replies.user.primaryBadge',
            'comments.replies.likes',
            'likes',
        ]);

        if (!$this->canViewPost($post)) {
            abort(403);
        }

        return view('posts.show', [
            'post' => $post,
            'canEdit' => $this->canEditPost($post),
            'canManageAnnouncement' => $this->canManageAnnouncement($post),
        ]);
    }

    public function update(Post $post, Request $request)
    {
        if (!$this->canEditPost($post)) {
            abort(403);
        }

        $data = $request->validate([
            'title' => 'required|string|max:120',
            'body' => 'required|string|max:2000',
            'is_public' => 'nullable|boolean',
            'is_announcement' => 'nullable|boolean',
            'media' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:8192',
            'media_files' => 'nullable|array|max:6',
            'media_files.*' => 'image|mimes:jpg,jpeg,png,webp,gif|max:8192',
            'remove_media' => 'nullable|boolean',
        ]);

        $post->title = $data['title'];
        $post->body = $data['body'];
        $post->is_public = (bool) data_get($data, 'is_public', false);

        if ((bool) data_get($data, 'remove_media', false)) {
            $post->media_url = null;
            $post->mediaItems()->delete();
        }

        if ($this->hasAnyMediaInput($request)) {
            try {
                $newUrls = $this->uploadPostMediaBatch($request, Auth::user());
                if ($newUrls !== []) {
                    if (!$post->media_url) {
                        $post->media_url = $newUrls[0];
                    }
                    $this->syncPostMediaItems($post, Auth::user(), $newUrls, true);
                }
            } catch (\Throwable $exception) {
                return back()->withInput()->withErrors([
                    'media' => 'Falha no upload da imagem. Tente novamente.',
                ]);
            }
        }

        if ($this->canManageAnnouncement($post)) {
            $post->is_announcement = (bool) data_get($data, 'is_announcement', false);
        }

        $isAnnouncement = (bool) $post->is_announcement || (bool) $post->is_admin_broadcast;
        if ($isAnnouncement) {
            $post->created_at = now();
        }

        $post->save();

        if ($isAnnouncement) {
            UserAnnouncementRead::query()
                ->where('post_id', (int) $post->id)
                ->delete();
        }

        $ignoredMentions = $this->dispatchMentionNotifications($post->body, Auth::user(), $post, null, null);

        return redirect()->route('posts.show', $post)
            ->with('success', 'Post atualizado com sucesso.')
            ->with('warning', $ignoredMentions > 0 ? 'Algumas menções foram ignoradas por falta de permissão.' : null);
    }

    public function toggleAnnouncement(Post $post)
    {
        if (!$this->canManageAnnouncement($post)) {
            abort(403);
        }

        $post->is_announcement = !$post->is_announcement;
        $post->save();

        return back()->with('success', $post->is_announcement
            ? 'Post marcado como anúncio.'
            : 'Post removido dos anúncios.');
    }

    public function resendDiscord(Post $post)
    {
        if (!$this->canResendDiscord($post)) {
            abort(403);
        }

        SendDiscordAnnouncementJob::dispatch($post, true)->afterCommit();

        return back()->with('success', 'Reenvio para o Discord enfileirado.');
    }

    public function destroy(Post $post)
    {
        if (!$this->canDeletePost($post)) {
            abort(403);
        }

        $post->delete();

        return back()->with('success', 'Post excluído com sucesso.');
    }

    public function comment(Post $post, Request $request)
    {
        $commentPolicy = $this->resolveRateLimitPolicy(Auth::user(), 'post.comment');
        if (!$this->checkActionRateLimit((int) Auth::id(), 'post.comment', $commentPolicy['max'], $commentPolicy['minutes'])) {
            return back()->withErrors([
                'body' => 'Muitos comentários em pouco tempo. Aguarde alguns minutos.',
            ]);
        }

        if (!$this->canViewPost($post)) {
            abort(403);
        }

        $validated = $request->validate([
            'body' => 'required|string|max:800',
            'parent_id' => 'nullable|integer',
        ]);

        $parentComment = null;
        if (!empty($validated['parent_id'])) {
            $parentComment = PostComment::query()
                ->where('id', (int) $validated['parent_id'])
                ->where('post_id', (int) $post->id)
                ->first();
            if (!$parentComment) {
                return back()->withErrors([
                    'body' => 'Comentário pai inválido para resposta.',
                ]);
            }
        }

        $comment = PostComment::create([
            'post_id' => (int) $post->id,
            'parent_id' => $parentComment?->id,
            'user_id' => (int) Auth::id(),
            'body' => $validated['body'],
        ]);

        $post->increment('comment_count');

        $author = Auth::user();
        if ((int) $post->user_id !== (int) $author->id) {
            $this->notifyUser(
                (int) $post->user_id,
                (int) $author->id,
                'Novo comentário no seu post',
                $author->name . ' comentou em "' . Str::limit($post->title, 40) . '".',
                route('posts.show', $post, false) . '#comment-' . $comment->id,
                'system',
                [
                    'context' => 'post_comment',
                    'post_id' => (int) $post->id,
                    'comment_id' => (int) $comment->id,
                ],
                'post_comment:' . (int) $post->id . ':' . (int) $comment->id . ':' . (int) $author->id . ':' . (int) $post->user_id,
                10
            );
        }

        if ($parentComment && (int) $parentComment->user_id !== (int) $author->id && (int) $parentComment->user_id !== (int) $post->user_id) {
            $this->notifyUser(
                (int) $parentComment->user_id,
                (int) $author->id,
                'Nova resposta em comentário',
                $author->name . ' respondeu seu comentário.',
                route('posts.show', $post, false) . '#comment-' . $comment->id,
                'system',
                [
                    'context' => 'comment_reply',
                    'post_id' => (int) $post->id,
                    'comment_id' => (int) $comment->id,
                    'parent_id' => (int) $parentComment->id,
                ],
                'comment_reply:' . (int) $comment->id . ':' . (int) $author->id . ':' . (int) $parentComment->user_id,
                10
            );
        }

        $ignoredMentions = $this->dispatchMentionNotifications($validated['body'], $author, $post, $comment, $parentComment);
        $this->notifyDiscussionParticipants($post, $comment, $author, $parentComment);

        return back()
            ->with('success', 'Comentário enviado.')
            ->with('warning', $ignoredMentions > 0 ? 'Algumas menções foram ignoradas por falta de permissão.' : null);
    }

    public function toggleLike(Post $post)
    {
        if (!$this->canViewPost($post)) {
            abort(403);
        }

        $like = PostLike::where('post_id', $post->id)
            ->where('user_id', Auth::id())
            ->first();

        if ($like) {
            $like->delete();
            $post->decrement('like_count');
            return back()->with('success', 'Curtida removida.');
        }

        PostLike::create([
            'post_id' => $post->id,
            'user_id' => Auth::id(),
        ]);
        $post->increment('like_count');

        if ((int) $post->user_id !== (int) Auth::id()) {
            $this->notifyUser(
                (int) $post->user_id,
                (int) Auth::id(),
                'Seu post recebeu uma curtida',
                Auth::user()->name . ' curtiu "' . Str::limit($post->title, 40) . '".',
                route('posts.show', $post, false),
                'news',
                [
                    'context' => 'post_like',
                    'post_id' => (int) $post->id,
                ],
                'post_like:' . (int) $post->id . ':' . (int) Auth::id() . ':' . (int) $post->user_id,
                30
            );
        }

        return back()->with('success', 'Curtida registrada.');
    }

    public function repost(Post $post, Request $request)
    {
        if (!$this->canViewPost($post) || !$post->is_public) {
            abort(403);
        }

        if ((int) $post->user_id === (int) Auth::id()) {
            return back()->with('warning', 'Use um novo post para destacar seu próprio conteúdo.');
        }

        $validated = $request->validate([
            'repost_message' => 'nullable|string|max:280',
        ]);

        $existingRepost = Post::query()
            ->where('user_id', (int) Auth::id())
            ->where('reposted_post_id', (int) $post->id)
            ->first();

        if ($existingRepost) {
            return back()->with('warning', 'Você já compartilhou este post.');
        }

        $message = trim((string) ($validated['repost_message'] ?? ''));
        $repost = Auth::user()->posts()->create([
            'reposted_post_id' => (int) $post->id,
            'title' => 'Compartilhou um post',
            'body' => $message !== '' ? $message : 'Compartilhou um post de @' . ($post->user->username ?? Str::slug($post->user->name)),
            'is_public' => true,
            'is_announcement' => false,
            'is_admin_broadcast' => false,
        ]);

        $post->increment('share_count');

        if ((int) $post->user_id !== (int) Auth::id()) {
            $this->notifyUser(
                (int) $post->user_id,
                (int) Auth::id(),
                'Seu post foi compartilhado',
                Auth::user()->name . ' compartilhou "' . Str::limit($post->title, 40) . '".',
                route('posts.show', $repost, false),
                'news',
                [
                    'context' => 'post_repost',
                    'post_id' => (int) $post->id,
                    'repost_id' => (int) $repost->id,
                ],
                'post_repost:' . (int) $post->id . ':' . (int) Auth::id() . ':' . (int) $post->user_id,
                60
            );
        }

        return back()->with('success', 'Post compartilhado no seu feed.');
    }

    public function toggleCommentLike(PostComment $comment)
    {
        $comment->loadMissing('post');
        $post = $comment->post;
        if (!$post || !$this->canViewPost($post)) {
            abort(403);
        }

        $like = PostCommentLike::query()
            ->where('post_comment_id', (int) $comment->id)
            ->where('user_id', (int) Auth::id())
            ->first();

        if ($like) {
            $like->delete();
            if ((int) $comment->like_count > 0) {
                $comment->decrement('like_count');
            }
            return back()->with('success', 'Curtida do comentário removida.');
        }

        PostCommentLike::query()->create([
            'post_comment_id' => (int) $comment->id,
            'user_id' => (int) Auth::id(),
        ]);
        $comment->increment('like_count');

        if ((int) $comment->user_id !== (int) Auth::id()) {
            $this->notifyUser(
                (int) $comment->user_id,
                (int) Auth::id(),
                'Seu comentário recebeu uma curtida',
                Auth::user()->name . ' curtiu seu comentário em "' . Str::limit($post->title, 40) . '".',
                route('posts.show', $post, false) . '#comment-' . $comment->id,
                'news',
                [
                    'context' => 'comment_like',
                    'post_id' => (int) $post->id,
                    'comment_id' => (int) $comment->id,
                ],
                'comment_like:' . (int) $comment->id . ':' . (int) Auth::id() . ':' . (int) $comment->user_id,
                30
            );
        }

        return back()->with('success', 'Curtida no comentário registrada.');
    }

    public function user(User $user, Request $request)
    {
        app(UserBadgeService::class)->syncForUser($user);
        $currentId = (int) Auth::id();
        $currentUser = Auth::user();
        $isFollowing = false;
        $followNotifyEnabled = true;
        $isBlocked = false;
        $isMuted = false;
        if ($currentId > 0 && $currentId !== (int) $user->id) {
            $isBlocked = $user->hasBlocked($currentUser) || $user->isBlockedBy($currentUser);
            $isMuted = $user->isMutedBy($currentUser);
            $isFollowing = UserFollow::query()->approved()
                ->where('user_id', (int) $user->id)
                ->where('follower_id', $currentId)
                ->exists();

            if ($isFollowing) {
                $prefValue = UserFollowPreference::query()
                    ->where('follower_id', $currentId)
                    ->where('followed_user_id', (int) $user->id)
                    ->value('notify_new_posts');
                $followNotifyEnabled = $prefValue === null ? true : (bool) $prefValue;
            }
        }

        $canViewProfile = $this->canViewProfile($user, $currentUser);
        $pendingFollowRequest = null;
        $hasPendingFollowRequest = false;
        $incomingFollowRequests = collect();

        if ($currentUser && (int) $currentUser->id !== (int) $user->id) {
            $pendingFollowRequest = UserFollow::query()->pending()
                ->where('user_id', (int) $user->id)
                ->where('follower_id', (int) $currentUser->id)
                ->first();
            $hasPendingFollowRequest = $pendingFollowRequest !== null;
        }

        if ($currentUser && (int) $currentUser->id === (int) $user->id) {
            $incomingFollowRequests = UserFollow::query()->pending()
                ->with('follower')
                ->where('user_id', (int) $user->id)
                ->latest('id')
                ->limit(12)
                ->get();
        }

        if (!$canViewProfile) {
            $posts = new LengthAwarePaginator([], 0, 12, 1, [
                'path' => route('posts.user', ['user' => $user->id]),
                'pageName' => 'page',
            ]);

            $user->load([
                'badges' => fn ($q) => $q->where('is_active', true)->orderByDesc('priority'),
                'primaryBadge',
            ]);

            return view('posts.user', [
                'owner' => $user,
                'posts' => $posts,
                'isFollowing' => $isFollowing,
                'followNotifyEnabled' => $followNotifyEnabled,
                'profileLocked' => true,
                'hasPendingFollowRequest' => $hasPendingFollowRequest,
                'pendingFollowRequest' => $pendingFollowRequest,
                'incomingFollowRequests' => $incomingFollowRequests,
                'isBlocked' => $isBlocked,
                'approvedFollowers' => collect(),
            ]);
        }

        $approvedFollowers = collect();
        if ($currentUser && (int) $currentUser->id === (int) $user->id) {
            $approvedFollowers = UserFollow::query()->approved()
                ->with('follower')
                ->where('user_id', (int) $user->id)
                ->latest('approved_at')
                ->limit(20)
                ->get();
        }
        $blockedUsers = collect();
        $mutedUsers = collect();
        if ($currentUser && (int) $currentUser->id === (int) $user->id) {
            $blockedUsers = UserBlock::query()->with('blockedUser')->where('user_id', (int) $user->id)->latest('id')->limit(30)->get();
            $mutedUsers = UserMute::query()->with('mutedUser')->where('user_id', (int) $user->id)->latest('id')->limit(30)->get();
        }

        $postsQuery = $user->posts()->with([
            'mediaItems',
            'repostedPost.user',
            'repostedPost.mediaItems',
            'comments.user',
            'comments.likes',
            'comments.replies.user',
            'comments.replies.likes',
            'likes',
        ])->latest();
        if (Auth::id() !== $user->id) {
            $postsQuery->where('is_public', true);
        }

        $posts = $postsQuery->paginate(12);
        $badgeUserIds = collect([$user->id])
            ->merge($posts->getCollection()->pluck('user_id'))
            ->merge($posts->getCollection()->flatMap(fn ($post) => $post->comments->pluck('user_id')))
            ->merge($posts->getCollection()->flatMap(fn ($post) => $post->comments->flatMap(fn ($c) => $c->replies->pluck('user_id'))))
            ->filter()
            ->unique()
            ->values()
            ->all();

        app(UserBadgeService::class)->syncUsersByIds($badgeUserIds);
        $user->load([
            'badges' => fn ($q) => $q->where('is_active', true)->orderByDesc('priority'),
            'primaryBadge',
        ]);
        $posts->getCollection()->load([
            'user.badges',
            'user.primaryBadge',
            'mediaItems',
            'repostedPost.user.badges',
            'repostedPost.user.primaryBadge',
            'repostedPost.mediaItems',
            'comments.user.badges',
            'comments.user.primaryBadge',
            'comments.likes',
            'comments.replies.user.badges',
            'comments.replies.user.primaryBadge',
            'comments.replies.likes',
        ]);

        return view('posts.user', [
            'owner' => $user,
            'posts' => $posts,
            'isFollowing' => $isFollowing,
            'followNotifyEnabled' => $followNotifyEnabled,
            'profileLocked' => false,
            'hasPendingFollowRequest' => $hasPendingFollowRequest,
            'pendingFollowRequest' => $pendingFollowRequest,
            'incomingFollowRequests' => $incomingFollowRequests,
            'isBlocked' => $isBlocked,
            'isMuted' => $isMuted,
            'approvedFollowers' => $approvedFollowers,
            'blockedUsers' => $blockedUsers,
            'mutedUsers' => $mutedUsers,
        ]);
    }

    public function friends(Request $request)
    {
        $user = Auth::user();

        // AMIGO = follow mútuo aprovado. Site e integrações HTTP usam a mesma regra
        // para que a lista de amizade permaneça consistente em todos os clientes.
        $friendIds = DB::table('user_follows as a')
            ->join('user_follows as b', function ($join) {
                $join->on('b.user_id', '=', 'a.follower_id')
                    ->on('b.follower_id', '=', 'a.user_id');
            })
            ->where('a.user_id', (int) $user->id)
            ->where('a.status', 'approved')
            ->where('b.status', 'approved')
            ->pluck('a.follower_id')
            ->map(fn ($i) => (int) $i)
            ->all();

        $friends = User::whereIn('id', $friendIds ?: [0])->orderBy('name')->get();

        $blockedIds = $user->blocks()->pluck('blocked_user_id')->map(fn ($i) => (int) $i)->all();
        // Não sugerir quem já é amigo, quem já tem pedido em qualquer direção, nem bloqueados.
        $inFlight = UserFollow::where('follower_id', (int) $user->id)->pluck('user_id')
            ->merge(UserFollow::where('user_id', (int) $user->id)->pluck('follower_id'))
            ->map(fn ($i) => (int) $i)->all();
        $exclude = array_unique(array_merge($friendIds, $inFlight, $blockedIds, [(int) $user->id]));

        // Sugestão é descoberta: quem escolheu "só por código" não entra aqui.
        $suggestions = User::query()
            ->whereNotIn('id', $exclude ?: [0])
            ->where('social_profile_private', false)
            ->where('social_discovery', '!=', User::SOCIAL_DISCOVERY_CODE_ONLY)
            ->withCount('followers')
            ->orderByDesc('followers_count')
            ->limit(12)
            ->get();

        $pendingRequests = $user->pendingFollowers()->with('follower')->latest()->get();

        // [NPShop] Código online do próprio user — o que ele passa pra alguém adicionar.
        // forUser é idempotente: cunha a conta primária se ainda não existir. O código é
        // determinístico da NSA, então é sempre o mesmo para a mesma conta.
        $myAccount = app(\App\Services\NintendoAccountService::class)->forUser($user);
        if (empty($myAccount->friend_code) && !empty($myAccount->nsa)) {
            // Conta cunhada antes da migration do friend_code: preenche agora (o hook de
            // creating do model só cobre linhas novas).
            $myAccount->friend_code = NintendoAccount::generateFriendCode($myAccount->nsa);
            $myAccount->save();
        }
        $myFriendCode = $myAccount->friend_code;

        $myDiscovery = (string) ($user->social_discovery ?: User::SOCIAL_DISCOVERY_SEARCHABLE);


        return view('social.friends', compact(
            'friends', 'suggestions', 'pendingRequests', 'myFriendCode', 'myDiscovery'
        ));
    }

    /**
     * Busca ao vivo da página de amigos (dropdown, sem reload).
     *
     *   GET /community/amigos/buscar?q=...  -> {results:[{id,name,avatar,url,status}]}
     *
     * status ∈ friend | pending_out | pending_in | none — o front decide o botão a partir
     * disso. Perfis "só por código" NUNCA entram aqui, nem com o nome exato.
     */
    public function searchPeople(Request $request)
    {
        $user = Auth::user();
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }

        $blockedEither = array_unique(array_merge(
            $user->blocks()->pluck('blocked_user_id')->map(fn ($i) => (int) $i)->all(),
            UserBlock::where('blocked_user_id', (int) $user->id)->pluck('user_id')
                ->map(fn ($i) => (int) $i)->all()
        ));

        $rows = User::query()
            ->where('id', '!=', $user->id)
            ->whereNotIn('id', $blockedEither ?: [0])
            ->where('social_discovery', '!=', User::SOCIAL_DISCOVERY_CODE_ONLY)
            ->where('name', 'like', '%' . addcslashes($q, '%_\\') . '%')
            ->orderBy('name')
            ->limit(12)
            ->get(['id', 'name']);

        if ($rows->isEmpty()) {
            return response()->json(['results' => []]);
        }

        $ids = $rows->pluck('id')->map(fn ($i) => (int) $i)->all();
        $out = UserFollow::where('follower_id', (int) $user->id)->whereIn('user_id', $ids)
            ->pluck('status', 'user_id');
        $in = UserFollow::where('user_id', (int) $user->id)->whereIn('follower_id', $ids)
            ->pluck('status', 'follower_id');

        $results = $rows->map(function (User $u) use ($out, $in) {
            $mine = (string) ($out[$u->id] ?? '');
            $theirs = (string) ($in[$u->id] ?? '');
            // Amigo = os dois lados aprovados (mesma definição usada nas integrações HTTP).
            $status = ($mine === 'approved' && $theirs === 'approved') ? 'friend'
                : ($mine === 'pending' ? 'pending_out'
                : ($theirs === 'pending' ? 'pending_in'
                : ($mine === 'approved' ? 'pending_out' : 'none')));

            return [
                'id' => (int) $u->id,
                'name' => (string) $u->name,
                'avatar' => $u->avatar_url ?: asset('assets/logo.png'),
                'url' => route('player.profile', $u->id),
                'status' => $status,
            ];
        })->all();

        return response()->json(['results' => $results]);
    }

    /**
     * Pedido de AMIZADE (distinto do "seguir" do mural).
     *
     * Amizade aqui é follow MÚTUO aprovado. O pedido sempre nasce como 'pending',
     * mesmo para perfil público: quem recebe precisa aceitar para fechar a reciprocidade.
     * Seguir sem virar amigo continua existindo, mas é ação do mural (posts.follow),
     * não desta página.
     */
    public function sendFriendRequest(User $user)
    {
        $current = Auth::user();

        if ((int) $user->id === (int) $current->id) {
            return back()->with('success', __('Esse é o seu próprio perfil.'));
        }

        if ($user->hasBlocked($current) || $user->isBlockedBy($current)) {
            return back()->with('success', __('Não é possível adicionar este perfil.'));
        }

        $existing = UserFollow::where('user_id', $user->id)
            ->where('follower_id', $current->id)
            ->first();

        if ($existing) {
            return back()->with('success', $existing->status === 'pending'
                ? __('Pedido já enviado para :name.', ['name' => $user->name])
                : __('Você já está conectado a :name.', ['name' => $user->name]));
        }

        UserFollow::create([
            'user_id' => $user->id,
            'follower_id' => $current->id,
            'status' => 'pending',
            'approved_at' => null,
        ]);

        $this->notifyUser(
            (int) $user->id,
            (int) $current->id,
            __('Novo pedido de amizade'),
            __(':name quer ser seu amigo.', ['name' => $current->name]),
            route('friends.index', [], false),
            'news',
            ['context' => 'friend_request', 'follower_id' => (int) $current->id],
            'friend_request:' . (int) $current->id . ':' . (int) $user->id,
            30
        );

        return back()->with('success', __('Pedido de amizade enviado para :name.', ['name' => $user->name]));
    }

    /**
     * Aceita o pedido e FECHA a reciprocidade: aprova o follow de quem pediu e cria o meu
     * de volta. Sem o segundo lado o par não é "amigo" para o resto do sistema (o bridge do
     * console exige mútuo), e a pessoa apareceria só como seguidor.
     */
    public function acceptFriend(UserFollow $follow)
    {
        $current = Auth::user();

        if ((int) $follow->user_id !== (int) $current->id) {
            abort(403);
        }

        $follow->status = 'approved';
        $follow->approved_at = now();
        $follow->save();

        UserFollow::updateOrCreate(
            ['user_id' => (int) $follow->follower_id, 'follower_id' => (int) $current->id],
            ['status' => 'approved', 'approved_at' => now()]
        );

        $this->notifyUser(
            (int) $follow->follower_id,
            (int) $current->id,
            __('Pedido de amizade aceito'),
            __(':name aceitou seu pedido de amizade.', ['name' => $current->name]),
            route('friends.index', [], false),
            'news',
            ['context' => 'friend_accepted', 'user_id' => (int) $current->id],
            'friend_accepted:' . (int) $current->id . ':' . (int) $follow->follower_id,
            30
        );

        return back()->with('success', __('Vocês agora são amigos.'));
    }

    /**
     * Visibilidade de descoberta do próprio perfil (pesquisável x só por código).
     * Eixo separado do social_profile_private (que decide se seguir exige aprovação);
     * um perfil "só por código" continua podendo ser adicionado por quem tem o código.
     */
    public function updateDiscovery(Request $request)
    {
        $data = $request->validate([
            'social_discovery' => ['required', 'in:searchable,code_only'],
        ]);

        $user = Auth::user();
        $user->social_discovery = $data['social_discovery'];
        $user->save();

        return back()->with('success', $data['social_discovery'] === User::SOCIAL_DISCOVERY_CODE_ONLY
            ? __('Agora você só pode ser adicionado pelo seu código online.')
            : __('Seu perfil voltou a aparecer na busca.'));
    }

    /**
     * Adiciona alguém pelo código online (SW-XXXX-XXXX-XXXX).
     *
     * Resolve o código -> conta Nintendo -> user e delega ao toggleFollow, pra herdar tudo o
     * que ele já trata: bloqueio nos dois sentidos, perfil privado (vira solicitação em vez de
     * follow direto), preferência de notificação e o aviso pro outro lado. Só o caso "já segue"
     * é interceptado antes — o toggle DESFARIA o follow existente.
     */
    public function addFriendByCode(Request $request)
    {
        $data = $request->validate([
            'friend_code' => ['required', 'string', 'max:32'],
        ]);

        $current = Auth::user();
        $acct = NintendoAccount::byFriendCode($data['friend_code']);

        if (!$acct || !$acct->user_id) {
            return back()->withErrors([
                'friend_code' => __('Código não encontrado. Confira os 12 dígitos.'),
            ]);
        }

        if ((int) $acct->user_id === (int) $current->id) {
            return back()->withErrors([
                'friend_code' => __('Esse é o seu próprio código.'),
            ]);
        }

        $target = User::find($acct->user_id);
        if (!$target) {
            return back()->withErrors([
                'friend_code' => __('Código não encontrado. Confira os 12 dígitos.'),
            ]);
        }

        $existing = UserFollow::where('user_id', $target->id)
            ->where('follower_id', $current->id)
            ->first();

        if ($existing) {
            return back()->with('success', $existing->status === 'pending'
                ? __('Você já pediu para seguir :name.', ['name' => $target->name])
                : __('Você já segue :name.', ['name' => $target->name]));
        }

        return $this->toggleFollow($target);
    }


    public function toggleFollow(User $user)
    {
        $current = Auth::user();
        if ($user->id === $current->id) {
            return back()->with('warning', 'Você já segue a si mesmo.');
        }

        if ($user->hasBlocked($current) || $user->isBlockedBy($current)) {
            return back()->with('warning', 'Não é possível seguir este perfil.');
        }

        $follow = UserFollow::where('user_id', $user->id)
            ->where('follower_id', $current->id)
            ->first();

        if ($follow) {
            $follow->delete();
            UserFollowPreference::query()
                ->where('follower_id', (int) $current->id)
                ->where('followed_user_id', (int) $user->id)
                ->delete();
            return back()->with('success', $follow->status === 'pending'
                ? 'Solicitação de follow cancelada.'
                : 'Você deixou de seguir ' . $user->name . '.');
        }

        if ((bool) ($user->social_profile_private ?? false)) {
            UserFollow::create([
                'user_id' => $user->id,
                'follower_id' => $current->id,
                'status' => 'pending',
                'approved_at' => null,
            ]);

            $this->notifyUser(
                (int) $user->id,
                (int) $current->id,
                'Nova solicitação para seguir',
                $current->name . ' pediu para seguir seu perfil privado.',
                route('posts.user', ['user' => $current->id], false),
                'news',
                [
                    'context' => 'follow_request',
                    'follower_id' => (int) $current->id,
                ],
                'follow_request:' . (int) $current->id . ':' . (int) $user->id,
                30
            );

            return back()->with('success', 'Solicitação de follow enviada para ' . $user->name . '.');
        }

        UserFollow::create([
            'user_id' => $user->id,
            'follower_id' => $current->id,
            'status' => 'approved',
            'approved_at' => now(),
        ]);
        UserFollowPreference::query()->updateOrCreate(
            [
                'follower_id' => (int) $current->id,
                'followed_user_id' => (int) $user->id,
            ],
            [
                'notify_new_posts' => true,
            ]
        );

        $this->notifyUser(
            (int) $user->id,
            (int) $current->id,
            'Você ganhou um novo seguidor',
            $current->name . ' começou a seguir você no mural.',
            route('posts.user', ['user' => $current->id], false),
            'news',
            [
                'context' => 'new_follower',
                'follower_id' => (int) $current->id,
            ],
            'new_follower:' . (int) $current->id . ':' . (int) $user->id,
            120
        );

        return back()->with('success', 'Você está seguindo ' . $user->name . '.');
    }

    public function approveFollowRequest(User $user, UserFollow $follow)
    {
        $current = Auth::user();
        if ((int) $current->id !== (int) $user->id || (int) $follow->user_id !== (int) $user->id) {
            abort(403);
        }

        if ($follow->status !== 'pending') {
            return back()->with('warning', 'Essa solicitação já foi processada.');
        }

        $follow->status = 'approved';
        $follow->approved_at = now();
        $follow->save();

        UserFollowPreference::query()->updateOrCreate(
            [
                'follower_id' => (int) $follow->follower_id,
                'followed_user_id' => (int) $user->id,
            ],
            [
                'notify_new_posts' => true,
            ]
        );

        $this->notifyUser(
            (int) $follow->follower_id,
            (int) $user->id,
            'Solicitação aceita',
            $user->name . ' aprovou seu pedido para seguir o perfil.',
            route('posts.user', ['user' => $user->id], false),
            'news',
            [
                'context' => 'follow_request_approved',
                'owner_id' => (int) $user->id,
            ],
            'follow_request_approved:' . (int) $follow->id,
            60
        );

        return back()->with('success', 'Solicitação aprovada.');
    }

    public function destroyFollowRequest(User $user, UserFollow $follow)
    {
        $current = Auth::user();
        $isOwner = (int) $current->id === (int) $user->id && (int) $follow->user_id === (int) $user->id;
        $isRequester = (int) $current->id === (int) $follow->follower_id && (int) $follow->user_id === (int) $user->id;

        if (!$isOwner && !$isRequester) {
            abort(403);
        }

        $wasPending = $follow->status === 'pending';
        $targetFollowerId = (int) $follow->follower_id;
        $follow->delete();

        UserFollowPreference::query()
            ->where('follower_id', $targetFollowerId)
            ->where('followed_user_id', (int) $user->id)
            ->delete();

        return back()->with('success', $wasPending
            ? ($isOwner ? 'Solicitação recusada.' : 'Solicitação cancelada.')
            : 'Follow removido.');
    }

    public function blockUser(User $user)
    {
        $current = Auth::user();
        if ((int) $current->id === (int) $user->id) {
            return back()->with('warning', 'Não é possível bloquear a própria conta.');
        }

        UserBlock::query()->firstOrCreate([
            'user_id' => (int) $current->id,
            'blocked_user_id' => (int) $user->id,
        ]);

        UserFollow::query()
            ->where(function ($query) use ($current, $user) {
                $query->where('user_id', (int) $current->id)
                    ->where('follower_id', (int) $user->id);
            })
            ->orWhere(function ($query) use ($current, $user) {
                $query->where('user_id', (int) $user->id)
                    ->where('follower_id', (int) $current->id);
            })
            ->delete();

        UserFollowPreference::query()
            ->where(function ($query) use ($current, $user) {
                $query->where('follower_id', (int) $current->id)
                    ->where('followed_user_id', (int) $user->id);
            })
            ->orWhere(function ($query) use ($current, $user) {
                $query->where('follower_id', (int) $user->id)
                    ->where('followed_user_id', (int) $current->id);
            })
            ->delete();

        return back()->with('success', 'Usuário bloqueado no social.');
    }

    public function unblockUser(User $user)
    {
        $current = Auth::user();

        UserBlock::query()
            ->where('user_id', (int) $current->id)
            ->where('blocked_user_id', (int) $user->id)
            ->delete();

        return back()->with('success', 'Bloqueio removido.');
    }

    public function muteUser(User $user)
    {
        $current = Auth::user();
        if ((int) $current->id === (int) $user->id) {
            return back()->with('warning', 'Não é possível silenciar a própria conta.');
        }

        if ($user->hasBlocked($current) || $user->isBlockedBy($current)) {
            return back()->with('warning', 'Não faz sentido silenciar um perfil bloqueado.');
        }

        UserMute::query()->firstOrCreate([
            'user_id' => (int) $current->id,
            'muted_user_id' => (int) $user->id,
        ]);

        return back()->with('success', 'Usuário silenciado no feed.');
    }

    public function unmuteUser(User $user)
    {
        $current = Auth::user();

        UserMute::query()
            ->where('user_id', (int) $current->id)
            ->where('muted_user_id', (int) $user->id)
            ->delete();

        return back()->with('success', 'Silenciamento removido.');
    }

    public function toggleFollowNotifications(User $user)
    {
        $current = Auth::user();
        if ((int) $current->id === (int) $user->id) {
            return back()->with('warning', 'Não é possível configurar notificações para o próprio perfil.');
        }

        $isFollowing = UserFollow::query()->approved()
            ->where('user_id', (int) $user->id)
            ->where('follower_id', (int) $current->id)
            ->exists();
        if (!$isFollowing) {
            return back()->with('warning', 'Siga este usuário antes de ajustar notificações.');
        }

        $pref = UserFollowPreference::query()->firstOrCreate(
            [
                'follower_id' => (int) $current->id,
                'followed_user_id' => (int) $user->id,
            ],
            [
                'notify_new_posts' => true,
            ]
        );

        $pref->notify_new_posts = !((bool) $pref->notify_new_posts);
        $pref->save();

        return back()->with(
            'success',
            $pref->notify_new_posts
                ? 'Notificações de novos posts ativadas para ' . $user->name . '.'
                : 'Notificações de novos posts silenciadas para ' . $user->name . '.'
        );
    }

    private function notifyFollowersAboutNewPost(Post $post): void
    {
        $followerIds = UserFollow::query()->approved()
            ->where('user_id', (int) $post->user_id)
            ->leftJoin('user_follow_preferences as ufp', function ($join) {
                $join->on('ufp.follower_id', '=', 'user_follows.follower_id')
                    ->on('ufp.followed_user_id', '=', 'user_follows.user_id');
            })
            ->where(function ($query) {
                $query->whereNull('ufp.notify_new_posts')
                    ->orWhere('ufp.notify_new_posts', true);
            })
            ->pluck('user_follows.follower_id')
            ->filter(fn ($id) => (int) $id !== (int) $post->user_id)
            ->unique()
            ->values()
            ->all();

        if ($followerIds === []) {
            return;
        }

        $author = $post->user ?? User::find((int) $post->user_id);
        $authorName = $author?->name ?: 'Um usuário';
        $url = route('posts.show', $post, false);
        $now = now();

        $rows = [];
        foreach ($followerIds as $followerId) {
            $dedupeKey = 'following_new_post:' . (int) $post->user_id . ':' . (int) $post->id . ':' . (int) $followerId;
            if (!$this->shouldSendSocialNotification((int) $followerId, $dedupeKey, 180)) {
                continue;
            }

            $rows[] = [
                'user_id' => (int) $followerId,
                'created_by' => (int) $post->user_id,
                'type' => 'news',
                'title' => 'Novo post de quem você segue',
                'message' => $authorName . ' publicou: ' . Str::limit($post->title, 70),
                'action_url' => $url,
                'payload' => json_encode([
                    'context' => 'following_new_post',
                    'post_id' => (int) $post->id,
                    'author_id' => (int) $post->user_id,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'is_read' => false,
                'read_at' => null,
                'expires_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows === []) {
            return;
        }

        try {
            UserPushNotification::query()->insert($rows);
        } catch (\Throwable $exception) {
            Log::warning('Falha ao notificar seguidores sobre novo post', [
                'post_id' => (int) $post->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function dispatchMentionNotifications(string $content, User $author, Post $post, ?PostComment $comment, ?PostComment $parentComment): int
    {
        $mentions = $this->extractMentions($content);
        if ($mentions === []) {
            return 0;
        }

        $mentionedUsers = $this->resolveMentionedUsers($mentions);
        $ignored = 0;

        foreach ($mentionedUsers as $mentionedUser) {
            if ((int) $mentionedUser->id === (int) $author->id) {
                continue;
            }

            $allowed = $this->authorFollowsTarget($author, $mentionedUser)
                || $this->hasMentionInteractionInThread($mentionedUser, $post, $parentComment);

            if (!$allowed) {
                $ignored++;
                continue;
            }

            $anchor = $comment ? '#comment-' . $comment->id : '';
            $this->notifyUser(
                (int) $mentionedUser->id,
                (int) $author->id,
                'Você foi mencionado no mural',
                $author->name . ' mencionou você em "' . Str::limit($post->title, 55) . '".',
                route('posts.show', $post, false) . $anchor,
                'system',
                [
                    'context' => 'mention',
                    'post_id' => (int) $post->id,
                    'comment_id' => $comment?->id,
                    'mentioned_by' => (int) $author->id,
                ],
                'mention:' . (int) $post->id . ':' . (int) ($comment?->id ?? 0) . ':' . (int) $author->id . ':' . (int) $mentionedUser->id,
                30
            );
        }

        return $ignored;
    }

    private function extractMentions(string $content): array
    {
        if (!preg_match_all('/(?:^|[^A-Za-z0-9_])@([A-Za-z0-9._-]{2,40})/', $content, $matches)) {
            return [];
        }

        return collect($matches[1] ?? [])
            ->map(fn ($username) => Str::lower(trim((string) $username)))
            ->filter(fn ($username) => $username !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function resolveMentionedUsers(array $usernames)
    {
        return User::query()
            ->where(function ($query) use ($usernames) {
                foreach ($usernames as $username) {
                    $query->orWhereRaw('LOWER(username) = ?', [$username]);
                }
            })
            ->get(['id', 'name', 'username']);
    }

    private function authorFollowsTarget(User $author, User $target): bool
    {
        return UserFollow::query()
            ->approved()
            ->where('user_id', (int) $target->id)
            ->where('follower_id', (int) $author->id)
            ->exists();
    }

    private function hasMentionInteractionInThread(User $target, Post $post, ?PostComment $parentComment): bool
    {
        if (!$parentComment) {
            return false;
        }

        if ((int) $parentComment->user_id === (int) $target->id) {
            return true;
        }

        $root = $parentComment;
        $safety = 0;

        while (!empty($root->parent_id) && $safety < 15) {
            $next = PostComment::query()->find($root->parent_id);
            if (!$next) {
                break;
            }
            if ((int) $next->user_id === (int) $target->id) {
                return true;
            }
            $root = $next;
            $safety++;
        }

        return PostComment::query()
            ->where('post_id', (int) $post->id)
            ->where(function ($query) use ($root) {
                $query->where('id', (int) $root->id)
                    ->orWhere('parent_id', (int) $root->id);
            })
            ->where('user_id', (int) $target->id)
            ->exists();
    }

    private function buildPersonalizationSignals(int $userId, array $followIds): array
    {
        $authorWeights = [];
        foreach ($followIds as $followId) {
            $authorWeights[(int) $followId] = (($authorWeights[(int) $followId] ?? 0) + 30);
        }

        $likedAuthors = PostLike::query()
            ->join('posts', 'posts.id', '=', 'post_likes.post_id')
            ->where('post_likes.user_id', $userId)
            ->where('post_likes.created_at', '>=', now()->subDays(90))
            ->groupBy('posts.user_id')
            ->select('posts.user_id', DB::raw('COUNT(post_likes.id) as score'))
            ->get();
        foreach ($likedAuthors as $row) {
            $aid = (int) ($row->user_id ?? 0);
            if ($aid > 0) {
                $authorWeights[$aid] = (($authorWeights[$aid] ?? 0) + ((int) $row->score * 8));
            }
        }

        $commentedAuthors = PostComment::query()
            ->join('posts', 'posts.id', '=', 'post_comments.post_id')
            ->where('post_comments.user_id', $userId)
            ->where('post_comments.created_at', '>=', now()->subDays(90))
            ->groupBy('posts.user_id')
            ->select('posts.user_id', DB::raw('COUNT(post_comments.id) as score'))
            ->get();
        foreach ($commentedAuthors as $row) {
            $aid = (int) ($row->user_id ?? 0);
            if ($aid > 0) {
                $authorWeights[$aid] = (($authorWeights[$aid] ?? 0) + ((int) $row->score * 10));
            }
        }

        arsort($authorWeights);
        $authorWeights = array_slice($authorWeights, 0, 12, true);

        $likedPostIds = PostLike::query()
            ->where('user_id', $userId)
            ->latest('id')
            ->limit(120)
            ->pluck('post_id')
            ->all();

        $commentedPostIds = PostComment::query()
            ->where('user_id', $userId)
            ->latest('id')
            ->limit(120)
            ->pluck('post_id')
            ->all();

        $engagedPostIds = collect($likedPostIds)
            ->merge($commentedPostIds)
            ->filter()
            ->unique()
            ->take(120)
            ->values()
            ->all();

        $engagedTexts = Post::query()
            ->whereIn('id', $engagedPostIds === [] ? [0] : $engagedPostIds)
            ->latest('id')
            ->limit(80)
            ->get(['title', 'body']);

        $keywordWeights = [];
        $stop = ['para', 'com', 'sem', 'uma', 'que', 'this', 'that', 'from', 'have', 'your', 'você', 'jogo', 'game', 'post', 'like', 'sobre'];
        foreach ($engagedTexts as $item) {
            $text = Str::lower(((string) $item->title) . ' ' . ((string) $item->body));
            preg_match_all('/[a-z0-9]{4,20}/', $text, $matches);
            foreach (($matches[0] ?? []) as $token) {
                if (in_array($token, $stop, true)) {
                    continue;
                }
                $keywordWeights[$token] = (($keywordWeights[$token] ?? 0) + 1);
            }
        }
        arsort($keywordWeights);
        $keywordWeights = array_slice($keywordWeights, 0, 8, true);

        return [$authorWeights, $keywordWeights];
    }

    private function buildForYouScoreSql(array $authorWeights, array $keywordWeights): array
    {
        $bindings = [];
        $authorBoostSql = '0';

        if ($authorWeights !== []) {
            $parts = [];
            foreach ($authorWeights as $authorId => $weight) {
                $parts[] = 'WHEN ? THEN ?';
                $bindings[] = (int) $authorId;
                $bindings[] = (int) $weight;
            }
            $authorBoostSql = 'CASE posts.user_id ' . implode(' ', $parts) . ' ELSE 0 END';
        }

        $keywordBoostChunks = [];
        foreach ($keywordWeights as $keyword => $weight) {
            $keywordBoostChunks[] = '(CASE WHEN posts.title LIKE ? OR posts.body LIKE ? THEN ? ELSE 0 END)';
            $bindings[] = '%' . $keyword . '%';
            $bindings[] = '%' . $keyword . '%';
            $bindings[] = max(2, min(20, (int) $weight));
        }
        $keywordBoostSql = $keywordBoostChunks === [] ? '0' : implode(' + ', $keywordBoostChunks);

        $sql = '(' .
            $authorBoostSql .
            ' + ' . $keywordBoostSql .
            ' + (posts.like_count * 2)' .
            ' + (posts.comment_count * 3)' .
            ' + GREATEST(0, 21 - TIMESTAMPDIFF(DAY, posts.created_at, NOW()))' .
            ') as for_you_score';

        return ['sql' => $sql, 'bindings' => $bindings];
    }

    private function notifyUser(
        int $toUserId,
        int $fromUserId,
        string $title,
        string $message,
        string $actionUrl,
        string $type = 'system',
        array $payload = [],
        ?string $dedupeKey = null,
        int $dedupeMinutes = 30
    ): void
    {
        if ($toUserId <= 0 || $toUserId === $fromUserId) {
            return;
        }

        if ($dedupeKey !== null && !$this->shouldSendSocialNotification($toUserId, $dedupeKey, $dedupeMinutes)) {
            return;
        }

        try {
            UserPushNotification::query()->create([
                'user_id' => $toUserId,
                'created_by' => $fromUserId,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'action_url' => $actionUrl,
                'payload' => $payload,
                'is_read' => false,
                'read_at' => null,
                'expires_at' => null,
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Falha ao gerar notificação social', [
                'to_user_id' => $toUserId,
                'from_user_id' => $fromUserId,
                'title' => $title,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function shouldSendSocialNotification(int $toUserId, string $dedupeKey, int $dedupeMinutes = 30): bool
    {
        $key = 'social:notif:' . $toUserId . ':' . md5($dedupeKey);
        return Cache::add($key, 1, now()->addMinutes(max(1, $dedupeMinutes)));
    }

    private function notifyDiscussionParticipants(Post $post, PostComment $comment, User $author, ?PostComment $parentComment): void
    {
        $participantIds = PostComment::query()
            ->where('post_id', (int) $post->id)
            ->where('id', '!=', (int) $comment->id)
            ->distinct()
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($participantIds === []) {
            return;
        }

        foreach ($participantIds as $participantId) {
            if ($participantId === (int) $author->id) {
                continue;
            }
            if ($participantId === (int) $post->user_id) {
                continue;
            }
            if ($parentComment && $participantId === (int) $parentComment->user_id) {
                continue;
            }

            $this->notifyUser(
                $participantId,
                (int) $author->id,
                'Nova interação em discussão do mural',
                $author->name . ' comentou em uma discussão que você participou.',
                route('posts.show', $post, false) . '#comment-' . $comment->id,
                'news',
                [
                    'context' => 'post_discussion_activity',
                    'post_id' => (int) $post->id,
                    'comment_id' => (int) $comment->id,
                ],
                'post_discussion_activity:' . (int) $post->id . ':' . (int) $comment->id . ':' . (int) $author->id . ':' . $participantId,
                20
            );
        }
    }

    private function hasAnyMediaInput(Request $request): bool
    {
        return $request->hasFile('media') || $request->hasFile('media_files');
    }

    private function filterDuplicateFeedItems($posts)
    {
        $seen = [];
        return $posts->filter(function (Post $post) use (&$seen) {
            $raw = Str::lower(trim((string) $post->title . ' ' . strip_tags((string) $post->body)));
            $normalized = preg_replace('/\s+/', ' ', $raw) ?? $raw;
            $fingerprint = md5((string) $post->user_id . '|' . Str::limit($normalized, 140, ''));
            if (isset($seen[$fingerprint])) {
                return false;
            }
            $seen[$fingerprint] = true;
            return true;
        })->values();
    }

    private function buildFeedItems($posts, $adSlots)
    {
        $items = collect();
        $postCollection = collect($posts)->values();
        $adCollection = collect($adSlots)->values();

        foreach ($postCollection as $index => $post) {
            $items->push([
                'type' => 'post',
                'post' => $post,
            ]);

            if ($adCollection->isEmpty()) {
                continue;
            }

            $slot = $adCollection->first(function (SocialAdSlot $ad) use ($index) {
                $frequency = max(2, (int) $ad->frequency);

                return ($index + 1) % $frequency === 0;
            });

            if ($slot) {
                $items->push([
                    'type' => 'ad',
                    'ad' => $slot,
                ]);
                $slot->increment('impression_count');
            }
        }

        return $items;
    }

    private function stripFragmentFlag(?string $url): ?string
    {
        if (!$url) {
            return null;
        }

        $clean = preg_replace('/([?&])fragment=1(&)?/', '$1', $url) ?? $url;
        $clean = str_replace('?&', '?', $clean);
        $clean = rtrim($clean, '?&');

        return $clean;
    }

    private function trackFeedViews(int $userId, $posts): void
    {
        if ($userId <= 0) {
            return;
        }

        $postIds = collect($posts)
            ->pluck('id')
            ->filter()
            ->unique()
            ->values()
            ->all();
        if ($postIds === []) {
            return;
        }

        $now = now();
        foreach ($postIds as $postId) {
            $entry = UserPostView::query()->firstOrCreate(
                [
                    'user_id' => $userId,
                    'post_id' => (int) $postId,
                ],
                [
                    'seen_count' => 1,
                    'first_seen_at' => $now,
                    'last_seen_at' => $now,
                ]
            );
            if (!$entry->wasRecentlyCreated) {
                $entry->seen_count = (int) $entry->seen_count + 1;
                $entry->last_seen_at = $now;
                $entry->save();
            }
        }
    }

    private function checkActionRateLimit(int $userId, string $scope, int $max, int $minutes): bool
    {
        if ($userId <= 0) {
            return false;
        }

        $key = 'social:rate:' . $scope . ':' . $userId;
        if (!Cache::has($key)) {
            Cache::put($key, 0, now()->addMinutes($minutes));
        }

        $count = Cache::increment($key);
        return $count <= $max;
    }

    private function resolveRateLimitPolicy(?User $user, string $scope): array
    {
        $base = match ($scope) {
            'post.create' => ['max' => 5, 'minutes' => 30],
            'post.comment' => ['max' => 25, 'minutes' => 30],
            default => ['max' => 10, 'minutes' => 30],
        };
        if (!$user) {
            return $base;
        }

        $ageDays = max(0, (int) optional($user->created_at)->diffInDays(now()));
        $ageScore = min(3.0, $ageDays / 45.0);
        $verifiedScore = !empty($user->email_verified_at) ? 1.0 : 0.0;
        $followersCount = (int) $user->followers()->count();
        $followersScore = min(2.0, $followersCount / 25.0);
        $activityScore = min(2.0, ((int) $user->posts()->count()) / 40.0);
        $reputationScore = $ageScore + $verifiedScore + $followersScore + $activityScore;

        $multiplier = 0.65 + ($reputationScore * 0.12);
        if ($ageDays < 3) {
            $multiplier *= 0.7;
        }
        $multiplier = max(0.45, min(2.0, $multiplier));

        $max = (int) round($base['max'] * $multiplier);
        $max = max(2, min(120, $max));

        return [
            'max' => $max,
            'minutes' => (int) $base['minutes'],
        ];
    }

    private function buildAdminSignalMetrics(): array
    {
        $since = now()->subDays(7);

        $followLikes = DB::table('post_likes as pl')
            ->join('posts as p', 'p.id', '=', 'pl.post_id')
            ->join('user_follows as uf', function ($join) {
                $join->on('uf.user_id', '=', 'p.user_id')
                    ->on('uf.follower_id', '=', 'pl.user_id');
            })
            ->where('pl.created_at', '>=', $since)
            ->count();

        $discoverLikes = DB::table('post_likes as pl')
            ->join('posts as p', 'p.id', '=', 'pl.post_id')
            ->leftJoin('user_follows as uf', function ($join) {
                $join->on('uf.user_id', '=', 'p.user_id')
                    ->on('uf.follower_id', '=', 'pl.user_id');
            })
            ->where('pl.created_at', '>=', $since)
            ->whereNull('uf.id')
            ->count();

        $followComments = DB::table('post_comments as pc')
            ->join('posts as p', 'p.id', '=', 'pc.post_id')
            ->join('user_follows as uf', function ($join) {
                $join->on('uf.user_id', '=', 'p.user_id')
                    ->on('uf.follower_id', '=', 'pc.user_id');
            })
            ->where('pc.created_at', '>=', $since)
            ->count();

        $discoverComments = DB::table('post_comments as pc')
            ->join('posts as p', 'p.id', '=', 'pc.post_id')
            ->leftJoin('user_follows as uf', function ($join) {
                $join->on('uf.user_id', '=', 'p.user_id')
                    ->on('uf.follower_id', '=', 'pc.user_id');
            })
            ->where('pc.created_at', '>=', $since)
            ->whereNull('uf.id')
            ->count();

        $followInteractions = (int) $followLikes + (int) $followComments;
        $discoverInteractions = (int) $discoverLikes + (int) $discoverComments;
        $totalInteractions = max(1, $followInteractions + $discoverInteractions);

        return [
            'follow_likes' => (int) $followLikes,
            'discover_likes' => (int) $discoverLikes,
            'follow_comments' => (int) $followComments,
            'discover_comments' => (int) $discoverComments,
            'follow_interaction_rate' => round(($followInteractions / $totalInteractions) * 100, 1),
            'discover_interaction_rate' => round(($discoverInteractions / $totalInteractions) * 100, 1),
            'total_interactions' => (int) ($followInteractions + $discoverInteractions),
        ];
    }

    private function uploadPostMediaBatch(Request $request, User $user): array
    {
        $files = [];

        if ($request->hasFile('media')) {
            $single = $request->file('media');
            if ($single instanceof UploadedFile) {
                $files[] = $single;
            }
        }

        if ($request->hasFile('media_files')) {
            $multi = $request->file('media_files');
            if (is_array($multi)) {
                foreach ($multi as $item) {
                    if ($item instanceof UploadedFile) {
                        $files[] = $item;
                    }
                }
            }
        }

        $files = array_slice($files, 0, 6);
        $urls = [];
        foreach ($files as $file) {
            $url = $this->uploadSinglePostMedia($file, $user);
            if ($url !== null) {
                $urls[] = $url;
            }
        }

        return array_values(array_unique($urls));
    }

    private function uploadSinglePostMedia(UploadedFile $file, User $user): ?string
    {
        if (!$file->isValid()) {
            throw new \RuntimeException('Arquivo inválido para upload.');
        }

        $localPath = $file->getRealPath();
        if (!is_string($localPath) || $localPath === '') {
            throw new \RuntimeException('Não foi possível ler o arquivo temporário.');
        }

        $ext = Str::lower((string) $file->getClientOriginalExtension());
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            $ext = 'jpg';
        }

        $remotePath = sprintf(
            'social/posts/%s/u%d/%s.%s',
            now()->format('Y/m'),
            (int) $user->id,
            (string) Str::uuid(),
            $ext
        );

        /** @var B2StorageProvider $provider */
        $provider = app(B2StorageProvider::class);

        $ok = $provider->uploadLocalFile($localPath, $remotePath);
        if (!$ok) {
            throw new \RuntimeException('Falha ao enviar imagem para B2.');
        }

        return $provider->createPublicLink($user, $remotePath);
    }

    private function syncPostMediaItems(Post $post, User $user, array $urls, bool $append = true): void
    {
        if (!$append) {
            $post->mediaItems()->delete();
        }

        if ($urls === []) {
            return;
        }

        $startOrder = $append ? ((int) $post->mediaItems()->max('sort_order') + 1) : 0;
        foreach (array_values($urls) as $index => $url) {
            PostMedia::query()->create([
                'post_id' => (int) $post->id,
                'user_id' => (int) $user->id,
                'url' => (string) $url,
                'sort_order' => $startOrder + $index,
            ]);
        }
    }
}
