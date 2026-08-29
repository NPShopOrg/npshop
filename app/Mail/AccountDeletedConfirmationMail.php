<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class AccountDeletedConfirmationMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $name,
        public string $email,
        public ?string $ticketNumber = null
    ) {
    }

    public function build()
    {
        return $this->subject('Sua conta NPShop foi excluída')
            ->view('emails.account-deleted-confirmation', [
                'name' => $this->name,
                'email' => $this->email,
                'ticketNumber' => $this->ticketNumber,
            ]);
    }
}
