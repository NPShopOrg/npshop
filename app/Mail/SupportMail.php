<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SupportMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public string $title;
    public string $body;
    public array $meta;

    public function __construct(string $title, string $body, array $meta = [])
    {
        $this->title = $title;
        $this->body = $body;
        $this->meta = $meta;
    }

    public function build()
    {
        return $this->subject($this->title)
            ->view('emails.support')
            ->with([
                'title' => $this->title,
                'body' => $this->body,
                'meta' => $this->meta,
            ]);
    }
}
