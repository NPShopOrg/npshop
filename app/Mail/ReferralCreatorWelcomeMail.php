<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\HtmlString;

class ReferralCreatorWelcomeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(private readonly User $user)
    {
    }

    public function build()
    {
        $name = trim((string) ($this->user->name ?: $this->user->username ?: 'Criador'));
        $referralCode = strtoupper((string) ($this->user->referral_code ?? ''));
        $referralLink = $referralCode !== '' ? route('register', ['ref' => $referralCode]) : route('register');

        $body = view('emails.referral.creator-welcome', [
            'name' => $name,
            'referralCode' => $referralCode,
            'referralLink' => $referralLink,
            'creatorDashboardUrl' => route('creator.dashboard'),
            'settingsUrl' => route('settings.index'),
        ])->render();

        return $this->subject('Bem-vindo(a) ao Programa de Divulgadores NPShop')
            ->view('emails.donation.template', [
                'title' => 'Seu perfil agora e Divulgador',
                'preheader' => 'Ative seu codigo, divulgue e acompanhe resultados',
                'ctaUrl' => route('creator.dashboard'),
                'ctaLabel' => 'Abrir Dashboard de Divulgador',
                'body' => new HtmlString($body),
            ]);
    }
}

