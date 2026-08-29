@extends('layouts.admin')

@section('title', 'Disponibilizar Tradução')
@section('breadcrumb', 'Comunidade / Traduções / Nova')

@php
    $suggested = $analysis['suggested'] ?? [];
    $inspection = $analysis['inspection'] ?? [];
    $sampleFiles = collect($inspection['sample_files'] ?? [])->filter()->values();
    $roots = collect($inspection['roots'] ?? [])->filter()->values();
    $archiveType = strtoupper((string) ($inspection['archive_type'] ?? ''));
    $entryCount = (int) ($inspection['entry_count'] ?? 0);
@endphp

@section('content')
    <style>
        .translation-create-shell .card { border-radius: 24px; }
        .translation-create-shell .hero-card {
            border: 1px solid #e2e8f0;
            background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.06);
        }
        .translation-create-shell .hero-kicker {
            font-size: .78rem;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: #e60012;
        }
        .translation-create-shell .summary-chip {
            display: inline-flex;
            align-items: center;
            gap: .45rem;
            padding: .55rem .8rem;
            border-radius: 999px;
            border: 1px solid #dbe4f1;
            background: #fff;
            font-weight: 700;
            color: #334155;
        }
        .translation-create-shell .analysis-card {
            border: 1px solid #e2e8f0;
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
        }
        .translation-create-shell .form-hint {
            color: #64748b;
            font-size: .84rem;
        }
        .translation-create-shell .upload-progress-card {
            display: none;
            border: 1px solid #dbe4f1;
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
        }
        .translation-create-shell .upload-progress-card.is-visible {
            display: block;
        }
        .translation-create-shell .upload-progress-label {
            font-size: .88rem;
            font-weight: 700;
            color: #0f172a;
        }
        .translation-create-shell .upload-progress-meta {
            font-size: .8rem;
            color: #64748b;
        }
        .translation-create-shell .progress {
            height: .8rem;
            border-radius: 999px;
            background: #e2e8f0;
            overflow: hidden;
        }
        .translation-create-shell .progress-bar {
            transition: width .2s ease;
        }
        .translation-create-shell .publish-progress-card {
            display: none;
            border: 1px solid #dbe4f1;
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
        }
        .translation-create-shell .publish-progress-card.is-visible {
            display: block;
        }
        .translation-create-shell .publish-progress-status {
            font-size: .82rem;
            color: #64748b;
        }
        .translation-create-shell .publish-progress-steps {
            display: flex;
            flex-wrap: wrap;
            gap: .5rem;
        }
        .translation-create-shell .publish-step {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            padding: .45rem .7rem;
            border-radius: 999px;
            border: 1px solid #dbe4f1;
            background: #fff;
            color: #64748b;
            font-size: .78rem;
            font-weight: 700;
        }
        .translation-create-shell .publish-step.is-active {
            border-color: #bfdbfe;
            background: #eff6ff;
            color: #1d4ed8;
        }
    </style>

    <div class="row translation-create-shell">
        <div class="col-12 col-xl-10">
            @if(session('success'))
                <div class="alert alert-success border-0 shadow-sm rounded-4 mb-4">
                    {{ session('success') }}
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

            <div class="card hero-card border-0 mb-4">
                <div class="card-body p-4 p-lg-5">
                    <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
                        <div>
                            <div class="hero-kicker mb-2">{{ __('Upload Verificado') }}</div>
                            <h1 class="h3 fw-bold mb-2">{{ __('Disponibilizar tradução') }}</h1>
                            <p class="text-muted mb-0">
                                {{ __('Envie um pacote compactado, deixe o sistema validar a estrutura interna e conclua o cadastro com os dados sugeridos. O obrigatório é o') }} <code>TitleID</code>; <code>BID</code> {{ __('é opcional.') }}
                            </p>
                        </div>
                        <div class="d-flex flex-wrap gap-2 align-content-start">
                            <span class="summary-chip"><i class="bi bi-file-earmark-zip"></i> {{ __('ZIP, RAR, 7Z, TAR e variantes') }}</span>
                            <span class="summary-chip"><i class="bi bi-shield-check"></i> {{ __('Verificação interna obrigatória') }}</span>
                        </div>
                    </div>
                </div>
            </div>

            @if(!$translationsAvailable)
                <div class="alert alert-warning border-0 shadow-sm rounded-4">
                    {{ __('O módulo de traduções ainda não está disponível neste ambiente. Rode as migrations de') }} <code>translations</code> {{ __('e') }} <code>translation_builds</code>.
                </div>
            @else
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                            <div>
                                <h2 class="h5 fw-bold mb-1">{{ __('1. Analisar arquivo') }}</h2>
                                <p class="text-muted mb-0">{{ __('O sistema extrai o pacote, localiza o') }} <code>TitleID</code> {{ __('e normaliza o conteúdo para') }} <code>atmosphere/contents/&lt;TitleID&gt;</code>.</p>
                            </div>
                            <a href="{{ $translationsManageUrl ?? route('translations.manage') }}" class="btn btn-outline-secondary">{{ __('Voltar ao painel') }}</a>
                        </div>

                        <form id="translationAnalyzeForm" action="{{ $translationsAnalyzeUrl ?? route('translations.analyze') }}" method="POST" enctype="multipart/form-data" class="row g-3">
                            @csrf
                            <div class="col-md-4">
                                <label class="form-label">{{ __('TitleID esperado') }}</label>
                                <input type="text" name="titleid" maxlength="16" class="form-control" value="{{ old('titleid', '') }}" placeholder="0100...">
                                <div class="form-hint mt-1">{{ __('Opcional. Se preenchido, o pacote precisa bater com esse TitleID.') }}</div>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label">{{ __('Arquivo compactado') }}</label>
                                <input type="file" name="archive_file" class="form-control" accept=".zip,.rar,.7z,.tar,.tgz,.gz,.bz2,.xz,.txz,.tbz2,application/zip,application/x-zip-compressed,application/vnd.rar,application/x-rar-compressed,application/x-7z-compressed,application/x-tar,application/gzip" required>
                                <div class="form-hint mt-1">{{ __('Aceita ZIP, RAR, 7Z e outros compactados suportados pelo servidor.') }}</div>
                            </div>
                            <div class="col-12">
                                <div id="translationUploadProgress" class="upload-progress-card rounded-4 p-3">
                                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-2">
                                        <div>
                                            <div class="upload-progress-label">{{ __('Enviando arquivo...') }}</div>
                                            <div id="translationUploadStatus" class="upload-progress-meta">
                                                {{ __('Aguarde o início do envio.') }}
                                            </div>
                                        </div>
                                        <div id="translationUploadPercent" class="fw-bold text-primary">0%</div>
                                    </div>
                                    <div id="translationUploadProgressShell" class="progress" role="progressbar" aria-label="{{ __('Status do upload') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                                        <div id="translationUploadBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" style="width: 0%"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12 d-flex justify-content-end">
                                <button id="translationAnalyzeSubmit" class="btn btn-primary">
                                    <i class="bi bi-search me-1"></i> {{ __('Analisar arquivo') }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                @if($analysis)
                    <div class="card analysis-card border-0 shadow-sm mb-4">
                        <div class="card-body p-4">
                            <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 mb-4">
                                <div>
                                    <h2 class="h5 fw-bold mb-1">{{ __('Resultado da análise') }}</h2>
                                    <p class="text-muted mb-0">{{ __('Os dados abaixo foram extraídos do pacote e do cadastro interno do sistema.') }}</p>
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    @if($archiveType !== '')
                                        <span class="summary-chip"><i class="bi bi-box-seam"></i> {{ $archiveType }}</span>
                                    @endif
                                    <span class="summary-chip"><i class="bi bi-grid"></i> {{ $entryCount }} {{ __('arquivo(s)') }}</span>
                                    <span class="summary-chip"><i class="bi bi-upc-scan"></i> {{ $analysis['title_id'] ?? '-' }}</span>
                                </div>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="p-3 rounded-4 bg-white border h-100">
                                        <div class="small text-uppercase fw-bold text-muted mb-2">{{ __('Raiz detectada') }}</div>
                                        <div class="fw-semibold">{{ $inspection['source_root_relative'] ?? '-' }}</div>
                                        <div class="form-hint mt-2">{{ __('Tipo:') }} {{ $inspection['source_root_type'] ?? '-' }}</div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="p-3 rounded-4 bg-white border h-100">
                                        <div class="small text-uppercase fw-bold text-muted mb-2">{{ __('Rotas normalizadas') }}</div>
                                        @forelse($roots as $root)
                                            <div class="fw-semibold">{{ $root }}</div>
                                        @empty
                                            <div class="text-muted">{{ __('Nenhuma rota resumida.') }}</div>
                                        @endforelse
                                    </div>
                                </div>
                                <div class="col-12">
                                    <div class="p-3 rounded-4 bg-white border">
                                        <div class="small text-uppercase fw-bold text-muted mb-2">{{ __('Arquivos amostrados') }}</div>
                                        @if($sampleFiles->isNotEmpty())
                                            <div class="d-flex flex-column gap-2">
                                                @foreach($sampleFiles as $file)
                                                    <code>{{ $file }}</code>
                                                @endforeach
                                            </div>
                                        @else
                                            <div class="text-muted">{{ __('Nenhum arquivo listado.') }}</div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card border-0 shadow-sm">
                        <div class="card-body p-4">
                            <div class="mb-3">
                                <h2 class="h5 fw-bold mb-1">{{ __('2. Confirmar publicação') }}</h2>
                                <p class="text-muted mb-0">{{ __('Revise os campos preenchidos automaticamente, ajuste o que precisar e finalize.') }}</p>
                            </div>

                            <form id="translationPublishForm" action="{{ route('translations.store') }}" method="POST" class="row g-3">
                                @csrf
                                <input type="hidden" name="analysis_token" value="{{ old('analysis_token', $analysisToken) }}">

                                <div class="col-md-8">
                                    <label class="form-label">{{ __('Título') }}</label>
                                    <input type="text" name="title" class="form-control" maxlength="120" value="{{ old('title', $suggested['title'] ?? '') }}" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">{{ __('Visibilidade') }}</label>
                                    <select name="visibility" class="form-select">
                                        <option value="public" {{ old('visibility', $suggested['visibility'] ?? 'public') === 'public' ? 'selected' : '' }}>{{ __('Público') }}</option>
                                        <option value="private" {{ old('visibility', $suggested['visibility'] ?? 'public') === 'private' ? 'selected' : '' }}>{{ __('Privado') }}</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">TitleID</label>
                                    <input type="text" name="titleid" class="form-control" maxlength="16" value="{{ old('titleid', $suggested['titleid'] ?? '') }}" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label d-block">{{ __('Tipo do pacote') }}</label>
                                    <div class="form-check form-switch mt-2">
                                        <input type="checkbox" class="form-check-input" id="translationHasDubbing" name="has_dubbing" value="1" @checked(old('has_dubbing', $suggested['has_dubbing'] ?? false))>
                                        <label class="form-check-label" for="translationHasDubbing">{{ __('Inclui dublagem') }}</label>
                                    </div>
                                    <div class="form-hint mt-1">{{ __('Permite oferecer uma variante separada do mesmo TitleID quando o pacote também traz vozes/dublagem.') }}</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Build label</label>
                                    <input type="text" name="build_label" class="form-control" maxlength="120" value="{{ old('build_label', $suggested['build_label'] ?? '') }}" placeholder="Ex: v1.2.0">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">{{ __('Notas de compatibilidade') }}</label>
                                    <input type="text" name="compat_notes" class="form-control" maxlength="800" value="{{ old('compat_notes', $suggested['compat_notes'] ?? '') }}">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">{{ __('BIDs compatíveis') }} <span class="text-muted">{{ __('(opcional)') }}</span></label>
                                    <textarea name="compatible_build_ids" rows="4" class="form-control">{{ old('compatible_build_ids', $suggested['compatible_build_ids'] ?? '') }}</textarea>
                                    <div class="form-hint mt-1">
                                        @if(($suggested['known_build_count'] ?? 0) > 0)
                                            {{ $suggested['known_build_count'] }} {{ __('BID(s) foram encontrados em') }} <code>module_builds</code> {{ __('para esse TitleID e preenchidos como sugestão.') }}
                                        @else
                                            {{ __('Nenhum BID conhecido foi encontrado internamente. Você pode publicar só com o') }} <code>TitleID</code>.
                                        @endif
                                    </div>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">{{ __('Descrição') }}</label>
                                    <textarea name="description" rows="4" class="form-control" maxlength="2000">{{ old('description', $suggested['description'] ?? '') }}</textarea>
                                </div>
                                <div class="col-12">
                                    <div id="translationPublishProgress" class="publish-progress-card rounded-4 p-3">
                                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-2">
                                            <div>
                                                <div class="upload-progress-label">{{ __('Publicando tradução...') }}</div>
                                                <div id="translationPublishStatus" class="publish-progress-status">
                                                    {{ __('Preparando os arquivos para salvar.') }}
                                                </div>
                                            </div>
                                            <div id="translationPublishPercent" class="fw-bold text-primary">5%</div>
                                        </div>
                                        <div id="translationPublishProgressShell" class="progress mb-3" role="progressbar" aria-label="{{ __('Status da publicação') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="5">
                                            <div id="translationPublishBar" class="progress-bar progress-bar-striped progress-bar-animated bg-success" style="width: 5%"></div>
                                        </div>
                                        <div class="publish-progress-steps">
                                            <span class="publish-step is-active" data-publish-step="prepare"><i class="bi bi-hourglass-split"></i> {{ __('Preparando') }}</span>
                                            <span class="publish-step" data-publish-step="normalize"><i class="bi bi-box-seam"></i> {{ __('Normalizando') }}</span>
                                            <span class="publish-step" data-publish-step="save"><i class="bi bi-hdd"></i> {{ __('Salvando') }}</span>
                                            <span class="publish-step" data-publish-step="finish"><i class="bi bi-check2-circle"></i> {{ __('Finalizando') }}</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-12 d-flex justify-content-end">
                                    <button id="translationPublishSubmit" class="btn btn-primary">
                                        <i class="bi bi-cloud-upload me-1"></i> {{ __('Disponibilizar tradução') }}
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                @endif
            @endif
        </div>
    </div>
@endsection

@push('script-page')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const analyzeForm = document.getElementById('translationAnalyzeForm');

            if (analyzeForm) {
                const chunkUploadUrl = @json(route('translations.analyze.chunk'));
                const chunkCompleteUrl = @json(route('translations.analyze.complete'));
                const submitButton = document.getElementById('translationAnalyzeSubmit');
                const progressCard = document.getElementById('translationUploadProgress');
                const progressStatus = document.getElementById('translationUploadStatus');
                const progressPercent = document.getElementById('translationUploadPercent');
                const progressBar = document.getElementById('translationUploadBar');
                const progressShell = document.getElementById('translationUploadProgressShell');
                const fileInput = analyzeForm.querySelector('input[type="file"][name="archive_file"]');
                const originalButtonHtml = submitButton ? submitButton.innerHTML : '';
                let processingTimer = null;

                const setBusy = function (busy) {
                    if (!submitButton) {
                        return;
                    }

                    submitButton.disabled = busy;
                    submitButton.innerHTML = busy
                        ? '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Enviando...'
                        : originalButtonHtml;
                };

                const setProgress = function (percent, message) {
                    const safePercent = Math.max(0, Math.min(100, percent));

                    if (progressCard) {
                        progressCard.classList.add('is-visible');
                    }

                    if (progressBar) {
                        progressBar.style.width = safePercent + '%';
                    }

                    if (progressPercent) {
                        progressPercent.textContent = Math.round(safePercent) + '%';
                    }

                    if (progressShell) {
                        progressShell.setAttribute('aria-valuenow', String(Math.round(safePercent)));
                    }

                    if (progressStatus && message) {
                        progressStatus.textContent = message;
                    }
                };

                const startProcessingState = function () {
                    if (processingTimer) {
                        window.clearInterval(processingTimer);
                    }

                    let dots = 0;
                    processingTimer = window.setInterval(function () {
                        dots = (dots + 1) % 4;
                        if (progressStatus) {
                            progressStatus.textContent = 'Upload concluído. Validando o pacote no servidor' + '.'.repeat(dots);
                        }
                    }, 450);
                };

                const stopProcessingState = function () {
                    if (processingTimer) {
                        window.clearInterval(processingTimer);
                        processingTimer = null;
                    }
                };

                const resetAnalyzeState = function () {
                    stopProcessingState();
                    setBusy(false);
                    setProgress(0, 'Pronto para uma nova tentativa.');
                };

                if (fileInput) {
                    fileInput.addEventListener('click', function () {
                        this.value = '';
                    });

                    fileInput.addEventListener('change', function () {
                        if (this.files && this.files.length > 0) {
                            const selectedFile = this.files[0];
                            const sizeMb = (selectedFile.size / 1024 / 1024).toFixed(1);
                            setProgress(0, 'Arquivo selecionado: ' + selectedFile.name + ' (' + sizeMb + ' MB).');
                        } else {
                            resetAnalyzeState();
                        }
                    });
                }

                analyzeForm.addEventListener('submit', function (event) {
                    const hasFile = fileInput && fileInput.files && fileInput.files.length > 0;

                    if (!hasFile) {
                        setProgress(0, 'Selecione um ZIP, RAR ou outro pacote suportado antes de analisar.');
                        return;
                    }

                    event.preventDefault();
                    setBusy(true);
                    stopProcessingState();
                    setProgress(0, 'Iniciando upload...');

                    const csrfToken = analyzeForm.querySelector('input[name="_token"]')?.value || '';
                    const titleInput = analyzeForm.querySelector('input[name="titleid"]');
                    const selectedFile = fileInput.files[0];
                    const chunkSize = 1024 * 1024; // 1 MiB
                    const totalChunks = Math.max(1, Math.ceil(selectedFile.size / chunkSize));
                    const uploadToken = (window.crypto && window.crypto.randomUUID)
                        ? window.crypto.randomUUID().replace(/[^A-Za-z0-9\-_]/g, '')
                        : (Date.now().toString(36) + Math.random().toString(36).slice(2));

                    (async function () {
                        try {
                            let uploadedBytes = 0;

                            for (let index = 0; index < totalChunks; index++) {
                                const start = index * chunkSize;
                                const end = Math.min(start + chunkSize, selectedFile.size);
                                const chunkBlob = selectedFile.slice(start, end);

                                const chunkForm = new FormData();
                                chunkForm.append('_token', csrfToken);
                                chunkForm.append('upload_token', uploadToken);
                                chunkForm.append('chunk_index', String(index));
                                chunkForm.append('total_chunks', String(totalChunks));
                                chunkForm.append('archive_name', selectedFile.name);
                                chunkForm.append('chunk', chunkBlob, selectedFile.name + '.part' + index);

                                const resp = await fetch(chunkUploadUrl, {
                                    method: 'POST',
                                    headers: {
                                        'X-Requested-With': 'XMLHttpRequest',
                                        'Accept': 'application/json'
                                    },
                                    credentials: 'same-origin',
                                    body: chunkForm
                                });

                                if (!resp.ok) {
                                    let msg = 'Falha ao enviar parte do arquivo.';
                                    try {
                                        const payload = await resp.json();
                                        if (payload && payload.message) {
                                            msg = payload.message;
                                        }
                                    } catch (_) {}
                                    throw new Error(msg);
                                }

                                uploadedBytes += (end - start);
                                const percent = (uploadedBytes / selectedFile.size) * 100;
                                const uploadedMb = (uploadedBytes / 1024 / 1024).toFixed(1);
                                const totalMb = (selectedFile.size / 1024 / 1024).toFixed(1);
                                setProgress(percent, 'Enviados ' + uploadedMb + ' MB de ' + totalMb + ' MB.');
                            }

                            setProgress(100, 'Upload concluído. Validando o pacote no servidor...');
                            startProcessingState();

                            const completeForm = new FormData();
                            completeForm.append('_token', csrfToken);
                            completeForm.append('upload_token', uploadToken);
                            completeForm.append('titleid', (titleInput?.value || '').trim());

                            const completeResp = await fetch(chunkCompleteUrl, {
                                method: 'POST',
                                headers: {
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'Accept': 'application/json'
                                },
                                credentials: 'same-origin',
                                body: completeForm
                            });

                            const payload = await completeResp.json().catch(() => ({}));
                            stopProcessingState();
                            setBusy(false);

                            if (!completeResp.ok) {
                                throw new Error(payload.message || ('O servidor respondeu com erro (' + completeResp.status + ').'));
                            }

                            const redirectUrl = payload.redirect_url || (analyzeForm.getAttribute('action') || window.location.href);
                            window.location.href = redirectUrl;
                        } catch (error) {
                            stopProcessingState();
                            setBusy(false);
                            setProgress(100, (error && error.message) ? error.message : 'Falha no envio em partes.');
                        }
                    })();
                });
            }

            const publishForm = document.getElementById('translationPublishForm');
            if (publishForm) {
                const publishButton = document.getElementById('translationPublishSubmit');
                const publishProgressCard = document.getElementById('translationPublishProgress');
                const publishStatus = document.getElementById('translationPublishStatus');
                const publishPercent = document.getElementById('translationPublishPercent');
                const publishBar = document.getElementById('translationPublishBar');
                const publishShell = document.getElementById('translationPublishProgressShell');
                const publishSteps = Array.from(document.querySelectorAll('[data-publish-step]'));
                const originalPublishButtonHtml = publishButton ? publishButton.innerHTML : '';
                let publishTimer = null;
                let publishPercentValue = 5;
                let publishStepIndex = 0;

                const publishStepStates = [
                    { key: 'prepare', percent: 14, message: 'Conferindo os dados finais antes de publicar.' },
                    { key: 'normalize', percent: 42, message: 'Normalizando a estrutura do pacote para atmosphere/contents.' },
                    { key: 'save', percent: 74, message: 'Salvando arquivos e atualizando os registros da tradução.' },
                    { key: 'finish', percent: 92, message: 'Finalizando a publicação e preparando o redirecionamento.' }
                ];

                const setPublishBusy = function (busy) {
                    if (!publishButton) {
                        return;
                    }

                    publishButton.disabled = busy;
                    publishButton.innerHTML = busy
                        ? '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Publicando...'
                        : originalPublishButtonHtml;
                };

                const setPublishProgress = function (percent, message, activeStepKey) {
                    const safePercent = Math.max(0, Math.min(100, percent));

                    if (publishProgressCard) {
                        publishProgressCard.classList.add('is-visible');
                    }

                    if (publishBar) {
                        publishBar.style.width = safePercent + '%';
                    }

                    if (publishPercent) {
                        publishPercent.textContent = Math.round(safePercent) + '%';
                    }

                    if (publishShell) {
                        publishShell.setAttribute('aria-valuenow', String(Math.round(safePercent)));
                    }

                    if (publishStatus && message) {
                        publishStatus.textContent = message;
                    }

                    publishSteps.forEach(function (stepNode) {
                        stepNode.classList.toggle('is-active', stepNode.getAttribute('data-publish-step') === activeStepKey);
                    });
                };

                const startPublishProgress = function () {
                    if (publishTimer) {
                        window.clearInterval(publishTimer);
                    }

                    publishPercentValue = 5;
                    publishStepIndex = 0;
                    setPublishProgress(
                        publishStepStates[0].percent,
                        publishStepStates[0].message,
                        publishStepStates[0].key
                    );
                    publishPercentValue = publishStepStates[0].percent;

                    publishTimer = window.setInterval(function () {
                        const nextStep = publishStepStates[Math.min(publishStepIndex + 1, publishStepStates.length - 1)];

                        if (publishPercentValue < nextStep.percent) {
                            publishPercentValue += 1;
                            setPublishProgress(
                                publishPercentValue,
                                publishStepStates[publishStepIndex].message,
                                publishStepStates[publishStepIndex].key
                            );
                            return;
                        }

                        if (publishStepIndex < publishStepStates.length - 1) {
                            publishStepIndex += 1;
                            setPublishProgress(
                                publishStepStates[publishStepIndex].percent,
                                publishStepStates[publishStepIndex].message,
                                publishStepStates[publishStepIndex].key
                            );
                            publishPercentValue = publishStepStates[publishStepIndex].percent;
                        }
                    }, 900);
                };

                publishForm.addEventListener('submit', function () {
                    setPublishBusy(true);
                    startPublishProgress();
                });
            }
        });
    </script>
@endpush
