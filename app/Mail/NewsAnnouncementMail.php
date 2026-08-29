<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\HtmlString;

class NewsAnnouncementMail extends Mailable
{
    use Queueable, SerializesModels;

    public function build()
    {
        $subject = Setting::get('mail_donation_news_subject', 'Novidades e roadmap do NPShop');
        $body = Setting::get(
            'mail_donation_news_body',
            view('emails.donation.defaults.news')->render()
        );

        return $this->subject($subject)
            ->view('emails.donation.template', [
                'title' => 'Novidades NPShop',
                'preheader' => 'Fique por dentro do roadmap e da comunidade',
                'ctaUrl' => route('donate.public'),
                'ctaLabel' => 'Ver atualizações',
                'body' => new HtmlString($body),
            ]);
    }
}
