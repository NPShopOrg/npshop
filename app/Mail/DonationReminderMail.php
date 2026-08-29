<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\HtmlString;

class DonationReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function build()
    {
        $subject = Setting::get('mail_donation_reminder_subject', 'Lembrete: NPShop precisa de apoio contínuo');
        $body = Setting::get(
            'mail_donation_reminder_body',
            view('emails.donation.defaults.reminder')->render()
        );

        return $this->subject($subject)
            ->view('emails.donation.template', [
                'title' => 'Atualização e chamada para apoiar o servidor',
                'preheader' => 'Doe para manter o NPShop com downloads e saves sempre ativos',
                'ctaUrl' => route('donate.public'),
                'ctaLabel' => 'Enviar apoio',
                'body' => new HtmlString($body),
            ]);
    }
}
