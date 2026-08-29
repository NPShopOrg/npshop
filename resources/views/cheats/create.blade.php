@extends('layouts.admin')

@section('title', __('Enviar cheat'))
@section('breadcrumb', __('Comunidade / Cheats / Enviar'))

@section('content')
    <div class="row cheats-shell">
        <div class="col-12">
            @include('partials.library_theme')

            <a href="{{ route('cheats.manage') }}" class="btn btn-sm btn-light border rounded-pill mb-3">
                <i class="bi bi-arrow-left me-1"></i> {{ __('Voltar aos cheats') }}
            </a>

            @if($errors->any())
                <div class="alert alert-danger border-0 shadow-sm rounded-4 mb-4">
                    <ul class="mb-0">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="mb-3">
                        <h1 class="h4 fw-bold mb-1">{{ __('Enviar cheat') }}</h1>
                        <p class="text-muted small mb-0">{{ __('Cadastre manualmente ou importe `.txt`/`.zip` com blocos `[Nome do Cheat]`.') }}</p>
                    </div>

                    <form action="{{ route('cheats.store') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label">{{ __('Título base (opcional)') }}</label>
                                <input type="text" name="title" class="form-control" maxlength="120" value="{{ old('title') }}">
                                <small class="text-muted">{{ __('Se vazio, tentamos inferir pelo `titleid`/nome do jogo e nomes dos blocos.') }}</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Visibilidade') }}</label>
                                <select name="visibility" class="form-select">
                                    <option value="public" {{ old('visibility', 'public') === 'public' ? 'selected' : '' }}>{{ __('Público') }}</option>
                                    <option value="private" {{ old('visibility') === 'private' ? 'selected' : '' }}>{{ __('Privado') }}</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">TitleID</label>
                                <input type="text" name="titleid" class="form-control" maxlength="80" value="{{ old('titleid') }}" placeholder="0100XXXXXXXXXXXX" data-cheat-titleid-input>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('PID / BuildID (opcional)') }}</label>
                                <input type="text" name="pid" class="form-control" maxlength="80" value="{{ old('pid') }}" data-cheat-pid-input>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Categoria') }}</label>
                                <input type="text" name="category" class="form-control" maxlength="80" value="{{ old('category') }}" placeholder="{{ __('Ex: HP infinito') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">{{ __('Jogo (busca por nome)') }}</label>
                                <input type="text" class="form-control" maxlength="120" value="{{ old('game_title') }}" placeholder="{{ __('Ex: Zelda Tears of the Kingdom') }}" data-cheat-game-lookup list="cheat-game-lookup-list">
                                <datalist id="cheat-game-lookup-list"></datalist>
                                <input type="hidden" name="game_title" value="{{ old('game_title') }}" data-cheat-game-title-hidden>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">BID (build label)</label>
                                <input type="text" name="build_label" class="form-control" maxlength="120" value="{{ old('build_label') }}" placeholder="Ex: 3CA12DFAAF9C82DA" data-cheat-build-input>
                                <div class="small text-muted mt-1" data-cheat-build-hint>Se vazio, tentamos inferir de `@build`, `@pid` ou nome do `.txt`.</div>
                                <div class="mt-2 d-flex flex-wrap gap-2" data-cheat-build-suggestions></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">{{ __('Plataforma') }}</label>
                                <input type="text" name="game_platform" class="form-control" maxlength="60" value="{{ old('game_platform', 'Switch') }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label">{{ __('Notas de compatibilidade') }}</label>
                                <input type="text" name="compat_notes" class="form-control" maxlength="800" value="{{ old('compat_notes') }}" placeholder="{{ __('Firmware, versão, observações') }}">
                            </div>
                            <div class="col-12">
                                <label class="form-label">{{ __('Descrição') }}</label>
                                <textarea name="description" rows="3" class="form-control" maxlength="2000">{{ old('description') }}</textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label">{{ __('Código / cheat manual') }}</label>
                                <textarea name="code_snippet" rows="7" class="form-control" placeholder="[Infinite HP]&#10;04000000 12345678 00000063">{{ old('code_snippet') }}</textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label">{{ __('Importar arquivo') }}</label>
                                <input type="file" name="cheats_file" class="form-control" accept=".txt,.zip,text/plain,application/zip,application/x-zip-compressed" data-cheat-file-input>
                                <small class="text-muted">{{ __('Aceita `.txt` único ou `.zip` com vários `.txt`, no mesmo padrão do backfill.') }}</small>
                            </div>
                            <div class="col-12">
                                <div class="alert alert-light border rounded-4 small mb-0" data-cheat-preview-box>
                                    <div class="fw-semibold mb-1">{{ __('Prévia da importação') }}</div>
                                    <div class="text-muted" data-cheat-preview-text>{{ __('Nenhum arquivo analisado ainda.') }}</div>
                                    <div class="text-muted mt-1">{{ __('Metadados suportados por bloco:') }} <code>@build:</code>, <code>@pid:</code>, <code>@titleid:</code>, <code>@category:</code>, <code>@description:</code>.</div>
                                    <div class="mt-2 d-flex flex-wrap gap-2" data-cheat-preview-list></div>
                                    <div class="mt-2 d-grid gap-1" data-cheat-compat-list></div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-2 mt-4">
                            <a href="{{ route('cheats.manage') }}" class="btn btn-outline-secondary">{{ __('Cancelar') }}</a>
                            <button class="btn btn-primary">{{ __('Enviar cheat') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script-page')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const fileInput = document.querySelector('[data-cheat-file-input]');
            const codeInput = document.querySelector('textarea[name="code_snippet"]');
            const previewText = document.querySelector('[data-cheat-preview-text]');
            const previewList = document.querySelector('[data-cheat-preview-list]');
            const compatList = document.querySelector('[data-cheat-compat-list]');
            const gameLookupInput = document.querySelector('[data-cheat-game-lookup]');
            const gameLookupList = document.getElementById('cheat-game-lookup-list');
            const gameTitleHidden = document.querySelector('[data-cheat-game-title-hidden]');
            const titleIdInput = document.querySelector('[data-cheat-titleid-input]');
            const buildInput = document.querySelector('[data-cheat-build-input]');
            const pidInput = document.querySelector('[data-cheat-pid-input]');
            const buildSuggestions = document.querySelector('[data-cheat-build-suggestions]');
            const buildHint = document.querySelector('[data-cheat-build-hint]');
            const gameSearchUrl = @json(route('cheats.tools.games'));
            const buildSearchUrl = @json(route('cheats.tools.builds'));
            const analyzeUploadUrl = @json(route('cheats.analyze'));
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const gameLookupOptions = new Map();
            let gameLookupTimeout = null;
            let buildLookupTimeout = null;

            function parsePreview(content) {
                const normalized = String(content || '').replace(/^\uFEFF/, '').trim();
                if (!normalized) {
                    return { total: 0, names: [] };
                }

                const names = [];
                normalized.split(/\r?\n/).forEach((line) => {
                    const match = line.trim().match(/^\[(.+)\]\s*$/);
                    if (match) {
                        names.push(match[1].trim());
                    }
                });

                if (!names.length) {
                    return { total: 1, names: [] };
                }

                return { total: names.length, names: names.slice(0, 8) };
            }

            function renderPreviewNames(names, total) {
                if (!previewList) {
                    return;
                }

                previewList.innerHTML = '';
                names.forEach((name) => {
                    const chip = document.createElement('span');
                    chip.className = 'badge rounded-pill text-bg-secondary';
                    chip.textContent = name;
                    previewList.appendChild(chip);
                });

                if (total > names.length) {
                    const extra = document.createElement('span');
                    extra.className = 'badge rounded-pill text-bg-light border text-muted';
                    extra.textContent = `+${total - names.length} outros`;
                    previewList.appendChild(extra);
                }
            }

            function updatePreview(content, sourceLabel) {
                if (!previewText) {
                    return;
                }

                const parsed = parsePreview(content);
                const total = parsed.total;
                if (!total) {
                    previewText.textContent = 'Nenhum arquivo analisado ainda.';
                    renderPreviewNames([], 0);
                    return;
                }

                previewText.textContent = `${total} cheat(s) detectado(s) via ${sourceLabel}.`;
                renderPreviewNames(parsed.names, total);
                if (compatList) {
                    compatList.innerHTML = '';
                }
            }

            function normalizeTitleId(value) {
                const match = String(value || '').toUpperCase().match(/([A-F0-9]{16})/);
                return match ? match[1] : '';
            }

            function normalizeBuildId(value) {
                const match = String(value || '').toUpperCase().match(/([A-F0-9]{16})/);
                return match ? match[1] : '';
            }

            function updateBuildSuggestions(items) {
                if (!buildSuggestions) {
                    return;
                }
                buildSuggestions.innerHTML = '';

                if (!Array.isArray(items) || items.length === 0) {
                    if (buildHint) {
                        buildHint.textContent = 'Sem BIDs compatíveis encontrados para este TitleID.';
                    }
                    return;
                }

                if (buildHint) {
                    buildHint.textContent = `BIDs compatíveis encontrados: ${items.length}. Clique para preencher.`;
                }

                items.slice(0, 16).forEach((bid) => {
                    const chip = document.createElement('button');
                    chip.type = 'button';
                    chip.className = 'btn btn-sm btn-outline-secondary';
                    chip.textContent = bid;
                    chip.addEventListener('click', function () {
                        if (buildInput && !buildInput.value.trim()) {
                            buildInput.value = bid;
                        }
                        if (pidInput && !pidInput.value.trim()) {
                            pidInput.value = bid;
                        }
                    });
                    buildSuggestions.appendChild(chip);
                });
            }

            function inferMetaFromText(content, fileName) {
                const text = String(content || '');
                const lines = text.split(/\r?\n/);
                let inferredTitleId = '';
                let inferredBid = '';

                lines.forEach((line) => {
                    const titleMatch = line.trim().match(/^@titleid\s*:\s*(.+)$/i);
                    if (!inferredTitleId && titleMatch) {
                        inferredTitleId = normalizeTitleId(titleMatch[1]);
                    }

                    const bidMatch = line.trim().match(/^@(build|build_label|pid)\s*:\s*(.+)$/i);
                    if (!inferredBid && bidMatch) {
                        inferredBid = normalizeBuildId(bidMatch[2]);
                    }
                });

                const baseName = String(fileName || '').replace(/\.[^.]+$/, '');
                if (!inferredBid) {
                    inferredBid = normalizeBuildId(baseName);
                }

                return { inferredTitleId, inferredBid };
            }

            function applyInferredMeta(meta) {
                if (!meta) {
                    return;
                }
                if (titleIdInput && !titleIdInput.value.trim() && meta.inferredTitleId) {
                    titleIdInput.value = meta.inferredTitleId;
                    fetchBuildsForTitle(meta.inferredTitleId);
                }
                if (buildInput && !buildInput.value.trim() && meta.inferredBid) {
                    buildInput.value = meta.inferredBid;
                }
                if (pidInput && !pidInput.value.trim() && meta.inferredBid) {
                    pidInput.value = meta.inferredBid;
                }
            }

            function fetchBuildsForTitle(rawTitleId) {
                const titleId = normalizeTitleId(rawTitleId);
                if (!titleId) {
                    updateBuildSuggestions([]);
                    return;
                }

                if (buildLookupTimeout) {
                    clearTimeout(buildLookupTimeout);
                }
                buildLookupTimeout = setTimeout(async function () {
                    try {
                        const response = await fetch(`${buildSearchUrl}?titleid=${encodeURIComponent(titleId)}`, {
                            headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        });
                        if (!response.ok) {
                            updateBuildSuggestions([]);
                            return;
                        }
                        const payload = await response.json();
                        const bids = Array.isArray(payload?.bids) ? payload.bids : [];
                        updateBuildSuggestions(bids);
                    } catch (_) {
                        updateBuildSuggestions([]);
                    }
                }, 150);
            }

            async function analyzeUploadOnServer(file) {
                if (!file || !analyzeUploadUrl || !csrfToken) {
                    return null;
                }

                const form = new FormData();
                form.append('cheats_file', file);
                form.append('title', document.querySelector('input[name="title"]')?.value || '');

                const response = await fetch(analyzeUploadUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: form,
                });

                if (!response.ok) {
                    return null;
                }

                return response.json();
            }

            function applyServerAnalysis(payload) {
                if (!payload || payload.ok !== true) {
                    return;
                }

                const total = Number(payload.total_entries || 0);
                const titleIds = Array.isArray(payload.titleids) ? payload.titleids : [];
                const bids = Array.isArray(payload.bids) ? payload.bids : [];
                const sample = Array.isArray(payload.sample) ? payload.sample : [];

                if (previewText) {
                    if (total > 0) {
                        previewText.textContent = `${total} cheat(s) detectado(s) pelo servidor. TitleIDs: ${titleIds.length}. BIDs detectados: ${bids.length}.`;
                    } else {
                        previewText.textContent = 'Nenhum bloco de cheat válido detectado no arquivo.';
                    }
                }

                renderPreviewNames(
                    sample
                        .map((item) => String(item?.title || '').trim())
                        .filter(Boolean)
                        .slice(0, 8),
                    total
                );

                if (compatList) {
                    compatList.innerHTML = '';
                    sample.slice(0, 12).forEach((item) => {
                        const row = document.createElement('div');
                        row.className = 'small d-flex justify-content-between align-items-center border rounded px-2 py-1 bg-white';

                        const left = document.createElement('span');
                        const title = String(item?.title || 'Cheat').trim();
                        const titleId = String(item?.titleid || '').trim();
                        const bid = String(item?.bid || '').trim();
                        left.textContent = `${title}${titleId ? ` | ${titleId}` : ''}${bid ? ` | ${bid}` : ''}`;

                        const status = document.createElement('span');
                        const compatible = item?.compatible;
                        if (compatible === true) {
                            status.className = 'badge text-bg-success';
                            status.textContent = 'compatível';
                        } else if (compatible === false) {
                            status.className = 'badge text-bg-danger';
                            status.textContent = 'incompatível';
                        } else {
                            status.className = 'badge text-bg-secondary';
                            status.textContent = 'sem referência';
                        }

                        row.appendChild(left);
                        row.appendChild(status);
                        compatList.appendChild(row);
                    });
                }

                if (titleIdInput && !titleIdInput.value.trim() && titleIds.length === 1) {
                    titleIdInput.value = titleIds[0];
                    fetchBuildsForTitle(titleIds[0]);
                }

                if (buildInput && !buildInput.value.trim() && bids.length === 1) {
                    buildInput.value = bids[0];
                }
                if (pidInput && !pidInput.value.trim() && bids.length === 1) {
                    pidInput.value = bids[0];
                }

                if (titleIds.length === 1) {
                    const byTitle = payload.compatible_bids_by_titleid || {};
                    const compatible = Array.isArray(byTitle[titleIds[0]]) ? byTitle[titleIds[0]] : [];
                    if (compatible.length) {
                        updateBuildSuggestions(compatible);
                    }
                }
            }

            async function searchGames(rawQuery) {
                const query = String(rawQuery || '').trim();
                if (!gameLookupList) {
                    return;
                }
                gameLookupList.innerHTML = '';
                gameLookupOptions.clear();

                if (query.length < 2) {
                    return;
                }

                try {
                    const response = await fetch(`${gameSearchUrl}?q=${encodeURIComponent(query)}`, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    if (!response.ok) {
                        return;
                    }

                    const payload = await response.json();
                    const items = Array.isArray(payload?.items) ? payload.items : [];
                    items.slice(0, 20).forEach((item) => {
                        const titleId = normalizeTitleId(item.titleid || '');
                        if (!titleId) {
                            return;
                        }

                        const title = String(item.title || '').trim() || titleId;
                        const label = `${title} (${titleId})`;
                        const option = document.createElement('option');
                        option.value = label;
                        gameLookupList.appendChild(option);
                        gameLookupOptions.set(label, { titleid: titleId, title });
                    });
                } catch (_) {
                    // ignore network errors on lookup
                }
            }

            if (codeInput) {
                codeInput.addEventListener('input', function () {
                    if (fileInput && fileInput.files && fileInput.files.length > 0) {
                        return;
                    }
                    updatePreview(codeInput.value, 'texto manual');
                });

                if (codeInput.value.trim() !== '') {
                    updatePreview(codeInput.value, 'texto manual');
                }
            }

            if (fileInput) {
                fileInput.addEventListener('change', async function () {
                    const file = fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
                    if (!file) {
                        updatePreview(codeInput ? codeInput.value : '', 'texto manual');
                        return;
                    }

                    if (file.name.toLowerCase().endsWith('.zip')) {
                        if (previewText) {
                            previewText.textContent = `Arquivo ${file.name} selecionado. Analisando no servidor...`;
                        }
                        renderPreviewNames([], 0);
                    }

                    const serverAnalysis = await analyzeUploadOnServer(file);
                    if (serverAnalysis && serverAnalysis.ok) {
                        applyServerAnalysis(serverAnalysis);
                    }

                    if (!file.name.toLowerCase().endsWith('.zip')) {
                        const reader = new FileReader();
                        reader.onload = function (event) {
                            const content = String(event.target?.result || '');
                            if (!(serverAnalysis && serverAnalysis.ok)) {
                                updatePreview(content, `arquivo ${file.name}`);
                            }
                            applyInferredMeta(inferMetaFromText(content, file.name));
                        };
                        reader.onerror = function () {
                            if (previewText) {
                                previewText.textContent = 'Não foi possível ler o arquivo selecionado.';
                            }
                        };
                        reader.readAsText(file);
                    }
                });
            }

            if (titleIdInput) {
                titleIdInput.addEventListener('input', function () {
                    const normalized = normalizeTitleId(titleIdInput.value);
                    if (normalized && normalized !== titleIdInput.value.trim().toUpperCase()) {
                        titleIdInput.value = normalized;
                    }
                    fetchBuildsForTitle(normalized);
                });

                if (titleIdInput.value.trim() !== '') {
                    titleIdInput.value = normalizeTitleId(titleIdInput.value) || titleIdInput.value.trim().toUpperCase();
                    fetchBuildsForTitle(titleIdInput.value);
                }
            }

            if (gameLookupInput) {
                gameLookupInput.addEventListener('input', function () {
                    if (gameLookupTimeout) {
                        clearTimeout(gameLookupTimeout);
                    }
                    gameLookupTimeout = setTimeout(function () {
                        searchGames(gameLookupInput.value);
                    }, 160);
                });

                gameLookupInput.addEventListener('change', function () {
                    const selected = gameLookupOptions.get(gameLookupInput.value);
                    if (selected) {
                        if (titleIdInput) {
                            titleIdInput.value = selected.titleid;
                            fetchBuildsForTitle(selected.titleid);
                        }
                        if (gameTitleHidden) {
                            gameTitleHidden.value = selected.title;
                        }
                        return;
                    }

                    const inferredTitleId = normalizeTitleId(gameLookupInput.value);
                    if (inferredTitleId && titleIdInput) {
                        titleIdInput.value = inferredTitleId;
                        fetchBuildsForTitle(inferredTitleId);
                    }
                    if (gameTitleHidden) {
                        const stripped = gameLookupInput.value.replace(/\([A-F0-9]{16}\)\s*$/i, '').trim();
                        gameTitleHidden.value = stripped;
                    }
                });
            }
        });
    </script>
@endpush
