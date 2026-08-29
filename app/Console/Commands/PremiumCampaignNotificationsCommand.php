<?php

namespace App\Console\Commands;

use App\Jobs\SendBroadcastPushNotificationJob;
use App\Jobs\SendPremiumCampaignAlertMailJob;
use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class PremiumCampaignNotificationsCommand extends Command
{
    protected $signature = 'premium:campaign-notifications {--dry-run : Apenas simula sem disparar notificacoes}';

    protected $description = 'Dispara alertas de campanha premium global (push + e-mail) nos marcos de inicio/fim.';

    public function handle(): int
    {
        $fromRaw = trim((string) Setting::get('premium_campaign_from_date', ''));
        $untilRaw = trim((string) Setting::get('premium_campaign_until_date', ''));

        if ($fromRaw === '' || $untilRaw === '') {
            $this->info('Nenhuma campanha premium global ativa para notificacao.');
            return self::SUCCESS;
        }

        try {
            $fromAt = Carbon::parse($fromRaw)->startOfDay();
            $untilAt = Carbon::parse($untilRaw)->endOfDay();
        } catch (\Throwable) {
            $this->error('Datas da campanha premium invalidas no settings.');
            return self::FAILURE;
        }

        if ($untilAt->lt($fromAt)) {
            $this->error('Campanha premium invalida: fim anterior ao inicio.');
            return self::FAILURE;
        }

        $campaignId = Str::slug($fromAt->toDateString() . '-' . $untilAt->toDateString());
        $now = now();
        $dryRun = (bool) $this->option('dry-run');
        $windowMinutes = 40;

        $events = $this->buildEvents($fromAt, $untilAt);
        $triggered = 0;

        foreach ($events as $event) {
            $eventAt = $event['at'];
            if (!$now->betweenIncluded($eventAt, $eventAt->copy()->addMinutes($windowMinutes))) {
                continue;
            }

            $sentKey = "premium_campaign_alert_sent_{$campaignId}_{$event['key']}";
            if ((string) Setting::get($sentKey, '') !== '') {
                continue;
            }

            $payload = $this->buildPayload($event['key'], $fromAt, $untilAt);

            if ($dryRun) {
                $this->line("[DRY-RUN] {$event['key']} @ {$eventAt->toDateTimeString()}");
                $triggered++;
                continue;
            }

            $jobId = (string) Str::uuid();
            $pushPayload = [
                'type' => 'news',
                'title' => $payload['push_title'],
                'message' => $payload['push_message'],
                'action_url' => $payload['cta_url'],
                'route' => 'donate.public',
                'route_params' => [],
                'expires_at' => $untilAt->copy()->addDays(2)->toDateTimeString(),
            ];

            if (config('queue.default') === 'sync') {
                SendBroadcastPushNotificationJob::dispatchAfterResponse($jobId, 0, $pushPayload);
                SendPremiumCampaignAlertMailJob::dispatchAfterResponse(
                    $payload['mail_subject'],
                    $payload['mail_preheader'],
                    $payload['mail_body_html'],
                    $payload['cta_url'],
                    $payload['cta_label']
                );
            } else {
                SendBroadcastPushNotificationJob::dispatch($jobId, 0, $pushPayload)->onQueue('default');
                SendPremiumCampaignAlertMailJob::dispatch(
                    $payload['mail_subject'],
                    $payload['mail_preheader'],
                    $payload['mail_body_html'],
                    $payload['cta_url'],
                    $payload['cta_label']
                )->onQueue('default');
            }

            Setting::set($sentKey, now()->toDateTimeString());
            Setting::set('premium_campaign_last_alert_event', $event['key']);
            Setting::set('premium_campaign_last_alert_at', now()->toDateTimeString());
            $triggered++;
        }

        $this->info("Verificacao concluida. eventos_disparados={$triggered}");
        return self::SUCCESS;
    }

    /**
     * @return array<int, array{key:string, at:Carbon}>
     */
    private function buildEvents(Carbon $fromAt, Carbon $untilAt): array
    {
        return [
            ['key' => 'before_start_24h', 'at' => $fromAt->copy()->subDay()],
            ['key' => 'before_start_6h', 'at' => $fromAt->copy()->subHours(6)],
            ['key' => 'before_start_2h', 'at' => $fromAt->copy()->subHours(2)],
            ['key' => 'before_start_1h', 'at' => $fromAt->copy()->subHour()],
            ['key' => 'start_now', 'at' => $fromAt->copy()],
            ['key' => 'before_end_24h', 'at' => $untilAt->copy()->subDay()],
            ['key' => 'before_end_6h', 'at' => $untilAt->copy()->subHours(6)],
            ['key' => 'before_end_2h', 'at' => $untilAt->copy()->subHours(2)],
            ['key' => 'before_end_1h', 'at' => $untilAt->copy()->subHour()],
            ['key' => 'end_now', 'at' => $untilAt->copy()],
        ];
    }

    /**
     * @return array{push_title:string,push_message:string,mail_subject:string,mail_preheader:string,mail_body_html:string,cta_url:string,cta_label:string}
     */
    private function buildPayload(string $eventKey, Carbon $fromAt, Carbon $untilAt): array
    {
        $plansUrl = route('plans.index');
        $plansLabel = 'Escolher plano e garantir acesso';
        $periodText = $fromAt->format('d/m/Y H:i') . ' até ' . $untilAt->format('d/m/Y H:i');

        $map = [
            'before_start_24h' => ['1 dia', 'A liberação premium começa em 1 dia'],
            'before_start_6h' => ['6 horas', 'A liberação premium começa em 6 horas'],
            'before_start_2h' => ['2 horas', 'A liberação premium começa em 2 horas'],
            'before_start_1h' => ['1 hora', 'A liberação premium começa em 1 hora'],
            'before_end_24h' => ['1 dia', 'Falta 1 dia para o fim dos testes premium'],
            'before_end_6h' => ['6 horas', 'Faltam 6 horas para o fim dos testes premium'],
            'before_end_2h' => ['2 horas', 'Faltam 2 horas para o fim dos testes premium'],
            'before_end_1h' => ['1 hora', 'Falta 1 hora para o fim dos testes premium'],
        ];

        if ($eventKey === 'start_now') {
            $subject = 'Testes premium liberados agora';
            $lead = 'A janela de testes premium acabou de começar.';
            $extra = 'Aproveite para testar com calma e organizar seus downloads durante esse período.';
        } elseif ($eventKey === 'end_now') {
            $subject = 'Fim dos testes premium';
            $lead = 'A janela de testes premium foi encerrada.';
            $extra = 'Se quiser garantir acesso contínuo, basta fazer uma doação e escolher um dos planos disponíveis.';
        } else {
            $windowLabel = $map[$eventKey][0] ?? 'em breve';
            $subject = $map[$eventKey][1] ?? 'Atualização da campanha premium';
            if (str_starts_with($eventKey, 'before_start')) {
                $lead = "A janela de testes premium começa em {$windowLabel}.";
                $extra = 'Você já pode se organizar para testar no início da liberação.';
            } else {
                $lead = "A janela de testes premium termina em {$windowLabel}.";
                $extra = 'Se quiser garantir acesso depois do teste, basta doar e escolher um plano.';
            }
        }

        $bodyHtml = sprintf(
            '<p>%s</p><p><strong>Período da campanha:</strong> %s.</p><p>%s</p><p>Para manter o acesso premium após o período de testes, escolha um plano disponível na página de doação.</p>',
            e($lead),
            e($periodText),
            e($extra)
        );

        return [
            'push_title' => $subject,
            'push_message' => $lead . ' Garanta seu plano para continuar com premium.',
            'mail_subject' => $subject . ' | NPShop',
            'mail_preheader' => $lead,
            'mail_body_html' => $bodyHtml,
            'cta_url' => $plansUrl,
            'cta_label' => $plansLabel,
        ];
    }
}
