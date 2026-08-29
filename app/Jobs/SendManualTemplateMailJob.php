<?php

namespace App\Jobs;

use App\Mail\DonationAnnouncementMail;
use App\Mail\DonationReminderMail;
use App\Mail\NewsAnnouncementMail;
use App\Mail\VersionReleaseMail;
use App\Models\User;
use App\Services\ResendService;
use App\Services\EmailLimiter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendManualTemplateMailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;
    public int $tries = 3;

    public function __construct(public string $template)
    {
    }

    public function handle(): void
    {
        $map = [
            'announcement' => DonationAnnouncementMail::class,
            'reminder' => DonationReminderMail::class,
            'version' => VersionReleaseMail::class,
            'news' => NewsAnnouncementMail::class,
        ];

        $mailClass = $map[$this->template] ?? null;

        if (!$mailClass) {
            Log::warning('Template inválido', ['template' => $this->template]);
            return;
        }

        $resend = app(ResendService::class);
        $limiter = app(EmailLimiter::class);

        $sent = 0;
        $failed = 0;
        $skipped = 0;

        User::query()
            ->whereNotNull('email')
            ->where('email', '<>', '')
            ->where('notify_email_news', true)
            ->whereNotNull('email_verified_at') // 🔥 melhora reputação
            ->orderBy('id')
            ->chunk(100, function ($chunk) use (&$sent, &$failed, &$skipped, $mailClass, $resend, $limiter) {

                foreach ($chunk as $user) {

                    // 🚫 limite diário (warmup)
                    if (!$limiter->canSend()) {
                        Log::info('Limite diário atingido, encerrando envio');
                        return false; // interrompe o chunk
                    }

                    try {
                        // 🧠 anti-spam (controle de velocidade)
                        usleep(150000); // ~6 emails/seg

                        $mailable = new $mailClass($user);

                        $html = $mailable->render();
                        $subject = $mailable->subject ?? 'Notificação';

                        $resend->send(
                            $user->email,
                            $subject,
                            $html
                        );

                        $limiter->increment();
                        $sent++;

                    } catch (\Throwable $e) {
                        $failed++;

                        Log::error('Erro envio email', [
                            'template' => $this->template,
                            'user_id' => $user->id,
                            'email' => $user->email,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        Log::info('Envio finalizado', [
            'template' => $this->template,
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
        ]);
    }
}