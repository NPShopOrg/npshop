<?php

namespace App\Console\Commands;

use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Console\Command;

class SupportAutoclosePendingUserTicketsCommand extends Command
{
    protected $signature = 'support:autoclose-pending-user
        {--days=15 : Fecha tickets pending_user sem retorno do usuario apos N dias}
        {--admin-id=4809 : Usuario admin usado como autor da mensagem de fechamento}
        {--dry-run : Apenas mostra os tickets que seriam fechados}';

    protected $description = 'Fecha automaticamente tickets pending_user antigos sem retorno do usuario.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $adminId = (int) $this->option('admin-id');
        $dryRun = (bool) $this->option('dry-run');

        $cutoff = now()->subDays($days);
        $admin = User::query()->find($adminId);

        if (!$admin && !$dryRun) {
            $this->error("Admin {$adminId} nao encontrado.");
            return self::FAILURE;
        }

        $query = SupportTicket::query()
            ->where('status', SupportTicket::STATUS_PENDING_USER)
            ->where('updated_at', '<=', $cutoff)
            ->orderBy('id');

        $count = (clone $query)->count();
        $this->info("Tickets elegiveis: {$count} (cutoff: {$cutoff->toDateTimeString()})");

        $closed = 0;
        $skipped = 0;

        $query->chunkById(100, function ($tickets) use (&$closed, &$skipped, $dryRun, $admin) {
            foreach ($tickets as $ticket) {
                $lastMessage = $ticket->messages()->latest('created_at')->first();
                if (!$lastMessage || !$lastMessage->is_admin) {
                    $skipped++;
                    $this->line("skip #{$ticket->id} {$ticket->ticket_number} (ultima mensagem nao e do suporte)");
                    continue;
                }

                if ($dryRun) {
                    $this->line("dry-run close #{$ticket->id} {$ticket->ticket_number}");
                    continue;
                }

                $ticket->addMessage(
                    $admin,
                    "Como nao tivemos retorno apos nossa ultima orientacao, estamos encerrando este ticket para manter a fila organizada.\n\nSe o problema continuar, responda este chamado que reabrimos imediatamente com prioridade.",
                    true
                );

                $now = now();
                $ticket->update([
                    'assigned_admin_id' => (int) $admin->id,
                    'status' => SupportTicket::STATUS_CLOSED,
                    'resolved_at' => $ticket->resolved_at ?: $now,
                    'closed_at' => $now,
                ]);

                $closed++;
                $this->line("closed #{$ticket->id} {$ticket->ticket_number}");
            }
        });

        $this->info("Finalizado. closed={$closed} skipped={$skipped} dry_run=" . ($dryRun ? 'yes' : 'no'));
        return self::SUCCESS;
    }
}

