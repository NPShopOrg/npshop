<?php

namespace App\Services;

use App\Jobs\SendSupportMailJob;
use App\Mail\SupportMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SupportMailer
{
    public function send(string $to, string $subject, string $message, array $meta = []): void
    {
        try {
            Mail::to($to)->send(new SupportMail($subject, $message, $meta));
        } catch (\Throwable $exception) {
            Log::error('SupportMailer failed to send email', [
                'to' => $to,
                'subject' => $subject,
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    public function sendQueued(string $to, string $subject, string $message, array $meta = []): void
    {
        if ($this->queueEnabled()) {
            SendSupportMailJob::dispatch($to, $subject, $message, $meta);

            return;
        }

        $this->send($to, $subject, $message, $meta);
    }

    protected function queueEnabled(): bool
    {
        return (string) config('queue.default', 'sync') !== 'sync';
    }
}
