<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\HtmlString;

class DonationAnnouncementMail extends Mailable
{
    use Queueable, SerializesModels;

    public function build()
    {
        $subject = Setting::get('mail_donation_announcement_subject', 'NPShop crescendo com a sua ajuda');
        $body = Setting::get(
            'mail_donation_announcement_body',
            view('emails.donation.defaults.announcement')->render()
        );

        return $this->subject($subject)
            ->view('emails.donation.template', [
                'title' => 'NPShop crescendo com a sua ajuda',
                'preheader' => 'Cada doação alimenta novos recursos em 2026',
                'ctaUrl' => route('donate.public'),
                'ctaLabel' => 'Doar qualquer valor agora',
                'body' => new HtmlString($body),
            ]);
    }
}
