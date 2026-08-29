<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\HtmlString;

class PremiumCampaignAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        private readonly string $mailSubject,
        private readonly string $mailPreheader,
        private readonly string $mailBodyHtml,
        private readonly string $ctaUrl,
        private readonly string $ctaLabel
    ) {
    }

    public function build()
    {
        return $this->subject($this->mailSubject)
            ->view('emails.donation.template', [
                'title' => $this->mailSubject,
                'preheader' => $this->mailPreheader,
                'ctaUrl' => $this->ctaUrl,
                'ctaLabel' => $this->ctaLabel,
                'body' => new HtmlString($this->mailBodyHtml),
            ]);
    }
}

