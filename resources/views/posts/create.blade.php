@extends('layouts.admin')

@section('title', __('Publicar no NP Social'))
@section('breadcrumb', __('Comunidade / Novo post'))

@section('content')
    <div class="social-shell">
        <div class="container-xxl py-4" style="max-width: 900px;">
            <a href="{{ route('posts.index') }}" class="btn btn-sm btn-light border rounded-pill mb-3">
                <i class="fas fa-arrow-left me-1"></i>{{ __('Voltar ao feed') }}
            </a>

            <div class="social-create-modal p-3 p-md-4">
                <div class="mb-3">
                    <div class="small text-uppercase fw-bold text-muted">{{ __('Novo post') }}</div>
                    <h5 class="fw-bold mb-0">{{ __('Publicar no NP Social') }}</h5>
                </div>

                <form id="social-create-post-form" action="{{ route('posts.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="row g-3">
                        <div class="col-12">
                            <div class="social-upload-block">
                                <div class="social-upload-block-head">
                                    <div>
                                        <label class="form-label fw-semibold mb-1">{{ __('Capa do post') }}</label>
                                        <div class="small text-muted">{{ __('Uma imagem principal com preview, crop, rotação e substituição.') }}</div>
                                    </div>
                                    <div class="d-flex gap-2 flex-wrap">
                                        <button class="btn btn-sm btn-outline-secondary social-primary-upload-trigger" type="button">{{ __('Escolher imagem') }}</button>
                                        <button class="btn btn-sm btn-outline-secondary social-primary-remove-trigger d-none" type="button">{{ __('Remover') }}</button>
                                    </div>
                                </div>
                                <input id="social-primary-media-input" type="file" name="media" class="d-none" accept="image/*">
                                <div id="social-primary-dropzone" class="social-dropzone social-primary-dropzone" tabindex="0" role="button">
                                    <div class="social-dropzone-empty">
                                        <i class="fas fa-image"></i>
                                        <strong>{{ __('Arraste a imagem principal aqui') }}</strong>
                                        <span>{{ __('Ou clique para selecionar um arquivo.') }}</span>
                                    </div>
                                    <div id="social-primary-crop-shell" class="social-primary-crop-shell d-none">
                                        <div class="social-primary-crop-stage">
                                            <img id="social-primary-crop-image" alt="{{ __('Preview da mídia principal') }}">
                                        </div>
                                        <div class="social-primary-toolbar">
                                            <button class="btn btn-sm btn-outline-secondary social-crop-action" type="button" data-action="rotate-left">
                                                <i class="fas fa-undo-alt me-1"></i>{{ __('Girar') }}
                                            </button>
                                            <button class="btn btn-sm btn-outline-secondary social-crop-action" type="button" data-action="rotate-right">
                                                <i class="fas fa-redo-alt me-1"></i>{{ __('Girar') }}
                                            </button>
                                            <button class="btn btn-sm btn-outline-secondary social-crop-action" type="button" data-action="zoom-in">
                                                <i class="fas fa-search-plus me-1"></i>{{ __('Zoom') }}
                                            </button>
                                            <button class="btn btn-sm btn-outline-secondary social-crop-action" type="button" data-action="zoom-out">
                                                <i class="fas fa-search-minus me-1"></i>{{ __('Zoom') }}
                                            </button>
                                            <button class="btn btn-sm btn-outline-secondary social-crop-action" type="button" data-action="reset">
                                                <i class="fas fa-sync-alt me-1"></i>{{ __('Resetar') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold">{{ __('Título') }}</label>
                            <input type="text" name="title" class="form-control form-control-lg rounded-4" placeholder="{{ __('Título do post') }}" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">{{ __('Texto') }}</label>
                            <div class="d-flex gap-1 flex-wrap mb-2">
                                <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="composer-body-modal" data-wrap="**">{{ __('Negrito') }}</button>
                                <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="composer-body-modal" data-wrap="_">{{ __('Itálico') }}</button>
                                <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="composer-body-modal" data-prefix="## ">{{ __('Título') }}</button>
                                <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="composer-body-modal" data-prefix="- ">{{ __('Lista') }}</button>
                                <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="composer-body-modal" data-prefix="> ">{{ __('Citação') }}</button>
                            </div>
                            <textarea id="composer-body-modal" name="body" rows="6" class="form-control rounded-4" placeholder="O que está rolando? Use &#64;username para mencionar alguém." required></textarea>
                            <div class="small text-muted mt-2">{{ __('Aceita Markdown leve: `**negrito**`, `_itálico_`, listas, citações e `código`.') }}</div>
                        </div>

                        <div class="col-12">
                            <div class="social-upload-block">
                                <div class="social-upload-block-head">
                                    <div>
                                        <label class="form-label fw-semibold mb-1">{{ __('Galeria') }}</label>
                                        <div class="small text-muted">{{ __('Aceita múltiplas imagens com drag and drop e preview antes do envio.') }}</div>
                                    </div>
                                    <button class="btn btn-sm btn-outline-secondary social-gallery-trigger" type="button">{{ __('Adicionar arquivos') }}</button>
                                </div>
                                <input id="social-gallery-input" type="file" name="media_files[]" class="d-none" accept="image/*" multiple>
                                <div id="social-gallery-dropzone" class="social-dropzone social-gallery-dropzone" tabindex="0" role="button">
                                    <div class="social-dropzone-empty">
                                        <i class="fas fa-images"></i>
                                        <strong>{{ __('Solte imagens da galeria aqui') }}</strong>
                                        <span>{{ __('Ou clique para selecionar vários arquivos.') }}</span>
                                    </div>
                                    <div id="social-gallery-preview-grid" class="social-gallery-preview-grid d-none"></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 d-flex align-items-center justify-content-between gap-3 flex-wrap pt-2">
                            <div class="d-flex align-items-center gap-3 flex-wrap">
                                <div class="form-check form-switch">
                                    <input type="hidden" name="is_public" value="0">
                                    <input class="form-check-input" type="checkbox" id="is_public_modal" name="is_public" value="1" checked>
                                    <label class="form-check-label" for="is_public_modal">{{ __('Público') }}</label>
                                </div>
                                @if(auth()->user()?->canCreateAnnouncements())
                                    <div class="form-check form-switch">
                                        <input type="hidden" name="is_announcement" value="0">
                                        <input class="form-check-input" type="checkbox" id="is_announcement_modal" name="is_announcement" value="1">
                                        <label class="form-check-label" for="is_announcement_modal">{{ __('Anúncio') }}</label>
                                    </div>
                                @endif
                            </div>
                        </div>
                        <div class="col-12">
                            <button class="btn social-submit-btn social-submit-btn-primary social-submit-btn-block w-100 rounded-pill py-3" type="submit" style="--bs-btn-bg:#d71920;--bs-btn-border-color:#d71920;--bs-btn-color:#fff;--bs-btn-hover-bg:#b40f17;--bs-btn-hover-border-color:#b40f17;--bs-btn-hover-color:#fff;--bs-btn-active-bg:#b40f17;--bs-btn-active-border-color:#b40f17;--bs-btn-active-color:#fff;background:#d71920;border-color:#d71920;color:#fff;">
                                {{ __('Postar') }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('head')
    <link rel="stylesheet" href="{{ asset('dist/libs/cropper/dist/cropper.min.css') }}">
@endpush

@push('styles')
    <style>
        .social-shell {
            --social-bg: linear-gradient(180deg, #f4f6fb 0%, #fbfcfe 48%, #eef2f7 100%);
            --social-stroke: rgba(15, 23, 42, 0.08);
            --social-card: rgba(255, 255, 255, 0.98);
            --social-shadow: 0 18px 40px rgba(15, 23, 42, 0.07);
            --social-copy: #334155;
            --social-red: #d71920;
            --social-red-dark: #b40f17;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-shell {
            --social-bg: linear-gradient(180deg, #172233 0%, #1b283a 48%, #142031 100%);
            --social-stroke: rgba(148, 163, 184, 0.18);
            --social-card: rgba(22, 31, 45, 0.98);
            --social-shadow: 0 20px 44px rgba(0, 0, 0, 0.24);
            --social-copy: #c7d4e5;
        }

        .social-hero,
        .social-create-bar,
        .social-tabs,
        .social-mobile-banner {
            background: var(--social-bg);
            border: 1px solid var(--social-stroke);
            border-radius: 28px;
            box-shadow: var(--social-shadow);
            padding: 1.5rem;
        }

        .social-create-bar {
            border-style: dashed;
        }

        .social-create-trigger {
            border: 0;
            background: var(--social-red);
            color: #fff;
            border-radius: 999px;
            padding: 0.7rem 1.15rem 0.7rem 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 0.7rem;
            font-weight: 700;
            box-shadow: 0 16px 30px rgba(215, 25, 32, 0.25);
        }

        .social-create-trigger:hover,
        .social-submit-btn:hover,
        .social-submit-btn:focus,
        .social-submit-btn:active,
        .social-create-mini-btn:hover {
            background: var(--social-red-dark) !important;
            color: #fff !important;
            border-color: var(--social-red-dark) !important;
        }

        .social-create-trigger-plus {
            width: 2.25rem;
            height: 2.25rem;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.16);
            font-size: 1.45rem;
            line-height: 1;
        }

        .social-create-trigger-label {
            white-space: nowrap;
        }

        .social-create-mini-btn,
        .social-submit-btn {
            background: var(--social-red) !important;
            color: #fff !important;
            border: 1px solid var(--social-red) !important;
        }

        .social-submit-btn:disabled {
            background: var(--social-red) !important;
            color: #fff !important;
            border-color: var(--social-red) !important;
            opacity: 0.85;
        }

        .social-submit-btn-block {
            font-size: 1rem;
            font-weight: 800;
            letter-spacing: 0.01em;
            box-shadow: 0 16px 30px rgba(215, 25, 32, 0.2);
        }

        .social-create-modal {
            border: 0;
            border-radius: 28px;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.18);
        }

        .social-upload-block {
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 22px;
            padding: 1rem;
            background: rgba(248, 250, 252, 0.65);
        }

        .social-upload-block-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 0.9rem;
            flex-wrap: wrap;
        }

        .social-dropzone {
            border: 1.5px dashed rgba(15, 23, 42, 0.18);
            border-radius: 22px;
            background: #fff;
            min-height: 12rem;
            padding: 1rem;
            cursor: pointer;
            transition: border-color .18s ease, background-color .18s ease, transform .18s ease;
        }

        .social-dropzone:hover,
        .social-dropzone.is-dragover {
            border-color: rgba(215, 25, 32, 0.38);
            background: rgba(255, 248, 248, 0.98);
            transform: translateY(-1px);
        }

        .social-dropzone-empty {
            min-height: 9.5rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            gap: 0.45rem;
            color: #64748b;
        }

        .social-dropzone-empty i {
            font-size: 1.5rem;
            color: var(--social-red);
        }

        .social-primary-crop-shell {
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
        }

        .social-primary-crop-stage {
            width: 100%;
            min-height: 20rem;
            max-height: 28rem;
            overflow: hidden;
            border-radius: 18px;
            background: #edf2f7;
        }

        .social-primary-crop-stage img {
            display: block;
            max-width: 100%;
        }

        .social-primary-toolbar {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .social-gallery-preview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
            gap: 0.8rem;
        }

        .social-gallery-card {
            position: relative;
            border-radius: 18px;
            overflow: hidden;
            border: 1px solid rgba(15, 23, 42, 0.08);
            background: #f8fafc;
            aspect-ratio: 1 / 1;
        }

        .social-gallery-card img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .social-gallery-remove {
            position: absolute;
            top: 0.45rem;
            right: 0.45rem;
            width: 1.85rem;
            height: 1.85rem;
            border-radius: 999px;
            border: 0;
            background: rgba(15, 23, 42, 0.74);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .cropper-view-box,
        .cropper-face {
            border-radius: 18px;
        }

        .cropper-line,
        .cropper-point {
            background-color: var(--social-red);
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .modal-header,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .modal-body,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .modal-footer {
            background: var(--nps-theme-surface) !important;
            border-color: var(--nps-theme-border) !important;
            color: var(--nps-theme-text) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .modal-title,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .form-label,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .fw-semibold,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .fw-bold {
            color: var(--nps-theme-text) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .text-muted,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .small.text-muted,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .form-check-label {
            color: var(--nps-theme-text-soft) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-upload-block {
            background: linear-gradient(180deg, var(--nps-theme-surface-soft) 0%, #1a2637 100%) !important;
            border-color: var(--nps-theme-border) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-dropzone {
            background: #101926 !important;
            border-color: rgba(148, 163, 184, 0.22) !important;
            color: var(--nps-theme-text) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-dropzone:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-dropzone.is-dragover {
            background: #162234 !important;
            border-color: rgba(215, 25, 32, 0.5) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-dropzone-empty {
            color: var(--nps-theme-text-soft) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-primary-crop-stage,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-gallery-card {
            background: #101926 !important;
            border-color: var(--nps-theme-border) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-gallery-remove {
            background: rgba(2, 6, 23, 0.78) !important;
            color: #fff !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-crop-action,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-format-insert,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-primary-upload-trigger,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-primary-remove-trigger,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-gallery-trigger {
            background: var(--nps-theme-surface-soft) !important;
            border-color: var(--nps-theme-border) !important;
            color: var(--nps-theme-text) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-crop-action:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-format-insert:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-primary-upload-trigger:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-primary-remove-trigger:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-gallery-trigger:hover {
            background: var(--nps-theme-surface-strong) !important;
            color: #fff !important;
        }

        .social-submit-btn-primary,
        .social-submit-btn-primary:hover,
        .social-submit-btn-primary:focus,
        .social-submit-btn-primary:active,
        .social-submit-btn-primary:disabled,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:focus,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:active,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:disabled {
            background: var(--social-red) !important;
            color: #fff !important;
            border-color: var(--social-red) !important;
            background-image: none !important;
            --bs-btn-bg: var(--social-red) !important;
            --bs-btn-border-color: var(--social-red) !important;
            --bs-btn-color: #fff !important;
            --bs-btn-hover-bg: var(--social-red-dark) !important;
            --bs-btn-hover-border-color: var(--social-red-dark) !important;
            --bs-btn-hover-color: #fff !important;
            --bs-btn-active-bg: var(--social-red-dark) !important;
            --bs-btn-active-border-color: var(--social-red-dark) !important;
            --bs-btn-active-color: #fff !important;
        }

        .social-submit-btn-primary:hover,
        .social-submit-btn-primary:focus,
        .social-submit-btn-primary:active,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:focus,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:active {
            background: var(--social-red-dark) !important;
            border-color: var(--social-red-dark) !important;
        }

        .social-hero-title {
            font-size: clamp(2rem, 4vw, 3.4rem);
            letter-spacing: -0.04em;
        }

        .social-hero-copy {
            color: var(--social-copy);
            max-width: 50rem;
        }

        .social-hero-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.9rem;
        }

        .social-hero-stats div,
        .social-card,
        .social-ad-card {
            background: var(--social-card);
            border: 1px solid var(--social-stroke);
            box-shadow: var(--social-shadow);
            border-radius: 26px;
        }

        .social-hero-stats div {
            padding: 1rem;
        }

        .social-hero-stats small {
            display: block;
            color: #64748b;
            margin-bottom: 0.35rem;
        }

        .social-hero-stats strong {
            font-size: 1.35rem;
        }

        .social-card,
        .social-ad-card {
            padding: 1rem;
            position: relative;
        }

        .social-card {
            border-radius: 30px;
            border-color: rgba(15, 23, 42, 0.09);
            box-shadow: 0 14px 30px rgba(15, 23, 42, 0.06);
        }

        #social-feed-list {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .social-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.35rem 0.75rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .social-pill-primary { background: #dbeafe; color: #1d4ed8; }
        .social-pill-warning { background: #fef3c7; color: #92400e; }
        .social-pill-danger { background: #fee2e2; color: #b91c1c; }
        .social-pill-muted { background: #e2e8f0; color: #475569; }

        .social-pills .nav-link {
            border-radius: 999px;
            color: #334155;
        }

        .social-pills .nav-link.active {
            background: #111827;
            color: #fff;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-hero,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-bar,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-tabs,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-mobile-banner,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-hero-stats div {
            background: var(--social-bg) !important;
            border-color: var(--social-stroke) !important;
            color: #ecf3ff !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-hero-title,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-hero-stats strong,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-tabs h1,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-tabs h2,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-tabs h3,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-tabs h4,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-tabs h5,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-bar h5,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-mobile-banner h5 {
            color: #f8fbff !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-hero-copy,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-hero-stats small,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-bar .text-muted,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-bar .small.text-muted,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-mobile-banner .text-muted,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-mobile-banner .small.text-muted {
            color: #b8c6d9 !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pill-primary {
            background: rgba(59, 130, 246, 0.16) !important;
            color: #93c5fd !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pill-warning {
            background: rgba(245, 158, 11, 0.16) !important;
            color: #fcd34d !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pill-danger {
            background: rgba(239, 68, 68, 0.16) !important;
            color: #fca5a5 !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pill-muted {
            background: rgba(148, 163, 184, 0.16) !important;
            color: #cbd5e1 !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pills .nav-link {
            background: transparent !important;
            color: #cbd5e1 !important;
            border: 1px solid transparent;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pills .nav-link:hover {
            background: rgba(148, 163, 184, 0.08) !important;
            color: #f8fbff !important;
            border-color: rgba(148, 163, 184, 0.18) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pills .nav-link.active {
            background: #e11d2e !important;
            color: #fff !important;
            box-shadow: 0 10px 22px rgba(225, 29, 46, 0.24);
        }

        .social-avatar {
            object-fit: cover;
            border: 2px solid rgba(255, 255, 255, 0.9);
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.12);
        }

        .social-media {
            max-height: 290px;
            object-fit: cover;
            border: 1px solid rgba(15, 23, 42, 0.08);
        }

        .social-post-body,
        .social-post-body p {
            color: var(--social-copy);
            font-size: 0.96rem;
            line-height: 1.55;
        }

        .social-post-body.is-collapsed {
            display: -webkit-box;
            -webkit-line-clamp: 4;
            -webkit-box-orient: vertical;
            overflow: hidden;
            position: relative;
        }

        .social-post-body.is-expanded {
            display: block;
        }

        .social-post-body p:last-child {
            margin-bottom: 0;
        }

        .social-post-title {
            font-size: 1.02rem;
            line-height: 1.35;
            letter-spacing: -0.01em;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .social-post-body-feed {
            max-width: 100%;
        }

        .social-post-body-feed p,
        .social-post-body-quote p {
            margin-bottom: 0.45rem;
        }

        .social-post-body-feed,
        .social-post-body-quote {
            white-space: normal;
            word-break: break-word;
        }

        .social-post-body h1,
        .social-post-body h2,
        .social-post-body h3,
        .social-comment-body h1,
        .social-comment-body h2,
        .social-comment-body h3 {
            font-size: 0.98rem;
            line-height: 1.35;
            margin: 0.45rem 0 0.35rem;
            font-weight: 700;
        }

        .social-post-body blockquote,
        .social-comment-body blockquote {
            border-left: 3px solid #cbd5e1;
            padding-left: 0.7rem;
            color: #475569;
            margin: 0.55rem 0;
            font-size: 0.93rem;
        }

        .social-post-body code,
        .social-comment-body code {
            background: #e2e8f0;
            color: #0f172a;
            padding: 0.12rem 0.36rem;
            border-radius: 0.4rem;
            font-size: 0.87em;
        }

        .social-post-body pre,
        .social-comment-body pre {
            background: #0f172a;
            color: #f8fafc;
            padding: 0.75rem;
            border-radius: 1rem;
            overflow: auto;
            font-size: 0.84rem;
        }

        .social-post-body ul,
        .social-post-body ol {
            margin-bottom: 0.5rem;
            padding-left: 1.1rem;
        }

        .social-post-body li {
            margin-bottom: 0.15rem;
        }

        .social-stats-row {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            color: #64748b;
            font-size: 0.87rem;
            align-items: center;
            padding-top: 0.9rem;
            border-top: 1px solid rgba(15, 23, 42, 0.07);
        }

        .social-thread-link {
            color: #0f172a;
            font-weight: 600;
            text-decoration: none;
        }

        .social-thread-link:hover {
            text-decoration: underline;
        }

        .social-actions-row {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            flex-wrap: wrap;
        }

        .social-actions-row form {
            margin: 0;
        }

        .social-action-icon {
            width: 2.35rem;
            height: 2.35rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            border: 1px solid rgba(15, 23, 42, 0.12);
            background: #fff;
            color: #475569;
            text-decoration: none;
            transition: transform 0.15s ease, border-color 0.15s ease, color 0.15s ease, background 0.15s ease;
        }

        .social-action-icon:hover {
            color: #0f172a;
            border-color: rgba(15, 23, 42, 0.22);
            transform: translateY(-1px);
        }

        .social-action-icon.is-active.is-like {
            color: #dc2626;
            border-color: rgba(220, 38, 38, 0.18);
            background: rgba(254, 242, 242, 0.95);
        }

        .social-action-icon.is-disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .social-inline-form textarea,
        .social-inline-form input {
            border-radius: 18px;
        }

        .social-quote-card {
            border: 1px solid rgba(15, 23, 42, 0.08);
            background: linear-gradient(180deg, rgba(248, 250, 252, 0.95), rgba(241, 245, 249, 0.95));
            border-radius: 22px;
            padding: 0.85rem;
        }

        .social-quote-title {
            font-size: 0.94rem;
            line-height: 1.35;
        }

        .social-comment {
            background: rgba(248, 250, 252, 0.95);
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 18px;
            padding: 0.85rem;
        }

        .social-mobile-dock {
            position: sticky;
            bottom: calc(12px + env(safe-area-inset-bottom, 0px));
            z-index: 30;
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.55rem;
            margin-top: 1rem;
            padding: 0.75rem;
            background: rgba(255, 255, 255, 0.94);
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 22px;
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.12);
            backdrop-filter: blur(14px);
        }

        .social-mobile-dock a,
        .social-mobile-dock button {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 0.25rem;
            min-height: 56px;
            border: 0;
            background: transparent;
            color: #475569;
            text-decoration: none;
            border-radius: 16px;
            font-size: 0.78rem;
        }

        .social-mobile-dock a.active,
        .social-mobile-dock a:hover,
        .social-mobile-dock button:hover {
            background: rgba(17, 24, 39, 0.08);
            color: #111827;
        }

        .social-mobile-dock button {
            color: var(--social-red);
        }

        @media (max-width: 767px) {
            .social-hero-stats {
                grid-template-columns: 1fr;
            }

            .social-create-trigger {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
@endpush

@push('script-page')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const createPostForm = document.getElementById('social-create-post-form');
            const primaryInput = document.getElementById('social-primary-media-input');
            const primaryDropzone = document.getElementById('social-primary-dropzone');
            const primaryImage = document.getElementById('social-primary-crop-image');
            const primaryCropShell = document.getElementById('social-primary-crop-shell');
            const primaryRemoveTrigger = document.querySelector('.social-primary-remove-trigger');
            const primaryUploadTrigger = document.querySelector('.social-primary-upload-trigger');
            const galleryInput = document.getElementById('social-gallery-input');
            const galleryDropzone = document.getElementById('social-gallery-dropzone');
            const galleryPreviewGrid = document.getElementById('social-gallery-preview-grid');

            let cropper = null;
            let primaryObjectUrl = null;
            let galleryFiles = [];

            document.addEventListener('click', function (event) {
                const formatButton = event.target.closest('.social-format-insert');
                if (!formatButton) {
                    return;
                }

                const field = document.getElementById(formatButton.dataset.target || '');
                if (!field) {
                    return;
                }

                const start = field.selectionStart ?? field.value.length;
                const end = field.selectionEnd ?? field.value.length;
                const selected = field.value.slice(start, end);
                const wrap = formatButton.dataset.wrap || '';
                const prefix = formatButton.dataset.prefix || '';
                let insert = selected;

                if (wrap) {
                    insert = wrap + (selected || 'texto') + wrap;
                } else if (prefix) {
                    insert = prefix + (selected || 'texto');
                }

                field.setRangeText(insert, start, end, 'end');
                field.focus();
            });

            function setFilesOnInput(input, files) {
                const dataTransfer = new DataTransfer();
                files.forEach((file) => dataTransfer.items.add(file));
                input.files = dataTransfer.files;
            }

            function bindDropzone(zone, onFiles) {
                if (!zone) {
                    return;
                }

                ['dragenter', 'dragover'].forEach((eventName) => {
                    zone.addEventListener(eventName, function (event) {
                        event.preventDefault();
                        zone.classList.add('is-dragover');
                    });
                });

                ['dragleave', 'drop'].forEach((eventName) => {
                    zone.addEventListener(eventName, function (event) {
                        event.preventDefault();
                        zone.classList.remove('is-dragover');
                    });
                });

                zone.addEventListener('drop', function (event) {
                    const files = Array.from(event.dataTransfer?.files || []).filter((file) => file.type.startsWith('image/'));
                    if (files.length) {
                        onFiles(files);
                    }
                });
            }

            function resetPrimaryCropper() {
                if (cropper) {
                    cropper.destroy();
                    cropper = null;
                }

                if (primaryObjectUrl) {
                    URL.revokeObjectURL(primaryObjectUrl);
                    primaryObjectUrl = null;
                }

                if (primaryImage) {
                    primaryImage.removeAttribute('src');
                }

                primaryCropShell?.classList.add('d-none');
                primaryRemoveTrigger?.classList.add('d-none');
                primaryDropzone?.querySelector('.social-dropzone-empty')?.classList.remove('d-none');
            }

            function mountPrimaryCropper(file) {
                if (!primaryImage || !primaryInput || typeof Cropper === 'undefined') {
                    return;
                }

                if (cropper) {
                    cropper.destroy();
                    cropper = null;
                }

                if (primaryObjectUrl) {
                    URL.revokeObjectURL(primaryObjectUrl);
                }

                primaryObjectUrl = URL.createObjectURL(file);
                primaryCropShell?.classList.remove('d-none');
                primaryRemoveTrigger?.classList.remove('d-none');
                primaryDropzone?.querySelector('.social-dropzone-empty')?.classList.add('d-none');

                const bootCropper = function () {
                    cropper = new Cropper(primaryImage, {
                        viewMode: 1,
                        autoCropArea: 1,
                        responsive: true,
                        background: false,
                        dragMode: 'move',
                    });
                };

                let cropperBooted = false;
                const onImageReady = function () {
                    if (cropperBooted) {
                        return;
                    }

                    cropperBooted = true;
                    requestAnimationFrame(bootCropper);
                };

                primaryImage.addEventListener('load', onImageReady, { once: true });
                primaryImage.src = primaryObjectUrl;

                if (primaryImage.complete) {
                    onImageReady();
                }
            }

            function handlePrimaryFiles(files) {
                const [file] = files;
                if (!file || !primaryInput) {
                    return;
                }

                setFilesOnInput(primaryInput, [file]);
                mountPrimaryCropper(file);
            }

            function renderGalleryPreview() {
                if (!galleryPreviewGrid) {
                    return;
                }

                galleryPreviewGrid.innerHTML = '';

                if (galleryFiles.length === 0) {
                    galleryPreviewGrid.classList.add('d-none');
                    galleryDropzone?.querySelector('.social-dropzone-empty')?.classList.remove('d-none');
                    return;
                }

                galleryPreviewGrid.classList.remove('d-none');
                galleryDropzone?.querySelector('.social-dropzone-empty')?.classList.add('d-none');

                galleryFiles.forEach((file, index) => {
                    const card = document.createElement('div');
                    card.className = 'social-gallery-card';

                    const image = document.createElement('img');
                    image.alt = file.name;
                    image.src = URL.createObjectURL(file);

                    const removeButton = document.createElement('button');
                    removeButton.type = 'button';
                    removeButton.className = 'social-gallery-remove';
                    removeButton.innerHTML = '<i class="fas fa-times"></i>';
                    removeButton.addEventListener('click', function () {
                        galleryFiles.splice(index, 1);
                        setFilesOnInput(galleryInput, galleryFiles);
                        renderGalleryPreview();
                    });

                    card.appendChild(image);
                    card.appendChild(removeButton);
                    galleryPreviewGrid.appendChild(card);
                });
            }

            function appendGalleryFiles(newFiles) {
                const imageFiles = newFiles.filter((file) => file.type.startsWith('image/'));
                galleryFiles = galleryFiles.concat(imageFiles).slice(0, 6);
                setFilesOnInput(galleryInput, galleryFiles);
                renderGalleryPreview();
            }

            primaryUploadTrigger?.addEventListener('click', function () {
                primaryInput?.click();
            });

            primaryDropzone?.addEventListener('click', function (event) {
                if (
                    event.target.closest('.social-primary-crop-shell') ||
                    event.target.closest('.social-primary-toolbar') ||
                    event.target.closest('.cropper-container') ||
                    event.target.closest('.social-crop-action')
                ) {
                    return;
                }

                primaryInput?.click();
            });

            primaryDropzone?.addEventListener('keydown', function (event) {
                if (
                    event.target.closest('.social-primary-crop-shell') ||
                    event.target.closest('.social-primary-toolbar') ||
                    event.target.closest('.cropper-container') ||
                    event.target.closest('.social-crop-action')
                ) {
                    return;
                }

                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    primaryInput?.click();
                }
            });

            primaryInput?.addEventListener('change', function () {
                handlePrimaryFiles(Array.from(primaryInput.files || []));
            });

            primaryRemoveTrigger?.addEventListener('click', function () {
                primaryInput.value = '';
                resetPrimaryCropper();
            });

            document.querySelectorAll('.social-crop-action').forEach((button) => {
                button.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();

                    if (!cropper) {
                        return;
                    }

                    const action = button.dataset.action;
                    if (action === 'rotate-left') cropper.rotate(-90);
                    if (action === 'rotate-right') cropper.rotate(90);
                    if (action === 'zoom-in') cropper.zoom(0.1);
                    if (action === 'zoom-out') cropper.zoom(-0.1);
                    if (action === 'reset') cropper.reset();
                });
            });

            document.querySelector('.social-gallery-trigger')?.addEventListener('click', function () {
                galleryInput?.click();
            });

            galleryDropzone?.addEventListener('click', function () {
                galleryInput?.click();
            });

            galleryDropzone?.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    galleryInput?.click();
                }
            });

            galleryInput?.addEventListener('change', function () {
                appendGalleryFiles(Array.from(galleryInput.files || []));
            });

            bindDropzone(primaryDropzone, handlePrimaryFiles);
            bindDropzone(galleryDropzone, appendGalleryFiles);

            createPostForm?.addEventListener('submit', async function (event) {
                if (!cropper || !primaryInput?.files?.length) {
                    return;
                }

                event.preventDefault();

                const originalFile = primaryInput.files[0];
                const canvas = cropper.getCroppedCanvas({
                    maxWidth: 2048,
                    maxHeight: 2048,
                    imageSmoothingQuality: 'high',
                });

                if (!canvas) {
                    createPostForm.submit();
                    return;
                }

                const blob = await new Promise((resolve) => canvas.toBlob(resolve, originalFile.type || 'image/jpeg', 0.92));
                if (!blob) {
                    createPostForm.submit();
                    return;
                }

                const croppedFile = new File([blob], originalFile.name || 'cover.jpg', {
                    type: blob.type || originalFile.type || 'image/jpeg',
                    lastModified: Date.now(),
                });

                setFilesOnInput(primaryInput, [croppedFile]);
                createPostForm.submit();
            });
        });
    </script>
    <script src="{{ asset('dist/libs/cropper/dist/cropper.min.js') }}"></script>
@endpush
