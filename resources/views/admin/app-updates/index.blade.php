@extends('layouts.admin')

@section('title', 'Homebrew App Updates')
@section('breadcrumb', 'Homebrew App Updates')

@push('styles')
<style>
    :root {
        --release-stable-bg: #e8f1ff;
        --release-stable-fg: #0f4fa8;
        --release-beta-bg: #fff4da;
        --release-beta-fg: #8a4b00;
    }

    .admin-updates-card-grid {
        display: grid;
        gap: 1rem;
        grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
    }

    .admin-updates-card {
        border: 1px solid rgba(15, 23, 42, 0.08);
        border-radius: 0.85rem;
        background: #fff;
        box-shadow: 0 6px 20px rgba(15, 23, 42, 0.06);
    }

    .admin-updates-meta {
        display: grid;
        gap: 0.65rem;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .admin-updates-meta dt {
        margin-bottom: 0.15rem;
        font-size: 0.75rem;
        text-transform: uppercase;
        color: #64748b;
        letter-spacing: .02em;
    }

    .admin-updates-meta dd {
        margin-bottom: 0;
        font-size: 0.95rem;
        color: #0f172a;
        word-break: break-word;
    }

    .admin-updates-url {
        font-size: 0.85rem;
        color: #475569;
        word-break: break-all;
    }

    .user-picker-wrap {
        position: relative;
    }

    .user-picker-input {
        padding-left: 2.5rem;
        background-image: linear-gradient(135deg, #f8fafc, #f1f5f9);
    }

    .user-picker-avatar {
        position: absolute;
        top: 50%;
        left: .75rem;
        transform: translateY(-50%);
        width: 1.4rem;
        height: 1.4rem;
        border-radius: 50%;
        object-fit: cover;
        border: 1px solid #d1d5db;
        background: #fff;
    }

    .user-picker-list {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        z-index: 1050;
        max-height: 260px;
        overflow-y: auto;
    }

    .user-picker-item {
        display: flex;
        align-items: center;
        gap: .65rem;
    }

    .user-picker-item img {
        width: 1.9rem;
        height: 1.9rem;
        border-radius: 999px;
        object-fit: cover;
        border: 1px solid #e2e8f0;
        flex-shrink: 0;
    }

    .user-picker-item .user-picker-item-title {
        font-size: .92rem;
        color: #0f172a;
        line-height: 1.1;
    }

    .user-picker-item .user-picker-item-subtitle {
        font-size: .75rem;
        color: #64748b;
    }

    .channel-pill {
        border-radius: 999px;
        padding: .3rem .55rem;
        font-size: .72rem;
        letter-spacing: .04em;
        font-weight: 700;
    }

    .channel-pill--stable {
        background: var(--release-stable-bg);
        color: var(--release-stable-fg);
        border: 1px solid #c8dcff;
    }

    .channel-pill--beta {
        background: var(--release-beta-bg);
        color: var(--release-beta-fg);
        border: 1px solid #f3d59b;
    }

    .release-card--stable {
        border-left: 4px solid #3b82f6;
        background: #eef5ff;
        border-color: #bfdbfe;
    }

    .release-card--beta {
        border-left: 4px solid #f59e0b;
        background: #fff8e7;
        border-color: #fde68a;
    }

    .beta-user-head {
        display: flex;
        align-items: center;
        gap: .7rem;
    }

    .beta-user-avatar {
        width: 2.25rem;
        height: 2.25rem;
        border-radius: 999px;
        object-fit: cover;
        border: 1px solid #cbd5e1;
        background: #fff;
        flex-shrink: 0;
    }

    .nro-dropzone {
        position: relative;
        border: 1.5px dashed #93c5fd;
        background: #f8fbff;
        border-radius: .75rem;
        padding: .8rem;
        transition: all .18s ease;
    }

    .nro-dropzone.is-over {
        border-color: #2563eb;
        background: #eaf2ff;
    }

    .nro-dropzone input[type="file"] {
        display: block;
        width: 100%;
    }

    .nro-dropzone .nro-dropzone-title {
        font-size: .86rem;
        color: #1e3a8a;
        font-weight: 600;
    }

    .nro-dropzone .nro-dropzone-help {
        font-size: .76rem;
        color: #64748b;
    }

    @media (max-width: 767.98px) {
        .admin-updates-card-grid {
            grid-template-columns: 1fr;
        }

        .admin-updates-meta {
            grid-template-columns: 1fr;
        }
    }
</style>
@endpush

@section('content')
<div class="container-fluid">
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <h5 class="mb-2">{{ __('Canal efetivo (Stable)') }}</h5>
                    @if($effectiveStable)
                        <div class="d-flex align-items-center gap-2">
                            <strong>{{ $effectiveStable->version }}</strong>
                            <span class="channel-pill channel-pill--{{ $effectiveStable->channel === 'beta' ? 'beta' : 'stable' }}">
                                {{ strtoupper($effectiveStable->channel) }}
                            </span>
                        </div>
                        <div class="text-muted small">{{ $effectiveStable->download_url }}</div>
                    @else
                        <div class="text-muted">{{ __('Sem release ativa/publicada.') }}</div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <h5 class="mb-2">{{ __('Canal efetivo (Beta-enabled)') }}</h5>
                    @if($effectiveBeta)
                        <div class="d-flex align-items-center gap-2">
                            <strong>{{ $effectiveBeta->version }}</strong>
                            <span class="channel-pill channel-pill--{{ $effectiveBeta->channel === 'beta' ? 'beta' : 'stable' }}">
                                {{ strtoupper($effectiveBeta->channel) }}
                            </span>
                        </div>
                        <div class="text-muted small">{{ $effectiveBeta->download_url }}</div>
                    @else
                        <div class="text-muted">{{ __('Sem release ativa/publicada.') }}</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <h5 class="mb-3">{{ __('Trava de versão mínima (beta ativa)') }}</h5>
            @if($activeBetaRelease)
                <div class="small text-muted mb-2">
                    {{ __('Release beta ativa:') }} <strong>{{ $activeBetaRelease->version }}</strong>
                    · atual min supported: <strong>{{ $activeBetaRelease->min_supported_version ?: '-' }}</strong>
                    · forced: <strong>{{ $activeBetaRelease->is_forced ? __('sim') : __('nao') }}</strong>
                </div>
                <form method="POST" action="{{ route('admin.app-updates.beta.min-supported') }}">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">{{ __('Versão mínima') }}</label>
                            <input type="text" name="min_supported_version" class="form-control"
                                   value="{{ old('min_supported_version', $activeBetaRelease->min_supported_version) }}"
                                   placeholder="2.4.7">
                            <div class="form-text">{{ __('Ex.: 2.4.7 (app abaixo disso é bloqueado).') }}</div>
                        </div>
                        <div class="col-md-2 d-flex align-items-center">
                            <div class="form-check mt-4">
                                <input class="form-check-input" type="checkbox" name="is_forced" value="1" id="beta_min_forced" checked>
                                <label class="form-check-label" for="beta_min_forced">{{ __('Forçar update') }}</label>
                            </div>
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <button class="btn btn-warning w-100" type="submit" name="action" value="set">{{ __('Definir trava na beta ativa') }}</button>
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <button class="btn btn-outline-secondary w-100" type="submit" name="action" value="clear">{{ __('Limpar trava da beta ativa') }}</button>
                        </div>
                    </div>
                </form>
            @else
                <div class="text-muted">{{ __('Sem release beta ativa para aplicar trava.') }}</div>
            @endif
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <h5 class="mb-3">{{ __('HomebrewUpdate (build automatico)') }}</h5>
            <form method="POST" action="{{ route('admin.app-updates.homebrewupdate.build') }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label">{{ __('Proxima versao permitida') }}</label>
                        <select name="version_key" class="form-select" required>
                            @foreach($nextVersionOptions as $opt)
                                <option value="{{ $opt['key'] }}">{{ $opt['label'] }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('Fluxo incremental fixo: sem versao aleatoria.') }}</div>
                    </div>
                    <div class="col-md-2 d-flex align-items-center">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="run_pull" value="1" id="hb_build_pull" checked>
                            <label class="form-check-label" for="hb_build_pull">{{ __('Dar git pull') }}</label>
                        </div>
                    </div>
                    <div class="col-md-2 d-flex align-items-center">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="hb_build_active" checked>
                            <label class="form-check-label" for="hb_build_active">{{ __('Ativa') }}</label>
                        </div>
                    </div>
                    <div class="col-md-2 d-flex align-items-center">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="publish_now" value="1" id="hb_build_publish" checked>
                            <label class="form-check-label" for="hb_build_publish">{{ __('Publicar agora') }}</label>
                        </div>
                    </div>
                    <div class="col-md-1 d-flex align-items-center">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="is_forced" value="1" id="hb_build_forced">
                            <label class="form-check-label" for="hb_build_forced">{{ __('Forcada') }}</label>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <button class="btn btn-success" type="submit">{{ __('Compilar e publicar NRO') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <h5 class="mb-3">{{ __('Criar release manual') }}</h5>
            @php
                $defaultPublishedAt = old('published_at') ?: now()->format('Y-m-d\TH:i');
            @endphp
            <form method="POST" action="{{ route('admin.app-updates.releases.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="row g-3">
                    <div class="col-md-2">
                        <label class="form-label">{{ __('Versao/Canal') }}</label>
                        <select name="version_key" class="form-select" required>
                            @foreach($nextVersionOptions as $opt)
                                <option value="{{ $opt['key'] }}" @selected(old('version_key') === $opt['key'])>{{ $opt['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <input type="hidden" name="version" value="{{ old('version') }}">
                    <input type="hidden" name="channel" value="{{ old('channel') }}">
                    <div class="col-md-8">
                        <label class="form-label">{{ __('Arquivo NRO (upload com arrastar/soltar) ou URL') }}</label>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <div class="nro-dropzone" data-nro-dropzone>
                                    <input type="file" name="nro_file" class="form-control form-control-sm" accept=".nro" data-nro-input>
                                    <div class="mt-2 nro-dropzone-title">{{ __('Arraste o arquivo .nro aqui') }}</div>
                                    <div class="nro-dropzone-help">{{ __('Ou clique no campo para selecionar manualmente.') }}</div>
                                    <div class="small text-muted mt-1" data-nro-file-name>{{ __('Nenhum arquivo selecionado.') }}</div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <input type="url" name="download_url" class="form-control form-control-sm" value="{{ old('download_url') }}" placeholder="https://community.example.invalid/files/NPShopSwitch.nro">
                                <div class="form-text">{{ __('Se enviar arquivo, a URL e ignorada.') }}</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ __('Min Supported (opcional)') }}</label>
                        <input type="text" name="min_supported_version" class="form-control" value="{{ old('min_supported_version') }}" placeholder="2.3.0">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ __('Publicado em') }}</label>
                        <input type="datetime-local" name="published_at" class="form-control" value="{{ $defaultPublishedAt }}">
                        <div class="form-text">{{ __('Preenchido com data/hora atual por padrao.') }}</div>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label">{{ __('Changelog (opcional)') }}</label>
                        <input type="text" name="changelog" class="form-control" value="{{ old('changelog') }}" placeholder="{{ __('Resumo da release') }}">
                    </div>
                    <div class="col-md-2 d-flex align-items-center">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="is_forced" value="1" id="new_is_forced" @checked(old('is_forced'))>
                            <label class="form-check-label" for="new_is_forced">{{ __('Forcada') }}</label>
                        </div>
                    </div>
                    <div class="col-md-2 d-flex align-items-center">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="new_is_active" @checked(old('is_active', '1'))>
                            <label class="form-check-label" for="new_is_active">{{ __('Ativa') }}</label>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <button class="btn btn-primary" type="submit">{{ __('Salvar release') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <h5 class="mb-3">{{ __('Importar latest do GitHub (espelho backend)') }}</h5>
            <form method="POST" action="{{ route('admin.app-updates.import-github') }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-2">
                        <label class="form-label">{{ __('Canal') }}</label>
                        <select name="channel" class="form-select" required>
                            <option value="stable">Stable</option>
                            <option value="beta">Beta</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-center">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="is_forced" value="1" id="import_forced">
                            <label class="form-check-label" for="import_forced">{{ __('Forcada') }}</label>
                        </div>
                    </div>
                    <div class="col-md-2 d-flex align-items-center">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="import_active" checked>
                            <label class="form-check-label" for="import_active">{{ __('Ativa') }}</label>
                        </div>
                    </div>
                    <div class="col-md-3 d-flex align-items-center">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="publish_now" value="1" id="import_publish_now" checked>
                            <label class="form-check-label" for="import_publish_now">{{ __('Publicar agora') }}</label>
                        </div>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <button class="btn btn-outline-primary w-100" type="submit">{{ __('Importar latest') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="mb-0">{{ __('Releases cadastradas') }}</h5>
                    <div class="text-muted small">
                        {{ $showAllReleases ? __('Historico completo') : __('Exibindo somente releases ativas atuais.') }}
                    </div>
                </div>
                @if($showAllReleases)
                    <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.app-updates.index', request()->except(['releases_view', 'releases_page'])) }}">{{ __('Ver apenas atuais') }}</a>
                @else
                    <a class="btn btn-outline-primary btn-sm" href="{{ route('admin.app-updates.index', array_merge(request()->except(['releases_page']), ['releases_view' => 'all'])) }}">{{ __('Ver histórico') }}</a>
                @endif
            </div>

            <div class="admin-updates-card-grid">
                @forelse($releases as $release)
                    <article class="admin-updates-card p-3 p-md-4 release-card--{{ $release->channel === 'beta' ? 'beta' : 'stable' }}">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                            <div>
                                <div class="small text-muted">Release #{{ $release->id }}</div>
                                <h6 class="mb-0 fw-bold">{{ $release->version }}</h6>
                            </div>
                            <div class="d-flex flex-wrap gap-1 justify-content-end">
                                <span class="channel-pill channel-pill--{{ $release->channel === 'beta' ? 'beta' : 'stable' }}">
                                    {{ strtoupper($release->channel) }}
                                </span>
                                @if($release->is_active)
                                    <span class="badge bg-success">{{ __('Ativa') }}</span>
                                @else
                                    <span class="badge bg-secondary">{{ __('Inativa') }}</span>
                                @endif
                                @if($release->is_forced)
                                    <span class="badge bg-danger">{{ __('Forcada') }}</span>
                                @endif
                            </div>
                        </div>

                        <dl class="admin-updates-meta mb-3">
                            <div>
                                <dt>{{ __('Publicado') }}</dt>
                                <dd>{{ optional($release->published_at)->format('d/m/Y H:i') ?: '-' }}</dd>
                            </div>
                            <div>
                                <dt>Min Supported</dt>
                                <dd>{{ $release->min_supported_version ?: '-' }}</dd>
                            </div>
                        </dl>

                        <div class="mb-3">
                            <div class="small text-muted mb-1">Download URL</div>
                            <div class="admin-updates-url">{{ $release->download_url }}</div>
                        </div>

                        <form method="POST" action="{{ route('admin.app-updates.releases.update', $release) }}">
                            @csrf
                            @method('PATCH')
                            <div class="row g-2">
                                <div class="col-12 col-sm-4">
                                    <input type="text" class="form-control form-control-sm" name="version" value="{{ $release->version }}" required>
                                </div>
                                <div class="col-12 col-sm-3">
                                    <select name="channel" class="form-select form-select-sm">
                                        <option value="stable" @selected($release->channel === 'stable')>Stable</option>
                                        <option value="beta" @selected($release->channel === 'beta')>Beta</option>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-5">
                                    <input type="text" class="form-control form-control-sm" name="min_supported_version" value="{{ $release->min_supported_version }}" placeholder="Min version">
                                </div>
                                <div class="col-12">
                                    <input type="url" class="form-control form-control-sm" name="download_url" value="{{ $release->download_url }}" required>
                                </div>
                                <div class="col-12 col-md-6">
                                    <input type="datetime-local" class="form-control form-control-sm" name="published_at" value="{{ optional($release->published_at)->format('Y-m-d\\TH:i') }}">
                                </div>
                                <div class="col-12 col-md-6 d-flex align-items-center flex-wrap gap-2">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="active_{{ $release->id }}" @checked($release->is_active)>
                                        <label class="form-check-label small" for="active_{{ $release->id }}">{{ __('Ativa') }}</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="is_forced" value="1" id="forced_{{ $release->id }}" @checked($release->is_forced)>
                                        <label class="form-check-label small" for="forced_{{ $release->id }}">{{ __('Forcada') }}</label>
                                    </div>
                                    <button class="btn btn-sm btn-primary ms-md-auto" type="submit">{{ __('Salvar') }}</button>
                                </div>
                                <div class="col-12">
                                    <input type="text" class="form-control form-control-sm" name="changelog" value="{{ $release->changelog }}" placeholder="{{ __('Changelog curto') }}">
                                </div>
                            </div>
                        </form>
                    </article>
                @empty
                    <div class="text-center text-muted py-4">{{ __('Nenhuma release cadastrada.') }}</div>
                @endforelse
            </div>

            @if($showAllReleases)
                <div class="mt-3">
                    {{ $releases->withQueryString()->links() }}
                </div>
            @endif
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <h5 class="mb-3">{{ __('Conceder acesso Beta') }}</h5>
            <form method="POST" action="{{ route('admin.app-updates.beta-access.store') }}" id="beta-access-form">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6 user-picker-wrap" data-user-picker>
                        <label class="form-label">{{ __('Usuario (opcional)') }}</label>
                        <img src="{{ asset('storage/upload/profile/avatar.png') }}" alt="" class="user-picker-avatar" data-user-picker-avatar>
                        <input type="hidden" name="user_id" value="{{ old('user_id') }}" data-user-picker-hidden>
                        <input type="text" class="form-control user-picker-input" placeholder="{{ __('Pesquisar por nome, email ou ID') }}" autocomplete="off" data-user-picker-input>
                        <div class="list-group shadow-sm d-none user-picker-list" data-user-picker-list></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ __('Device ID (opcional)') }}</label>
                        <input type="text" name="device_id" class="form-control" placeholder="00660916292FF00F">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ __('Expira em') }}</label>
                        <input type="datetime-local" name="expires_at" class="form-control">
                    </div>
                    <div class="col-md-1 d-flex align-items-center">
                        <div class="form-check mt-4">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="beta_access_active" checked>
                            <label class="form-check-label" for="beta_access_active">{{ __('Ativo') }}</label>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label">{{ __('Observacao') }}</label>
                        <input type="text" name="notes" class="form-control" placeholder="{{ __('Teste beta fechado') }}">
                    </div>
                    <div class="col-md-12">
                        <button class="btn btn-primary" type="submit">{{ __('Conceder acesso beta') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="mb-0">{{ __('Acessos beta') }}</h5>
                    <div class="text-muted small">
                        {{ $showAllBetaAccesses ? __('Historico completo') : __('Exibindo somente acessos ativos e validos.') }}
                    </div>
                </div>
                <form method="GET" action="{{ route('admin.app-updates.index') }}" class="d-flex gap-2">
                    @foreach(request()->except(['beta_user_search', 'beta_page']) as $key => $value)
                        @if(is_scalar($value))
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <input type="text" name="beta_user_search" class="form-control" value="{{ $betaUserSearch }}" placeholder="{{ __('Buscar usuario por nome, email ou ID') }}">
                    <button class="btn btn-outline-primary" type="submit">{{ __('Buscar') }}</button>
                </form>
                @if($showAllBetaAccesses)
                    <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.app-updates.index', request()->except(['beta_view', 'beta_page'])) }}">{{ __('Ver apenas ativos') }}</a>
                @else
                    <a class="btn btn-outline-primary btn-sm" href="{{ route('admin.app-updates.index', array_merge(request()->except(['beta_page']), ['beta_view' => 'all'])) }}">{{ __('Ver histórico') }}</a>
                @endif
            </div>

            <div class="admin-updates-card-grid">
                @forelse($betaAccesses as $access)
                    <article class="admin-updates-card p-3 p-md-4">
                        @php
                            $linkedUser = $access->user_id ? $betaAccessUsersById->get((int) $access->user_id) : null;
                            $displayName = trim((string) ($linkedUser->name ?? $access->user_name ?? ($access->user_id ? 'User #' . $access->user_id : 'Sem usuario vinculado')));
                            $displayEmail = trim((string) ($linkedUser->email ?? $access->user_email ?? ''));
                            $avatarUrl = (string) ($linkedUser->avatar_url ?? asset('storage/upload/profile/avatar.png'));
                        @endphp
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                            <div class="beta-user-head">
                                <img src="{{ $avatarUrl }}" alt="{{ $displayName }}" class="beta-user-avatar" onerror="this.onerror=null;this.src='{{ asset('storage/upload/profile/avatar.png') }}';">
                                <div>
                                    <div class="small text-muted">{{ __('Acesso') }} #{{ $access->id }}</div>
                                    <h6 class="mb-0 fw-bold">{{ $access->user_id ? "#{$access->user_id} - {$displayName}" : 'Sem usuario vinculado' }}</h6>
                                    <div class="text-muted small">{{ $displayEmail !== '' ? $displayEmail : '-' }}</div>
                                    @if($linkedUser && !empty($linkedUser->discord_username))
                                        <div class="small mt-1">
                                            <i class="fab fa-discord text-primary me-1"></i><span class="text-muted">@</span>{{ $linkedUser->discord_username }}
                                        </div>
                                    @elseif($linkedUser && !empty($linkedUser->discord_id))
                                        <div class="small text-muted mt-1">
                                            <i class="fab fa-discord me-1"></i>Discord ID: {{ $linkedUser->discord_id }}
                                        </div>
                                    @endif
                                </div>
                            </div>
                            <span class="badge {{ $access->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $access->is_active ? __('Ativo') : __('Inativo') }}</span>
                        </div>

                        <form method="POST" action="{{ route('admin.app-updates.beta-access.update', $access->id) }}">
                            @csrf
                            @method('PATCH')
                            <div class="row g-2">
                                <div class="col-12 user-picker-wrap" data-user-picker>
                                    <label class="form-label small mb-1">{{ __('Usuario') }}</label>
                                    <img src="{{ $avatarUrl }}" alt="" class="user-picker-avatar" data-user-picker-avatar onerror="this.onerror=null;this.src='{{ asset('storage/upload/profile/avatar.png') }}';">
                                    <input type="hidden" name="user_id" value="{{ $access->user_id }}" data-user-picker-hidden>
                                    <input
                                        type="text"
                                        class="form-control form-control-sm user-picker-input"
                                        autocomplete="off"
                                        data-user-picker-input
                                        value="{{ $access->user_id ? "{$displayName} - " . ($displayEmail !== '' ? $displayEmail : 'sem-email') . " - #{$access->user_id}" : '' }}"
                                        placeholder="{{ __('Pesquisar por nome, email ou ID') }}">
                                    <div class="list-group shadow-sm d-none user-picker-list" data-user-picker-list></div>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label class="form-label small mb-1">Device ID</label>
                                    <input type="text" name="device_id" class="form-control form-control-sm" value="{{ $access->device_id }}" placeholder="00660916292FF00F">
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label class="form-label small mb-1">{{ __('Expira em') }}</label>
                                    <input type="datetime-local" name="expires_at" class="form-control form-control-sm" value="{{ optional($access->expires_at)->format('Y-m-d\\TH:i') }}">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small mb-1">{{ __('Notas') }}</label>
                                    <input type="text" name="notes" class="form-control form-control-sm" value="{{ $access->notes }}" placeholder="{{ __('Observacoes do acesso') }}">
                                </div>
                                <div class="col-12 d-flex align-items-center gap-2 flex-wrap">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="beta_active_{{ $access->id }}" @checked($access->is_active)>
                                        <label class="form-check-label small" for="beta_active_{{ $access->id }}">{{ __('Ativo') }}</label>
                                    </div>
                                    <button class="btn btn-sm btn-primary ms-auto" type="submit">{{ __('Salvar alteracoes') }}</button>
                                </div>
                            </div>
                        </form>
                        <hr class="my-3">
                        <form method="POST" action="{{ route('admin.app-updates.beta-access.destroy', $access->id) }}" onsubmit="return confirm('Remover este acesso beta?');">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger" type="submit">{{ __('Remover') }}</button>
                        </form>
                    </article>
                @empty
                    <div class="text-center text-muted py-4">{{ __('Nenhum acesso beta cadastrado.') }}</div>
                @endforelse
            </div>

            @if($showAllBetaAccesses)
                <div class="mt-3">
                    {{ $betaAccesses->withQueryString()->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('script-page')
<script>
    (function () {
        const versionOptions = @json($nextVersionOptions);
        const manualForm = document.querySelector('form[action="{{ route('admin.app-updates.releases.store') }}"]');
        if (manualForm) {
            const keySelect = manualForm.querySelector('select[name="version_key"]');
            const versionInput = manualForm.querySelector('input[name="version"]');
            const channelInput = manualForm.querySelector('input[name="channel"]');
            const syncVersionFields = () => {
                if (!keySelect || !versionInput || !channelInput) {
                    return;
                }
                const selected = versionOptions.find((item) => String(item.key) === String(keySelect.value));
                if (!selected) {
                    versionInput.value = '';
                    channelInput.value = '';
                    return;
                }
                versionInput.value = String(selected.version || '');
                channelInput.value = String(selected.channel || '');
            };
            syncVersionFields();
            keySelect?.addEventListener('change', syncVersionFields);
            manualForm.addEventListener('submit', syncVersionFields);
        }

        const pickers = Array.from(document.querySelectorAll('[data-user-picker]'));
        if (!pickers.length) {
            return;
        }

        async function performSearch(query) {
            if (query.length < 2) {
                return [];
            }
            
            try {
                const response = await fetch(`{{ route('admin.app-updates.users.search') }}?q=${encodeURIComponent(query)}`);
                if (!response.ok) {
                    throw new Error('Network error');
                }
                return await response.json();
            } catch (err) {
                console.error(err);
                return [];
            }
        }

        function updatePickerAvatar(avatarEl, avatarUrl) {
            if (!avatarEl) {
                return;
            }
            avatarEl.src = avatarUrl || '{{ asset('storage/upload/profile/avatar.png') }}';
        }

        function buildPickerItem(item) {
            const wrapper = document.createElement('div');
            wrapper.className = 'user-picker-item';

            const avatar = document.createElement('img');
            avatar.src = String(item.avatar_url || '{{ asset('storage/upload/profile/avatar.png') }}');
            avatar.alt = '';
            avatar.onerror = function () {
                this.onerror = null;
                this.src = '{{ asset('storage/upload/profile/avatar.png') }}';
            };

            const textWrap = document.createElement('div');
            const title = document.createElement('div');
            title.className = 'user-picker-item-title';
            title.textContent = String(item.name || item.label || 'Usuario');
            const subtitle = document.createElement('div');
            subtitle.className = 'user-picker-item-subtitle';
            subtitle.textContent = String(item.email || `#${item.value || ''}`);

            textWrap.appendChild(title);
            textWrap.appendChild(subtitle);
            wrapper.appendChild(avatar);
            wrapper.appendChild(textWrap);

            return wrapper;
        }

        function renderPickerResults(picker, items) {
            const listEl = picker.listEl;
            listEl.innerHTML = '';

            if (!items.length) {
                const empty = document.createElement('div');
                empty.className = 'list-group-item text-muted small';
                empty.textContent = 'Nenhum resultado';
                listEl.appendChild(empty);
                listEl.classList.remove('d-none');
                return;
            }

            items.forEach((item) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'list-group-item list-group-item-action';
                btn.appendChild(buildPickerItem(item));
                btn.addEventListener('click', () => {
                    picker.hiddenEl.value = String(item.value || '');
                    picker.inputEl.value = String(item.label || '');
                    updatePickerAvatar(picker.avatarEl, String(item.avatar_url || ''));
                    listEl.classList.add('d-none');
                });
                listEl.appendChild(btn);
            });

            listEl.classList.remove('d-none');
        }

        const pickerState = pickers
            .map((root) => {
                const hiddenEl = root.querySelector('[data-user-picker-hidden]');
                const inputEl = root.querySelector('[data-user-picker-input]');
                const listEl = root.querySelector('[data-user-picker-list]');
                const avatarEl = root.querySelector('[data-user-picker-avatar]');
                if (!hiddenEl || !inputEl || !listEl) {
                    return null;
                }
                return {
                    root,
                    hiddenEl,
                    inputEl,
                    listEl,
                    avatarEl,
                    searchTimeout: null,
                };
            })
            .filter(Boolean);

        pickerState.forEach((picker) => {
            if (picker.hiddenEl.value && !picker.inputEl.value) {
                picker.inputEl.value = `#${picker.hiddenEl.value}`;
            }

            picker.inputEl.addEventListener('input', () => {
                picker.hiddenEl.value = '';
                updatePickerAvatar(picker.avatarEl, '');
                const query = String(picker.inputEl.value || '').trim();

                clearTimeout(picker.searchTimeout);
                if (query.length < 2) {
                    picker.listEl.classList.add('d-none');
                    picker.listEl.innerHTML = '';
                    return;
                }

                picker.searchTimeout = setTimeout(async () => {
                    const items = await performSearch(query);
                    renderPickerResults(picker, Array.isArray(items) ? items : []);
                }, 280);
            });
        });

        document.addEventListener('click', (event) => {
            pickerState.forEach((picker) => {
                if (!picker.root.contains(event.target)) {
                    picker.listEl.classList.add('d-none');
                }
            });
        });

        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') {
                return;
            }
            pickerState.forEach((picker) => picker.listEl.classList.add('d-none'));
        });

        const dropzones = Array.from(document.querySelectorAll('[data-nro-dropzone]'));
        dropzones.forEach((zone) => {
            const fileInput = zone.querySelector('[data-nro-input]');
            const fileNameEl = zone.querySelector('[data-nro-file-name]');
            if (!fileInput || !fileNameEl) {
                return;
            }

            const updateFileName = () => {
                const file = fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
                fileNameEl.textContent = file ? `Selecionado: ${file.name}` : 'Nenhum arquivo selecionado.';
            };

            fileInput.addEventListener('change', updateFileName);

            ['dragenter', 'dragover'].forEach((eventName) => {
                zone.addEventListener(eventName, (event) => {
                    event.preventDefault();
                    zone.classList.add('is-over');
                });
            });

            ['dragleave', 'drop'].forEach((eventName) => {
                zone.addEventListener(eventName, (event) => {
                    event.preventDefault();
                    zone.classList.remove('is-over');
                });
            });

            zone.addEventListener('drop', (event) => {
                const files = event.dataTransfer && event.dataTransfer.files ? event.dataTransfer.files : null;
                if (!files || !files.length) {
                    return;
                }
                try {
                    if (typeof DataTransfer !== 'undefined') {
                        const dataTransfer = new DataTransfer();
                        dataTransfer.items.add(files[0]);
                        fileInput.files = dataTransfer.files;
                        updateFileName();
                    }
                } catch (error) {
                    console.warn('Nao foi possivel aplicar drag-and-drop neste navegador.', error);
                }
            });
        });
    })();
</script>
@endpush
