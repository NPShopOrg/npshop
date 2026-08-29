<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\UserPushNotification;
use App\Models\UserAnnouncementRead;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class NotificationCenterController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $newsTypes = ['news', 'release', 'feature', 'library'];
        $filter = (string) $request->query('filter', 'all');

        $pushItems = UserPushNotification::query()
            ->where('user_id', (int) $user->id)
            ->where(function ($q) use ($user, $newsTypes) {
                if (!($user->notify_push_news ?? true)) {
                    $q->whereNotIn('type', $newsTypes);
                }
                if (!($user->notify_push_system ?? true)) {
                    $q->whereIn('type', $newsTypes);
                }
            })
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->latest('id')
            ->limit(80)
            ->get(['id', 'type', 'title', 'message', 'action_url', 'payload', 'is_read', 'read_at', 'created_at']);

        $announcementItems = Post::query()
            ->with('user:id,name')
            ->where(function ($q) use ($user) {
                $q->where('is_announcement', true)
                    ->orWhere('is_admin_broadcast', true);
            })
            ->where(function ($q) use ($user) {
                $q->where('is_public', true)
                    ->orWhere('user_id', (int) $user->id)
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('type', 'super admin'));
            })
            ->latest('created_at')
            ->limit(20)
            ->get(['id', 'user_id', 'title', 'body', 'is_announcement', 'is_admin_broadcast', 'created_at']);

        $announcementReadMap = UserAnnouncementRead::query()
            ->where('user_id', (int) $user->id)
            ->whereIn('post_id', $announcementItems->pluck('id')->all())
            ->get(['post_id', 'read_at'])
            ->keyBy('post_id');

        $activeItems = $pushItems->map(function (UserPushNotification $item) use ($newsTypes) {
            $presentation = $this->pushPresentation($item, $newsTypes);
            return (object) [
                'key' => 'push-' . $item->id,
                'kind' => 'push',
                'type' => (string) $item->type,
                'title' => (string) $item->title,
                'message' => (string) $item->message,
                'created_at' => $item->created_at,
                'url' => $this->resolveNotificationUrl($item),
                'read_url' => route('notifications.read', $item->id),
                'is_unread' => !(bool) $item->is_read,
                'is_active' => !(bool) $item->is_read,
                'tag' => $presentation['tag'],
                'icon' => $presentation['icon'],
                'source' => __('Push'),
            ];
        })->concat(
            $announcementItems
                ->filter(fn (Post $item) => !$announcementReadMap->has($item->id))
                ->map(function (Post $item) {
                return (object) [
                    'key' => 'announcement-' . $item->id,
                    'kind' => 'announcement',
                    'type' => 'announcement',
                    'title' => (string) $item->title,
                    'message' => \Illuminate\Support\Str::limit(strip_tags((string) $item->body), 220),
                    'created_at' => $item->created_at,
                    'url' => route('notifications.announcements.open', ['id' => $item->id, 'redirect_to' => route('posts.show', $item, false)], false),
                    'read_url' => route('notifications.announcements.read', $item->id),
                    'is_unread' => true,
                    'is_active' => true,
                    'tag' => $item->is_admin_broadcast ? __('Sistema') : __('Aviso'),
                    'icon' => $item->is_admin_broadcast ? 'shield' : 'megaphone',
                    'source' => $item->user?->name ?: __('Equipe NPShop'),
                ];
            })
        )->sortByDesc(fn ($item) => $item->created_at)->values();

        $historyItems = $pushItems
            ->filter(fn (UserPushNotification $item) => (bool) $item->is_read)
            ->map(function (UserPushNotification $item) use ($newsTypes) {
                $presentation = $this->pushPresentation($item, $newsTypes);
                return (object) [
                    'key' => 'history-push-' . $item->id,
                    'kind' => 'push',
                    'type' => (string) $item->type,
                    'title' => (string) $item->title,
                    'message' => (string) $item->message,
                    'created_at' => $item->created_at,
                    'url' => $this->resolveNotificationUrl($item),
                    'read_url' => null,
                    'is_unread' => false,
                    'is_active' => false,
                    'tag' => $presentation['tag'],
                    'icon' => $presentation['icon'],
                    'source' => __('Push'),
                ];
            })
            ->concat(
                $announcementItems
                    ->filter(fn (Post $item) => $announcementReadMap->has($item->id))
                    ->map(function (Post $item) {
                        return (object) [
                            'key' => 'history-announcement-' . $item->id,
                            'kind' => 'announcement',
                            'type' => 'announcement',
                            'title' => (string) $item->title,
                            'message' => \Illuminate\Support\Str::limit(strip_tags((string) $item->body), 220),
                            'created_at' => $item->created_at,
                            'url' => route('posts.show', $item),
                            'read_url' => null,
                            'is_unread' => false,
                            'is_active' => false,
                            'tag' => $item->is_admin_broadcast ? __('Sistema') : __('Aviso'),
                            'icon' => $item->is_admin_broadcast ? 'shield' : 'megaphone',
                            'source' => $item->user?->name ?: __('Equipe NPShop'),
                        ];
                    })
            )
            ->sortByDesc(fn ($item) => $item->created_at)
            ->values();

        $filterFn = function (object $item) use ($filter): bool {
            return match ($filter) {
                'system' => in_array($item->type, ['system', 'announcement'], true) || $item->tag === __('Sistema'),
                'news' => in_array($item->type, ['news', 'release', 'feature', 'library'], true),
                'announcements' => $item->kind === 'announcement',
                'unread' => (bool) $item->is_unread,
                default => true,
            };
        };

        $activeItems = $activeItems->filter($filterFn)->values();
        $historyItems = $historyItems->filter($filterFn)->values();

        $stats = [
            'active' => $activeItems->count(),
            'history' => $historyItems->count(),
            'unread_push' => $pushItems->where('is_read', false)->count(),
            'unread_announcements' => $announcementItems->filter(fn (Post $item) => !$announcementReadMap->has($item->id))->count(),
        ];

        return view('notifications.index', compact(
            'activeItems',
            'historyItems',
            'stats',
            'filter'
        ));
    }

    public function read(Request $request, int $id): RedirectResponse
    {
        $notification = UserPushNotification::query()
            ->where('id', $id)
            ->where('user_id', (int) optional($request->user())->id)
            ->firstOrFail();

        if (!$notification->is_read) {
            $notification->is_read = true;
            $notification->read_at = now();
            $notification->save();
        }

        $redirectTo = $this->normalizeInternalRedirect(
            $request,
            (string) $request->input('redirect_to', ''),
            route('notifications.index', [], false)
        );
        if ($redirectTo !== '') {
            return redirect()->to($redirectTo);
        }

        return back()->with('success', __('Notificação marcada como lida.'));
    }

    public function readAll(Request $request): RedirectResponse
    {
        UserPushNotification::query()
            ->where('user_id', (int) optional($request->user())->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        return back()->with('success', __('Todas as notificações push foram marcadas como lidas.'));
    }

    public function readAnnouncement(Request $request, int $id): RedirectResponse
    {
        $announcement = Post::query()
            ->whereKey($id)
            ->where(function ($q) {
                $q->where('is_announcement', true)
                    ->orWhere('is_admin_broadcast', true);
            })
            ->firstOrFail();

        UserAnnouncementRead::query()->updateOrCreate(
            [
                'user_id' => (int) optional($request->user())->id,
                'post_id' => (int) $announcement->id,
            ],
            [
                'read_at' => now(),
            ]
        );

        $redirectTo = trim((string) $request->input('redirect_to', ''));
        if ($redirectTo !== '') {
            return redirect()->to($redirectTo);
        }

        return back()->with('success', __('Aviso marcado como lido.'));
    }

    public function openAnnouncement(Request $request, int $id): RedirectResponse
    {
        $announcement = Post::query()
            ->whereKey($id)
            ->where(function ($q) {
                $q->where('is_announcement', true)
                    ->orWhere('is_admin_broadcast', true);
            })
            ->firstOrFail();

        UserAnnouncementRead::query()->updateOrCreate(
            [
                'user_id' => (int) optional($request->user())->id,
                'post_id' => (int) $announcement->id,
            ],
            [
                'read_at' => now(),
            ]
        );

        $redirectTo = $this->normalizeInternalRedirect(
            $request,
            (string) $request->query('redirect_to', ''),
            route('posts.show', $announcement, false)
        );
        if ($redirectTo !== '') {
            return redirect()->to($redirectTo);
        }

        return redirect()->route('posts.show', $announcement);
    }

    private function resolveNotificationUrl(UserPushNotification $notification): string
    {
        $actionUrl = trim((string) ($notification->action_url ?? ''));
        if ($actionUrl !== '') {
            return $actionUrl;
        }

        $payload = is_array($notification->payload) ? $notification->payload : [];
        $routeName = trim((string) data_get($payload, 'route'));
        $routeParams = data_get($payload, 'route_params', []);
        if ($routeName !== '' && Route::has($routeName)) {
            return route($routeName, is_array($routeParams) ? $routeParams : []);
        }

        $payloadUrl = trim((string) data_get($payload, 'url'));
        if ($payloadUrl !== '') {
            return $payloadUrl;
        }

        return match (strtolower((string) $notification->type)) {
            'library', 'release', 'feature', 'game' => route('game.index'),
            'console', 'device' => route('devices.index'),
            'save' => route('save.index'),
            'support', 'ticket' => route('support.tickets.index'),
            'donation', 'premium' => route('donate.public'),
            'news' => route('posts.index', ['mode' => 'admin']),
            default => route('settings.index'),
        };
    }

    private function normalizeInternalRedirect(Request $request, string $rawUrl, string $fallback = '/'): string
    {
        $url = trim($rawUrl);
        if ($url === '') {
            return $fallback;
        }

        if (str_starts_with($url, '/')) {
            return $url;
        }

        if (str_starts_with($url, '?')) {
            return '/' . $url;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return $fallback;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $requestHost = strtolower((string) $request->getHost());
        if ($host !== '' && preg_replace('/^www\./', '', $host) !== preg_replace('/^www\./', '', $requestHost)) {
            return $fallback;
        }

        $path = (string) ($parts['path'] ?? '/');
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';
        return ($path !== '' ? $path : '/') . $query . $fragment;
    }

    private function pushPresentation(UserPushNotification $item, array $newsTypes): array
    {
        $payload = is_array($item->payload) ? $item->payload : [];
        $context = strtolower(trim((string) data_get($payload, 'context', '')));

        if (in_array($context, [
            'post_comment',
            'comment_reply',
            'post_like',
            'comment_like',
            'post_repost',
            'post_discussion_activity',
            'mention',
        ], true)) {
            return [
                'tag' => __('Interação'),
                'icon' => 'message-circle',
            ];
        }

        return [
            'tag' => in_array((string) $item->type, $newsTypes, true) ? __('Novidade') : __('Sistema'),
            'icon' => in_array((string) $item->type, $newsTypes, true) ? 'radio' : 'bell',
        ];
    }
}
