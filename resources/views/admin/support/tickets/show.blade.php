@extends('layouts.admin')

@section('title', __('Admin / Ticket de Suporte'))
@section('page-title', __('Ticket de Suporte'))
@section('breadcrumb', __('Admin / Suporte & Trust / Ticket'))

@section('content')
    @php($ticketUserAdminUrl = $ticket->user ? route('admin.users.show', ['id' => $ticket->user->id, 'section' => 'account']) : null)
    <style>
        .ops-ticket-detail { display: grid; gap: 1.4rem; }
        .ops-ticket-panel { border: 1px solid #d9e2ec; border-radius: 26px; background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%); box-shadow: 0 18px 42px rgba(15, 23, 42, .06); }
        .ops-ticket-header { padding: 1.5rem; background: linear-gradient(135deg, #ffffff 0%, #f5faff 44%, #edf6ff 100%); }
        .ops-ticket-header-grid { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(280px, .95fr); gap: 1.2rem; }
        .ops-ticket-kicker { font-size: .78rem; text-transform: uppercase; letter-spacing: .14em; font-weight: 800; color: #0f5ea6; margin-bottom: .7rem; }
        .ops-ticket-title { font-size: clamp(1.65rem, 2.1vw, 2.15rem); line-height: 1.05; font-weight: 800; color: #102a43; margin-bottom: .45rem; }
        .ops-ticket-subtitle { color: #627d98; margin: 0; }
        .ops-ticket-hero-stats { display: grid; gap: .85rem; }
        .ops-ticket-stat { border: 1px solid #d9e2ec; border-radius: 20px; padding: .95rem 1rem; background: rgba(255,255,255,.9); }
        .ops-ticket-stat-label { font-size: .72rem; text-transform: uppercase; letter-spacing: .08em; font-weight: 800; color: #627d98; margin-bottom: .35rem; }
        .ops-ticket-stat-value { font-weight: 800; color: #102a43; }
        .ops-ticket-pills { display: flex; flex-wrap: wrap; gap: .55rem; }
        .ops-ticket-pill { display: inline-flex; align-items: center; border-radius: 999px; padding: .38rem .72rem; font-size: .76rem; font-weight: 800; }
        .ops-ticket-pill.is-status { background: #d9ecff; color: #0b5cab; }
        .ops-ticket-pill.is-neutral { background: #edf2f7; color: #334e68; }
        .ops-ticket-grid { display: grid; grid-template-columns: minmax(0, 1.45fr) minmax(320px, .92fr); gap: 1.25rem; }
        .ops-ticket-section-title { font-size: 1rem; font-weight: 800; color: #102a43; margin-bottom: .35rem; }
        .ops-ticket-section-copy { color: #627d98; font-size: .92rem; margin-bottom: 1rem; }
        .ops-ticket-thread { display: grid; gap: 1rem; }
        .ops-ticket-message { border: 1px solid #d9e2ec; border-radius: 22px; background: linear-gradient(180deg, #ffffff 0%, #fbfdff 100%); padding: 1rem 1.05rem; }
        .ops-ticket-message.is-admin { border-color: #bfd4e6; background: linear-gradient(180deg, #f8fbff 0%, #eef6ff 100%); }
        .ops-ticket-message-head { display: flex; justify-content: space-between; gap: 1rem; align-items: flex-start; margin-bottom: .75rem; }
        .ops-ticket-message-author { font-weight: 800; color: #102a43; }
        .ops-ticket-user-link { color: #0b5cab; text-decoration: none; font-weight: 800; }
        .ops-ticket-user-link:hover { text-decoration: underline; }
        .ops-ticket-message-role { color: #627d98; font-size: .82rem; }
        .ops-ticket-message-time { color: #829ab1; font-size: .84rem; white-space: nowrap; }
        .ops-ticket-message-body { white-space: pre-wrap; line-height: 1.72; color: #334e68; }
        .ticket-attachment-card { margin-top: .85rem; border: 1px solid #d9e2ec; border-radius: 16px; background: #fff; padding: .85rem; }
        .ticket-attachment-header { margin-bottom: .65rem; }
        .ticket-attachment-title { font-size: .73rem; letter-spacing: .08em; text-transform: uppercase; font-weight: 800; color: #627d98; }
        .ticket-attachment-meta { color: #334e68; font-size: .88rem; font-weight: 700; word-break: break-word; }
        .ticket-attachment-preview-link { display: block; text-decoration: none; }
        .ticket-attachment-image { width: 100%; max-height: 280px; object-fit: contain; border: 1px solid #d9e2ec; border-radius: 12px; background: #f8fbff; }
        .ticket-attachment-pdf-wrap { border: 1px solid #d9e2ec; border-radius: 12px; overflow: hidden; background: #f8fbff; }
        .ticket-attachment-pdf { width: 100%; min-height: 300px; border: 0; display: block; background: #fff; }
        .ticket-attachment-actions { display: flex; flex-wrap: wrap; gap: .55rem; margin-top: .7rem; }
        .ops-ticket-upload-note { font-size: .83rem; color: #627d98; margin-top: .4rem; }
        .ops-ticket-upload-preview { margin-top: .7rem; display: none; }
        .ops-ticket-upload-preview.is-visible { display: block; }
        .ops-ticket-side-grid { display: grid; gap: 1rem; }
        .ops-ticket-note { border: 1px dashed #bfd4e6; border-radius: 18px; padding: .95rem 1rem; background: #f8fbff; color: #486581; font-size: .9rem; margin-bottom: 1rem; }
        .ops-ticket-meta-grid { display: grid; gap: .75rem; }
        .ops-ticket-meta-card { border: 1px solid #d9e2ec; border-radius: 18px; padding: .9rem 1rem; background: #fff; }
        .ops-ticket-meta-key { font-size: .72rem; text-transform: uppercase; letter-spacing: .08em; font-weight: 800; color: #627d98; margin-bottom: .25rem; }
        .ops-ticket-meta-value { font-weight: 700; color: #102a43; word-break: break-word; }
        .ops-ticket-list { display: grid; gap: .75rem; }
        .ops-ticket-list-card { border: 1px solid #d9e2ec; border-radius: 18px; padding: .95rem 1rem; background: #fff; }
        .ops-ticket-list-title { font-weight: 800; color: #102a43; margin-bottom: .25rem; }
        .ops-ticket-list-copy { color: #627d98; font-size: .88rem; margin-bottom: .35rem; }
        .ops-ticket-inline-list { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .45rem; }
        .ops-ticket-inline-code { display: inline-flex; align-items: center; border-radius: 999px; background: #edf2f7; color: #334e68; padding: .22rem .55rem; font-size: .78rem; font-weight: 700; }
        .ops-ticket-context-toggle { display: flex; align-items: center; justify-content: space-between; gap: .85rem; }
        .ops-ticket-context-toggle-copy { color: #627d98; font-size: .9rem; margin: 0; }
        .ops-ticket-context-hidden { display: none !important; }
        @media (max-width: 991.98px) {
            .ops-ticket-header-grid, .ops-ticket-grid { grid-template-columns: 1fr; }
        }
        body[data-theme="dark"] .ops-ticket-panel,
        body[data-theme="dark"] .ops-ticket-message,
        body[data-theme="dark"] .ops-ticket-meta-card,
        body[data-theme="dark"] .ops-ticket-list-card {
            border-color: var(--nps-theme-border);
            background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-soft) 100%);
            box-shadow: var(--nps-theme-shadow);
        }
        body[data-theme="dark"] .ops-ticket-header,
        body[data-theme="dark"] .ops-ticket-stat,
        body[data-theme="dark"] .ops-ticket-message.is-admin {
            border-color: var(--nps-theme-border);
            background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-strong) 100%);
        }
        body[data-theme="dark"] .ops-ticket-kicker,
        body[data-theme="dark"] .ops-ticket-stat-label,
        body[data-theme="dark"] .ops-ticket-meta-key {
            color: #7ec0ff;
        }
        body[data-theme="dark"] .ops-ticket-title,
        body[data-theme="dark"] .ops-ticket-stat-value,
        body[data-theme="dark"] .ops-ticket-section-title,
        body[data-theme="dark"] .ops-ticket-message-author,
        body[data-theme="dark"] .ops-ticket-meta-value,
        body[data-theme="dark"] .ops-ticket-list-title,
        body[data-theme="dark"] .ops-ticket-user-link {
            color: var(--nps-theme-text);
        }
        body[data-theme="dark"] .ops-ticket-subtitle,
        body[data-theme="dark"] .ops-ticket-section-copy,
        body[data-theme="dark"] .ops-ticket-message-role,
        body[data-theme="dark"] .ops-ticket-message-time,
        body[data-theme="dark"] .ops-ticket-message-body,
        body[data-theme="dark"] .ops-ticket-list-copy,
        body[data-theme="dark"] .ops-ticket-context-toggle-copy {
            color: var(--nps-theme-text-soft);
        }
        body[data-theme="dark"] .ops-ticket-pill.is-status {
            background: rgba(52, 142, 255, 0.2);
            color: #9fd0ff;
        }
        body[data-theme="dark"] .ops-ticket-pill.is-neutral,
        body[data-theme="dark"] .ops-ticket-inline-code {
            background: rgba(142, 160, 186, 0.2);
            color: var(--nps-theme-text-soft);
        }
        body[data-theme="dark"] .ops-ticket-note {
            border-color: var(--nps-theme-border);
            background: rgba(34, 50, 71, 0.45);
            color: var(--nps-theme-text-soft);
        }
        body[data-theme="dark"] .ticket-attachment-card {
            border-color: var(--nps-theme-border);
            background: var(--nps-theme-surface-soft);
        }
        body[data-theme="dark"] .ticket-attachment-title {
            color: #7ec0ff;
        }
        body[data-theme="dark"] .ticket-attachment-meta {
            color: var(--nps-theme-text);
        }
        body[data-theme="dark"] .ticket-attachment-image,
        body[data-theme="dark"] .ticket-attachment-pdf-wrap {
            border-color: var(--nps-theme-border);
            background: rgba(34, 50, 71, 0.45);
        }
        body[data-theme="dark"] .ops-ticket-upload-note {
            color: var(--nps-theme-text-soft);
        }
    </style>

    <div class="ops-ticket-detail">
        <section class="ops-ticket-panel ops-ticket-header">
            <div class="ops-ticket-header-grid">
                <div>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <a href="{{ route('admin.support.tickets.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('Voltar para tickets') }}</a>
                    </div>
                    <div class="ops-ticket-kicker">Support Ops / Ticket Workspace</div>
                    <h1 class="ops-ticket-title">{{ $ticket->subject }}</h1>
                    <p class="ops-ticket-subtitle">
                        {{ $ticket->ticket_number }} •
                        @if($ticketUserAdminUrl)
                            <a href="{{ $ticketUserAdminUrl }}" class="ops-ticket-user-link d-none d-md-inline" target="_blank" rel="noopener">{{ $ticket->user->name ?? '-' }}</a>
                            <a href="{{ $ticketUserAdminUrl }}" class="ops-ticket-user-link d-inline d-md-none">{{ $ticket->user->name ?? '-' }}</a>
                        @else
                            {{ $ticket->user->name ?? '-' }}
                        @endif
                        • {{ $ticket->user->email ?? '-' }}
                    </p>
                </div>
                <div class="ops-ticket-hero-stats">
                    <div class="ops-ticket-stat">
                        <div class="ops-ticket-stat-label">{{ __('Estado atual') }}</div>
                        <div class="ops-ticket-pills">
                            <span class="ops-ticket-pill is-status">{{ $ticket->statusLabel() }}</span>
                            <span class="ops-ticket-pill is-neutral">{{ $ticket->priorityLabel() }}</span>
                        </div>
                    </div>
                    <div class="ops-ticket-stat">
                        <div class="ops-ticket-stat-label">{{ __('Última movimentação') }}</div>
                        <div class="ops-ticket-stat-value">{{ optional($ticket->last_message_at)->format('d/m/Y H:i') ?: '-' }}</div>
                    </div>
                    <div class="ops-ticket-stat">
                        <div class="ops-ticket-stat-label">{{ __('Responsável atual') }}</div>
                        <div class="ops-ticket-stat-value">{{ $ticket->assignedAdmin->name ?? __('Não atribuído') }}</div>
                    </div>
                </div>
            </div>
        </section>

        <section class="ops-ticket-panel">
            <div class="card-body p-4">
                <div class="ops-ticket-context-toggle">
                    <div>
                        <h2 class="ops-ticket-section-title mb-1">{{ __('Exibir contexto avançado') }}</h2>
                        <p class="ops-ticket-context-toggle-copy">{{ __('Ative apenas para revisar dados avançados do fluxo “Perdi meus dados” (snapshot técnico, metadados e vínculo de doação).') }}</p>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="ops-ticket-toggle-missing-data">
                        <label class="form-check-label small fw-semibold ms-1" for="ops-ticket-toggle-missing-data">{{ __('Mostrar contexto') }}</label>
                    </div>
                </div>
            </div>
        </section>

        <div class="ops-ticket-grid">
            <section class="ops-ticket-panel">
                <div class="card-body p-4">
                    <h2 class="ops-ticket-section-title">{{ __('Timeline operacional') }}</h2>
                    <div class="ops-ticket-section-copy">{{ __('Histórico completo do caso, com separação visual entre mensagens do usuário e respostas da equipe de suporte.') }}</div>

                    <div class="ops-ticket-thread">
                        @foreach($ticket->messages as $message)
                            @php($messageUserAdminUrl = (!$message->is_admin && $message->user) ? route('admin.users.show', ['id' => $message->user->id, 'section' => 'account']) : null)
                            <article class="ops-ticket-message {{ $message->is_admin ? 'is-admin' : '' }}">
                                <div class="ops-ticket-message-head">
                                    <div>
                                        <div class="ops-ticket-message-author">
                                            @if($message->is_admin)
                                                {{ __('Suporte') }}
                                            @elseif($messageUserAdminUrl)
                                                <a href="{{ $messageUserAdminUrl }}" class="ops-ticket-user-link d-none d-md-inline" target="_blank" rel="noopener">{{ $message->user->name ?? __('Usuário') }}</a>
                                                <a href="{{ $messageUserAdminUrl }}" class="ops-ticket-user-link d-inline d-md-none">{{ $message->user->name ?? __('Usuário') }}</a>
                                            @else
                                                {{ $message->user->name ?? __('Usuário') }}
                                            @endif
                                        </div>
                                        <div class="ops-ticket-message-role">{{ $message->is_admin ? __('Resposta operacional') : __('Mensagem do solicitante') }}</div>
                                    </div>
                                    <div class="ops-ticket-message-time">{{ $message->created_at->format('d/m/Y H:i') }}</div>
                                </div>
                                <div class="ops-ticket-message-body">{{ $message->body }}</div>
                                @if($message->hasAttachment())
                                    @php($messageAttachment = $message->attachmentData())
                                    @php($messageAttachment['url'] = $message->attachmentUrl())
                                    @include('support.tickets.partials.attachment-card', [
                                        'attachment' => $messageAttachment,
                                        'label' => __('Anexo da mensagem'),
                                    ])
                                @endif
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>

            <aside class="ops-ticket-side-grid">
                <section class="ops-ticket-panel" data-missing-data-context>
                    <div class="card-body p-4">
                        <h2 class="ops-ticket-section-title">{{ __('Atualizar metadados') }}</h2>
                        <div class="ops-ticket-section-copy">{{ __('Ajuste status, prioridade e categoria para refletir corretamente a fila e o contexto do atendimento.') }}</div>

                        @php($snapshot = (array) data_get($ticket->meta, 'snapshot', []))
                        @php($attachment = (array) data_get($ticket->meta, 'attachment', []))
                        @php($signals = (array) ($insights['signals'] ?? []))
                        @php($confirmedDonation = $insights['confirmed_donation'] ?? null)
                        @php($resolvedUser = $insights['resolved_user'] ?? null)
                        @if(!empty($insights['requires_manual_confirmation']))
                            <div class="ops-ticket-note">
                                {{ __('Nenhum vínculo é corrigido automaticamente. Primeiro confirme manualmente a doação pelo comprovante ou ID de transação; só então a tela usa esse registro para sugerir o usuário relacionado.') }}
                            </div>
                        @endif

                        <div class="ops-ticket-list-card mb-4">
                            <div class="ops-ticket-meta-key">{{ __('Confirmar doação manualmente') }}</div>
                            <div class="ops-ticket-list-copy">
                                {{ __('Informe o ID da transação, `payer_id` ou ID interno da doação depois de validar o comprovante enviado pelo usuário.') }}
                            </div>
                            <form method="POST" action="{{ route('admin.support.tickets.confirm-donation', $ticket) }}" class="d-grid gap-3">
                                @csrf
                                <div>
                                    <label class="form-label small fw-bold text-uppercase">{{ __('ID da doação / transação') }}</label>
                                    <input
                                        type="text"
                                        name="identifier"
                                        class="form-control"
                                        maxlength="120"
                                        value="{{ old('identifier', (string) data_get($confirmedDonation, 'identifier', '')) }}"
                                        placeholder="{{ __('Ex.: 148683872264') }}"
                                        required
                                    >
                                </div>
                                <button type="submit" class="btn btn-outline-primary">{{ __('Vincular doação confirmada') }}</button>
                            </form>
                        </div>

                        @if($confirmedDonation)
                            @php($donation = $confirmedDonation['donation'] ?? null)
                            <div class="ops-ticket-meta-grid mb-4">
                                @if($donation)
                                    <div class="ops-ticket-meta-card">
                                        <div class="ops-ticket-meta-key">{{ __('Doação confirmada manualmente') }}</div>
                                        <div class="ops-ticket-meta-value">
                                            #{{ $donation->id }} · R$ {{ number_format((float) $donation->amount, 2, ',', '.') }} · {{ $donation->transaction_id ?: '-' }}
                                        </div>
                                        <div class="ops-ticket-inline-list">
                                            <span class="ops-ticket-inline-code">status {{ strtoupper((string) ($donation->status ?? '-')) }}</span>
                                            @if($donation->payer_email)
                                                <span class="ops-ticket-inline-code">{{ $donation->payer_email }}</span>
                                            @endif
                                            @if($confirmedDonation['confirmed_at'] ?? null)
                                                <span class="ops-ticket-inline-code">confirmada em {{ \Carbon\Carbon::parse($confirmedDonation['confirmed_at'])->format('d/m/Y H:i') }}</span>
                                            @endif
                                        </div>
                                    </div>
                                @endif

                                @if($resolvedUser)
                                    <div class="ops-ticket-meta-card">
                                        <div class="ops-ticket-meta-key">{{ __('Usuário sugerido a partir da doação confirmada') }}</div>
                                        <div class="ops-ticket-meta-value">
                                            #{{ $resolvedUser->id }} · {{ $resolvedUser->email ?? '-' }} · {{ $resolvedUser->username ?? '-' }}
                                            <a href="{{ route('admin.users.show', ['id' => $resolvedUser->id, 'section' => 'account']) }}" class="btn btn-sm btn-outline-primary ms-2">{{ __('Abrir usuário') }}</a>
                                        </div>
                                        @if(!empty($confirmedDonation['resolved_source']))
                                            <div class="ops-ticket-inline-list">
                                                <span class="ops-ticket-inline-code">{{ $confirmedDonation['resolved_source'] }}</span>
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    <div class="ops-ticket-meta-card">
                                        <div class="ops-ticket-meta-key">{{ __('Usuário sugerido a partir da doação confirmada') }}</div>
                                        <div class="ops-ticket-meta-value">{{ __('A doação confirmada não possui `user_id` utilizável.') }}</div>
                                    </div>
                                @endif

                                @if(!empty($confirmedDonation['reference_hints']))
                                    <div class="ops-ticket-list-card">
                                        <div class="ops-ticket-meta-key">{{ __('External references enviados pelo cliente') }}</div>
                                        <div class="ops-ticket-list">
                                            @foreach($confirmedDonation['reference_hints'] as $reference)
                                                <div>
                                                    <div class="ops-ticket-list-title">{{ $reference['reference'] }}</div>
                                                    <div class="ops-ticket-list-copy">
                                                        user_id {{ $reference['user_id'] ?: '-' }} · tipo {{ $reference['type'] ?: '-' }} · valor base R$ {{ number_format((float) ($reference['base_amount'] ?? 0), 2, ',', '.') }}
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </div>
                        @endif

                        @if(!empty($signals))
                            <div class="ops-ticket-meta-card mb-4">
                                <div class="ops-ticket-meta-key">{{ __('Sinais brutos extraídos do ticket') }}</div>
                                <div class="ops-ticket-inline-list">
                                    @foreach((array) ($signals['explicit_user_ids'] ?? []) as $value)
                                        <span class="ops-ticket-inline-code">user {{ $value }}</span>
                                    @endforeach
                                    @foreach((array) ($signals['emails'] ?? []) as $value)
                                        <span class="ops-ticket-inline-code">{{ $value }}</span>
                                    @endforeach
                                    @foreach((array) ($signals['device_ids'] ?? []) as $value)
                                        <span class="ops-ticket-inline-code">device {{ $value }}</span>
                                    @endforeach
                                    @foreach((array) ($signals['serials'] ?? []) as $value)
                                        <span class="ops-ticket-inline-code">serial {{ $value }}</span>
                                    @endforeach
                                    @foreach((array) ($signals['transaction_ids'] ?? []) as $value)
                                        <span class="ops-ticket-inline-code">tx {{ $value }}</span>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if(!empty($snapshot))
                            <div class="ops-ticket-note">
                                {{ __('Snapshot técnico automático da conta no momento da abertura.') }}
                            </div>
                            <div class="ops-ticket-meta-grid mb-4">
                                <div class="ops-ticket-meta-card">
                                    <div class="ops-ticket-meta-key">{{ __('Conta') }}</div>
                                    <div class="ops-ticket-meta-value">#{{ $snapshot['user_id'] ?? '-' }} · {{ $snapshot['email'] ?? '-' }} · {{ $snapshot['username'] ?? '-' }}</div>
                                </div>
                                <div class="ops-ticket-meta-card">
                                    <div class="ops-ticket-meta-key">{{ __('Acesso') }}</div>
                                    <div class="ops-ticket-meta-value">{{ $snapshot['effective_access'] ?? ($snapshot['type'] ?? '-') }}</div>
                                </div>
                                <div class="ops-ticket-meta-card">
                                    <div class="ops-ticket-meta-key">{{ __('Inventário') }}</div>
                                    <div class="ops-ticket-meta-value">Jogos {{ $snapshot['games_count'] ?? 0 }} · Saves {{ $snapshot['saves_count'] ?? 0 }} · Consoles {{ $snapshot['consoles_count'] ?? 0 }} · Shares {{ $snapshot['shares_count'] ?? 0 }} · Tinfoil {{ $snapshot['tinfoil_users_count'] ?? 0 }}</div>
                                </div>
                                <div class="ops-ticket-meta-card">
                                    <div class="ops-ticket-meta-key">{{ __('Apoio 12m') }}</div>
                                    <div class="ops-ticket-meta-value">R$ {{ number_format((float) ($snapshot['support_total_12m'] ?? 0), 2, ',', '.') }}</div>
                                </div>
                                @if(!empty($snapshot['primary_console']))
                                    <div class="ops-ticket-meta-card">
                                        <div class="ops-ticket-meta-key">{{ __('Console principal') }}</div>
                                        <div class="ops-ticket-meta-value">{{ $snapshot['primary_console']['device_id'] ?? '-' }} · {{ $snapshot['primary_console']['serial'] ?? '-' }} · {{ $snapshot['primary_console']['console_name'] ?? '-' }} · {{ $snapshot['primary_console']['status'] ?? '-' }}</div>
                                    </div>
                                @endif
                            </div>
                        @endif

                        @if(!empty($attachment['url']))
                            @include('support.tickets.partials.attachment-card', [
                                'attachment' => $attachment,
                                'label' => __('Anexo enviado na abertura'),
                            ])
                        @endif

                        <form method="POST" action="{{ route('admin.support.tickets.update', $ticket) }}" class="d-grid gap-3">
                            @csrf
                            @method('PATCH')
                            <div>
                                <label class="form-label small fw-bold text-uppercase">{{ __('Status') }}</label>
                                <select name="status" class="form-select">
                                    @foreach($statuses as $value => $label)
                                        <option value="{{ $value }}" @selected($ticket->status === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold text-uppercase">{{ __('Prioridade') }}</label>
                                <select name="priority" class="form-select">
                                    @foreach($priorities as $value => $label)
                                        <option value="{{ $value }}" @selected($ticket->priority === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold text-uppercase">{{ __('Categoria') }}</label>
                                <select name="category" class="form-select">
                                    @foreach($categories as $value => $label)
                                        <option value="{{ $value }}" @selected($ticket->category === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="btn btn-outline-primary">{{ __('Salvar metadados') }}</button>
                        </form>

                        <div class="ops-ticket-note mt-4">
                            {{ __('Se este ticket for duplicado ou não precisar mais aparecer na fila, arquive-o por soft delete. As mensagens e o histórico continuam preservados no banco.') }}
                        </div>
                        <form method="POST" action="{{ route('admin.support.tickets.destroy', $ticket) }}" id="ops-ticket-archive-form">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline-danger w-100">{{ __('Arquivar ticket') }}</button>
                        </form>
                    </div>
                </section>

                <section class="ops-ticket-panel">
                    <div class="card-body p-4">
                        <h2 class="ops-ticket-section-title">{{ __('Responder ao usuário') }}</h2>
                        <div class="ops-ticket-section-copy">{{ __('Registre a próxima ação, peça contexto adicional ou comunique a resolução. O usuário será avisado por e-mail.') }}</div>

                        <div class="ops-ticket-note">
                            {{ __('Após a resposta do suporte, o ticket pode ser movido para “Aguardando usuário”, “Resolvido” ou “Fechado”, conforme o desfecho operacional.') }}
                        </div>

                        <form method="POST" action="{{ route('admin.support.tickets.reply', $ticket) }}" class="d-grid gap-3" enctype="multipart/form-data">
                            @csrf
                            <div>
                                <label class="form-label small fw-bold text-uppercase">{{ __('Novo status após resposta') }}</label>
                                <select name="status" class="form-select">
                                    @foreach($statuses as $value => $label)
                                        <option value="{{ $value }}" @selected($value === 'pending_user')>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label small fw-bold text-uppercase">{{ __('Mensagem') }}</label>
                                <textarea name="message" rows="8" class="form-control" maxlength="5000" required>{{ old('message') }}</textarea>
                            </div>
                            <div>
                                <label class="form-label small fw-bold text-uppercase">{{ __('Anexo opcional') }}</label>
                                <input
                                    type="file"
                                    name="attachment"
                                    class="form-control"
                                    accept=".jpg,.jpeg,.png,.pdf,.webp,.txt,.log,.zip,.json"
                                    data-attachment-input
                                >
                                <div class="ops-ticket-upload-note">{{ __('Permitido: imagem, PDF, TXT/LOG, ZIP ou JSON (max 10 MB).') }}</div>
                                <div class="ops-ticket-upload-preview" data-attachment-preview></div>
                            </div>
                            <button type="submit" class="btn btn-primary">{{ __('Enviar resposta') }}</button>
                        </form>
                    </div>
                </section>
            </aside>
        </div>
    </div>

    <script>
        (function () {
            const archiveForm = document.getElementById('ops-ticket-archive-form');
            const contextToggle = document.getElementById('ops-ticket-toggle-missing-data');
            const advancedContextBlocks = Array.from(document.querySelectorAll('[data-missing-data-context]'));

            if (contextToggle && advancedContextBlocks.length > 0) {
                const syncContext = function () {
                    const shouldShow = !!contextToggle.checked;
                    advancedContextBlocks.forEach(function (block) {
                        block.classList.toggle('ops-ticket-context-hidden', !shouldShow);
                    });
                };

                contextToggle.addEventListener('change', syncContext);
                syncContext();
            }

            if (!archiveForm) {
                return;
            }

            archiveForm.addEventListener('submit', function (event) {
                event.preventDefault();

                if (!window.Swal || typeof window.Swal.fire !== 'function') {
                    return;
                }

                window.Swal.fire({
                    title: 'Arquivar este ticket?',
                    text: 'Ele sairá da fila, mas continuará salvo no banco.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    confirmButtonText: 'Sim, arquivar',
                    cancelButtonText: 'Cancelar',
                }).then(function (result) {
                    if (result.isConfirmed) {
                        archiveForm.submit();
                    }
                });
            });

            const formatSize = function (size) {
                const bytes = Number(size || 0);
                if (!bytes || bytes <= 0) return '-';
                if (bytes >= 1024 * 1024) return (bytes / (1024 * 1024)).toFixed(2).replace('.', ',') + ' MB';
                if (bytes >= 1024) return (bytes / 1024).toFixed(1).replace('.', ',') + ' KB';
                return bytes + ' B';
            };

            document.querySelectorAll('[data-attachment-input]').forEach(function (input) {
                const preview = input.parentElement ? input.parentElement.querySelector('[data-attachment-preview]') : null;
                if (!preview) return;

                input.addEventListener('change', function () {
                    const file = input.files && input.files[0] ? input.files[0] : null;
                    if (!file) {
                        preview.innerHTML = '';
                        preview.classList.remove('is-visible');
                        return;
                    }

                    const isImage = file.type && file.type.indexOf('image/') === 0;
                    const isPdf = file.type === 'application/pdf';
                    const objectUrl = URL.createObjectURL(file);

                    let content = '<div class="ticket-attachment-card">';
                    content += '<div class="ticket-attachment-header">';
                    content += '<div class="ticket-attachment-title">Pré-visualização local</div>';
                    content += '<div class="ticket-attachment-meta">' + (file.name || 'arquivo') + ' • ' + formatSize(file.size) + '</div>';
                    content += '</div>';

                    if (isImage) {
                        content += '<img src="' + objectUrl + '" alt="' + (file.name || 'arquivo') + '" class="ticket-attachment-image">';
                    } else if (isPdf) {
                        content += '<div class="ticket-attachment-pdf-wrap"><iframe src="' + objectUrl + '#toolbar=0" class="ticket-attachment-pdf"></iframe></div>';
                    }

                    content += '</div>';
                    preview.innerHTML = content;
                    preview.classList.add('is-visible');
                });
            });
        })();
    </script>
@endsection
