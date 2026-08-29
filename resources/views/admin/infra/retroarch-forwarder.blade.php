@extends('layouts.admin')

@section('title', __('Forwarder RetroArch'))
@section('breadcrumb', __('Admin / Infraestrutura / Forwarder RetroArch'))

@section('content')
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <h4 class="fw-bold mb-2">{{ __('Gerar NSP Injector + Forwarder (RetroArch)') }}</h4>
        <p class="text-muted mb-0">{{ __('Fluxo interno para gerar atalho com RetroArch e publicar ROM vinculada no mesmo TITLEID. Saída em') }} <code>games/{TITLEID}/base/{TITLEID}.nsp</code> {{ __('e') }} <code>games/{TITLEID}/roms/*</code>.</p>
    </div>
</div>

@if(!$ntonInstalled)
    <div class="alert alert-warning mb-3">
        {{ __('`nton` não encontrado no servidor. Instale antes de usar:') }} <code>pip install nton</code>.
    </div>
@endif

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger" style="white-space: pre-wrap">{{ session('error') }}</div>
@endif

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <h5 class="fw-bold mb-3">{{ __('Gerar Forwarder') }}</h5>

        <form method="POST" action="{{ route('admin.infra.retroarch-forwarder.build') }}" enctype="multipart/form-data" class="row g-3" id="fwForm">
            @csrf

            <div class="col-12 col-lg-4">
                <label class="form-label">{{ __('Console') }}</label>
                <select name="console" id="consoleSelect" class="form-select" required>
                    <option value="">{{ __('Selecionar console') }}</option>
                    @foreach($consoles as $slug => $console)
                        <option value="{{ $slug }}" {{ old('console') === $slug ? 'selected' : '' }}>{{ $console['label'] ?? strtoupper($slug) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-lg-8">
                <label class="form-label">{{ __('Caminho da ROM no SD (Switch)') }}</label>
                <input type="text" name="rom_sdmc_path" id="romSdmcPath" class="form-control" value="{{ old('rom_sdmc_path') }}" placeholder="/roms/gba/pokemon.gba" readonly>
                <div class="form-text">{{ __('Heurística por extensão da ROM sugere console automaticamente e tenta buscar metadados.') }}</div>
            </div>

            <div class="col-12 col-lg-4">
                <label class="form-label">{{ __('Enviar ROM') }}</label>
                <input type="file" name="rom_file" id="romFileInput" class="form-control" required>
                <div class="form-text">{{ __('Obrigatório. A ROM será vinculada ao TITLEID gerado.') }}</div>
            </div>

            <div class="col-12 col-lg-4">
                <label class="form-label">{{ __('Nome do Forwarder') }}</label>
                <input type="text" name="forwarder_name" class="form-control" value="{{ old('forwarder_name') }}" placeholder="Pokémon Emerald">
            </div>

            <div class="col-12 col-lg-4">
                <label class="form-label">{{ __('Publisher') }}</label>
                <input type="text" name="forwarder_publisher" class="form-control" value="{{ old('forwarder_publisher') }}" placeholder="NPShop">
            </div>

            <div class="col-12 col-lg-6">
                <label class="form-label">{{ __('Ícone (opcional)') }}</label>
                <input type="file" name="icon_file" class="form-control" accept="image/*">
                <input type="hidden" name="icon_url" id="iconUrlInput" value="">
            </div>

            <div class="col-12 d-none" id="metaSuggestionBox">
                <div class="alert alert-light border d-flex align-items-center gap-3 mb-0">
                    <img id="metaCoverPreview" src="" alt="cover" style="width:56px;height:56px;border-radius:8px;object-fit:cover;display:none;">
                    <div class="small">
                        <div class="fw-semibold">{{ __('Sugestão de metadata detectada') }}</div>
                        <div id="metaSuggestionText" class="text-muted"></div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <button type="submit" class="btn btn-primary" {{ !$ntonInstalled ? 'disabled' : '' }}>{{ __('Gerar Injector + Forwarder') }}</button>
                <a href="{{ route('admin.infra.storage') }}" class="btn btn-outline-secondary">{{ __('Voltar para Storage & Imports') }}</a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm mb-3 mt-3">
    <div class="card-body">
        <h5 class="fw-bold mb-2">{{ __('Biblioteca de Cores (upload único)') }}</h5>
        <p class="text-muted">{{ __('Suba um bundle `.zip` do RetroArch com os cores `.nro`. O sistema detecta por nome de arquivo.') }}</p>

        <form method="POST" action="{{ route('admin.infra.retroarch-forwarder.core-upload') }}" enctype="multipart/form-data" class="row g-3 align-items-end">
            @csrf
            <div class="col-12 col-lg-9">
                <label class="form-label">{{ __('Bundle de Cores (`.zip`)') }}</label>
                <input type="file" name="core_bundle_zip" class="form-control" accept=".zip" required>
            </div>
            <div class="col-12 col-lg-3">
                <button type="submit" class="btn btn-outline-primary w-100">{{ __('Importar ZIP') }}</button>
            </div>
        </form>

        <div class="table-responsive mt-3">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>{{ __('Console') }}</th>
                        <th>{{ __('Core no SD') }}</th>
                        <th>{{ __('Status local') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($consoles as $slug => $console)
                        @php($status = $coreStatus[$slug] ?? ['exists' => false, 'size' => 0])
                        <tr>
                            <td>{{ $console['label'] ?? strtoupper($slug) }}</td>
                            <td><code>/retroarch/cores/{{ $status['filename'] ?? ($console['core_match'] ?? '') }}</code></td>
                            <td>
                                @if(!empty($status['exists']))
                                    <span class="badge bg-success">OK ({{ number_format((int) $status['size'] / 1024, 1, ',', '.') }} KB)</span>
                                @else
                                    <span class="badge bg-secondary">{{ __('Não enviado') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function () {
    const extMap = @json($extensionMap);
    const consolesCfg = @json($consoles);
    const suggestUrl = @json(route('admin.infra.retroarch-forwarder.suggest-metadata'));
    const romInput = document.getElementById('romSdmcPath');
    const romFileInput = document.getElementById('romFileInput');
    const consoleSelect = document.getElementById('consoleSelect');
    const nameInput = document.querySelector('input[name="forwarder_name"]');
    const publisherInput = document.querySelector('input[name="forwarder_publisher"]');
    const iconUrlInput = document.getElementById('iconUrlInput');
    const metaBox = document.getElementById('metaSuggestionBox');
    const metaText = document.getElementById('metaSuggestionText');
    const metaCover = document.getElementById('metaCoverPreview');
    if (!romInput || !consoleSelect || !extMap) return;

    const inferConsoleFromPath = function (value) {
        const path = String(value || '').trim().toLowerCase();
        if (!path.includes('.')) return null;
        const ext = path.split('.').pop().replace(/[^a-z0-9]/g, '');
        if (!ext) return null;
        return extMap[ext] || null;
    };

    const applySuggestion = function () {
        const inferred = inferConsoleFromPath(romInput.value);
        if (!inferred) return;
        if (consoleSelect.value === '' || consoleSelect.value !== inferred) {
            consoleSelect.value = inferred;
        }
    };

    romInput.addEventListener('blur', applySuggestion);
    romInput.addEventListener('change', applySuggestion);
    applySuggestion();

    if (romFileInput) {
        romFileInput.addEventListener('change', function () {
            const f = romFileInput.files && romFileInput.files[0] ? romFileInput.files[0] : null;
            if (!f) return;

            const cleanName = String(f.name || '').replace(/[^\w.\-() \[\]]+/g, '_').trim();
            if (!cleanName) return;

            // tenta inferir console pela extensão antes de montar path
            const ext = cleanName.includes('.') ? cleanName.split('.').pop().toLowerCase().replace(/[^a-z0-9]/g, '') : '';
            const inferred = ext && extMap[ext] ? extMap[ext] : null;
            if (inferred && consoleSelect.value !== inferred) {
                consoleSelect.value = inferred;
            }

            const selected = String(consoleSelect.value || '');
            const romDir = selected && consolesCfg[selected] && consolesCfg[selected].rom_dir ? String(consolesCfg[selected].rom_dir) : '/roms/' + (selected || 'misc');
            romInput.value = romDir.replace(/\/+$/, '') + '/' + cleanName;
            queueMetadataFetch();
        });
    }

    let suggestTimer = null;
    const fetchMetadata = async function () {
        const rom = String(romInput.value || '').trim();
        const console = String(consoleSelect.value || '').trim();
        if (!rom || !console) return;
        try {
            const res = await fetch(suggestUrl + '?console=' + encodeURIComponent(console) + '&rom_sdmc_path=' + encodeURIComponent(rom), {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            if (!res.ok) return;
            const payload = await res.json();
            if (!payload || !payload.ok) return;

            if (nameInput && (!nameInput.value || nameInput.value.trim() === '')) {
                nameInput.value = String(payload.name || '').trim();
            }
            if (publisherInput && payload.publisher && (!publisherInput.value || publisherInput.value.trim() === '')) {
                publisherInput.value = String(payload.publisher || '').trim();
            }
            if (iconUrlInput) {
                iconUrlInput.value = String(payload.cover_url || '').trim();
            }
            if (metaBox && metaText) {
                const source = payload.source ? String(payload.source) : 'heuristic';
                const serial = payload.serial_code ? (' | Serial: ' + String(payload.serial_code)) : '';
                const publisher = payload.publisher ? (' | Publisher: ' + String(payload.publisher)) : '';
                metaText.textContent = 'Nome: ' + (payload.name || '-') + publisher + (payload.cover_url ? ' | Ícone detectado' : ' | Sem ícone') + serial + ' | Fonte: ' + source;
                metaBox.classList.remove('d-none');
            }
            if (metaCover) {
                if (payload.cover_url) {
                    metaCover.src = String(payload.cover_url);
                    metaCover.style.display = 'block';
                } else {
                    metaCover.src = '';
                    metaCover.style.display = 'none';
                }
            }
        } catch (_) {
            // noop
        }
    };

    const queueMetadataFetch = function () {
        if (suggestTimer) clearTimeout(suggestTimer);
        suggestTimer = setTimeout(fetchMetadata, 400);
    };
    romInput.addEventListener('input', queueMetadataFetch);
    romInput.addEventListener('change', queueMetadataFetch);
    consoleSelect.addEventListener('change', queueMetadataFetch);
})();
</script>
@endsection
