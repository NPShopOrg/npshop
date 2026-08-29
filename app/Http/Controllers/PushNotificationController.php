<?php

namespace App\Http\Controllers;

use App\Jobs\SendBroadcastPushNotificationJob;
use App\Models\UserPushNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class PushNotificationController extends Controller
{
    public function pull(Request $request)
    {
        $user = $request->user();
        $userId = (int) optional($user)->id;

        if (!$user || !($user->notify_push_enabled ?? true)) {
            return response()->json(['items' => []]);
        }

        $newsTypes = ['news', 'release', 'feature', 'library'];

        $cacheKey = sprintf(
            'push:pull:%d:%d:%d',
            $userId,
            (int) ($user->notify_push_news ?? true),
            (int) ($user->notify_push_system ?? true)
        );

        $items = Cache::remember($cacheKey, now()->addSeconds(30), function () use ($userId, $user, $newsTypes) {
            return UserPushNotification::query()
                ->where('user_id', $userId)
                ->where('is_read', false)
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
                ->orderByDesc('id')
                ->limit(8)
                ->get(['id', 'type', 'title', 'message', 'action_url', 'created_at']);
        });

        return response()->json([
            'items' => $items,
        ]);
    }

    public function read(Request $request, int $id)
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
            route('settings.index', [], false)
        );
        if (!$request->expectsJson() && $redirectTo !== '') {
            return redirect()->to($redirectTo);
        }

        return response()->json(['ok' => true]);
    }

    public function go(Request $request, int $id)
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
            (string) $request->query('redirect_to', ''),
            ''
        );
        if ($redirectTo !== '') {
            return redirect()->to($redirectTo);
        }

        $actionUrl = $this->normalizeInternalRedirect(
            $request,
            (string) ($notification->action_url ?? ''),
            route('settings.index', [], false)
        );
        return redirect()->to($actionUrl !== '' ? $actionUrl : route('settings.index'));
    }

    public function broadcast(Request $request)
    {
        $data = $request->validate([
            'type' => 'nullable|string|max:40',
            'title' => 'required|string|max:160',
            'message' => 'required|string|max:5000',
            'action_url' => 'nullable|string|max:1024',
            'route_name' => 'nullable|string|max:120',
            'route_params' => 'nullable',
            'expires_at' => 'nullable|date',
        ]);

        $routeName = trim((string) ($data['route_name'] ?? ''));
        $routeParams = $this->normalizeRouteParams($data['route_params'] ?? null);
        $resolvedActionUrl = isset($data['action_url']) ? trim((string) $data['action_url']) : null;

        if ($routeName !== '' && Route::has($routeName)) {
            $resolvedActionUrl = route($routeName, $routeParams);
        }

        $jobId = (string) Str::uuid();
        $payload = [
            'type' => trim((string) ($data['type'] ?? 'news')),
            'title' => trim((string) $data['title']),
            'message' => trim((string) $data['message']),
            'action_url' => $resolvedActionUrl,
            'route' => $routeName !== '' && Route::has($routeName) ? $routeName : null,
            'route_params' => $routeParams,
            'expires_at' => $data['expires_at'] ?? null,
        ];

        $initiatorId = (int) optional($request->user())->id;

        if (config('queue.default') === 'sync') {
            SendBroadcastPushNotificationJob::dispatchAfterResponse($jobId, $initiatorId, $payload);
        } else {
            SendBroadcastPushNotificationJob::dispatch($jobId, $initiatorId, $payload)->onQueue('default');
        }

        return response()->json([
            'message' => 'Envio de notificações iniciado.',
            'job_id' => $jobId,
        ]);
    }

    private function normalizeRouteParams(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }

        if (!is_string($raw)) {
            return [];
        }

        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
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
}
