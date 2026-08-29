<?php

namespace App\Services;

use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserPushNotification;
use App\Support\AdminGovernance;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class SupportTicketNotifier
{
    public function __construct(
        private readonly ?SupportMailer $mailer = null,
    ) {
    }

    public function notifyNewTicket(SupportTicket $ticket): void
    {
        $ticket->loadMissing(['user']);

        $this->notifyRecipients($ticket);
    }

    public function notifyUserReply(SupportTicket $ticket): void
    {
        $ticket->loadMissing(['user']);

        $this->notifyRecipients($ticket);
    }

    public function notifySupportReply(SupportTicket $ticket): void
    {
        $ticket->loadMissing(['user']);

        $recipientId = (int) ($ticket->user_id ?? 0);
        if ($recipientId <= 0) {
            return;
        }

        $ticketUrl = route('support.tickets.show', $ticket);

        try {
            UserPushNotification::query()->create([
                'user_id' => $recipientId,
                'created_by' => (int) ($ticket->assigned_admin_id ?? $ticket->user_id ?? $recipientId),
                'type' => 'system',
                'title' => 'Resposta no ticket: ' . $ticket->ticket_number,
                'message' => sprintf(
                    'A equipe de suporte respondeu o ticket "%s" [%s / %s].',
                    $ticket->subject,
                    $ticket->categoryLabel(),
                    $ticket->priorityLabel()
                ),
                'action_url' => $ticketUrl,
                'payload' => [
                    'context' => 'support_ticket',
                    'ticket_id' => (int) $ticket->getKey(),
                    'ticket_number' => (string) $ticket->ticket_number,
                    'category' => (string) $ticket->category,
                    'priority' => (string) $ticket->priority,
                    'status' => (string) $ticket->status,
                ],
                'is_read' => false,
                'read_at' => null,
                'expires_at' => null,
            ]);
        } catch (\Throwable $exception) {
            Log::error('Failed to notify ticket owner via push notification', [
                'ticket_id' => $ticket->getKey(),
                'to_user_id' => $recipientId,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function notifyRecipients(SupportTicket $ticket): void
    {
        $adminUrl = route('admin.support.tickets.show', $ticket);
        $recipients = $this->recipientUsers();

        $this->createPushNotifications($recipients, $ticket, $adminUrl);
    }

    private function recipientUsers(): Collection
    {
        return User::query()
            ->whereNull('deleted_at')
            ->get()
            ->filter(function (User $user) {
                return AdminGovernance::canAccessDomain($user, 'support');
            })
            ->unique(fn (User $user) => (int) $user->id)
            ->values();
    }

    private function createPushNotifications(Collection $recipients, SupportTicket $ticket, string $adminUrl): void
    {
        $rows = $recipients
            ->filter(fn (User $user) => (int) $user->id > 0)
            ->map(function (User $user) use ($ticket, $adminUrl) {
                return [
                    'user_id' => (int) $user->id,
                    'created_by' => (int) ($ticket->user_id ?: $user->id),
                    'type' => 'system',
                    'title' => 'Ticket de suporte: ' . $ticket->ticket_number,
                    'message' => sprintf(
                        '%s abriu/atualizou o ticket "%s" [%s / %s].',
                        $ticket->user->email ?? 'Usuário desconhecido',
                        $ticket->subject,
                        $ticket->categoryLabel(),
                        $ticket->priorityLabel()
                    ),
                    'action_url' => $adminUrl,
                    // Bulk insert ignores model casts, so we store JSON explicitly.
                    'payload' => json_encode([
                        'context' => 'support_ticket',
                        'ticket_id' => (int) $ticket->getKey(),
                        'ticket_number' => (string) $ticket->ticket_number,
                        'category' => (string) $ticket->category,
                        'priority' => (string) $ticket->priority,
                        'status' => (string) $ticket->status,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'is_read' => false,
                    'read_at' => null,
                    'expires_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            })
            ->values()
            ->all();

        if ($rows === []) {
            return;
        }

        UserPushNotification::query()->insert($rows);
    }
}
