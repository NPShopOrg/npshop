@extends('layouts.admin')

@section('title', 'Traduções NPShop')
@section('breadcrumb', 'Comunidade / Traduções')

@section('content')
    <style>
        .translations-shell .translations-hero {
            background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
            border: 1px solid #e5ecf5;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.05);
            color: #111827;
        }

        .translations-shell .translations-hero-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
        }

        .translations-shell .translations-hero-copy h1 {
            letter-spacing: -0.03em;
        }

        .translations-shell .translations-kicker {
            font-size: .76rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .08em;
            color: #d11f2f;
        }

        .translations-shell .translations-hero-meta {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: .5rem;
        }

        .translations-shell .translations-kpi {
            border-radius: 999px;
            padding: .5rem .85rem;
            background: #fff;
            color: #334155;
            border: 1px solid #dbe4f1;
            font-weight: 700;
            white-space: nowrap;
        }

        .translations-shell .translations-hero-search {
            margin-top: 1rem;
        }

        .translations-shell .translations-hero-search .input-group {
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.05);
        }

        .translations-shell .translations-hero-search .input-group-text,
        .translations-shell .translations-hero-search .form-control {
            min-height: 50px;
            border-color: #dbe4f1;
            background: #fff;
        }

        .translations-shell .translations-hero-search .btn {
            min-width: 108px;
            font-weight: 700;
        }

        .translations-shell .translations-hero-note {
            margin-top: .75rem;
            color: #64748b;
            font-size: .9rem;
        }

        .translations-shell .letter-filter .btn {
            border-radius: 999px;
            min-width: 2.35rem;
            min-height: 2.35rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding-inline: .85rem;
            white-space: nowrap;
            font-weight: 700;
        }

        .translations-shell .letter-filter .btn-letter-all {
            min-width: 3.5rem;
        }

        .translation-group-card {
            border: 1px solid #e5ecf5;
            border-radius: 22px;
            overflow: hidden;
        }

        .translation-group-cover {
            width: 112px;
            flex: 0 0 112px;
            border-radius: 18px;
            overflow: hidden;
            background: #f1f5f9;
        }

        .translation-group-cover img {
            width: 112px;
            height: 112px;
            object-fit: cover;
        }

        .translation-group-summary .chip-row,
        .translation-item .meta-row,
        .translation-detail-modal .chip-row {
            display: flex;
            flex-wrap: wrap;
            gap: .4rem;
        }

        .translation-group-summary .chip,
        .translation-detail-modal .chip {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            border-radius: 999px;
            padding: .35rem .6rem;
            background: #f3f7fb;
            border: 1px solid #dce7f2;
            color: #334155;
            font-size: .78rem;
            font-weight: 700;
        }

        .translation-item {
            border-top: 1px solid #edf2f7;
            padding-top: 1rem;
            margin-top: 1rem;
        }

        .translation-item:first-child {
            border-top: 0;
            padding-top: 0;
            margin-top: 0;
        }

        .translation-item .btn {
            white-space: nowrap;
        }

        .translation-detail-modal .modal-dialog {
            max-width: 1100px;
        }

        .translation-detail-modal .modal-content {
            border-radius: 26px;
        }

        .translation-detail-modal .modal-header {
            background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
            border-bottom: 1px solid #e5ecf5;
        }

        .translation-detail-modal .modal-body {
            background: #fbfdff;
        }

        .translation-detail-modal .detail-panel,
        .translation-detail-modal .edit-panel {
            border: 1px solid #e5ecf5;
            border-radius: 20px;
            background: #fff;
        }

        .translation-detail-modal .detail-panel h6,
        .translation-detail-modal .edit-panel h6 {
            margin-bottom: .9rem;
        }

        .translation-detail-modal .fact-list {
            display: grid;
            gap: .7rem;
        }

        .translation-detail-modal .fact-item {
            display: flex;
            justify-content: space-between;
            gap: .75rem;
            border: 1px solid #edf2f7;
            border-radius: 14px;
            padding: .7rem .85rem;
            background: #f8fafc;
        }

        .translation-detail-modal .fact-item .label {
            color: #64748b;
            font-size: .82rem;
            font-weight: 700;
        }

        .translation-detail-modal .fact-item .value {
            color: #0f172a;
            font-size: .9rem;
            font-weight: 600;
            text-align: right;
            word-break: break-word;
        }

        .translation-detail-modal .detail-copy {
            color: #475569;
        }

        .translation-detail-modal .details-box {
            border: 1px dashed #cbd5e1;
            border-radius: 14px;
            padding: .85rem;
            background: #f8fafc;
        }

        .translation-detail-modal details summary {
            cursor: pointer;
            font-weight: 700;
            color: #334155;
        }

        .translation-detail-modal .file-list {
            display: grid;
            gap: .35rem;
            margin-top: .75rem;
            color: #475569;
            font-size: .9rem;
        }

        .translation-detail-modal .file-list code {
            display: inline-block;
            max-width: 100%;
            white-space: normal;
        }

        @media (max-width: 768px) {
            .translations-shell .translations-hero-top {
                flex-direction: column;
                align-items: stretch;
            }

            .translations-shell .translations-hero-meta {
                justify-content: flex-start;
            }

            .translations-shell .translations-hero-search .btn {
                min-width: 96px;
            }
        }
    </style>

    <div class="row translations-shell">
        <div class="col-12">
            @include('partials.library_theme')

            @if(session('success'))
                <div class="alert alert-success border-0 shadow-sm rounded-4 mb-4">
                    <div class="fw-semibold">{{ session('success') }}</div>
                    @if(session('import_summary'))
                        @php $importSummary = session('import_summary'); @endphp
                        <div class="small mt-2">
                            {{ __('Criados:') }} <strong>{{ (int) ($importSummary['created'] ?? 0) }}</strong> ·
                            {{ __('Atualizados:') }} <strong>{{ (int) ($importSummary['updated'] ?? 0) }}</strong> ·
                            {{ __('Ignorados:') }} <strong>{{ (int) ($importSummary['skipped'] ?? 0) }}</strong>
                        </div>
                    @endif
                </div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger border-0 shadow-sm rounded-4 mb-4">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="card border-0 shadow-sm library-shell">
                <div class="card-body">
                    <div class="library-hero translations-hero rounded-3 mb-4">
                        <div class="translations-hero-top">
                            <div class="translations-hero-copy">
                                <div class="translations-kicker">{{ __('Biblioteca de Traduções') }}</div>
                                <h1 class="h4 fw-bold mb-1"><i class="bi bi-translate me-2"></i> {{ __('Traduções NPShop') }}</h1>
                                <p class="nps-page-subtitle mb-0">{{ __('Encontre o pacote certo por jogo e TitleID, com BID como referência adicional quando existir.') }}</p>
                            </div>
                            <div class="translations-hero-meta">
                                <span class="translations-kpi"><i class="bi bi-collection-fill me-1"></i> {{ $translations->total() }} {{ __('pacotes') }}</span>
                                <span class="translations-kpi"><i class="bi bi-cpu me-1"></i> {{ $translations->getCollection()->flatMap->builds->pluck('build_id')->filter()->unique()->count() }} BIDs</span>
                                @if($canManageTranslations)
                                    <form action="{{ route('translations.publish-all') }}" method="POST"
                                          class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-success fw-semibold"
                                                onclick="return confirm('Publicar todas as traduções privadas agora?');">
                                            <i class="bi bi-megaphone me-1"></i> {{ __('Publicar tudo') }}
                                        </button>
                                    </form>
                                    <a href="{{ route('translations.create') }}" class="btn btn-light fw-semibold">
                                        <i class="bi bi-upload me-1"></i> {{ __('Disponibilizar tradução') }}
                                    </a>
                                @endif
                            </div>
                        </div>
                        <form action="{{ route('translations.manage') }}" method="GET" class="translations-hero-search">
                            @if($activeLetter)
                                <input type="hidden" name="letter" value="{{ $activeLetter }}">
                            @endif
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0"><i
                                            class="bi bi-search text-muted"></i></span>
                                <input type="search" name="q" value="{{ $term }}"
                                       class="form-control border-start-0 ps-0"
                                       placeholder="{{ __('Jogo, TitleID, BID ou nome do pacote') }}">
                                <button class="btn btn-primary" type="submit">{{ __('Buscar') }}</button>
                            </div>
                        </form>
                        <div class="translations-hero-note">{{ __('Consulte por nome, TitleID, BID ou arquivo ZIP. A edição agora fica concentrada em um painel mais direto.') }}</div>
                    </div>

                    @if(!empty($letters))
                        <div class="letter-filter d-flex flex-nowrap gap-2 overflow-auto py-2 mb-4">
                            <a class="btn btn-sm btn-letter-all {{ is_null($activeLetter) ? 'btn-primary' : 'btn-outline-secondary' }}"
                               href="{{ route('translations.manage', request()->except(['page', 'letter'])) }}">
                                {{ __('Todos') }}
                            </a>
                            @foreach($letters as $letter)
                                <a class="btn btn-sm {{ $activeLetter === $letter ? 'btn-primary' : 'btn-outline-secondary' }}"
                                   href="{{ route('translations.manage', array_merge(request()->except(['page', 'letter']), ['letter' => $letter, 'page' => 1])) }}">
                                    {{ $letter }}
                                </a>
                            @endforeach
                        </div>
                    @endif

                    @include('translations.partials.game_groups_grid', [
                        'gameGroups' => $gameGroups,
                        'modalPrefix' => 'manage-translations',
                        'canManageTranslations' => $canManageTranslations,
                        'emptyMessage' => __('Nenhuma tradução encontrada para os filtros aplicados.'),
                    ])

                    <div class="d-flex justify-content-center mt-4">
                        {{ $translations->links('pagination::bootstrap-5') }}
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            function initImportPanel(config) {
                const startBtn = document.getElementById(config.startBtnId);
                const limitInput = document.getElementById(config.limitInputId);
                if (!startBtn || !limitInput) {
                    return;
                }

                const ACTIVE_KEY = config.activeStorageKey;
                let activeJobId = null;
                let timer = null;

                const els = {
                    status: document.getElementById(config.statusId),
                    percent: document.getElementById(config.percentId),
                    bar: document.getElementById(config.barId),
                    processed: document.getElementById(config.processedId),
                    total: document.getElementById(config.totalId),
                    ok: document.getElementById(config.okId),
                    skip: document.getElementById(config.skipId),
                    err: document.getElementById(config.errId),
                    current: document.getElementById(config.currentId),
                    log: document.getElementById(config.logId),
                    downstreamStatus: config.downstreamStatusId ? document.getElementById(config.downstreamStatusId) : null,
                    downstreamPercent: config.downstreamPercentId ? document.getElementById(config.downstreamPercentId) : null,
                    downstreamBar: config.downstreamBarId ? document.getElementById(config.downstreamBarId) : null,
                    downstreamProcessed: config.downstreamProcessedId ? document.getElementById(config.downstreamProcessedId) : null,
                    downstreamTotal: config.downstreamTotalId ? document.getElementById(config.downstreamTotalId) : null,
                    downstreamOk: config.downstreamOkId ? document.getElementById(config.downstreamOkId) : null,
                    downstreamSkip: config.downstreamSkipId ? document.getElementById(config.downstreamSkipId) : null,
                    downstreamErr: config.downstreamErrId ? document.getElementById(config.downstreamErrId) : null,
                };

                const setLogs = (logs) => {
                    const lines = Array.isArray(logs) ? logs : [];
                    els.log.innerHTML = '';
                    if (!lines.length) {
                        els.log.innerHTML = '<div class="translations-job-log-item">Nenhum log disponível.</div>';
                        return;
                    }
                    lines.slice().reverse().forEach((line) => {
                        const item = document.createElement('div');
                        item.className = 'translations-job-log-item';
                        item.textContent = String(line);
                        els.log.appendChild(item);
                    });
                };

                const render = (payload) => {
                    const total = Number(payload.total || 0);
                    const processed = Number(payload.processed || 0);
                    const percent = total > 0 ? Math.min(100, Math.round((processed / total) * 100)) : Number(payload.percent || 0);
                    els.status.textContent = String(payload.status || 'queued');
                    els.percent.textContent = percent + '%';
                    els.bar.style.width = percent + '%';
                    els.processed.textContent = String(processed);
                    els.total.textContent = String(total);
                    els.ok.textContent = String(Number(payload.ok || 0));
                    els.skip.textContent = String(Number(payload.skip || 0));
                    els.err.textContent = String(Number(payload.err || 0));
                    els.current.textContent = String(payload.current || '-');
                    setLogs(payload.logs || []);

                    if (els.downstreamStatus && els.downstreamPercent && els.downstreamBar && els.downstreamProcessed && els.downstreamTotal && els.downstreamOk && els.downstreamSkip && els.downstreamErr) {
                        const dTotal = Number(payload.downstream_total || 0);
                        const dProcessed = Number(payload.downstream_processed || 0);
                        const dPercent = dTotal > 0 ? Math.min(100, Math.round((dProcessed / dTotal) * 100)) : 0;
                        els.downstreamStatus.textContent = dTotal > 0 ? 'Importação final (jobs)' : 'Importação final';
                        els.downstreamPercent.textContent = dPercent + '%';
                        els.downstreamBar.style.width = dPercent + '%';
                        els.downstreamProcessed.textContent = String(dProcessed);
                        els.downstreamTotal.textContent = String(dTotal);
                        els.downstreamOk.textContent = String(Number(payload.downstream_ok || 0));
                        els.downstreamSkip.textContent = String(Number(payload.downstream_skip || 0));
                        els.downstreamErr.textContent = String(Number(payload.downstream_err || 0));
                    }
                };

                const stop = () => {
                    if (timer) {
                        clearTimeout(timer);
                        timer = null;
                    }
                };

                const clearActive = () => localStorage.removeItem(ACTIVE_KEY);
                const saveActive = (jobId) => localStorage.setItem(ACTIVE_KEY, JSON.stringify({
                    job_id: jobId,
                    ts: Date.now()
                }));

                const poll = async () => {
                    if (!activeJobId) return;
                    try {
                        const res = await fetch(`{{ url('/jobs') }}/${encodeURIComponent(activeJobId)}`, {
                            headers: {'X-Requested-With': 'XMLHttpRequest'}
                        });
                        if (!res.ok) {
                            stop();
                            clearActive();
                            return;
                        }
                        const payload = await res.json();
                        render(payload);
                        const status = String(payload.status || '').toLowerCase();
                        if (['done', 'failed', 'canceled'].includes(status)) {
                            stop();
                            clearActive();
                            return;
                        }
                    } catch (e) {
                        // mantém polling
                    }
                    timer = setTimeout(poll, 1500);
                };

                startBtn.addEventListener('click', async function () {
                    startBtn.disabled = true;
                    const form = new FormData();
                    form.append('limit', String(Math.max(0, Number(limitInput?.value || 0))));
                    try {
                        const res = await fetch(config.enqueueUrl, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': csrf,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: form,
                        });
                        const payload = await res.json();
                        if (!res.ok || !payload.job_id) {
                            throw new Error(payload.message || 'Falha ao iniciar importação');
                        }
                        activeJobId = String(payload.job_id);
                        saveActive(activeJobId);
                        render({
                            status: 'queued',
                            total: 0,
                            processed: 0,
                            ok: 0,
                            skip: 0,
                            err: 0,
                            current: 'Job enfileirado',
                            logs: ['Job enfileirado. Aguarde início do processamento...'],
                        });
                        stop();
                        poll();
                    } catch (e) {
                        alert(config.errorMessage);
                    } finally {
                        startBtn.disabled = false;
                    }
                });

                const cached = localStorage.getItem(ACTIVE_KEY);
                if (cached) {
                    try {
                        const parsed = JSON.parse(cached);
                        if (parsed && parsed.job_id) {
                            activeJobId = String(parsed.job_id);
                            poll();
                        }
                    } catch (e) {
                        clearActive();
                    }
                }
            }

            initImportPanel({
                startBtnId: 'bunnyImportStartBtn',
                limitInputId: 'bunnyImportLimit',
                statusId: 'bunnyImportStatus',
                percentId: 'bunnyImportPercent',
                barId: 'bunnyImportBar',
                processedId: 'bunnyImportProcessed',
                totalId: 'bunnyImportTotal',
                okId: 'bunnyImportOk',
                skipId: 'bunnyImportSkip',
                errId: 'bunnyImportErr',
                currentId: 'bunnyImportCurrent',
                logId: 'bunnyImportLog',
                activeStorageKey: 'translationsBunnyImportActiveJob',
                enqueueUrl: `{{ route('translations.import-b2.enqueue') }}`,
                errorMessage: 'Falha ao iniciar importação B2.'
            });

        });
    </script>

@endsection
