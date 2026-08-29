<?php

namespace App\Jobs;

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Services\DiscordTicketService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendTicketMessageToDiscordJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 20;

    public function __construct(
        public int $ticketId,
        public int $messageId,
    ) {}

    public function backoff(): array
    {
        return [5, 15];
    }

    public function handle(DiscordTicketService $service): void
    {
        $ticket = SupportTicket::find($this->ticketId);
        $message = SupportTicketMessage::with('user')->find($this->messageId);

        if (!$ticket || !$message || empty($ticket->discord_thread_id)) {
            return;
        }

        $service->sendMessageToThread($ticket, $message);
    }
}
