<?php

namespace App\Jobs;

use App\Mail\PremiumCampaignAlertMail;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendPremiumCampaignAlertMailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;
    public int $tries = 2;

    public function __construct(
        public string $subjectLine,
        public string $preheader,
        public string $bodyHtml,
        public string $ctaUrl,
        public string $ctaLabel
    ) {
    }

    public function handle(): void
    {
        $sent = 0;
        $failed = 0;

        User::query()
            ->where('is_active', true)
            ->whereNotNull('email')
            ->where('email', '<>', '')
            ->where('notify_email_news', true)
            ->orderBy('id')
            ->chunk(200, function ($chunk) use (&$sent, &$failed) {
                foreach ($chunk as $user) {
                    try {
                        Mail::to($user->email)->send(
                            new PremiumCampaignAlertMail(
                                $this->subjectLine,
                                $this->preheader,
                                $this->bodyHtml,
                                $this->ctaUrl,
                                $this->ctaLabel
                            )
                        );
                        $sent++;
                    } catch (\Throwable $e) {
                        $failed++;
                        Log::error('Falha ao enviar e-mail da campanha premium', [
                            'user_id' => $user->id,
                            'email' => $user->email,
                            'subject' => $this->subjectLine,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        Log::info('Envio de e-mail da campanha premium finalizado', [
            'subject' => $this->subjectLine,
            'sent' => $sent,
            'failed' => $failed,
        ]);
    }
}
