<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\HtmlString;

class VersionReleaseMail extends Mailable
{
    use Queueable, SerializesModels;

    public function build()
    {
        $subject = Setting::get('mail_donation_version_subject', 'Nova versão liberada do NPShop');
        $body = Setting::get(
            'mail_donation_version_body',
            view('emails.donation.defaults.version-release')->render()
        );

        return $this->subject($subject)
            ->view('emails.donation.template', [
                'title' => 'Nova versão disponível',
                'preheader' => 'Atualize seu app e aproveite as novidades',
                'ctaUrl' => route('donate.public'),
                'ctaLabel' => 'Ver changelog',
                'body' => new HtmlString($body),
            ]);
    }
}
