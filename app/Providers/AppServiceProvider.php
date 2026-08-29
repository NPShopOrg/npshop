<?php

namespace App\Providers;

use App\Models\Post;
use App\Models\SupportTicketMessage;
use App\Observers\PostObserver;
use App\Observers\SupportTicketMessageObserver;
use App\Services\GoogleDriveReconnectService;
use App\Services\AnalyticsService;
use App\Services\TelemetryService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        if (! $this->app->bound(AnalyticsService::class)) {
            $this->app->singleton(AnalyticsService::class, fn () => new AnalyticsService());
        }

        if (! $this->app->bound(TelemetryService::class)) {
            $this->app->singleton(TelemetryService::class, fn () => new TelemetryService());
        }
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Schema::defaultStringLength(191);
        Paginator::useBootstrapFive();
        URL::forceScheme('https');
        Post::observe(PostObserver::class);
        \App\Models\Save::observe(\App\Observers\SaveObserver::class);
        SupportTicketMessage::observe(SupportTicketMessageObserver::class);
        $this->guardDestructiveProductionCommands();
        $this->sharePinnedAnnouncement();
        $this->shareGoogleReconnectNotice();

        Queue::before(function (JobProcessing $event) {
            telemetry()->incrementJobsProcessing();
            $this->recordQueueJobStart($event);
        });

        Queue::after(function (JobProcessed $event) {
            telemetry()->incrementJobsCompleted();
            $this->recordQueueJobCompletion($event);
        });

        Queue::failing(function (JobFailed $event) {
            telemetry()->incrementJobsFailed();
            $this->recordQueueJobFailure($event);
        });
    }

    private function recordQueueJobStart(JobProcessing $event): void
    {
        $job = $event->job;
        if (!$job) {
            return;
        }

        $queue = trim((string) $job->getQueue());
        if ($queue === '') {
            return;
        }

        $identity = $this->queueJobIdentity($job);
        if ($identity === '') {
            return;
        }

        $redis = Redis::connection((string) config('queue.connections.redis.connection', 'default'));
        $startMs = (int) round(microtime(true) * 1000);
        $redis->setex('admin:infra:queue-metrics:start:' . $identity, 21600, (string) $startMs);
    }

    private function recordQueueJobCompletion(JobProcessed $event): void
    {
        $job = $event->job;
        if (!$job) {
            return;
        }

        $queue = trim((string) $job->getQueue());
        if ($queue === '') {
            return;
        }

        $this->recordQueueMetricEvent($job, $queue, false);
    }

    private function recordQueueJobFailure(JobFailed $event): void
    {
        $job = $event->job;
        if (!$job) {
            return;
        }

        $queue = trim((string) $job->getQueue());
        if ($queue === '') {
            return;
        }

        $this->recordQueueMetricEvent($job, $queue, true);
    }

    private function recordQueueMetricEvent(object $job, string $queue, bool $failed): void
    {
        $redis = Redis::connection((string) config('queue.connections.redis.connection', 'default'));
        $now = time();
        $retentionSeconds = 86400;

        $completedKey = 'admin:infra:queue-metrics:completed:' . $queue;
        $failedKey = 'admin:infra:queue-metrics:failed:' . $queue;
        $durationKey = 'admin:infra:queue-metrics:duration:' . $queue;

        $identity = $this->queueJobIdentity($job);
        $durationMs = null;

        if ($identity !== '') {
            $startKey = 'admin:infra:queue-metrics:start:' . $identity;
            $startedAtMs = (int) $redis->get($startKey);
            if ($startedAtMs > 0) {
                $durationMs = max(1, (int) round((microtime(true) * 1000) - $startedAtMs));
            }
            $redis->del($startKey);
        }

        $redis->pipeline(function ($pipe) use (
            $now,
            $retentionSeconds,
            $completedKey,
            $failedKey,
            $durationKey,
            $failed,
            $durationMs
        ) {
            $pipe->zadd($completedKey, $now, Str::uuid()->toString());
            $pipe->zremrangebyscore($completedKey, 0, $now - $retentionSeconds);
            $pipe->expire($completedKey, $retentionSeconds + 3600);

            if ($failed) {
                $pipe->zadd($failedKey, $now, Str::uuid()->toString());
                $pipe->zremrangebyscore($failedKey, 0, $now - $retentionSeconds);
                $pipe->expire($failedKey, $retentionSeconds + 3600);
            }

            if ($durationMs !== null) {
                $pipe->zadd($durationKey, $now, $durationMs . ':' . Str::uuid()->toString());
                $pipe->zremrangebyscore($durationKey, 0, $now - $retentionSeconds);
                $pipe->expire($durationKey, $retentionSeconds + 3600);
            }
        });
    }

    private function queueJobIdentity(object $job): string
    {
        try {
            $payload = method_exists($job, 'payload') ? (array) $job->payload() : [];
        } catch (\Throwable) {
            $payload = [];
        }

        $uuid = trim((string) ($payload['uuid'] ?? ''));
        if ($uuid !== '') {
            return $uuid;
        }

        $jobId = method_exists($job, 'getJobId') ? trim((string) ($job->getJobId() ?? '')) : '';
        $queue = method_exists($job, 'getQueue') ? trim((string) ($job->getQueue() ?? '')) : '';
        $attempts = method_exists($job, 'attempts') ? (int) $job->attempts() : 0;

        if ($jobId === '' && $queue === '') {
            return '';
        }

        return $queue . ':' . $jobId . ':' . $attempts;
    }

    private function guardDestructiveProductionCommands(): void
    {
        if (!$this->app->runningInConsole()) {
            return;
        }

        Event::listen(CommandStarting::class, function (CommandStarting $event) {
            $blockedCommands = ['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'db:wipe', 'schema:drop', 'test'];
            $command = trim((string) $event->command);

            if (!in_array($command, $blockedCommands, true)) {
                return;
            }

            $isSafeEnvironment = $this->app->environment(['local', 'testing'])
                || in_array(strtolower((string) env('APP_ENV')), ['local', 'testing'], true);

            if ($isSafeEnvironment) {
                return;
            }

            if (filter_var(env('ALLOW_DESTRUCTIVE_PRODUCTION_COMMANDS', false), FILTER_VALIDATE_BOOL)) {
                return;
            }

            throw new \RuntimeException(
                "Comando destrutivo bloqueado em producao: {$command}. ".
                "Defina ALLOW_DESTRUCTIVE_PRODUCTION_COMMANDS=true apenas para uma operacao controlada."
            );
        });
    }

    private function shareGoogleReconnectNotice(): void
    {
        View::composer('layouts.admin', function ($view) {
            $user = Auth::user();
            $notice = null;

            if ($user) {
                $tokenData = json_decode((string) ($user->google_token ?? ''), true) ?: [];
                $hasInvalidGrant = strtolower((string) ($tokenData['error'] ?? '')) === 'invalid_grant';

                if ($hasInvalidGrant) {
                    $pendingCount = app(GoogleDriveReconnectService::class)->pendingGamesCount($user);
                    $notice = [
                        'title' => 'Reconecte o Google Drive',
                        'message' => $pendingCount > 0
                            ? "Seus jogos do Google Drive sem espelho foram ocultados temporariamente ({$pendingCount}). Clique para refazer o login no Google e reativar a biblioteca."
                            : 'Seu token do Google Drive foi revogado. Clique para refazer o login e regularizar a biblioteca.',
                        'url' => route('google.storage.login'),
                    ];
                }
            }

            $view->with('googleReconnectNotice', $notice);
        });
    }

    private function sharePinnedAnnouncement(): void
    {
        View::composer(['layouts.admin', 'layouts.landing', 'layouts.app'], function ($view) {
            // Post 98 = "Estamos de volta!" (3.0.1, download por torrent).
            // Substituiu o 97, que anunciava a area de download desativada.
            // O id e fixo de proposito: e um comunicado curado, nao o ultimo post.
            $post = Post::query()
                ->select(['id', 'title'])
                ->find(98);

            if (!$post) {
                $view->with('pinnedAnnouncement', null);
                return;
            }

            $user = Auth::user();

            $view->with('pinnedAnnouncement', [
                'title' => (string) $post->title,
                'message' => 'Estamos de volta: os downloads voltaram, agora por torrent.',
                'details' => 'A biblioteca e gratuita para todos, sem trava de velocidade nem de acesso. Como os arquivos ficam com o swarm e nao conosco, a qualidade e a velocidade variam - e por isso a curadoria da comunidade faz diferenca. Voce tambem pode contribuir enviando torrents.',
                'url' => $user ? route('posts.show', $post) : route('login'),
                'cta' => $user ? 'Ler comunicado completo' : 'Entrar para acompanhar o comunicado',
            ]);
        });
    }
}
