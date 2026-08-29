<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendTicketMessageToDiscordJob;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Services\DiscordTicketService;
use App\Services\DonationReconciliationService;
use App\Services\SupportTicketInsightService;
use App\Services\SupportTicketNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    public function __construct(
        private readonly SupportTicketNotifier $notifier,
        private readonly SupportTicketInsightService $insightService,
        private readonly DonationReconciliationService $donationReconciliationService,
    ) {
    }

    public function index(Request $request): View
    {
        $status = trim((string) $request->query('status', ''));
        $includeResolved = $request->boolean('include_resolved');
        $priority = trim((string) $request->query('priority', ''));
        $category = trim((string) $request->query('category', ''));
        $search = trim((string) $request->query('q', ''));
        $activeTab = $request->query('tab') === 'hb-diagnostics' ? 'hb-diagnostics' : 'tickets';
        $showingHbDiagnostics = $activeTab === 'hb-diagnostics';

        $tickets = SupportTicket::query()
            ->with(['user', 'assignedAdmin'])
            ->withCount('messages')
            ->when(
                $showingHbDiagnostics,
                fn ($query) => $query->hbDiagnostics(),
                fn ($query) => $query->realTickets()
            )
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when(
                !$showingHbDiagnostics && $status === '' && !$includeResolved,
                fn ($query) => $query->whereIn('status', [
                    SupportTicket::STATUS_PENDING_SUPPORT,
                    SupportTicket::STATUS_PENDING_USER,
                ])
            )
            ->when($priority !== '', fn ($query) => $query->where('priority', $priority))
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('subject', 'like', '%' . $search . '%')
                        ->orWhere('ticket_number', 'like', '%' . $search . '%')
                        ->orWhereHas('user', function ($userQuery) use ($search) {
                            $userQuery->where('name', 'like', '%' . $search . '%')
                                ->orWhere('email', 'like', '%' . $search . '%');
                        });
                });
            })
            ->orderByRaw(
                "CASE
                    WHEN status = ? THEN 0
                    WHEN status = ? THEN 1
                    WHEN status = ? THEN 2
                    WHEN status = ? THEN 3
                    ELSE 4
                END",
                [
                    SupportTicket::STATUS_PENDING_SUPPORT,
                    SupportTicket::STATUS_PENDING_USER,
                    SupportTicket::STATUS_RESOLVED,
                    SupportTicket::STATUS_CLOSED,
                ]
            )
            ->orderByRaw(
                "CASE
                    WHEN status = ? THEN COALESCE(last_user_reply_at, last_message_at, created_at)
                    WHEN status = ? THEN COALESCE(last_admin_reply_at, last_message_at, created_at)
                    ELSE COALESCE(last_message_at, created_at)
                END ASC",
                [
                    SupportTicket::STATUS_PENDING_SUPPORT,
                    SupportTicket::STATUS_PENDING_USER,
                ]
            )
            ->paginate(20)
            ->withQueryString();

        $realTickets = SupportTicket::query()->realTickets();
        $summary = [
            'real_total' => (clone $realTickets)->count(),
            'pending_support' => (clone $realTickets)->where('status', SupportTicket::STATUS_PENDING_SUPPORT)->count(),
            'pending_user' => (clone $realTickets)->where('status', SupportTicket::STATUS_PENDING_USER)->count(),
            'resolved' => (clone $realTickets)->where('status', SupportTicket::STATUS_RESOLVED)->count(),
            'closed' => (clone $realTickets)->where('status', SupportTicket::STATUS_CLOSED)->count(),
            'hb_diagnostics' => SupportTicket::query()->hbDiagnostics()->count(),
        ];

        return view('admin.support.tickets.index', [
            'tickets' => $tickets,
            'statuses' => SupportTicket::statuses(),
            'priorities' => SupportTicket::priorities(),
            'categories' => SupportTicket::categories(),
            'summary' => $summary,
            'includeResolved' => $includeResolved,
            'activeTab' => $activeTab,
            'showingHbDiagnostics' => $showingHbDiagnostics,
        ]);
    }

    public function show(SupportTicket $ticket): View
    {
        $ticket = $this->resolveTicket(request(), $ticket);

        $ticket->load(['user', 'assignedAdmin', 'messages.user']);

        return view('admin.support.tickets.show', [
            'ticket' => $ticket,
            'insights' => $this->insightService->resolve($ticket),
            'statuses' => SupportTicket::statuses(),
            'priorities' => SupportTicket::priorities(),
            'categories' => SupportTicket::categories(),
        ]);
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $ticket = $this->resolveTicket($request, $ticket);

        $data = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:5000'],
            'status' => ['nullable', 'string', 'in:' . implode(',', array_keys(SupportTicket::statuses()))],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,pdf,webp,txt,log,zip,json'],
        ]);

        $attachment = $this->storeAttachment($request->file('attachment'));

        $ticketMsg = $ticket->addMessage($request->user(), (string) $data['message'], true, $attachment);

        $previousStatus = $ticket->status;
        $status = $data['status'] ?? SupportTicket::STATUS_PENDING_USER;
        $ticket->update([
            'assigned_admin_id' => $request->user()->id,
            'status' => $status,
            'resolved_at' => $status === SupportTicket::STATUS_RESOLVED ? now() : null,
            'closed_at' => $status === SupportTicket::STATUS_CLOSED ? now() : null,
        ]);
        $this->notifier->notifySupportReply($ticket->fresh());

        if (!empty($ticket->discord_thread_id)) {
            SendTicketMessageToDiscordJob::dispatch((int) $ticket->id, (int) $ticketMsg->id);
            if ($status !== $previousStatus) {
                app(DiscordTicketService::class)->notifyStatusChange($ticket);
            }
        }

        return redirect()
            ->route('admin.support.tickets.show', $ticket)
            ->with('success', 'Resposta registrada no ticket.');
    }

    public function update(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $ticket = $this->resolveTicket($request, $ticket);

        $data = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', array_keys(SupportTicket::statuses()))],
            'priority' => ['required', 'string', 'in:' . implode(',', array_keys(SupportTicket::priorities()))],
            'category' => ['required', 'string', 'in:' . implode(',', array_keys(SupportTicket::categories()))],
        ]);

        $ticket->update([
            'assigned_admin_id' => $ticket->assigned_admin_id ?: $request->user()->id,
            'status' => $data['status'],
            'priority' => $data['priority'],
            'category' => $data['category'],
            'resolved_at' => $data['status'] === SupportTicket::STATUS_RESOLVED ? now() : null,
            'closed_at' => $data['status'] === SupportTicket::STATUS_CLOSED ? now() : null,
        ]);

        return redirect()
            ->route('admin.support.tickets.show', $ticket)
            ->with('success', 'Ticket atualizado.');
    }

    public function confirmDonation(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $ticket = $this->resolveTicket($request, $ticket);

        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:120'],
        ]);

        $identifier = trim((string) $data['identifier']);

        $donation = \App\Models\Donation::query()
            ->where('transaction_id', $identifier)
            ->orWhere('payer_id', $identifier)
            ->orWhere('id', ctype_digit($identifier) ? (int) $identifier : 0)
            ->first();

        if (!$donation) {
            return redirect()
                ->route('admin.support.tickets.show', $ticket)
                ->with('error', 'Nenhuma doação encontrada para o identificador informado.');
        }

        $resolvedUserId = (int) $ticket->user_id > 0 ? (int) $ticket->user_id : null;
        $donation = $this->donationReconciliationService->reconcileConfirmedDonation($donation, $resolvedUserId);

        $meta = (array) ($ticket->meta ?? []);
        data_set($meta, 'manual_links.confirmed_donation', [
            'donation_id' => (int) $donation->id,
            'identifier' => $identifier,
            'resolved_user_id' => $resolvedUserId,
            'confirmed_by_admin_id' => (int) $request->user()->id,
            'confirmed_at' => now()->toIso8601String(),
        ]);

        $ticket->update([
            'assigned_admin_id' => $ticket->assigned_admin_id ?: $request->user()->id,
            'meta' => $meta,
        ]);

        return redirect()
            ->route('admin.support.tickets.show', $ticket)
            ->with('success', 'Doação vinculada ao ticket e benefícios reconciliados.');
    }

    public function destroy(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $ticket = $this->resolveTicket($request, $ticket);

        $ticket->delete();

        return redirect()
            ->route('admin.support.tickets.index')
            ->with('success', 'Ticket arquivado com sucesso.');
    }

    public function batchDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ticket_ids' => ['required', 'array', 'min:1'],
            'ticket_ids.*' => ['integer', 'exists:support_tickets,id'],
        ]);

        $ticketIds = collect($data['ticket_ids'] ?? [])
            ->map(fn ($value) => (int) $value)
            ->filter(fn ($value) => $value > 0)
            ->unique()
            ->values();

        SupportTicket::query()
            ->whereIn('id', $ticketIds)
            ->delete();

        return redirect()
            ->route('admin.support.tickets.index')
            ->with('success', sprintf('%d ticket(s) arquivado(s) com sucesso.', $ticketIds->count()));
    }

    public function close(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $ticket = $this->resolveTicket($request, $ticket);

        $now = now();
        $ticket->update([
            'assigned_admin_id' => $ticket->assigned_admin_id ?: $request->user()->id,
            'status' => SupportTicket::STATUS_CLOSED,
            'resolved_at' => $ticket->resolved_at ?: $now,
            'closed_at' => $now,
        ]);

        return redirect()
            ->route('admin.support.tickets.index')
            ->with('success', sprintf('Ticket %s fechado com sucesso.', $ticket->ticket_number));
    }

    private function resolveTicket(Request $request, SupportTicket $ticket): SupportTicket
    {
        if ($ticket->getKey()) {
            return $ticket;
        }

        $route = $request->route();
        $originalParameter = $route && method_exists($route, 'originalParameter')
            ? $route->originalParameter('ticket')
            : null;

        if (is_scalar($originalParameter) && $originalParameter !== '') {
            return SupportTicket::query()->findOrFail($originalParameter);
        }

        if (filled($ticket->ticket_number)) {
            return SupportTicket::query()
                ->where('ticket_number', $ticket->ticket_number)
                ->firstOrFail();
        }

        abort(404);
    }

    private function storeAttachment(?UploadedFile $file): ?array
    {
        if (!$file) {
            return null;
        }

        $extension = strtolower((string) ($file->getClientOriginalExtension() ?: $file->extension()));
        $filename = Str::uuid() . ($extension !== '' ? '.' . $extension : '');
        $storedPath = $file->storeAs(
            'support-tickets/' . now()->format('Y/m'),
            $filename,
            'public'
        );
        $mimeType = (string) $file->getClientMimeType();

        return [
            'disk' => 'public',
            'path' => $storedPath,
            'original_name' => (string) $file->getClientOriginalName(),
            'mime_type' => $mimeType,
            'size' => (int) $file->getSize(),
            'url' => Storage::disk('public')->url($storedPath),
            'is_previewable_image' => str_starts_with($mimeType, 'image/'),
            'is_pdf' => $mimeType === 'application/pdf',
        ];
    }
}
