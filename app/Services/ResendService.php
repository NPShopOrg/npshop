<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class ResendService
{
    public function send(string $to, string $subject, string $html): void
    {
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . config('services.resend.key'),
            'Content-Type' => 'application/json',
        ])
            ->timeout(10)
            ->retry(3, 500) // tenta 3x com 500ms
            ->post('https://api.resend.com/emails', [
                'from' => sprintf('%s <%s>', (string) config('mail.from.name', 'NPShop Community'), nps_support_email()),
                'to' => [$to],
                'subject' => $subject,
                'html' => $html,
            ]);

        if ($response->failed()) {
            throw new \Exception('Resend API error: ' . $response->body());
        }
    }
}
