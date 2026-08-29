<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Models\User;
use App\Models\UserPushNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class SendTargetedPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 240;

    /**
     * @param array<int,int> $userIds
     */
    public function __construct(
        public int $initiatorId,
        public array $userIds,
        public array $payload
    ) {
    }

    public function handle(): void
    {
        $userIds = collect($this->userIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($userIds === []) {
            return;
        }

        $type = strtolower((string) ($this->payload['type'] ?? 'system'));
        $isNewsType = in_array($type, ['news', 'release', 'feature', 'library'], true);

        $users = User::query()
            ->whereIn('id', $userIds)
            ->where('is_active', true)
            ->where('notify_push_enabled', true)
            ->when(
                $isNewsType,
                fn ($q) => $q->where('notify_push_news', true),
                fn ($q) => $q->where('notify_push_system', true)
            )
            ->get(['id']);

        if ($users->isEmpty()) {
            return;
        }

        $title = (string) ($this->payload['title'] ?? 'Novidade no NPShop');
        $message = (string) ($this->payload['message'] ?? 'Temos uma novidade para você.');
        $actionUrl = isset($this->payload['action_url']) ? (string) $this->payload['action_url'] : null;
        $routeName = trim((string) ($this->payload['route'] ?? ''));
        $routeParams = is_array($this->payload['route_params'] ?? null) ? $this->payload['route_params'] : [];
        $expiresAt = $this->payload['expires_at'] ?? null;

        $now = now();
        $rows = [];
        foreach ($users as $user) {
            $rows[] = [
                'user_id' => (int) $user->id,
                'created_by' => $this->initiatorId,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'action_url' => $actionUrl,
                'payload' => json_encode([
                    'source' => 'admin_targeted',
                    'route' => $routeName !== '' ? $routeName : null,
                    'route_params' => $routeParams,
                    'url' => $actionUrl,
                ], JSON_UNESCAPED_UNICODE),
                'is_read' => false,
                'read_at' => null,
                'expires_at' => $expiresAt,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            UserPushNotification::insert($rows);
        }

        $this->sendWebPushForUsers(
            $users->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $title,
            $message,
            $type,
            $actionUrl
        );
    }

    /**
     * @param array<int,int> $userIds
     */
    private function sendWebPushForUsers(array $userIds, string $title, string $message, string $type, ?string $actionUrl): void
    {
        if (!class_exists(WebPush::class) || !class_exists(Subscription::class)) {
            return;
        }

        $publicKey = (string) config('services.webpush.vapid_public_key');
        $privateKey = (string) config('services.webpush.vapid_private_key');
        $subject = (string) config('services.webpush.vapid_subject', 'mailto:community@example.invalid');
        if ($publicKey === '' || $privateKey === '') {
            return;
        }

        $subscriptions = PushSubscription::query()
            ->whereIn('user_id', $userIds)
            ->get(['endpoint', 'public_key', 'auth_token', 'content_encoding']);
        if ($subscriptions->isEmpty()) {
            return;
        }

        $webPush = new WebPush([
            'VAPID' => [
                'subject' => $subject,
                'publicKey' => $publicKey,
                'privateKey' => $privateKey,
            ],
        ]);

        $payload = json_encode([
            'title' => $title,
            'body' => $message,
            'icon' => '/assets/logo.png',
            'badge' => '/assets/logo.png',
            'tag' => 'npshop-trial',
            'renotify' => true,
            'requireInteraction' => false,
            'data' => [
                'url' => $actionUrl ?: url('/dashboard'),
                'type' => $type,
            ],
        ], JSON_UNESCAPED_UNICODE);

        foreach ($subscriptions as $sub) {
            if (empty($sub->endpoint) || empty($sub->public_key) || empty($sub->auth_token)) {
                continue;
            }

            $webPush->queueNotification(
                Subscription::create([
                    'endpoint' => (string) $sub->endpoint,
                    'publicKey' => (string) $sub->public_key,
                    'authToken' => (string) $sub->auth_token,
                    'contentEncoding' => (string) ($sub->content_encoding ?: 'aes128gcm'),
                ]),
                $payload
            );
        }

        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) {
                continue;
            }

            $reason = (string) $report->getReason();
            $endpoint = (string) $report->getRequest()->getUri();
            if (str_contains($reason, '404') || str_contains($reason, '410')) {
                PushSubscription::query()->where('endpoint', $endpoint)->delete();
            }

            Log::warning('Targeted WebPush failed', [
                'endpoint' => $endpoint,
                'reason' => $reason,
            ]);
        }
    }
}

