<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use App\Services\DeviceAuth;
use Illuminate\Http\Request;

class HbDiagnosticTicketController extends Controller
{
    public function __construct(
        private readonly DeviceAuth $deviceAuth,
    ) {
    }

    public function store(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 401);
        }

        $user = $auth['user'] ?? null;
        if (!$user) {
            return response()->json(['ok' => false, 'error' => 'user_not_found'], 404);
        }

        $data = $request->validate([
            'title' => 'nullable|string|max:255',
            'title_id' => 'nullable|string|max:64',
            'content_label' => 'nullable|string|max:255',
            'content_type' => 'nullable|string|max:64',
            'content_url' => 'nullable|string|max:2048',
            'last_error' => 'required|string|max:2048',
            'stage' => 'nullable|string|max:128',
            'downloaded_bytes' => 'nullable|integer|min:0',
            'expected_bytes' => 'nullable|integer|min:0',
            'retry_count' => 'nullable|integer|min:0|max:200',
            'was_user_canceled' => 'nullable|boolean',
        ]);

        $title = trim((string)($data['title'] ?? 'Download'));
        $titleId = trim((string)($data['title_id'] ?? ''));
        $contentLabel = trim((string)($data['content_label'] ?? 'item'));
        $contentType = trim((string)($data['content_type'] ?? 'unknown'));
        $stage = trim((string)($data['stage'] ?? 'download'));
        $retryCount = (int)($data['retry_count'] ?? 0);

        $subjectParts = ['HB Diagnóstico'];
        if ($titleId !== '') {
            $subjectParts[] = $titleId;
        }
        if ($contentType !== '') {
            $subjectParts[] = strtoupper($contentType);
        }
        $subject = implode(' | ', $subjectParts);

        $bodyLines = [
            '[Auto-ticket via Homebrew]',
            'Título: ' . ($title !== '' ? $title : '-'),
            'Title ID: ' . ($titleId !== '' ? $titleId : '-'),
            'Item: ' . ($contentLabel !== '' ? $contentLabel : '-'),
            'Tipo: ' . ($contentType !== '' ? $contentType : '-'),
            'Etapa: ' . ($stage !== '' ? $stage : '-'),
            'Erro: ' . trim((string)$data['last_error']),
            'Bytes baixados: ' . (string)($data['downloaded_bytes'] ?? 0),
            'Bytes esperados: ' . (string)($data['expected_bytes'] ?? 0),
            'Retry count: ' . (string)$retryCount,
            'Cancelado pelo usuário: ' . ((bool)($data['was_user_canceled'] ?? false) ? 'sim' : 'não'),
            'URL conteúdo: ' . trim((string)($data['content_url'] ?? '')),
            'Device ID: ' . (string)($auth['device_id'] ?? ''),
            'App Version: ' . DeviceAuth::rawAppVersion($request),
        ];
        $body = implode("\n", $bodyLines);

        $existing = SupportTicket::query()
            ->where('user_id', $user->id)
            ->where('subject', mb_substr($subject, 0, 160))
            ->where('created_at', '>=', now()->subMinutes(15))
            ->hbDiagnostics()
            ->whereHas('messages', fn($q) => $q->where('body', $body))
            ->latest()
            ->first();

        if ($existing) {
            return response()->json([
                'ok' => true,
                'ticket_id' => $existing->id,
                'ticket_number' => (string)$existing->ticket_number,
                'deduplicated' => true,
            ], 200);
        }

        $ticket = SupportTicket::query()->create([
            'user_id' => $user->id,
            'subject' => mb_substr($subject, 0, 160),
            'category' => 'bug',
            'priority' => $retryCount >= 3 ? SupportTicket::PRIORITY_HIGH : SupportTicket::PRIORITY_NORMAL,
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now(),
            'last_user_reply_at' => now(),
            'meta' => [
                'source' => SupportTicket::SOURCE_HOMEBREW_AUTO_DIAGNOSTIC,
                'device_id' => (string)($auth['device_id'] ?? ''),
                'title' => $title,
                'title_id' => $titleId,
                'content_label' => $contentLabel,
                'content_type' => $contentType,
                'stage' => $stage,
                'retry_count' => $retryCount,
                'downloaded_bytes' => (int)($data['downloaded_bytes'] ?? 0),
                'expected_bytes' => (int)($data['expected_bytes'] ?? 0),
                'ip' => (string)$request->ip(),
                'user_agent' => (string)$request->userAgent(),
            ],
        ]);

        $ticket->addMessage($user, $body, false);

        return response()->json([
            'ok' => true,
            'ticket_id' => $ticket->id,
            'ticket_number' => (string)$ticket->ticket_number,
            'deduplicated' => false,
        ], 201);
    }
}
