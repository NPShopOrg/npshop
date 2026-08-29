<?php

namespace App\Jobs;

use App\Models\SupportTicket;
use App\Services\DiscordTicketService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CreateDiscordTicketThreadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 30;

    public function __construct(public int $ticketId) {}

    public function backoff(): array
    {
        return [10, 30];
    }

    public function handle(DiscordTicketService $service): void
    {
        $ticket = SupportTicket::with(['user', 'messages.user'])->find($this->ticketId);
        if (!$ticket) {
            return;
        }

        if (!empty($ticket->discord_thread_id)) {
            return;
        }

        $service->createThread($ticket);
    }
}
