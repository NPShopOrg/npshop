@extends('layouts.admin')

@section('page-title')
    {{ __('Configurações da Conta, Nuvem e Biblioteca') }}
@endsection
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('Home') }}</a></li>
    <li class="breadcrumb-item">{{ __('Configurações') }}</li>
@endsection
@section('content')
    @include('partials.library_theme')
    <style>
        .settings-shell {
            border-radius: 24px;
            overflow: hidden;
            border: 1px solid #e7ecf3;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.06);
            background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
        }
        body[data-theme="light"] .settings-shell,
        body:not([data-theme="dark"]) .settings-shell {
            background: #e8e8e8;
        }
        .settings-hero {
            border: 1px solid #e7ecf3;
            border-radius: 22px;
            background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
            padding: 1.15rem 1.25rem;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.06);
        }
        .settings-hero-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
        }
        .settings-hero-kicker {
            font-size: .78rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .08em;
            color: #e60012;
        }
        .settings-hero h1 {
            margin: 0 0 .25rem;
            color: #111827;
            letter-spacing: -0.03em;
        }
        .settings-hero-copy p {
            margin: 0;
            color: #64748b;
        }
        .settings-hero-meta {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: .55rem;
        }
        .settings-pill {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            border-radius: 999px;
            padding: .45rem .78rem;
            background: #fff;
            border: 1px solid #dbe4f1;
            color: #334155;
            font-size: .82rem;
            font-weight: 700;
        }
        .settings-section .card-header h5 {
            letter-spacing: -0.02em;
            font-weight: 800;
            color: #111827;
        }
        .settings-section .form-check.custom-option {
            border: 1px solid #e7ecf3;
            border-radius: 16px;
            padding: .75rem;
            padding-left: .75rem;
            transition: border-color .15s ease, box-shadow .15s ease;
            height: 100%;
            background: #fff;
        }
        .settings-section .form-check.custom-option .form-check-input {
            position: static;
            float: none;
            margin-left: 0;
        }
        .settings-section .form-check.custom-option:has(input:checked) {
            border-color: rgba(230, 0, 18, 0.4);
            box-shadow: 0 0 0 3px rgba(230, 0, 18, 0.08);
        }
        .settings-section .custom-option-content {
            width: 100%;
            min-height: 88px;
        }
        .settings-section .custom-option-content .form-check-input {
            margin-top: .15rem;
        }
        .settings-section .switch-card {
            border: 1px solid #e7ecf3;
            border-radius: 16px;
            padding: .75rem .9rem;
            height: 100%;
            display: flex;
            align-items: flex-start;
            gap: .65rem;
            background: #fff;
        }
        .settings-section .switch-card .form-check-input {
            margin-top: .2rem;
            flex-shrink: 0;
        }
        .settings-section .switch-card .switch-text {
            line-height: 1.25;
        }
        .settings-section .btn:not(.btn-close) {
            min-height: 42px;
            border-radius: 14px;
            font-weight: 700;
        }
        .settings-section .card.nintendo-card {
            border: 1px solid #e7ecf3;
            border-radius: 22px;
            box-shadow: 0 14px 34px rgba(15, 23, 42, 0.05);
            overflow: hidden;
            background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
        }
        .settings-section .card-header {
            background: transparent;
            border-bottom: 1px solid #edf2f7;
            padding: 1rem 1.1rem;
        }
        .settings-section .card-body {
            padding: 1.1rem;
        }
        .settings-section .form-control,
        .settings-section .form-select,
        .settings-section textarea {
            min-height: 48px;
            border-radius: 14px;
            border-color: #dbe4f1;
        }
        .settings-section textarea {
            min-height: 120px;
        }
        .settings-section .alert {
            border-radius: 12px;
        }
        .settings-map {
            position: sticky;
            top: 1rem;
            z-index: 4;
            background: linear-gradient(180deg, #fff 0%, rgba(255,255,255,.96) 100%);
            border: 1px solid #e7ecf3;
            border-radius: 22px;
            padding: 1rem;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.06);
        }
        .settings-map .map-chip {
            display: inline-flex;
            align-items: center;
            gap: .45rem;
            padding: .55rem .85rem;
            border-radius: 999px;
            border: 1px solid #dbe4f1;
            background: #f8fafc;
            color: #1e293b;
            text-decoration: none;
            font-weight: 700;
            font-size: .9rem;
        }
        .settings-map .map-chip:hover {
            border-color: rgba(230, 0, 18, 0.35);
            color: #b91c1c;
            background: #fff5f5;
        }
        .settings-block-label {
            display: flex;
            align-items: center;
            gap: .65rem;
            margin-bottom: .85rem;
        }
        .settings-block-label .eyebrow {
            text-transform: uppercase;
            letter-spacing: .08em;
            font-size: .72rem;
            font-weight: 800;
            color: #64748b;
        }
        .settings-block-label h4 {
            margin: 0;
            font-size: 1.15rem;
            font-weight: 800;
            color: #0f172a;
        }
        .settings-block-label p {
            margin: .2rem 0 0;
            color: #64748b;
            font-size: .9rem;
        }
        .settings-danger-shell {
            border-color: #dc3545 !important;
            background: linear-gradient(180deg, #fff5f5 0%, #ffe6e9 100%) !important;
            box-shadow: 0 14px 34px rgba(220, 53, 69, 0.18) !important;
        }
        .settings-danger-shell .card-header {
            background: #dc3545 !important;
            border-bottom-color: #b91c1c !important;
            color: #ffffff !important;
        }
        .settings-danger-shell .card-header h5 {
            color: #ffffff !important;
        }
        .settings-danger-panel {
            border: 1px solid #fecaca;
            border-radius: 18px;
            background: linear-gradient(180deg, #fffafa 0%, #fff1f2 100%);
            padding: 1rem;
        }
        body[data-theme="dark"] .settings-shell {
            border-color: rgba(255, 255, 255, 0.16);
            box-shadow: 0 16px 40px rgba(0, 0, 0, 0.32);
            background: #1f232b;
        }
        body[data-theme="dark"] .settings-hero,
        body[data-theme="dark"] .settings-map,
        body[data-theme="dark"] .settings-section .card.nintendo-card,
        body[data-theme="dark"] .settings-section .form-check.custom-option,
        body[data-theme="dark"] .settings-section .switch-card,
        body[data-theme="dark"] .settings-section .card-header {
            border-bottom-color: rgba(255, 255, 255, 0.16);
        }
        body[data-theme="dark"] .settings-hero-copy p,
        body[data-theme="dark"] .settings-block-label p,
        body[data-theme="dark"] .settings-block-label .eyebrow,
        body[data-theme="dark"] .settings-section .form-control,
        body[data-theme="dark"] .settings-section .form-select,
        body[data-theme="dark"] .settings-section textarea {
            background-color: #1f232b;
            border-color: rgba(255, 255, 255, 0.18);
            color: #e5e7eb;
        }
        body[data-theme="dark"] .settings-section .input-group .btn-outline-primary {
            border-color: rgba(255, 255, 255, 0.25);
            color: #d6dbe3;
        }
        @media (max-width: 768px) {
            .settings-hero {
                padding: 1rem;
            }
            .settings-hero-top {
                flex-direction: column;
                align-items: stretch;
            }
            .settings-hero-meta {
                justify-content: flex-start;
            }
            .settings-section .card-body {
                padding: .95rem;
            }
            .settings-section .custom-option-content {
                min-height: 72px;
            }
        }
    </style>
    <div class="container-fluid settings-shell p-3 p-md-4">
    <div class="settings-hero mb-4">
        <div class="settings-hero-top">
            <div class="settings-hero-copy">
                <div class="settings-hero-kicker">{{ __('Conta e Preferências') }}</div>
                <h1 class="h4 fw-bold">{{ __('Configurações') }}</h1>
                <p>{{ __('Ajuste armazenamento, nuvem, premium, segurança e comportamento da conta sem excesso de ruído.') }}</p>
            </div>
            <div class="settings-hero-meta">
                <span class="settings-pill"><i class="bi bi-cloud-check"></i> {{ __('Nuvem') }}</span>
                <span class="settings-pill"><i class="bi bi-stars"></i> {{ __('Premium') }}</span>
                <span class="settings-pill"><i class="bi bi-shield-lock"></i> {{ __('Segurança') }}</span>
            </div>
        </div>
    </div>
    <div class="settings-section row g-4">
        <div class="col-12 mb-4">
            <div class="settings-map">
                <div class="settings-block-label mb-3">
                    <div>
                        <div class="eyebrow">{{ __('Ajustes da conta') }}</div>
                        <h4>{{ __('Tudo importante em um lugar só') }}</h4>
                        <p>{{ __('Preferências, nuvem, premium, segurança e ações críticas organizadas com uma navegação mais limpa.') }}</p>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a class="map-chip" href="#settings-cloud"><i class="bi bi-hdd-stack"></i> {{ __('Storage') }}</a>
                    <a class="map-chip" href="#settings-preferences"><i class="bi bi-sliders"></i> {{ __('Preferências') }}</a>
                    <a class="map-chip" href="#settings-account"><i class="bi bi-shield-lock"></i> {{ __('Conta e segurança') }}</a>
                    <a class="map-chip" href="#settings-danger"><i class="bi bi-exclamation-triangle"></i> {{ __('Zona de perigo') }}</a>
                    <a class="map-chip" href="#settings-premium"><i class="bi bi-people"></i> {{ __('Referral') }}</a>
                </div>
            </div>
        </div>

        @if($canUseReferralProgram ?? false)
            <div class="col-12 order-last">
                <div class="settings-block-label">
                    <div>
                        <div class="eyebrow">{{ __('Crescimento') }}</div>
                        <h4>{{ __('Referral') }}</h4>
                        <p>{{ __('Indicação e benefícios agrupados na mesma área de conta.') }}</p>
                    </div>
                </div>
            </div>
            <div class="col-12 mb-4 order-last" id="settings-premium">
                <details>
                    <summary class="small fw-semibold text-primary mb-2" style="cursor:pointer;">{{ __('Premium, referral e distribuição') }}</summary>
                    <div class="card nintendo-card h-100">
                        <div class="card-header">
                            <h5 class="mb-0">{{ __('Programa de Referral') }}</h5>
                        </div>
                        <div class="card-body">
                        <div class="row g-2 align-items-center mb-3">
                            <div class="col-md-6">
                                <label class="form-label">{{ __('Seu código referral público') }}</label>
                                <input
                                    type="text"
                                    name="referral_code"
                                    form="settingsUpdateForm"
                                    class="form-control @error('referral_code') is-invalid @enderror"
                                    maxlength="32"
                                    value="{{ old('referral_code', $referralCode ?? '') }}"
                                    placeholder="NPSEUCODIGO"
                                >
                                @error('referral_code')
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @else
                                    <small class="text-muted">{{ __('Use apenas letras e números. Esse código aparecerá no seu link de indicação.') }}</small>
                                @enderror
                            </div>
                            <div class="col-md-6">
                                <small class="text-muted">{{ __('Link atual:') }}</small>
                                <div class="small"><code>{{ $referralLink ?: '-' }}</code></div>
                            </div>
                        </div>

                        @if($user->canCreateAnnouncements())
                            <div class="border rounded p-3 mt-2">
                                <h6 class="fw-bold mb-2">{{ __('Perfil de Divulgador') }}</h6>
                                <p class="text-muted small mb-3">{{ __('Complete seus dados para fortalecer sua presença no dashboard de divulgador e no mural.') }}</p>
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <label class="form-label">{{ __('Nome do canal') }}</label>
                                        <input type="text" name="creator_channel_name" form="settingsUpdateForm" class="form-control @error('creator_channel_name') is-invalid @enderror" maxlength="120" value="{{ old('creator_channel_name', $user->creator_channel_name) }}" placeholder="YouTube, Twitch, TikTok...">
                                        @error('creator_channel_name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">{{ __('URL do canal') }}</label>
                                        <input type="url" name="creator_channel_url" form="settingsUpdateForm" class="form-control @error('creator_channel_url') is-invalid @enderror" maxlength="255" value="{{ old('creator_channel_url', $user->creator_channel_url) }}" placeholder="https://...">
                                        @error('creator_channel_url')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">{{ __('Contato comercial') }}</label>
                                        <input type="email" name="creator_contact_email" form="settingsUpdateForm" class="form-control @error('creator_contact_email') is-invalid @enderror" maxlength="180" value="{{ old('creator_contact_email', $user->creator_contact_email) }}" placeholder="contato@canal.com">
                                        @error('creator_contact_email')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">{{ __('URL do media kit') }}</label>
                                        <input type="url" name="creator_media_kit_url" form="settingsUpdateForm" class="form-control @error('creator_media_kit_url') is-invalid @enderror" maxlength="255" value="{{ old('creator_media_kit_url', $user->creator_media_kit_url) }}" placeholder="https://...">
                                        @error('creator_media_kit_url')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">{{ __('Bio curta do divulgador') }}</label>
                                        <textarea name="creator_bio" form="settingsUpdateForm" rows="3" class="form-control @error('creator_bio') is-invalid @enderror" maxlength="1200" placeholder="{{ __('Fale sobre seu conteúdo, nicho e público.') }}">{{ old('creator_bio', $user->creator_bio) }}</textarea>
                                        @error('creator_bio')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                    </div>
                                </div>
                            </div>
                        @endif

                        <div class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Seu código') }}</label>
                                <input type="text" class="form-control" readonly value="{{ $referralCode ?: '-' }}">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label">{{ __('Seu link de convite') }}</label>
                                <div class="input-group">
                                    <input id="referral-link-input" type="text" class="form-control" readonly value="{{ $referralLink ?: '' }}">
                                    <button type="button" class="btn btn-outline-primary" onclick="copyReferralLink()">{{ __('Copiar link') }}</button>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3 mt-1">
                            <div class="col-md-6">
                                <div class="p-3 border rounded">
                                    <small class="text-muted d-block">{{ __('Vendas convertidas') }}</small>
                                    <strong>{{ number_format((int) ($referralSalesCount ?? 0), 0, ',', '.') }}</strong>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-3 border rounded">
                                    <small class="text-muted d-block">{{ __('Comissão acumulada') }}</small>
                                    <strong>R$ {{ number_format((float) ($referralCommissionBalance ?? 0), 2, ',', '.') }}</strong>
                                </div>
                            </div>
                        </div>
                        </div>
                    </div>
                </details>
            </div>
        @endif

        <!-- Storage -->
        <div class="col-12">
            <div class="settings-block-label">
                <div>
                    <div class="eyebrow">{{ __('Storage') }}</div>
                    <h4>{{ __('Armazenamento, contas conectadas e destino dos saves') }}</h4>
                    <p>{{ __('Conecte seus providers para guardar e restaurar saves com mais segurança e praticidade.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-md-6" id="settings-cloud">
            <div class="card nintendo-card h-100 border-google">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center">
                        <i class="fab fa-google fa-2x me-2 text-danger"></i>
                        <h5 class="mb-0">Google Drive</h5>
                    </div>
                    @if($googleConnected)
                        <span class="badge bg-success">{{ __('Conectado') }}</span>
                    @else
                        <span class="badge bg-secondary">{{ __('Não conectado') }}</span>
                    @endif
                </div>
                <div class="card-body">
                    <p>{{ __('Conecte sua conta do Google Drive para guardar backups de saves e autorizar a importação dos seus próprios jogos pela tela Jogos.') }}</p>

                    @if(!$googleConnected)
                        <div class="d-grid gap-2">
                            <a href="{{ route('google.login') }}" class="btn btn-nintendo-soft">
                                <i class="fab fa-google me-1"></i> {{ __('Conectar Google Drive') }}
                            </a>
                        </div>
                    @else
                        <div class="alert alert-success d-flex align-items-center" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <div>{{ __('Sua conta está vinculada.') }}</div>
                        </div>

                        <div class="mt-3">
                            <form action="{{ route('google.revoke') }}" method="POST"
                                  onsubmit="event.preventDefault(); const form = this; Swal.fire({ title: '{{ __('Tem certeza?') }}', text: '{{ __('Desconectar removerá o acesso aos arquivos.') }}', icon: 'warning', showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: '{{ __('Sim, desconectar') }}', cancelButtonText: '{{ __('Cancelar') }}' }).then((result) => { if (result.isConfirmed) form.submit(); });">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-secondary w-100">{{ __('Desconectar') }}</button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card nintendo-card h-100 border-microsoft">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center">
                        <i class="fab fa-microsoft fa-2x me-2 text-primary"></i>
                        <h5 class="mb-0">Microsoft OneDrive</h5>
                    </div>
                    @if($oneDriveConnected)
                        <span class="badge bg-success">{{ __('Conectado') }}</span>
                    @else
                        <span class="badge bg-secondary">{{ __('Não conectado') }}</span>
                    @endif
                </div>
                <div class="card-body">
                    <p>{{ __('Conecte sua conta Microsoft para guardar backups de saves e autorizar a importação dos seus próprios jogos pela tela Jogos.') }}</p>

                    @if(!$oneDriveConnected)
                        <div class="d-grid gap-2">
                            <a href="{{ route('onedrive.login') }}" class="btn btn-nintendo-soft">
                                <i class="fab fa-microsoft me-1"></i> {{ __('Conectar OneDrive') }}
                            </a>
                        </div>
                    @else
                        <div class="alert alert-success d-flex align-items-center" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <div>{{ __('Sua conta está vinculada.') }}</div>
                        </div>

                        <form action="{{ route('onedrive.disconnect') }}" method="POST"
                              onsubmit="event.preventDefault(); const form = this; Swal.fire({ title: '{{ __('Tem certeza?') }}', text: '{{ __('Desconectar removerá o acesso aos arquivos do OneDrive.') }}', icon: 'warning', showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: '{{ __('Sim, desconectar') }}', cancelButtonText: '{{ __('Cancelar') }}' }).then((result) => { if (result.isConfirmed) form.submit(); });">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-secondary w-100">{{ __('Desconectar') }} OneDrive</button>
                        </form>

                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 mb-4" id="settings-preferences">
            <div class="card nintendo-card h-100">
                <div class="card-header">
                    <h5 class="mb-0">{{ __('Preferências de Storage') }}</h5>
                </div>
                <div class="card-body">
                    <form id="settingsUpdateForm" action="{{ route('settings.update') }}" method="POST">
                        @csrf
                        <div class="form-group">
                            <label class="form-label">{{ __('Onde você quer guardar e restaurar seus saves?') }}</label>
                            <div class="row mt-2 g-3">
                                <div class="col-md-6">
                                    <div class="form-check custom-option custom-option-basic">
                                        <label class="form-check-label custom-option-content d-flex align-items-center"
                                               for="providerGoogle">
                                            <input name="save_storage_provider" class="form-check-input me-3"
                                                   type="radio" value="google"
                                                   id="providerGoogle" {{ $saveProvider === 'google' ? 'checked' : '' }}>
                                            <div>
                                            <span class="custom-option-header">
                                                <span class="h6 mb-0">Google Drive</span>
                                            </span>
                                                <span class="custom-option-body">
                                                <small
                                                    class="d-block text-muted">{{ __('Use este provider para backup e restauração de saves.') }}</small>
                                            </span>
                                            </div>
                                        </label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-check custom-option custom-option-basic">
                                        <label class="form-check-label custom-option-content d-flex align-items-center"
                                               for="providerOneDrive">
                                            <input name="save_storage_provider" class="form-check-input me-3"
                                                   type="radio" value="onedrive"
                                                   id="providerOneDrive" {{ $saveProvider === 'onedrive' ? 'checked' : '' }}>
                                            <div>
                                            <span class="custom-option-header">
                                                <span class="h6 mb-0">Microsoft OneDrive</span>
                                            </span>
                                                <span class="custom-option-body">
                                                <small
                                                    class="d-block text-muted">{{ __('Use este provider para backup e restauração de saves.') }}</small>
                                            </span>
                                            </div>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <hr>

                        <div class="form-group">
                            <label class="form-label">{{ __('Retenção de Saves (sob demanda)') }}</label>
                            <p class="text-muted small mb-3">{{ __('Ao enviar um novo save, esta política é aplicada por jogo e por perfil. Ex.: manter 3 = manter os 3 mais recentes de cada perfil do jogo.') }}</p>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small">{{ __('Regra geral') }}</label>
                                    <select name="save_sanitize_mode" id="save_sanitize_mode" class="form-select">
                                        <option value="keep_all" @selected(old('save_sanitize_mode', $saveSanitizeMode) === 'keep_all')>{{ __('Manter todos') }}</option>
                                        <option value="keep_last" @selected(old('save_sanitize_mode', $saveSanitizeMode) === 'keep_last')>{{ __('Manter apenas o último') }}</option>
                                        <option value="keep_last_n" @selected(old('save_sanitize_mode', $saveSanitizeMode) === 'keep_last_n')>{{ __('Manter últimos N') }}</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small">{{ __('N padrão') }}</label>
                                    <input type="number" min="1" max="100" name="save_sanitize_keep_n" class="form-control" value="{{ old('save_sanitize_keep_n', $saveSanitizeKeepN) }}">
                                </div>
                            </div>

                            @php
                                $sanitizeGameOptions = $saveSanitizeGames ?? collect();
                                $oldOverrides = old('sanitize_overrides');
                                $overrideRows = is_array($oldOverrides) ? $oldOverrides : ($saveSanitizeOverrides ?? collect())->map(fn($r) => [
                                    'title_id' => $r->title_id,
                                    'mode' => $r->mode,
                                    'keep_n' => $r->keep_n,
                                ])->values()->all();
                            @endphp
                            <div class="mt-3">
                                <details>
                                    <summary class="small fw-semibold text-primary" style="cursor:pointer;">{{ __('Opções avançadas de retenção') }}</summary>
                                    <div class="mt-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <label class="form-label mb-0 small">{{ __('Override por jogo') }}</label>
                                            <button type="button" id="add-sanitize-override" class="btn btn-sm btn-outline-primary" @disabled($sanitizeGameOptions->isEmpty())>{{ __('Adicionar override') }}</button>
                                        </div>
                                        <div id="sanitize-overrides-list">
                                            @foreach($overrideRows as $idx => $override)
                                                <div class="row g-2 mb-2 sanitize-override-row">
                                                    <div class="col-md-4">
                                                        <select class="form-select"
                                                                name="sanitize_overrides[{{ $idx }}][title_id]">
                                                            <option value="">{{ __('Selecione um jogo') }}</option>
                                                            @foreach($sanitizeGameOptions as $gameOption)
                                                                <option value="{{ $gameOption['title_id'] }}" @selected(strtoupper((string) ($override['title_id'] ?? '')) === $gameOption['title_id'])>
                                                                    {{ $gameOption['label'] }} ({{ $gameOption['title_id'] }})
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <select class="form-select" name="sanitize_overrides[{{ $idx }}][mode]">
                                                            <option value="keep_all" @selected(($override['mode'] ?? '') === 'keep_all')>{{ __('Manter todos') }}</option>
                                                            <option value="keep_last" @selected(($override['mode'] ?? '') === 'keep_last')>{{ __('Manter apenas o último') }}</option>
                                                            <option value="keep_last_n" @selected(($override['mode'] ?? '') === 'keep_last_n')>{{ __('Manter últimos N') }}</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-3">
                                                        <input type="number" min="1" max="100" class="form-control"
                                                               name="sanitize_overrides[{{ $idx }}][keep_n]"
                                                               value="{{ (int) ($override['keep_n'] ?? 3) }}"
                                                               placeholder="N">
                                                    </div>
                                                    <div class="col-md-1 d-flex align-items-center">
                                                        <button type="button" class="btn btn-outline-danger btn-sm w-100 remove-sanitize-override">x</button>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                        <template id="sanitize-game-options-template">
                                            <option value="">{{ __('Selecione um jogo') }}</option>
                                            @foreach($sanitizeGameOptions as $gameOption)
                                                <option value="{{ $gameOption['title_id'] }}">
                                                    {{ $gameOption['label'] }} ({{ $gameOption['title_id'] }})
                                                </option>
                                            @endforeach
                                        </template>
                                        @if($sanitizeGameOptions->isEmpty())
                                            <small class="text-muted d-block mt-1">{{ __('Nenhum jogo com save encontrado ainda. Envie ao menos um save para habilitar overrides por jogo.') }}</small>
                                        @else
                                            <small class="text-muted d-block mt-1">{{ __('Selecione o jogo pelo nome. O Title ID aparece apenas para referência técnica.') }}</small>
                                        @endif
                                    </div>

                                    <div class="mt-4 border rounded p-3">
                                        <label class="form-label small mb-2">{{ __('Forçar sanitização agora') }}</label>
                                        <p class="text-muted small mb-3">{{ __('Executa a política atual imediatamente para um jogo específico, removendo versões antigas também na nuvem de forma controlada.') }}</p>
                                        <div class="row g-2 align-items-end">
                                            <div class="col-md-8">
                                                <label class="form-label small">{{ __('Jogo') }}</label>
                                                <select id="manual-sanitize-title" class="form-select" @disabled($sanitizeGameOptions->isEmpty())>
                                                    <option value="">{{ __('Selecione um jogo') }}</option>
                                                    @foreach($sanitizeGameOptions as $gameOption)
                                                        <option value="{{ $gameOption['title_id'] }}">
                                                            {{ $gameOption['label'] }} ({{ $gameOption['title_id'] }})
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-4 d-grid">
                                                <button
                                                    type="button"
                                                    id="run-save-sanitize-now"
                                                    class="btn btn-outline-warning"
                                                    data-run-url="{{ route('settings.save-sanitize.run') }}"
                                                    @disabled($sanitizeGameOptions->isEmpty())
                                                >
                                                    {{ __('Executar sanitização') }}
                                                </button>
                                            </div>
                                        </div>
                                        <div id="save-sanitize-run-status" class="small text-muted mt-3" role="status" aria-live="polite">
                                            {{ __('Nenhuma execução manual nesta sessão.') }}
                                        </div>
                                    </div>
                                </details>
                            </div>
                        </div>

                        <hr>

                        <div class="form-group">
                            <label class="form-label">{{ __('Comportamento no console') }}</label>
                            <p class="text-muted small mb-3">{{ __('Defina o que o console deve enxergar automaticamente quando sua conta estiver conectada.') }}</p>

                            <div class="row g-2">
                                <div class="col-12">
                                    <div class="switch-card">
                                        @if($isPremiumDonor)
                                        <input type="hidden" name="show_premium_library_on_console" value="0">
                                        @endif
                                        <input class="form-check-input" type="checkbox" id="show_premium_library_on_console" name="show_premium_library_on_console" value="1"
                                            @checked((bool) old('show_premium_library_on_console', $showPremiumLibraryOnConsole ?? false))
                                            @disabled(!$isPremiumDonor)>
                                        <label class="form-check-label switch-text" for="show_premium_library_on_console">
                                            <span class="d-block">{{ __('Exibir biblioteca no console') }}</span>
                                            <small class="text-muted d-block mt-1">
                                                {{ __('Ative para exibir o catálogo no app do console. A biblioteca é a mesma para todos.') }}
                                            </small>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <hr>

                        <div class="form-group">
                            <details>
                                <summary class="small fw-semibold text-primary" style="cursor:pointer;">{{ __('Opções avançadas de comunicação') }}</summary>
                                <p class="text-muted small mt-2 mb-3">{{ __('Escolha quais comunicações deseja receber.') }}</p>
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <div class="switch-card">
                                            <input type="hidden" name="notify_email_system" value="0">
                                            <input class="form-check-input" type="checkbox" id="notify_email_system" name="notify_email_system" value="1"
                                                @checked((bool) old('notify_email_system', $user->notify_email_system ?? true))>
                                            <label class="form-check-label switch-text" for="notify_email_system">{{ __('E-mails de notificações') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="switch-card">
                                            <input type="hidden" name="notify_email_news" value="0">
                                            <input class="form-check-input" type="checkbox" id="notify_email_news" name="notify_email_news" value="1"
                                                @checked((bool) old('notify_email_news', $user->notify_email_news ?? true))>
                                            <label class="form-check-label switch-text" for="notify_email_news">{{ __('E-mails de novidades') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="switch-card">
                                            <input type="hidden" name="notify_push_enabled" value="0">
                                            <input class="form-check-input" type="checkbox" id="notify_push_enabled" name="notify_push_enabled" value="1"
                                                @checked((bool) old('notify_push_enabled', $user->notify_push_enabled ?? true))>
                                            <label class="form-check-label switch-text" for="notify_push_enabled">{{ __('Push no app') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="switch-card">
                                            <input type="hidden" name="notify_push_system" value="0">
                                            <input class="form-check-input" type="checkbox" id="notify_push_system" name="notify_push_system" value="1"
                                                @checked((bool) old('notify_push_system', $user->notify_push_system ?? true))>
                                            <label class="form-check-label switch-text" for="notify_push_system">{{ __('Push de sistema') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="switch-card">
                                            <input type="hidden" name="notify_push_news" value="0">
                                            <input class="form-check-input" type="checkbox" id="notify_push_news" name="notify_push_news" value="1"
                                                @checked((bool) old('notify_push_news', $user->notify_push_news ?? true))>
                                            <label class="form-check-label switch-text" for="notify_push_news">{{ __('Push de novidades') }}</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="switch-card mt-3 d-flex flex-wrap align-items-center justify-content-between gap-2" data-push-device-block>
                                    <div>
                                        <div class="fw-semibold">{{ __('Notificações neste dispositivo') }}</div>
                                        <div class="text-muted small" data-push-device-status>{{ __('Autorize para receber avisos como "jogo instalado" mesmo com o app fechado.') }}</div>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-nintendo" data-push-device-enable>{{ __('Ativar neste dispositivo') }}</button>
                                </div>
                            </details>
                        </div>

                        <div class="text-end mt-3">
                            <button type="submit" class="btn btn-nintendo">{{ __('Salvar Preferências') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- [modelo torrent] Secao "Premium e distribuicao" / "Acesso Tinfoil Premium"
             REMOVIDA: o acesso premium e o Tinfoil sairam do produto. As rotas
             settings.tinfoil-users.*, tinfoil.index e update.tinfoilpassword tambem
             foram removidas. As tabelas tinfoil_users/tinfoil_resources NAO foram
             dropadas -- o dado continua la caso precise ser retomado. --}}

                <!-- Exportação e Conta -->
                <div class="col-12">
                    <div class="settings-block-label">
                        <div>
                            <div class="eyebrow">{{ __('Conta e Segurança') }}</div>
                            <h4>{{ __('Exportação, autenticação e proteção da conta') }}</h4>
                            <p>{{ __('Exportação de dados, 2FA e exclusão da conta ficam agrupados aqui para reduzir confusão com storage e biblioteca.') }}</p>
                        </div>
                    </div>
                </div>
                <div class="col-12 mb-4" id="settings-account">
                    <div class="card nintendo-card h-100">
                        <div class="card-header">
                            <h5 class="mb-0">{{ __('Exportação e Conta') }}</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <div class="p-3 border rounded h-100">
                                        <h6 class="fw-bold mb-2">{{ __('Baixar todos os saves') }}</h6>
                                        <p class="text-muted small mb-3">
                                            {{ __('Gera um arquivo ZIP com todos os saves disponíveis da sua conta.') }}
                                        </p>
                                        <form id="formDownloadAllSaves" action="{{ route('settings.download-saves') }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-primary w-100">
                                                <i data-feather="download" class="me-1"></i> {{ __('Baixar saves') }}
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>

                            <hr>

                            <div class="p-3 border rounded mb-3">
                                <h6 class="fw-bold mb-2">{{ __('Autenticação em duas etapas (2FA)') }}</h6>
                                <p class="text-muted small mb-3">
                                    {{ __('Ative o app autenticador para gerar códigos temporários (TOTP).') }}
                                </p>

                                @if($twoFactorEnabled)
                                    <div class="alert alert-success small">
                                        <strong>{{ __('2FA está ativo.') }}</strong>
                                        {{ __('Para desativar, informe um código válido do app autenticador.') }}
                                    </div>
                                    <form id="formDisable2FA" action="{{ route('settings.2fa.disable') }}" method="POST">
                                        @csrf
                                        <div class="input-group">
                                            <input type="text" name="two_factor_disable_code" class="form-control" maxlength="16" placeholder="000000" required>
                                            <button type="button" class="btn btn-outline-danger" onclick="confirmDisable2FA()">
                                                <i data-feather="shield-off" class="me-1"></i> {{ __('Desativar 2FA') }}
                                            </button>
                                        </div>
                                    </form>
                                @else
                                    @if(!empty($twoFactorPendingSecret))
                                        <div class="row g-3 align-items-center mb-3">
                                            <div class="col-md-4 text-center">
                                                @if(!empty($twoFactorQrSvg))
                                                    <div class="d-inline-block p-2 border rounded bg-white">{!! $twoFactorQrSvg !!}</div>
                                                @else
                                                    <div class="text-muted small">{{ __('Não foi possível gerar QR no momento.') }}</div>
                                                @endif
                                            </div>
                                            <div class="col-md-8">
                                                <p class="small mb-2">{{ __('Escaneie o QR Code no app (Google Authenticator, Microsoft Authenticator, Authy, etc.)') }}</p>
                                                <p class="small mb-2">{{ __('Chave manual:') }} <code>{{ $twoFactorPendingSecret }}</code></p>
                                                <form id="formEnable2FA" action="{{ route('settings.2fa.enable') }}" method="POST">
                                                    @csrf
                                                    <div class="input-group">
                                                        <input type="text" name="two_factor_code" class="form-control" maxlength="16" placeholder="000000" required>
                                                        <button type="submit" class="btn btn-primary">
                                                            <i data-feather="shield" class="me-1"></i> {{ __('Ativar 2FA') }}
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    @else
                                        <form id="formSetup2FA" action="{{ route('settings.2fa.setup') }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-primary">
                                                <i data-feather="shield" class="me-1"></i> {{ __('Configurar 2FA com app autenticador') }}
                                            </button>
                                        </form>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Danger Zone -->
                <div class="col-12">
                    <div class="settings-block-label">
                        <div>
                            <div class="eyebrow">{{ __('Risco alto') }}</div>
                            <h4>{{ __('Ações destrutivas') }}</h4>
                            <p>{{ __('Aqui ficam somente operações irreversíveis ou que exigem reimportação posterior.') }}</p>
                        </div>
                    </div>
                </div>
                <div class="col-12 mb-4" id="settings-danger">
                    <div class="card nintendo-card settings-danger-shell">
                        <div class="card-header">
                            <h5 class="mb-0">{{ __('Zona de Perigo') }}</h5>
                        </div>
                        <div class="card-body">
                            <h6 class="fw-bold text-danger">{{ __('Limpar Biblioteca de Jogos') }}</h6>
                            <p class="text-muted small">
                                {{ __('Esta ação removerá permanentemente todos os') }} <strong>{{ __('Jogos, Updates e DLCs') }}</strong> {{ __('associados à sua conta.') }}
                                <br>
                                {{ __('Seus') }} <strong>{{ __('Saves') }}</strong> {{ __('e conexões com nuvem (Google/OneDrive)') }} <strong>{{ __('NÃO') }}</strong> {{ __('serão afetados.') }}
                            </p>
                            <form id="formWipeGames" action="{{ route('settings.wipe-games') }}" method="POST">
                                @csrf
                                <button type="button" class="btn btn-outline-danger" onclick="confirmWipeGames()">
                                    <i data-feather="trash-2" class="me-1"></i> {{ __('Limpar meus jogos') }}
                                </button>
                            </form>

                            <hr>

                            <h6 class="fw-bold text-danger">{{ __('Limpar Registros de Saves') }}</h6>
                            <p class="text-muted small">
                                {{ __('Esta ação remove apenas os') }} <strong>{{ __('registros de saves no banco') }}</strong> {{ __('da sua conta.') }}
                                <br>
                                {{ __('Os arquivos físicos na nuvem/local') }} <strong>{{ __('NÃO') }}</strong> {{ __('serão excluídos.') }}
                            </p>
                            <form id="formWipeSaves" action="{{ route('settings.wipe-saves') }}" method="POST">
                                @csrf
                                <button type="button" class="btn btn-outline-danger" onclick="confirmWipeSaves()">
                                    <i data-feather="database" class="me-1"></i> {{ __('Limpar meus saves') }}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Interface Settings -->
                <div class="col-12 mb-4">
                    <div class="card nintendo-card h-100">
                        <div class="card-header">
                            <h5 class="mb-0">{{ __('Interface') }}</h5>
                        </div>
                        <div class="card-body">
                            <div class="py-2">
                                <label class="form-label small fw-bold text-uppercase" for="themeModeSelect">{{ __('Tema da interface') }}</label>
                                <select id="themeModeSelect" class="form-select">
                                    <option value="light">{{ __('Light') }}</option>
                                    <option value="dark">{{ __('Dark') }}</option>
                                    <option value="auto">{{ __('Auto (seguir sistema)') }}</option>
                                </select>
                                <div class="form-text mt-2">{{ __('Auto usa o tema do seu dispositivo (claro/escuro).') }}</div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
            </div>


            <!-- Modal Scan OneDrive -->
            <div class="modal fade" id="oneDriveScanModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form id="oneDriveScanForm">
                        @csrf
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">{{ __('Escanear Pasta OneDrive') }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p>{{ __('Insira o ID da pasta do OneDrive que você deseja escanear.') }}</p>
                                <input type="text" name="folder_id" id="oneDriveFolderId" class="form-control"
                                       placeholder="Folder ID" required>
                                <small class="text-muted">{{ __('Você pode obter o ID na URL ao acessar a pasta no navegador.') }}</small>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Fechar') }}</button>
                                <button type="submit" class="btn btn-nintendo" id="btnStartOneDriveScan">{{ __('Escanear') }}</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            @include('partials.progress_modal')
        @endsection
        @push('script-page')
            <script>
                // =========================
                // Push de notificações neste dispositivo
                // =========================
                document.addEventListener('DOMContentLoaded', function () {
                    const block = document.querySelector('[data-push-device-block]');
                    if (!block) return;

                    const btn = block.querySelector('[data-push-device-enable]');
                    const status = block.querySelector('[data-push-device-status]');
                    const supported = ('Notification' in window) && ('PushManager' in window) && ('serviceWorker' in navigator);

                    function setStatus(text) {
                        if (status) status.textContent = text;
                    }

                    async function refreshState() {
                        if (!supported) {
                            setStatus('Este navegador não suporta notificações push.');
                            if (btn) btn.disabled = true;
                            return;
                        }

                        const permission = Notification.permission;
                        if (permission === 'denied') {
                            setStatus('Notificações bloqueadas no navegador. Libere nas permissões do site para ativar.');
                            if (btn) btn.disabled = true;
                            return;
                        }

                        let hasSubscription = false;
                        try {
                            const registration = window.NPS && window.NPS.ensureServiceWorker
                                ? await window.NPS.ensureServiceWorker()
                                : null;
                            if (registration && registration.pushManager) {
                                hasSubscription = Boolean(await registration.pushManager.getSubscription());
                            }
                        } catch (_) {
                        }

                        if (permission === 'granted' && hasSubscription) {
                            setStatus('Ativado neste dispositivo. Você receberá avisos como "jogo instalado".');
                            if (btn) btn.textContent = 'Reativar neste dispositivo';
                        } else {
                            setStatus('Autorize para receber avisos como "jogo instalado" mesmo com o app fechado.');
                        }
                    }

                    if (btn) {
                        btn.addEventListener('click', async function () {
                            if (!supported || !window.NPS || typeof window.NPS.enableNativePush !== 'function') {
                                setStatus('Não foi possível ativar notificações neste navegador.');
                                return;
                            }
                            btn.disabled = true;
                            try {
                                await window.NPS.enableNativePush();
                            } finally {
                                btn.disabled = false;
                                refreshState();
                            }
                        });
                    }

                    refreshState();
                });

                // =========================
                // Theme Mode Setting (Light / Dark / Auto)
                // =========================
                document.addEventListener('DOMContentLoaded', function() {
                    const themeModeSelect = document.getElementById('themeModeSelect');
                    if(themeModeSelect) {
                        const normalizeMode = (mode) => (mode === 'light' || mode === 'dark' || mode === 'auto') ? mode : 'auto';
                        const initialMode = window.NPS?.theme?.getMode
                            ? normalizeMode(window.NPS.theme.getMode())
                            : normalizeMode(localStorage.getItem('npshop_theme_mode') || localStorage.getItem('npshop_theme') || 'auto');

                        themeModeSelect.value = initialMode;

                        themeModeSelect.addEventListener('change', function() {
                            const nextMode = normalizeMode(this.value);
                            if (window.NPS?.theme?.apply) {
                                window.NPS.theme.apply(nextMode);
                            } else {
                                localStorage.setItem('npshop_theme_mode', nextMode);
                                if (nextMode === 'dark' || nextMode === 'light') {
                                    localStorage.setItem('npshop_theme', nextMode);
                                    document.body.setAttribute('data-theme', nextMode);
                                    document.body.setAttribute('data-bs-theme', nextMode);
                                    document.body.classList.toggle('dark', nextMode === 'dark');
                                } else {
                                    const systemTheme = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                                    localStorage.setItem('npshop_theme', systemTheme);
                                    document.body.setAttribute('data-theme', systemTheme);
                                    document.body.setAttribute('data-bs-theme', systemTheme);
                                    document.body.classList.toggle('dark', systemTheme === 'dark');
                                }
                                document.body.setAttribute('data-theme-mode', nextMode);
                            }
                        });

                        document.addEventListener('npshop:theme-changed', function(event) {
                            const mode = normalizeMode((event && event.detail && event.detail.mode) ? event.detail.mode : 'auto');
                            if (themeModeSelect.value !== mode) {
                                themeModeSelect.value = mode;
                            }
                        });
                    }
                });

                // =========================
                // Google APIs – escopo global
                // =========================
                window.gisLoaded = function () {
                    console.log('Google Identity Services carregado');
                };

                (function initSaveSanitizeOverrides() {
                    const list = document.getElementById('sanitize-overrides-list');
                    const addBtn = document.getElementById('add-sanitize-override');
                    const optionsTemplate = document.getElementById('sanitize-game-options-template');
                    if (!list || !addBtn) return;
                    const selectOptions = optionsTemplate ? optionsTemplate.innerHTML.trim() : '<option value="">Selecione um jogo</option>';

                    const buildRow = (index) => {
                        const row = document.createElement('div');
                        row.className = 'row g-2 mb-2 sanitize-override-row';
                        row.innerHTML = `
                            <div class="col-md-4">
                                <select class="form-select" name="sanitize_overrides[${index}][title_id]">
                                    ${selectOptions}
                                </select>
                            </div>
                            <div class="col-md-4">
                                <select class="form-select" name="sanitize_overrides[${index}][mode]">
                                    <option value="keep_all">Manter todos</option>
                                    <option value="keep_last">Manter apenas o último</option>
                                    <option value="keep_last_n" selected>Manter últimos N</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <input type="number" min="1" max="100" class="form-control" name="sanitize_overrides[${index}][keep_n]" value="3" placeholder="N">
                            </div>
                            <div class="col-md-1 d-flex align-items-center">
                                <button type="button" class="btn btn-outline-danger btn-sm w-100 remove-sanitize-override">x</button>
                            </div>
                        `;

                        return row;
                    };

                    const reindexRows = () => {
                        const rows = Array.from(list.querySelectorAll('.sanitize-override-row'));
                        rows.forEach((row, idx) => {
                            row.querySelectorAll('input, select').forEach((el) => {
                                const current = el.getAttribute('name') || '';
                                const updated = current.replace(/sanitize_overrides\[\d+]/, `sanitize_overrides[${idx}]`);
                                el.setAttribute('name', updated);
                            });
                        });
                    };

                    addBtn.addEventListener('click', () => {
                        const index = list.querySelectorAll('.sanitize-override-row').length;
                        list.appendChild(buildRow(index));
                    });

                    list.addEventListener('click', (event) => {
                        const target = event.target;
                        if (!(target instanceof HTMLElement)) return;
                        if (!target.classList.contains('remove-sanitize-override')) return;
                        const row = target.closest('.sanitize-override-row');
                        if (!row) return;
                        row.remove();
                        reindexRows();
                    });
                })();

                (function initManualSaveSanitizeRunner() {
                    const button = document.getElementById('run-save-sanitize-now');
                    const select = document.getElementById('manual-sanitize-title');
                    const status = document.getElementById('save-sanitize-run-status');
                    if (!button || !select || !status) return;

                    const runUrl = button.getAttribute('data-run-url') || '';
                    if (!runUrl) return;

                    button.addEventListener('click', async () => {
                        const titleId = (select.value || '').trim().toUpperCase();
                        if (!titleId) {
                            status.className = 'small text-danger mt-3';
                            status.textContent = 'Selecione um jogo para executar a sanitização.';
                            return;
                        }

                        const originalText = button.textContent;
                        button.disabled = true;
                        button.textContent = 'Executando...';
                        status.className = 'small text-muted mt-3';
                        status.textContent = 'Executando sanitização manual...';

                        try {
                            const response = await fetch(runUrl, {
                                method: 'POST',
                                headers: {
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                    'Accept': 'application/json',
                                    'Content-Type': 'application/json',
                                },
                                body: JSON.stringify({
                                    title_id: titleId,
                                }),
                            });

                            const payload = await response.json().catch(() => ({}));
                            if (!response.ok || !payload.ok) {
                                const message = payload.message || 'Falha ao executar sanitização manual.';
                                status.className = 'small text-danger mt-3';
                                status.textContent = message;
                                return;
                            }

                            const scanned = Number(payload.scanned || 0);
                            const deleted = Number(payload.deleted || 0);
                            const skipped = Number(payload.skipped || 0);
                            const keep = payload.keep === null ? 'todos' : String(payload.keep);
                            const mode = String(payload.mode || 'keep_all');
                            const modeLabel = mode === 'keep_last'
                                ? 'manter apenas o último'
                                : (mode === 'keep_last_n' ? 'manter últimos N' : 'manter todos');
                            const titleName = String(payload.title_name || payload.title_id || titleId);
                            const titleLabel = String(payload.title_id || titleId);

                            status.className = 'small text-success mt-3';
                            status.textContent = `Concluído: ${titleName} (${titleLabel}) | Política: ${modeLabel} | Keep: ${keep} | Verificados: ${scanned} | Removidos: ${deleted} | Ignorados: ${skipped}.`;
                        } catch (error) {
                            status.className = 'small text-danger mt-3';
                            status.textContent = 'Erro de rede ao executar sanitização manual.';
                        } finally {
                            button.disabled = select.options.length <= 1;
                            button.textContent = originalText || 'Executar sanitização';
                        }
                    });
                })();

                function confirmWipeGames() {
                    Swal.fire({
                        title: '{{ __('Tem certeza absoluta?') }}',
                        text: "{{ __('Isso apagará TODOS os seus jogos, updates e DLCs da biblioteca. Esta ação não pode ser desfeita e você terá que escanear tudo novamente!') }}",
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        cancelButtonColor: '#3085d6',
                        confirmButtonText: '{{ __('Sim, limpar tudo!') }}',
                        cancelButtonText: '{{ __('Cancelar') }}'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            document.getElementById('formWipeGames').submit();
                        }
                    })
                }

                function confirmWipeSaves() {
                    Swal.fire({
                        title: '{{ __('Tem certeza absoluta?') }}',
                        text: "{{ __('Isso removerá apenas os registros de saves do banco da sua conta. Os arquivos nos provedores (Google/OneDrive/local) NÃO serão excluídos.') }}",
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        cancelButtonColor: '#3085d6',
                        confirmButtonText: '{{ __('Sim, limpar registros') }}',
                        cancelButtonText: '{{ __('Cancelar') }}'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            document.getElementById('formWipeSaves').submit();
                        }
                    })
                }

                function confirmDisable2FA() {
                    Swal.fire({
                        title: '{{ __('Desativar 2FA?') }}',
                        text: "{{ __('Sua conta deixará de exigir códigos do app autenticador.') }}",
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        cancelButtonColor: '#3085d6',
                        confirmButtonText: '{{ __('Desativar') }}',
                        cancelButtonText: '{{ __('Cancelar') }}'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            document.getElementById('formDisable2FA').submit();
                        }
                    });
                }

                function copyReferralLink() {
                    const el = document.getElementById('referral-link-input');
                    if (!el || !el.value) {
                        toastr.warning('{{ __('Link de indicação indisponível.') }}');
                        return;
                    }

        }

        // =========================
        // Google Picker handler
        // =========================
        function handleGooglePicker() {
            if (typeof loadPicker === 'function') {
                loadPicker();
            } else {
                toastr.error('{{ __('Biblioteca do Picker não carregada. Recarregue a página.') }}');
            }
        }

        // =========================
        // OneDrive Scan
        // =========================
        document.addEventListener('DOMContentLoaded', function () {
            const odForm = document.getElementById('oneDriveScanForm');

            if (!odForm) return;

            odForm.addEventListener('submit', async function (e) {
                e.preventDefault();

                const folderId = document.getElementById('oneDriveFolderId').value;
                const btn = document.getElementById('btnStartOneDriveScan');

                btn.disabled = true;
                btn.innerHTML =
                    '<span class="spinner-border spinner-border-sm" role="status"></span> {{ __('Iniciando processo...') }}';

                try {
                    const response = await fetch('{{ route('onedrive.process.folder') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ folder_id: folderId })
                    });

                    const res = await response.json();

                    if (response.ok) {
                        toastr.success(res.message || '{{ __('Scan iniciado!') }}');

                        const modalEl = document.getElementById('oneDriveScanModal');
                        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                        modal.hide();

                        if (
                            res.job_id &&
                            window.NPS &&
                            typeof window.NPS.startOrResumePolling === 'function'
                        ) {
                            window.NPS.startOrResumePolling(res.job_id);
                        }
                    } else {
                        toastr.error(res.message || '{{ __('Erro ao iniciar scan.') }}');
                    }
                } catch (err) {
                    console.error(err);
                    toastr.error('{{ __('Erro de conexão ao servidor.') }}');
                } finally {
                    btn.disabled = false;
                    btn.textContent = '{{ __('Escanear') }}';
                }
            });
        });

        @if($isPremiumDonor)


        @endif
    </script>
    @if(!empty($gameImportEnabled))
        <script async defer src="https://accounts.google.com/gsi/client" onload="gisLoaded()"></script>
        @include('partials.google_picker_script')
    @endif
@endpush
