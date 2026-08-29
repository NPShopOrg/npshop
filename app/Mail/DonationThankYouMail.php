<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\HtmlString;

class DonationThankYouMail extends Mailable
{
    use Queueable, SerializesModels;

    public function build()
    {
        $subject = Setting::get('mail_donation_thank_you_subject', 'Obrigado por apoiar o NPShop');
        $body = Setting::get(
            'mail_donation_thank_you_body',
            view('emails.donation.defaults.thank-you')->render()
        );

        return $this->subject($subject)
            ->view('emails.donation.template', [
                'title' => 'Obrigado pela doação',
                'preheader' => 'Seu apoio mantém a comunidade ativa',
                'ctaUrl' => route('donate.public'),
                'ctaLabel' => 'Ver novidades',
                'body' => new HtmlString($body),
            ]);
    }
}
