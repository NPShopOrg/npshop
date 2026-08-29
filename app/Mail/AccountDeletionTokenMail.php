<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class AccountDeletionTokenMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public User $user;
    public string $token;
    public string $expiresAt;

    public function __construct(User $user, string $token, string $expiresAt)
    {
        $this->user = $user;
        $this->token = $token;
        $this->expiresAt = $expiresAt;
    }

    public function build()
    {
        return $this->subject('Confirmação de exclusão de conta - NPShop')
            ->view('emails.account-delete-token')
            ->with([
                'user' => $this->user,
                'token' => $this->token,
                'expiresAt' => $this->expiresAt,
            ]);
    }
}

