<?php

namespace App\Services;

use App\Mail\DonationThankYouMail;
use App\Models\Donation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class DonationThankYouService
{
    private const PERMANENT_FAILURE_PREFIX = '[permanent] ';

    public function sendIfNeeded(Donation $donation): bool
    {
        if (strtolower((string)$donation->status) !== 'approved') {
            return false;
        }

        if (!is_null($donation->thank_you_sent_at)) {
            return false;
        }

        if ($this->hasPermanentFailure((string)($donation->thank_you_send_error ?? ''))) {
            return false;
        }

        $recipient = $this->resolveRecipient($donation);
        if ($recipient === null) {
            $donation->thank_you_send_error = 'No recipient email available.';
            $donation->save();
            return false;
        }

        try {
            Mail::to($recipient)->send(new DonationThankYouMail());

            $donation->thank_you_sent_at = now();
            $donation->thank_you_sent_to = $recipient;
            $donation->thank_you_send_error = null;
            $donation->save();

            return true;
        } catch (\Throwable $e) {
            $errorMessage = (string)$e->getMessage();

            Log::error('Donation thank-you mail failed', [
                'donation_id' => $donation->id,
                'transaction_id' => $donation->transaction_id,
                'to' => $recipient,
                'error' => $errorMessage,
            ]);

            if ($this->isPermanentMailFailure($errorMessage)) {
                $errorMessage = self::PERMANENT_FAILURE_PREFIX . $errorMessage;
            }

            $donation->thank_you_send_error = mb_substr($errorMessage, 0, 2000);
            $donation->save();

            return false;
        }
    }

    private function resolveRecipient(Donation $donation): ?string
    {
        $userEmail = $donation->user?->email;
        if (is_string($userEmail) && filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
            return $userEmail;
        }

        $payerEmail = (string)($donation->payer_email ?? '');
        if ($payerEmail !== '' && filter_var($payerEmail, FILTER_VALIDATE_EMAIL)) {
            return $payerEmail;
        }

        return null;
    }

    private function hasPermanentFailure(string $error): bool
    {
        return str_starts_with($error, self::PERMANENT_FAILURE_PREFIX);
    }

    private function isPermanentMailFailure(string $error): bool
    {
        $normalized = strtolower($error);

        return str_contains($normalized, 'daily user sending limit exceeded')
            || str_contains($normalized, '550-5.4.5')
            || str_contains($normalized, '550 5.4.5');
    }
}
