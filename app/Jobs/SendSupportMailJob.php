<?php

namespace App\Jobs;

use App\Services\SupportMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendSupportMailJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public string $to;
    public string $subject;
    public string $message;
    public array $meta;

    public function __construct(string $to, string $subject, string $message, array $meta = [])
    {
        $this->to = $to;
        $this->subject = $subject;
        $this->message = $message;
        $this->meta = $meta;
    }

    public function handle(SupportMailer $supportMailer): void
    {
        $supportMailer->send($this->to, $this->subject, $this->message, $this->meta);
    }
}
