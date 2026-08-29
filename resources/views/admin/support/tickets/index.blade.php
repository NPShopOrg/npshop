@extends('layouts.admin')

@section('title', 'Admin / Support Tickets')
@section('page-title', __('Tickets de Suporte'))
@section('breadcrumb', __('Admin / Suporte & Trust / Tickets'))

@section('content')
    <style>
        .ops-ticket-shell { display: grid; gap: 1.5rem; }
        .ops-ticket-surface { border: 1px solid #d9e2ec; border-radius: 26px; background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%); box-shadow: 0 18px 42px rgba(15, 23, 42, .06); }
        .ops-ticket-hero { padding: 1.55rem; background: linear-gradient(135deg, #ffffff 0%, #f5faff 44%, #edf6ff 100%); }
        .ops-ticket-hero-grid { display: grid; grid-template-columns: minmax(0, 1.45fr) minmax(300px, .95fr); gap: 1.2rem; align-items: stretch; }
        .ops-ticket-kicker { font-size: .78rem; text-transform: uppercase; letter-spacing: .14em; font-weight: 800; color: #0f5ea6; margin-bottom: .7rem; }
        .ops-ticket-title { font-size: clamp(1.7rem, 2.2vw, 2.35rem); line-height: 1.05; font-weight: 800; color: #102a43; margin-bottom: .7rem; }
        .ops-ticket-copy { color: #486581; max-width: 62ch; margin-bottom: 0; }
        .ops-ticket-tabs { display: flex; flex-wrap: wrap; gap: .7rem; padding: .75rem; }
        .ops-ticket-tab { display: inline-flex; align-items: center; gap: .55rem; padding: .7rem 1rem; border-radius: 14px; color: #486581; font-weight: 800; text-decoration: none; }
        .ops-ticket-tab:hover { color: #0f5ea6; background: #edf6ff; }
        .ops-ticket-tab.is-active { color: #fff; background: #0f5ea6; box-shadow: 0 8px 20px rgba(15, 94, 166, .2); }
        .ops-ticket-tab-count { display: inline-flex; min-width: 1.7rem; height: 1.7rem; align-items: center; justify-content: center; border-radius: 999px; padding: 0 .45rem; background: rgba(98, 125, 152, .14); font-size: .76rem; }
        .ops-ticket-tab.is-active .ops-ticket-tab-count { background: rgba(255,255,255,.2); }
        .ops-ticket-summary { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .9rem; }
        .ops-ticket-stat { border: 1px solid #d9e2ec; border-radius: 20px; padding: 1rem; background: rgba(255,255,255,.9); }
        .ops-ticket-stat-label { font-size: .72rem; text-transform: uppercase; letter-spacing: .08em; font-weight: 800; color: #627d98; margin-bottom: .35rem; }
        .ops-ticket-stat-value { font-size: 1.55rem; line-height: 1; font-weight: 800; color: #102a43; }
        .ops-ticket-stat-copy { margin-top: .45rem; color: #627d98; font-size: .86rem; }
        .ops-ticket-filters { display: grid; grid-template-columns: 2.1fr repeat(3, minmax(0, 1fr)) minmax(180px, .95fr) auto; gap: .9rem; }
        .ops-ticket-filter-note { color: #627d98; font-size: .9rem; margin-top: .8rem; }
        .ops-ticket-bulkbar { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .9rem; align-items: center; padding: 0 0 1rem; }
        .ops-ticket-bulkbar-copy { color: #627d98; font-size: .92rem; }
        .ops-ticket-selectall { display: inline-flex; align-items: center; gap: .55rem; font-weight: 700; color: #102a43; }
        .ops-ticket-select { display: flex; justify-content: center; padding-top: 1.2rem; }
        .ops-ticket-table { display: grid; gap: .9rem; }
        .ops-ticket-row { display: grid; grid-template-columns: minmax(48px, .18fr) minmax(0, 1.5fr) minmax(210px, .95fr) minmax(160px, .72fr) minmax(150px, .68fr) minmax(90px, .4fr) minmax(150px, .55fr) minmax(130px, .6fr); gap: 1rem; align-items: start; border: 1px solid #d9e2ec; border-radius: 20px; background: linear-gradient(180deg, #ffffff 0%, #fbfdff 100%); padding: 1rem 1.05rem; }
        .ops-ticket-row.is-documentation { grid-template-columns: minmax(0, 1.5fr) minmax(210px, .95fr) minmax(160px, .72fr) minmax(150px, .68fr) minmax(90px, .4fr) minmax(150px, .55fr) minmax(130px, .6fr); }
        .ops-ticket-row-head { display: none; }
        .ops-ticket-cell-label { font-size: .68rem; text-transform: uppercase; letter-spacing: .08em; font-weight: 800; color: #829ab1; margin-bottom: .32rem; }
        .ops-ticket-main-link { text-decoration: none; }
        .ops-ticket-main-title { font-weight: 800; color: #102a43; margin-bottom: .2rem; }
        .ops-ticket-main-sub { color: #627d98; font-size: .88rem; }
        .ops-ticket-user-name { font-weight: 700; color: #102a43; }
        .ops-ticket-user-mail { color: #627d98; font-size: .88rem; }
        .ops-ticket-pill { display: inline-flex; align-items: center; border-radius: 999px; padding: .38rem .72rem; font-size: .76rem; font-weight: 800; }
        .ops-ticket-pill.is-status { background: #d9ecff; color: #0b5cab; }
        .ops-ticket-pill.is-neutral { background: #edf2f7; color: #334e68; }
        .ops-ticket-action-col { display: grid; gap: .45rem; }
        .ops-ticket-action-col .btn { width: 100%; }
        .ops-ticket-empty { border: 1px dashed #cbd5e1; border-radius: 20px; padding: 1.4rem; background: #fbfdff; color: #627d98; }
        @media (max-width: 1199.98px) {
            .ops-ticket-hero-grid, .ops-ticket-summary, .ops-ticket-filters { grid-template-columns: 1fr; }
            .ops-ticket-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 767.98px) {
            .ops-ticket-row { grid-template-columns: 1fr; }
        }
        body[data-theme="dark"] .ops-ticket-surface,
        body[data-theme="dark"] .ops-ticket-row,
        body[data-theme="dark"] .ops-ticket-empty {
            border-color: var(--nps-theme-border);
            background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-soft) 100%);
            box-shadow: var(--nps-theme-shadow);
        }
        body[data-theme="dark"] .ops-ticket-hero,
        body[data-theme="dark"] .ops-ticket-stat {
            border-color: var(--nps-theme-border);
            background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-strong) 100%);
        }
        body[data-theme="dark"] .ops-ticket-kicker,
        body[data-theme="dark"] .ops-ticket-stat-label,
        body[data-theme="dark"] .ops-ticket-cell-label {
            color: #7ec0ff;
        }
        body[data-theme="dark"] .ops-ticket-title,
        body[data-theme="dark"] .ops-ticket-stat-value,
        body[data-theme="dark"] .ops-ticket-main-title,
        body[data-theme="dark"] .ops-ticket-user-name,
        body[data-theme="dark"] .ops-ticket-selectall,
        body[data-theme="dark"] .fw-bold.text-dark,
        body[data-theme="dark"] .fw-semibold.text-dark {
            color: var(--nps-theme-text) !important;
        }
        body[data-theme="dark"] .ops-ticket-copy,
        body[data-theme="dark"] .ops-ticket-stat-copy,
        body[data-theme="dark"] .ops-ticket-filter-note,
        body[data-theme="dark"] .ops-ticket-bulkbar-copy,
        body[data-theme="dark"] .ops-ticket-main-sub,
        body[data-theme="dark"] .ops-ticket-user-mail,
        body[data-theme="dark"] .ops-ticket-empty {
            color: var(--nps-theme-text-soft);
        }
        body[data-theme="dark"] .ops-ticket-pill.is-status {
            background: rgba(52, 142, 255, 0.2);
            color: #9fd0ff;
        }
        body[data-theme="dark"] .ops-ticket-pill.is-neutral {
            background: rgba(142, 160, 186, 0.2);
            color: var(--nps-theme-text-soft);
        }
        body[data-theme="dark"] .ops-ticket-filters .bg-white {
            background-color: var(--nps-theme-surface-soft) !important;
            border-color: var(--nps-theme-border) !important;
        }
        body[data-theme="dark"] .ops-ticket-filters .text-dark {
            color: var(--nps-theme-text) !important;
        }
        body[data-theme="dark"] .ops-ticket-tab { color: var(--nps-theme-text-soft); }
        body[data-theme="dark"] .ops-ticket-tab:hover { background: var(--nps-theme-surface-strong); color: var(--nps-theme-text); }
        body[data-theme="dark"] .ops-ticket-tab.is-active { background: #176fc1; color: #fff; }
    </style>

    <div class="ops-ticket-shell">
        <section class="ops-ticket-surface ops-ticket-hero">
            <div class="ops-ticket-hero-grid">
                <div>
                    @if($showingHbDiagnostics)
                        <div class="ops-ticket-kicker">{{ __('Homebrew / Documentação técnica') }}</div>
                        <h1 class="ops-ticket-title">{{ __('Registros automáticos de diagnóstico enviados pelo Homebrew.') }}</h1>
                        <p class="ops-ticket-copy">{{ __('Esta área preserva evidências técnicas de falhas para consulta. Esses registros não integram a fila operacional de tickets.') }}</p>
                    @else
                        <div class="ops-ticket-kicker">Support Ops / Ticket Triage</div>
                        <h1 class="ops-ticket-title">{{ __('Fila operacional para triagem, resposta e gestão de chamados de suporte.') }}</h1>
                        <p class="ops-ticket-copy">{{ __('Centralize incidentes de usuário, priorize volume pendente, filtre por contexto e acompanhe o último toque da operação sem depender de uma tabela crua.') }}</p>
                    @endif
                </div>
                <div class="ops-ticket-summary">
                    @if($showingHbDiagnostics)
                        <div class="ops-ticket-stat">
                            <div class="ops-ticket-stat-label">{{ __('Documentos HB') }}</div>
                            <div class="ops-ticket-stat-value">{{ $summary['hb_diagnostics'] }}</div>
                            <div class="ops-ticket-stat-copy">{{ __('Registros técnicos armazenados para consulta.') }}</div>
                        </div>
                    @else
                        <div class="ops-ticket-stat">
                            <div class="ops-ticket-stat-label">{{ __('Aguardando suporte') }}</div>
                            <div class="ops-ticket-stat-value">{{ $summary['pending_support'] }}</div>
                            <div class="ops-ticket-stat-copy">{{ __('Tickets prontos para ação da equipe.') }}</div>
                        </div>
                        <div class="ops-ticket-stat">
                            <div class="ops-ticket-stat-label">{{ __('Aguardando usuário') }}</div>
                            <div class="ops-ticket-stat-value">{{ $summary['pending_user'] }}</div>
                            <div class="ops-ticket-stat-copy">{{ __('Casos com resposta pendente do solicitante.') }}</div>
                        </div>
                        <div class="ops-ticket-stat">
                            <div class="ops-ticket-stat-label">{{ __('Resolvidos') }}</div>
                            <div class="ops-ticket-stat-value">{{ $summary['resolved'] }}</div>
                            <div class="ops-ticket-stat-copy">{{ __('Atendimentos concluídos e encerrados em fluxo.') }}</div>
                        </div>
                        <div class="ops-ticket-stat">
                            <div class="ops-ticket-stat-label">{{ __('Fechados') }}</div>
                            <div class="ops-ticket-stat-value">{{ $summary['closed'] }}</div>
                            <div class="ops-ticket-stat-copy">{{ __('Casos finalizados sem nova ação operacional.') }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </section>

        <nav class="ops-ticket-surface ops-ticket-tabs" aria-label="{{ __('Seções de suporte') }}">
            <a href="{{ route('admin.support.tickets.index') }}" class="ops-ticket-tab {{ $activeTab === 'tickets' ? 'is-active' : '' }}">
                {{ __('Tickets reais') }}
                <span class="ops-ticket-tab-count">{{ $summary['real_total'] }}</span>
            </a>
            <a href="{{ route('admin.support.tickets.index', ['tab' => 'hb-diagnostics']) }}" class="ops-ticket-tab {{ $activeTab === 'hb-diagnostics' ? 'is-active' : '' }}">
                {{ __('HB Diagnóstico') }}
                <span class="ops-ticket-tab-count">{{ $summary['hb_diagnostics'] }}</span>
            </a>
        </nav>

        <section class="ops-ticket-surface">
            <div class="card-body p-4">
                <form method="GET" action="{{ route('admin.support.tickets.index') }}" class="ops-ticket-filters">
                    <input type="hidden" name="tab" value="{{ $activeTab }}">
                    <input type="text" name="q" class="form-control" value="{{ request('q') }}" placeholder="{{ $showingHbDiagnostics ? __('TitleID, assunto, usuário ou e-mail') : __('Ticket, assunto, nome ou e-mail') }}">
                    @unless($showingHbDiagnostics)
                        <select name="status" class="form-select">
                            <option value="">{{ __('Todos os status') }}</option>
                            @foreach($statuses as $value => $label)
                                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <select name="priority" class="form-select">
                            <option value="">{{ __('Todas as prioridades') }}</option>
                            @foreach($priorities as $value => $label)
                                <option value="{{ $value }}" @selected(request('priority') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <select name="category" class="form-select">
                            <option value="">{{ __('Todas as categorias') }}</option>
                            @foreach($categories as $value => $label)
                                <option value="{{ $value }}" @selected(request('category') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <label class="form-check d-flex align-items-center gap-2 px-2 border rounded bg-white">
                            <input type="checkbox" name="include_resolved" value="1" class="form-check-input mt-0" @checked((bool) ($includeResolved ?? false))>
                            <span class="small fw-semibold text-dark">{{ __('Mostrar resolvidos') }}</span>
                        </label>
                    @endunless
                    <button class="btn btn-primary">{{ __('Filtrar') }}</button>
                </form>
                <div class="ops-ticket-filter-note">
                    {{ $showingHbDiagnostics
                        ? __('A aba exibe todos os documentos HB por padrão. Use os filtros para localizar uma ocorrência específica.')
                        : __('Por padrão, a fila mostra apenas tickets abertos (aguardando suporte/usuário). Marque “Mostrar resolvidos” para incluir resolvidos e fechados, ou selecione um status específico.') }}
                </div>
            </div>
        </section>

        <section class="ops-ticket-surface">
            <div class="card-body p-4">
                @unless($showingHbDiagnostics)
                    <form method="POST" action="{{ route('admin.support.tickets.batch-destroy') }}" id="ops-ticket-batch-form">
                        @csrf
                        <div class="ops-ticket-bulkbar">
                            <label class="ops-ticket-selectall">
                                <input type="checkbox" id="ops-ticket-select-all">
                                <span>{{ __('Selecionar tickets visíveis') }}</span>
                            </label>
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <div class="ops-ticket-bulkbar-copy">{{ __('Use a seleção para arquivar tickets duplicados em lote.') }}</div>
                                <button type="submit" class="btn btn-outline-danger" id="ops-ticket-batch-delete" disabled>{{ __('Arquivar selecionados') }}</button>
                            </div>
                        </div>
                    </form>
                @endunless

                <div class="ops-ticket-table">
                    @forelse($tickets as $ticket)
                        <article class="ops-ticket-row {{ $showingHbDiagnostics ? 'is-documentation' : '' }}">
                            @unless($showingHbDiagnostics)
                                <div class="ops-ticket-select">
                                    <input type="checkbox" name="ticket_ids[]" value="{{ $ticket->id }}" class="ops-ticket-checkbox" form="ops-ticket-batch-form" aria-label="{{ __('Selecionar ticket') }} {{ $ticket->ticket_number }}">
                                </div>
                            @endunless
                            <div>
                                <div class="ops-ticket-cell-label">{{ $showingHbDiagnostics ? __('Documento') : __('Ticket') }}</div>
                                <a href="{{ route('admin.support.tickets.show', $ticket) }}" class="ops-ticket-main-link">
                                    <div class="ops-ticket-main-title">{{ $ticket->subject }}</div>
                                    <div class="ops-ticket-main-sub">{{ $ticket->ticket_number }} • {{ $ticket->categoryLabel() }}</div>
                                </a>
                            </div>
                            <div>
                                <div class="ops-ticket-cell-label">{{ __('Usuário') }}</div>
                                <div class="ops-ticket-user-name">{{ $ticket->user->name ?? '-' }}</div>
                                <div class="ops-ticket-user-mail">{{ $ticket->user->email ?? '-' }}</div>
                            </div>
                            @if($showingHbDiagnostics)
                                <div>
                                    <div class="ops-ticket-cell-label">{{ __('Conteúdo') }}</div>
                                    <div class="fw-semibold text-dark">{{ data_get($ticket->meta, 'title_id') ?: '-' }}</div>
                                    <div class="ops-ticket-main-sub">{{ strtoupper((string) data_get($ticket->meta, 'content_type', '-')) }}</div>
                                </div>
                                <div>
                                    <div class="ops-ticket-cell-label">{{ __('Etapa') }}</div>
                                    <span class="ops-ticket-pill is-neutral">{{ data_get($ticket->meta, 'stage') ?: '-' }}</span>
                                </div>
                                <div>
                                    <div class="ops-ticket-cell-label">Retries</div>
                                    <div class="fw-bold text-dark">{{ (int) data_get($ticket->meta, 'retry_count', 0) }}</div>
                                </div>
                                <div>
                                    <div class="ops-ticket-cell-label">{{ __('Registrado em') }}</div>
                                    <div class="fw-semibold text-dark">{{ optional($ticket->last_message_at)->format('d/m/Y H:i') ?: '-' }}</div>
                                </div>
                            @else
                                <div>
                                    <div class="ops-ticket-cell-label">{{ __('Status') }}</div>
                                    <span class="ops-ticket-pill is-status">{{ $ticket->statusLabel() }}</span>
                                </div>
                                <div>
                                    <div class="ops-ticket-cell-label">{{ __('Prioridade') }}</div>
                                    <span class="ops-ticket-pill is-neutral">{{ $ticket->priorityLabel() }}</span>
                                </div>
                                <div>
                                    <div class="ops-ticket-cell-label">{{ __('Mensagens') }}</div>
                                    <div class="fw-bold text-dark">{{ $ticket->messages_count }}</div>
                                </div>
                                <div>
                                    <div class="ops-ticket-cell-label">{{ __('Último toque') }}</div>
                                    <div class="fw-semibold text-dark">{{ optional($ticket->last_message_at)->format('d/m/Y H:i') ?: '-' }}</div>
                                </div>
                            @endif
                            <div>
                                <div class="ops-ticket-cell-label">{{ __('Ações') }}</div>
                                <div class="ops-ticket-action-col">
                                    <a href="{{ route('admin.support.tickets.show', $ticket) }}" class="btn btn-sm btn-outline-primary">{{ $showingHbDiagnostics ? __('Consultar') : __('Abrir') }}</a>
                                    @if(!$showingHbDiagnostics && $ticket->status !== \App\Models\SupportTicket::STATUS_CLOSED)
                                        <form method="POST" action="{{ route('admin.support.tickets.close', $ticket) }}" class="ops-ticket-close-form">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-success">{{ __('Fechar ticket') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @empty
                        <div class="ops-ticket-empty">{{ $showingHbDiagnostics ? __('Nenhum documento HB encontrado com o recorte atual.') : __('Nenhum ticket encontrado com o recorte atual. Ajuste busca e filtros para ampliar a fila analisada.') }}</div>
                    @endforelse
                </div>

                @if($tickets->hasPages())
                    <div class="mt-4">{{ $tickets->links() }}</div>
                @endif
            </div>
        </section>
    </div>

    <script>
        (function () {
            const batchForm = document.getElementById('ops-ticket-batch-form');
            const selectAll = document.getElementById('ops-ticket-select-all');
            const submitButton = document.getElementById('ops-ticket-batch-delete');
            const checkboxes = Array.from(document.querySelectorAll('.ops-ticket-checkbox'));
            const closeForms = Array.from(document.querySelectorAll('.ops-ticket-close-form'));

            if (!batchForm || !selectAll || !submitButton || checkboxes.length === 0) {
                return;
            }

            const syncState = function () {
                const checked = checkboxes.filter((checkbox) => checkbox.checked).length;
                submitButton.disabled = checked === 0;
                selectAll.checked = checked > 0 && checked === checkboxes.length;
                selectAll.indeterminate = checked > 0 && checked < checkboxes.length;
            };

            selectAll.addEventListener('change', function () {
                checkboxes.forEach(function (checkbox) {
                    checkbox.checked = selectAll.checked;
                });
                syncState();
            });

            checkboxes.forEach(function (checkbox) {
                checkbox.addEventListener('change', syncState);
            });

            batchForm.addEventListener('submit', function (event) {
                event.preventDefault();

                if (submitButton.disabled || !window.Swal || typeof window.Swal.fire !== 'function') {
                    return;
                }

                window.Swal.fire({
                    title: 'Arquivar tickets selecionados?',
                    text: 'Eles sairão da fila, mas continuarão salvos no banco.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    confirmButtonText: 'Sim, arquivar',
                    cancelButtonText: 'Cancelar',
                }).then(function (result) {
                    if (result.isConfirmed) {
                        batchForm.submit();
                    }
                });
            });

            closeForms.forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    event.preventDefault();

                    if (!window.Swal || typeof window.Swal.fire !== 'function') {
                        form.submit();
                        return;
                    }

                    window.Swal.fire({
                        title: 'Fechar este ticket?',
                        text: 'Ele será marcado como fechado e sairá da fila operacional padrão.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#198754',
                        confirmButtonText: 'Sim, fechar',
                        cancelButtonText: 'Cancelar',
                    }).then(function (result) {
                        if (result.isConfirmed) {
                            form.submit();
                        }
                    });
                });
            });

            syncState();
        })();
    </script>
@endsection
