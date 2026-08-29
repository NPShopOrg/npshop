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

class SendBroadcastPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, Concerns\JobProgress;

    public int $tries = 2;
    public int $timeout = 300;

    public function __construct(
        public string $jobId,
        public int $initiatorId,
        public array $payload
    ) {
    }

    public function handle(): void
    {
        $type = strtolower((string) ($this->payload['type'] ?? 'news'));
        $isNewsType = in_array($type, ['news', 'release', 'feature', 'library'], true);

        $query = User::query()
            ->where('is_active', true)
            ->where('notify_push_enabled', true);

        if ($isNewsType) {
            $query->where('notify_push_news', true);
        } else {
            $query->where('notify_push_system', true);
        }

        $total = (int) $query->count();

        $this->initProgress($this->jobId, max(1, $total), 'running', $this->initiatorId);

        $processed = 0;
        $ok = 0;
        $webPushSent = 0;
        $webPushFailed = 0;

        if ($total === 0) {
            $this->finishProgress($this->jobId, [
                'processed' => 1,
                'ok' => 0,
                'err' => 0,
                'current' => 'Nenhum usuário ativo para notificar.',
            ]);
            return;
        }

        $title = (string) ($this->payload['title'] ?? 'Novidade no NPShop');
        $message = (string) ($this->payload['message'] ?? 'Temos uma novidade para você.');
        $type = (string) ($this->payload['type'] ?? 'news');
        $actionUrl = isset($this->payload['action_url']) ? (string) $this->payload['action_url'] : null;
        $routeName = trim((string) ($this->payload['route'] ?? ''));
        $routeParams = is_array($this->payload['route_params'] ?? null) ? $this->payload['route_params'] : [];
        $expiresAt = $this->payload['expires_at'] ?? null;

        $query->select(['id'])
            ->orderBy('id')
            ->chunkById(500, function ($users) use (&$processed, &$ok, &$webPushSent, &$webPushFailed, $title, $message, $type, $actionUrl, $expiresAt, $routeName, $routeParams) {
                $now = now();
                $rows = [];
                $userIds = [];

                foreach ($users as $user) {
                    if ($this->isJobCanceled($this->jobId)) {
                        return false;
                    }

                    $processed++;
                    $ok++;
                    $userIds[] = (int) $user->id;

                    $rows[] = [
                        'user_id' => (int) $user->id,
                        'created_by' => $this->initiatorId,
                        'type' => $type,
                        'title' => $title,
                        'message' => $message,
                        'action_url' => $actionUrl,
                        'payload' => json_encode([
                            'source' => 'admin_broadcast',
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

                if (!empty($rows)) {
                    UserPushNotification::insert($rows);
                }

                [$sent, $failed] = $this->sendWebPushForUsers(
                    $userIds,
                    title: $title,
                    message: $message,
                    type: $type,
                    actionUrl: $actionUrl
                );
                $webPushSent += $sent;
                $webPushFailed += $failed;

                $this->updateProgress($this->jobId, [
                    'processed' => $processed,
                    'ok' => $ok,
                    'err' => 0,
                    'webpush_sent' => $webPushSent,
                    'webpush_failed' => $webPushFailed,
                    'current' => "Notificações enviadas para {$processed}/{$this->totalForState($this->jobId, $processed)} usuários (push {$webPushSent}).",
                ]);

                return true;
            });

        $this->finishProgress($this->jobId, [
            'processed' => $processed,
            'ok' => $ok,
            'err' => 0,
            'webpush_sent' => $webPushSent,
            'webpush_failed' => $webPushFailed,
            'current' => "Envio concluído para {$ok} usuários (push {$webPushSent}).",
        ]);
    }

    private function sendWebPushForUsers(array $userIds, string $title, string $message, string $type, ?string $actionUrl): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (empty($userIds)) {
            return [0, 0];
        }

        if (!class_exists(WebPush::class) || !class_exists(Subscription::class)) {
            return [0, 0];
        }

        $publicKey = (string) config('services.webpush.vapid_public_key');
        $privateKey = (string) config('services.webpush.vapid_private_key');
        $subject = (string) config('services.webpush.vapid_subject', 'mailto:community@example.invalid');
        if ($publicKey === '' || $privateKey === '') {
            return [0, 0];
        }

        $subscriptions = PushSubscription::query()
            ->whereIn('user_id', $userIds)
            ->get(['id', 'endpoint', 'public_key', 'auth_token', 'content_encoding']);
        if ($subscriptions->isEmpty()) {
            return [0, 0];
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
            'tag' => 'npshop-news',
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

        $sent = 0;
        $failed = 0;

        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) {
                $sent++;
                continue;
            }

            $failed++;
            $reason = (string) $report->getReason();
            $endpoint = (string) $report->getRequest()->getUri();

            if (str_contains($reason, '404') || str_contains($reason, '410')) {
                PushSubscription::query()->where('endpoint', $endpoint)->delete();
            }

            Log::warning('WebPush failed', [
                'endpoint' => $endpoint,
                'reason' => $reason,
            ]);
        }

        return [$sent, $failed];
    }

    private function totalForState(string $jobId, int $fallback): int
    {
        $state = \Illuminate\Support\Facades\Cache::get("npshop:job:{$jobId}", []);
        $total = (int) ($state['total'] ?? 0);
        return $total > 0 ? $total : $fallback;
    }
}
