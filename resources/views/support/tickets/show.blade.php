@extends('layouts.admin')

@section('title', 'Registro')
@section('page-title', 'Registro')
@section('breadcrumb', 'Registros / Item')

@section('content')
    <style>
        .ticket-workspace { display: grid; gap: 1.4rem; }
        .ticket-surface { border: 1px solid #d9e2ec; border-radius: 26px; background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%); box-shadow: 0 18px 42px rgba(15, 23, 42, .06); }
        .ticket-header { padding: 1.45rem; background: linear-gradient(135deg, #ffffff 0%, #f5faff 48%, #edf6ff 100%); }
        .ticket-header-grid { display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(280px, .9fr); gap: 1.2rem; }
        .ticket-kicker { font-size: .78rem; text-transform: uppercase; letter-spacing: .12em; font-weight: 800; color: #0f5ea6; margin-bottom: .7rem; }
        .ticket-title { font-size: clamp(1.55rem, 2vw, 2.05rem); font-weight: 800; line-height: 1.06; color: #102a43; margin-bottom: .45rem; }
        .ticket-subtitle { color: #627d98; margin: 0; }
        .ticket-side-stats { display: grid; gap: .85rem; }
        .ticket-stat { border: 1px solid #d9e2ec; border-radius: 20px; padding: .95rem 1rem; background: rgba(255,255,255,.9); }
        .ticket-stat-label { font-size: .72rem; text-transform: uppercase; font-weight: 800; letter-spacing: .08em; color: #627d98; margin-bottom: .35rem; }
        .ticket-stat-value { font-weight: 800; color: #102a43; }
        .ticket-grid { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(300px, .88fr); gap: 1.25rem; }
        .ticket-section-title { font-size: 1rem; font-weight: 800; color: #102a43; margin-bottom: .35rem; }
        .ticket-section-copy { color: #627d98; font-size: .92rem; margin-bottom: 1rem; }
        .ticket-thread { display: grid; gap: 1rem; }
        .ticket-message { border: 1px solid #d9e2ec; border-radius: 22px; background: linear-gradient(180deg, #ffffff 0%, #fbfdff 100%); padding: 1rem 1.05rem; }
        .ticket-message.is-admin { border-color: #bfd4e6; background: linear-gradient(180deg, #f8fbff 0%, #eef6ff 100%); }
        .ticket-message-head { display: flex; justify-content: space-between; gap: 1rem; align-items: flex-start; margin-bottom: .75rem; }
        .ticket-message-author { font-weight: 800; color: #102a43; }
        .ticket-message-role { color: #627d98; font-size: .82rem; }
        .ticket-message-time { color: #829ab1; font-size: .84rem; white-space: nowrap; }
        .ticket-message-body { white-space: pre-wrap; color: #334e68; line-height: 1.72; }
        .ticket-attachment-card { margin-top: .85rem; border: 1px solid #d9e2ec; border-radius: 16px; background: #fff; padding: .85rem; }
        .ticket-attachment-header { margin-bottom: .65rem; }
        .ticket-attachment-title { font-size: .73rem; letter-spacing: .08em; text-transform: uppercase; font-weight: 800; color: #627d98; }
        .ticket-attachment-meta { color: #334e68; font-size: .88rem; font-weight: 700; word-break: break-word; }
        .ticket-attachment-preview-link { display: block; text-decoration: none; }
        .ticket-attachment-image { width: 100%; max-height: 280px; object-fit: contain; border: 1px solid #d9e2ec; border-radius: 12px; background: #f8fbff; }
        .ticket-attachment-pdf-wrap { border: 1px solid #d9e2ec; border-radius: 12px; overflow: hidden; background: #f8fbff; }
        .ticket-attachment-pdf { width: 100%; min-height: 300px; border: 0; display: block; background: #fff; }
        .ticket-attachment-actions { display: flex; flex-wrap: wrap; gap: .55rem; margin-top: .7rem; }
        .ticket-pills { display: flex; flex-wrap: wrap; gap: .55rem; }
        .ticket-pill { display: inline-flex; align-items: center; border-radius: 999px; padding: .38rem .72rem; font-size: .76rem; font-weight: 800; }
        .ticket-pill.is-status { background: #d9ecff; color: #0b5cab; }
        .ticket-pill.is-neutral { background: #edf2f7; color: #334e68; }
        .ticket-panel-note { border: 1px dashed #bfd4e6; border-radius: 18px; padding: .95rem 1rem; background: #f8fbff; color: #486581; font-size: .9rem; margin-bottom: 1rem; }
        .ticket-upload-note { font-size: .83rem; color: #627d98; margin-top: .4rem; }
        .ticket-upload-preview { margin-top: .7rem; display: none; }
        .ticket-upload-preview.is-visible { display: block; }
        .ticket-meta-grid { display: grid; gap: .75rem; }
        .ticket-meta-card { border: 1px solid #d9e2ec; border-radius: 18px; padding: .9rem 1rem; background: #fff; }
        .ticket-meta-key { font-size: .72rem; text-transform: uppercase; font-weight: 800; letter-spacing: .08em; color: #627d98; margin-bottom: .25rem; }
        .ticket-meta-value { color: #102a43; font-weight: 700; word-break: break-word; }
        @media (max-width: 991.98px) {
            .ticket-header-grid, .ticket-grid { grid-template-columns: 1fr; }
        }
        body[data-theme="dark"] .ticket-surface,
        body[data-theme="dark"] .ticket-message,
        body[data-theme="dark"] .ticket-meta-card {
            border-color: var(--nps-theme-border);
            background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-soft) 100%);
            box-shadow: var(--nps-theme-shadow);
        }
        body[data-theme="dark"] .ticket-header,
        body[data-theme="dark"] .ticket-stat,
        body[data-theme="dark"] .ticket-message.is-admin {
            border-color: var(--nps-theme-border);
            background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-strong) 100%);
        }
        body[data-theme="dark"] .ticket-kicker,
        body[data-theme="dark"] .ticket-stat-label,
        body[data-theme="dark"] .ticket-meta-key {
            color: #7ec0ff;
        }
        body[data-theme="dark"] .ticket-title,
        body[data-theme="dark"] .ticket-stat-value,
        body[data-theme="dark"] .ticket-section-title,
        body[data-theme="dark"] .ticket-message-author,
        body[data-theme="dark"] .ticket-meta-value {
            color: var(--nps-theme-text);
        }
        body[data-theme="dark"] .ticket-subtitle,
        body[data-theme="dark"] .ticket-section-copy,
        body[data-theme="dark"] .ticket-message-role,
        body[data-theme="dark"] .ticket-message-time,
        body[data-theme="dark"] .ticket-message-body {
            color: var(--nps-theme-text-soft);
        }
        body[data-theme="dark"] .ticket-pill.is-status {
            background: rgba(52, 142, 255, 0.2);
            color: #9fd0ff;
        }
        body[data-theme="dark"] .ticket-pill.is-neutral {
            background: rgba(142, 160, 186, 0.2);
            color: var(--nps-theme-text-soft);
        }
        body[data-theme="dark"] .ticket-panel-note {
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
        body[data-theme="dark"] .ticket-upload-note {
            color: var(--nps-theme-text-soft);
        }
    </style>

    <div class="ticket-workspace">
        <section class="ticket-surface ticket-header">
            <div class="ticket-header-grid">
                <div>
                    <a href="{{ route('support.tickets.index') }}" class="btn btn-outline-secondary btn-sm mb-3">{{ __('Voltar para registros') }}</a>
                    <div class="ticket-kicker">Registro & Histórico</div>
                    <h1 class="ticket-title">{{ $ticket->subject }}</h1>
                    <p class="ticket-subtitle">{{ $ticket->ticket_number }} • {{ $ticket->categoryLabel() }}</p>
                </div>
                <div class="ticket-side-stats">
                    <div class="ticket-stat">
                        <div class="ticket-stat-label">{{ __('Status atual') }}</div>
                        <div class="ticket-pills">
                            <span class="ticket-pill is-status">{{ $ticket->statusLabel() }}</span>
                            <span class="ticket-pill is-neutral">{{ $ticket->priorityLabel() }}</span>
                        </div>
                    </div>
                    <div class="ticket-stat">
                        <div class="ticket-stat-label">{{ __('Última movimentação') }}</div>
                        <div class="ticket-stat-value">{{ optional($ticket->last_message_at)->format('d/m/Y H:i') ?: '-' }}</div>
                    </div>
                </div>
            </div>
        </section>

        <div class="ticket-grid">
            <section class="ticket-surface">
                <div class="card-body p-4">
                    <h2 class="ticket-section-title">{{ __('Timeline do registro') }}</h2>
                    <div class="ticket-section-copy">{{ __('Aqui fica todo o histórico do registro. No momento não há suporte ativo; esta área serve para preservar contexto e observações em ordem cronológica.') }}</div>

                    <div class="ticket-thread">
                        @foreach($ticket->messages as $message)
                            <article class="ticket-message {{ $message->is_admin ? 'is-admin' : '' }}">
                                <div class="ticket-message-head">
                                    <div>
                                        <div class="ticket-message-author">{{ $message->is_admin ? 'Equipe NPShop' : ($message->user->name ?? 'Usuário') }}</div>
                                        <div class="ticket-message-role">{{ $message->is_admin ? 'Resposta registrada' : 'Mensagem do solicitante' }}</div>
                                    </div>
                                    <div class="ticket-message-time">{{ $message->created_at->format('d/m/Y H:i') }}</div>
                                </div>
                                <div class="ticket-message-body">{{ $message->body }}</div>
                                @if($message->hasAttachment())
                                    @php($messageAttachment = $message->attachmentData())
                                    @php($messageAttachment['url'] = $message->attachmentUrl())
                                    @include('support.tickets.partials.attachment-card', [
                                        'attachment' => $messageAttachment,
                                        'label' => 'Anexo da mensagem',
                                    ])
                                @endif
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>

            <section class="ticket-surface">
                <div class="card-body p-4">
                    <h2 class="ticket-section-title">{{ __('Adicionar informação') }}</h2>
                    <div class="ticket-section-copy">{{ __('Use este campo para complementar logs, contexto do device, passos para reproduzir ou registrar uma atualização. Este fluxo é apenas informativo no momento.') }}</div>

                    @php($snapshot = (array) data_get($ticket->meta, 'snapshot', []))
                    @php($attachment = (array) data_get($ticket->meta, 'attachment', []))
                    @if(!empty($snapshot))
                        <div class="ticket-panel-note">
                            {{ __('Foi registrado um snapshot técnico automático da sua conta no momento da abertura deste item.') }}
                        </div>
                        <div class="ticket-meta-grid mb-4">
                            <div class="ticket-meta-card">
                                <div class="ticket-meta-key">{{ __('Conta') }}</div>
                                <div class="ticket-meta-value">#{{ $snapshot['user_id'] ?? '-' }} · {{ $snapshot['email'] ?? '-' }} · {{ $snapshot['username'] ?? '-' }}</div>
                            </div>
                            <div class="ticket-meta-card">
                                <div class="ticket-meta-key">{{ __('Acesso') }}</div>
                                <div class="ticket-meta-value">{{ $snapshot['effective_access'] ?? ($snapshot['type'] ?? '-') }}</div>
                            </div>
                            <div class="ticket-meta-card">
                                <div class="ticket-meta-key">{{ __('Inventário') }}</div>
                                <div class="ticket-meta-value">Jogos {{ $snapshot['games_count'] ?? 0 }} · Saves {{ $snapshot['saves_count'] ?? 0 }} · Consoles {{ $snapshot['consoles_count'] ?? 0 }} · Shares {{ $snapshot['shares_count'] ?? 0 }}</div>
                            </div>
                            @if(!empty($snapshot['primary_console']))
                                <div class="ticket-meta-card">
                                    <div class="ticket-meta-key">{{ __('Console principal') }}</div>
                                    <div class="ticket-meta-value">{{ $snapshot['primary_console']['device_id'] ?? '-' }} · {{ $snapshot['primary_console']['serial'] ?? '-' }} · {{ $snapshot['primary_console']['status'] ?? '-' }}</div>
                                </div>
                            @endif
                        </div>
                    @endif

                    @if(!empty($attachment['url']))
                        @include('support.tickets.partials.attachment-card', [
                            'attachment' => $attachment,
                            'label' => 'Anexo enviado na abertura',
                        ])
                    @endif

                    <div class="ticket-panel-note">
                        {{ __('Se o cenário mudou, descreva a nova situação. Se quiser apenas encerrar o histórico, registre isso na mensagem abaixo.') }}
                    </div>

                    <form method="POST" action="{{ route('support.tickets.reply', $ticket) }}" data-offline-queue="1" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-uppercase">{{ __('Nova observação') }}</label>
                            <textarea name="message" rows="8" class="form-control" maxlength="5000" required>{{ old('message') }}</textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-uppercase">{{ __('Anexo opcional') }}</label>
                            <input
                                type="file"
                                name="attachment"
                                class="form-control"
                                accept=".jpg,.jpeg,.png,.pdf,.webp,.txt,.log,.zip,.json"
                                data-attachment-input
                            >
                            <div class="ticket-upload-note">{{ __('Permitido: imagem, PDF, TXT/LOG, ZIP ou JSON (max 10 MB).') }}</div>
                            <div class="ticket-upload-preview" data-attachment-preview></div>
                        </div>
                        <button type="submit" class="btn btn-primary">{{ __('Registrar observação') }}</button>
                    </form>
                </div>
            </section>
        </div>
    </div>

    <script>
        (function () {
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
