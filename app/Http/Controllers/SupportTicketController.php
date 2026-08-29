<?php

namespace App\Http\Controllers;

use App\Jobs\CreateDiscordTicketThreadJob;
use App\Models\SupportTicket;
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
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $errorPrefill = $request->session()->pull('support_error_ticket_prefill');
        if (!is_array($errorPrefill)) {
            $errorPrefill = [];
        }

        return view('support.tickets.index', [
            'tickets' => SupportTicket::query()
                ->withCount('messages')
                ->where('user_id', $user->id)
                ->orderByRaw("CASE WHEN status IN ('pending_support', 'pending_user') THEN 0 ELSE 1 END")
                ->orderByDesc('last_message_at')
                ->paginate(12)
                ->withQueryString(),
            'categories' => SupportTicket::categories(),
            'priorities' => SupportTicket::priorities(),
            'statuses' => SupportTicket::statuses(),
            'quickTemplates' => SupportTicket::quickTemplates(),
            'selectedQuickTemplate' => (string) $request->query('template', ''),
            'errorPrefill' => $errorPrefill,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:40'],
            'priority' => ['required', 'string', 'max:20'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,pdf,webp,txt,log,zip,json'],
        ]);

        $subject = trim((string) $data['subject']);
        $body = trim((string) $data['message']);

        // Block exact duplicate: same user + subject + message body in last 24h
        $existing = SupportTicket::query()
            ->where('user_id', $user->id)
            ->where('subject', $subject)
            ->where('created_at', '>=', now()->subHours(24))
            ->whereHas('messages', fn($q) => $q->where('body', $body))
            ->latest()
            ->first();

        if ($existing) {
            return redirect()
                ->route('support.tickets.show', $existing)
                ->with('info', 'Você já abriu um ticket com o mesmo conteúdo recentemente. Redirecionamos para o ticket existente.');
        }

        $meta = $this->buildTicketMeta($user);
        $attachment = $this->storeAttachment($request->file('attachment'));

        if ($attachment) {
            // Keep a legacy ticket-level reference for existing views and integrations.
            $meta['attachment'] = $attachment;
        }

        $ticket = SupportTicket::query()->create([
            'user_id' => $user->id,
            'subject' => $subject,
            'category' => $data['category'],
            'priority' => $data['priority'],
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now(),
            'last_user_reply_at' => now(),
            'meta' => $meta,
        ]);

        $ticket->addMessage($user, (string) $data['message'], false, $attachment);
        $this->notifier->notifyNewTicket($ticket->fresh());
        CreateDiscordTicketThreadJob::dispatch((int) $ticket->id)->delay(now()->addSeconds(2));

        return redirect()
            ->route('support.tickets.show', $ticket)
            ->with('success', 'Ticket criado com sucesso.');
    }

    public function show(Request $request, SupportTicket $ticket): View
    {
        $ticket = $this->resolveTicket($request, $ticket);

        abort_unless((int) $ticket->user_id === (int) $request->user()->id, 403);

        $ticket->load(['user', 'assignedAdmin', 'messages.user']);

        return view('support.tickets.show', [
            'ticket' => $ticket,
            'statuses' => SupportTicket::statuses(),
        ]);
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $ticket = $this->resolveTicket($request, $ticket);

        abort_unless((int) $ticket->user_id === (int) $request->user()->id, 403);

        $data = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:5000'],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,pdf,webp,txt,log,zip,json'],
        ]);

        $attachment = $this->storeAttachment($request->file('attachment'));

        $ticket->addMessage($request->user(), (string) $data['message'], false, $attachment);

        $ticket->update([
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'resolved_at' => null,
            'closed_at' => null,
        ]);
        $this->notifier->notifyUserReply($ticket->fresh());

        return redirect()
            ->route('support.tickets.show', $ticket)
            ->with('success', 'Resposta enviada para o suporte.');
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

    private function buildTicketMeta($user): array
    {
        $primaryConsole = $user->consoles()
            ->whereNull('deleted_at')
            ->orderByRaw("CASE WHEN status = 'approved' THEN 0 ELSE 1 END")
            ->orderByDesc('updated_at')
            ->first(['id', 'device_id', 'serial', 'console_name', 'status', 'updated_at']);

        return [
            'snapshot' => [
                'user_id' => (int) $user->id,
                'email' => (string) $user->email,
                'username' => (string) ($user->username ?? ''),
                'type' => (string) ($user->type ?? ''),
                'effective_access' => $user->admin_access['label'] ?? $user->type_label,
                'games_count' => (int) $user->games()->count(),
                'saves_count' => (int) $user->saves()->count(),
                'consoles_count' => (int) $user->consoles()->whereNull('deleted_at')->count(),
                'shares_count' => (int) $user->shares()->count(),
                'tinfoil_users_count' => (int) $user->tinfoilUsers()->count(),
                'support_total_12m' => round((float) $user->totalDonationsLastMonths(12), 2),
                'primary_console' => $primaryConsole ? [
                    'device_id' => (string) ($primaryConsole->device_id ?? ''),
                    'serial' => (string) ($primaryConsole->serial ?? ''),
                    'console_name' => (string) ($primaryConsole->console_name ?? ''),
                    'status' => (string) ($primaryConsole->status ?? ''),
                    'updated_at' => optional($primaryConsole->updated_at)?->toIso8601String(),
                ] : null,
            ],
        ];
    }
}
