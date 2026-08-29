<?php

namespace App\Observers;

use App\Jobs\SendTicketMessageToDiscordJob;
use App\Models\SupportTicketMessage;

class SupportTicketMessageObserver
{
    public function created(SupportTicketMessage $message): void
    {
        $ticketId = (int) $message->support_ticket_id;
        if ($ticketId <= 0) {
            return;
        }

        // Delay de 3s para o CreateDiscordTicketThreadJob ter tempo de criar a thread
        SendTicketMessageToDiscordJob::dispatch($ticketId, (int) $message->id)
            ->delay(now()->addSeconds(3));
    }
}
