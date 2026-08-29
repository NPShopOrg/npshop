@php
    $logo = url('assets/logo.png');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    @include('partials.analytics.gtag')
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" media="(prefers-color-scheme: light)" content="#f6f8fc">
    <meta name="theme-color" media="(prefers-color-scheme: dark)" content="#121820">

    <title>@yield('title', 'NPShop - Sincronização segura de arquivos de salvamento')</title>
    <meta name="description" content="@yield('meta_description', 'Sincronização e restauração segura de arquivos de salvamento com integração segura ao Google Drive.')">
    <link rel="canonical" href="@yield('canonical', route('home'))">

    <meta property="og:site_name" content="NPShop">
    <meta property="og:title" content="@yield('og_title', 'NPShop - Sincronização segura de arquivos de salvamento')">
    <meta property="og:description" content="@yield('og_description', 'Gerencie, sincronize e restaure arquivos de salvamento com segurança e privacidade.')">
    <meta property="og:type" content="website">
    <meta property="og:url" content="@yield('og_url', url()->current())">
    <meta property="og:image" content="@yield('og_image', $logo)">

    <link rel="icon" type="image/png" sizes="32x32" href="{{ $logo }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ $logo }}">
    <link rel="manifest" href="{{ secure_url('manifest.json') }}">
    <script src="{{ secure_url('pwa-runtime.js') }}" defer></script>
    <script src="{{ secure_url('pwa-install.js') }}" defer></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="NPShop">

    <link href="{{ asset('landing/dist/css/style.css') }}" rel="stylesheet"/>

    @stack('landing_head')

    <script>
        (function () {
            try {
                var modeKey = 'npshop_theme_mode';
                var legacyKey = 'npshop_theme';
                var forceAutoKey = 'npshop_theme_forced_auto_v1';
                var mode = localStorage.getItem(modeKey);
                var legacy = localStorage.getItem(legacyKey);

                if (!localStorage.getItem(forceAutoKey)) {
                    mode = 'auto';
                    localStorage.setItem(modeKey, 'auto');
                    localStorage.setItem(forceAutoKey, '1');
                }

                if (mode !== 'dark' && mode !== 'light' && mode !== 'auto') {
                    mode = (legacy === 'dark' || legacy === 'light') ? legacy : 'auto';
                }

                var systemTheme = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches)
                    ? 'dark'
                    : 'light';
                var effectiveTheme = mode === 'auto' ? systemTheme : mode;
                var root = document.documentElement;

                root.setAttribute('data-theme-mode', mode);
                root.setAttribute('data-theme', effectiveTheme);
                root.setAttribute('data-bs-theme', effectiveTheme);
            } catch (e) {
                document.documentElement.setAttribute('data-theme-mode', 'auto');
                document.documentElement.setAttribute('data-theme', 'light');
                document.documentElement.setAttribute('data-bs-theme', 'light');
            }
        })();
    </script>

    <style>
        :root {
            --safe-top: env(safe-area-inset-top);
            --safe-bottom: env(safe-area-inset-bottom);
            --nintendo-red: #e60012;
            --nintendo-red-dark: #b3000e;
            --nintendo-ink: #1f2937;
            --nintendo-bg: #f6f8fc;
            --nintendo-surface: #ffffff;
            --nintendo-line: #e7ecf3;
            --nps-theme-surface: #ffffff;
            --nps-theme-surface-soft: #f8fafc;
            --nps-theme-surface-strong: #eef4fb;
            --nps-theme-text: #1f2937;
            --nps-theme-text-soft: #64748b;
            --nps-theme-text-faint: #94a3b8;
            --nps-theme-border: #e7ecf3;
            --nps-theme-shadow: 0 10px 26px rgba(15, 23, 42, 0.06);
            --bs-body-font-family: 'Plus Jakarta Sans', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            --bs-primary: var(--nintendo-red);
            --bs-primary-rgb: 230, 0, 18;
            --bs-danger: var(--nintendo-red);
            --bs-danger-rgb: 230, 0, 18;
        }

        [data-theme="dark"] {
            --nps-theme-surface: #161f2d;
            --nps-theme-surface-soft: #1b2636;
            --nps-theme-surface-strong: #223247;
            --nps-theme-text: #ecf3ff;
            --nps-theme-text-soft: #b7c6da;
            --nps-theme-text-faint: #8ea0ba;
            --nps-theme-border: #2d3b4f;
            --nps-theme-shadow: 0 14px 34px rgba(0, 0, 0, 0.28);
            --nintendo-bg: #0e1622;
            --nintendo-surface: #161f2d;
            --nintendo-line: #2d3b4f;
        }

        html, body {
            background: linear-gradient(180deg, #fff 0%, var(--nintendo-bg) 100%);
            color: var(--nps-theme-text);
            font-family: var(--bs-body-font-family);
            overscroll-behavior-y: contain;
        }

        body[data-theme="dark"],
        body[data-theme="dark"] .main-wrapper,
        body[data-theme="dark"] .landing-main {
            background: #0e1622;
            color: var(--nps-theme-text);
        }

        h1, h2, h3, h4, h5, h6 {
            color: var(--nps-theme-text);
            letter-spacing: 0;
        }

        a {
            color: var(--nintendo-red);
        }

        a:hover {
            color: #b3000e;
        }

        .section {
            padding: 4rem 0;
        }

        .section-sm {
            padding: 2.5rem 0;
        }

        .mobile-app-bar {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: calc(60px + var(--safe-top));
            padding-top: var(--safe-top);
            background: linear-gradient(90deg, var(--nintendo-red-dark) 0%, var(--nintendo-red) 70%, #ff5a5f 100%);
            backdrop-filter: blur(10px);
            z-index: 1000;
            box-shadow: 0 1px 10px rgba(0, 0, 0, .05);
            padding-inline: 1rem;
            align-items: center;
            gap: .5rem;
        }

        .mobile-menu-btn {
            border: 1px solid rgba(255,255,255,.4);
            background: rgba(255,255,255,.14);
            border-radius: 10px;
            width: 38px;
            height: 38px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 1.2rem;
            line-height: 1;
        }

        .mobile-nav-panel {
            display: none;
            position: fixed;
            top: calc(60px + var(--safe-top));
            left: 0;
            right: 0;
            z-index: 999;
            background: var(--nps-theme-surface);
            border-top: 1px solid var(--nps-theme-border);
            border-bottom: 1px solid var(--nps-theme-border);
            box-shadow: var(--nps-theme-shadow);
            padding: .75rem 1rem;
        }

        .mobile-nav-panel.open {
            display: block;
        }

        .mobile-nav-links a {
            display: block;
            padding: .7rem .2rem;
            color: var(--nps-theme-text);
            text-decoration: none;
            border-bottom: 1px solid var(--nps-theme-border);
            font-weight: 500;
        }

        .mobile-nav-links a:last-child {
            border-bottom: 0;
        }

        .mobile-bottom-cta {
            display: none;
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            padding: 1rem;
            padding-bottom: calc(1rem + var(--safe-bottom));
            background: var(--nps-theme-surface);
            border-top: 1px solid var(--nps-theme-border);
            box-shadow: 0 -10px 26px rgba(15, 23, 42, .08);
            z-index: 1000;
        }

        .main-wrapper {
            min-height: 100vh;
            padding-bottom: 110px;
        }

        .landing-main {
            width: 100%;
        }

        .landing-page-container {
            width: min(100%, 1160px);
            margin-inline: auto;
            padding-inline: 1rem;
        }

        .landing-card {
            background: var(--nps-theme-surface);
            border: 1px solid var(--nps-theme-border);
            border-radius: 14px;
            padding: 1.25rem;
            box-shadow: var(--nps-theme-shadow);
        }

        .topheader {
            border-bottom: 0 !important;
            background: linear-gradient(90deg, var(--nintendo-red-dark) 0%, var(--nintendo-red) 60%, #ff5a5f 100%) !important;
            box-shadow: 0 8px 24px rgba(179, 0, 14, .18);
        }

        .topheader .navbar-brand .h5 {
            color: #fff;
            font-weight: 800;
        }

        .topheader .navbar-brand img,
        .mobile-app-bar img {
            background: #fff;
            border-radius: 12px;
            padding: 3px;
        }

        .topheader .nav-link {
            color: rgba(255, 255, 255, .82) !important;
            font-weight: 600;
        }

        .topheader .nav-link:hover {
            color: #fff !important;
        }

        .topheader .btn-outline-secondary {
            border-color: rgba(255, 255, 255, .6);
            color: #fff;
        }

        .topheader .btn-outline-secondary:hover {
            background: #fff;
            border-color: #fff;
            color: var(--nintendo-red);
        }

        .topheader .btn-success {
            background: #fff !important;
            border-color: #fff !important;
            color: var(--nintendo-red) !important;
        }

        .topheader .btn-success:hover {
            background: #fff4f5 !important;
            border-color: #fff4f5 !important;
        }

        .btn-success {
            background: linear-gradient(135deg, var(--nintendo-red) 0%, #ff4d57 100%) !important;
            border-color: var(--nintendo-red) !important;
        }

        .btn-success:hover {
            background: linear-gradient(135deg, #c40010 0%, #df4049 100%) !important;
            border-color: #c40010 !important;
        }

        .btn-outline-secondary {
            border-color: rgba(230, 0, 18, .4);
            color: var(--nintendo-red);
        }

        .btn-outline-secondary:hover {
            background: var(--nintendo-red);
            border-color: var(--nintendo-red);
            color: #fff;
        }

        /* Nintendo UI Kit (public) */
        .nintendo-card {
            border: 1px solid var(--nps-theme-border);
            border-radius: 14px;
            background: var(--nps-theme-surface);
            box-shadow: var(--nps-theme-shadow);
            color: var(--nps-theme-text);
        }

        .nintendo-title {
            font-weight: 800;
            letter-spacing: 0;
            color: var(--nps-theme-text);
        }

        .nintendo-subtitle {
            color: var(--nps-theme-text-soft);
            font-weight: 500;
        }

        .nintendo-pill {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            border-radius: 999px;
            padding: .35rem .65rem;
            border: 1px solid rgba(230, 0, 18, 0.2);
            background: rgba(230, 0, 18, 0.06);
            color: var(--nintendo-red);
            font-size: .78rem;
            font-weight: 700;
        }

        .btn-nintendo {
            background: linear-gradient(135deg, var(--nintendo-red) 0%, #ff4d57 100%);
            border: 1px solid var(--nintendo-red);
            color: #fff;
            font-weight: 700;
        }

        .btn-nintendo:hover {
            background: linear-gradient(135deg, #c40010 0%, #df4049 100%);
            border-color: #c40010;
            color: #fff;
        }

        .btn-nintendo-soft {
            background: rgba(230, 0, 18, 0.06);
            border: 1px solid rgba(230, 0, 18, 0.25);
            color: var(--nintendo-red);
            font-weight: 700;
        }

        .btn-nintendo-soft:hover {
            background: rgba(230, 0, 18, 0.12);
            color: #b3000e;
        }

        .modal-content {
            border: 1px solid var(--nps-theme-border);
            border-radius: 14px;
            overflow: hidden;
            background: var(--nps-theme-surface);
            color: var(--nps-theme-text);
            box-shadow: var(--nps-theme-shadow);
        }

        .modal-header {
            background: var(--nps-theme-surface-soft);
            border-bottom: 1px solid var(--nps-theme-border);
        }

        .modal-footer {
            border-top: 1px solid var(--nps-theme-border);
            background: var(--nps-theme-surface);
        }

        .table {
            --bs-table-bg: transparent;
            --bs-table-color: var(--nps-theme-text);
            border-color: var(--nps-theme-border);
            color: var(--nps-theme-text);
        }

        .table thead th {
            border-bottom: 1px solid var(--nps-theme-border);
            color: var(--nps-theme-text);
            font-size: .78rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0;
        }

        .table tbody td {
            vertical-align: middle;
            border-bottom: 1px solid var(--nps-theme-border);
        }

        .table-hover tbody tr:hover > * {
            --bs-table-bg-state: rgba(230, 0, 18, .05);
            --bs-table-color-state: var(--nps-theme-text);
        }

        .bg-light,
        .list-group-item.bg-light,
        pre.bg-light,
        code.bg-light {
            background-color: var(--nps-theme-surface-soft) !important;
            color: var(--nps-theme-text) !important;
            border-color: var(--nps-theme-border) !important;
        }

        .bg-white,
        .card,
        .dropdown-menu,
        .list-group-item {
            background-color: var(--nps-theme-surface) !important;
            border-color: var(--nps-theme-border) !important;
            color: var(--nps-theme-text) !important;
        }

        .card {
            border-radius: 14px;
            box-shadow: var(--nps-theme-shadow);
        }

        .text-muted,
        .text-secondary,
        .text-white-50,
        .small.text-muted {
            color: var(--nps-theme-text-soft) !important;
        }

        .text-danger {
            color: var(--nintendo-red) !important;
        }

        .form-control,
        .form-select,
        .input-group-text {
            background-color: var(--nps-theme-surface) !important;
            border-color: var(--nps-theme-border) !important;
            color: var(--nps-theme-text) !important;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: rgba(230, 0, 18, .45) !important;
            box-shadow: 0 0 0 .2rem rgba(230, 0, 18, .15) !important;
        }

        .alert {
            border-radius: 12px;
        }

        .progress {
            background-color: var(--nps-theme-surface-strong);
        }

        .progress-bar {
            background: linear-gradient(135deg, var(--nintendo-red) 0%, #ff4d57 100%);
        }

        .public-shell-footer {
            background: var(--nps-theme-surface);
            border-top: 1px solid var(--nps-theme-border);
            color: var(--nps-theme-text-soft);
        }

        .public-shell-footer a {
            color: var(--nps-theme-text-soft);
        }

        .public-shell-footer a:hover {
            color: var(--nintendo-red);
        }

        body[data-theme="dark"] .topheader {
            box-shadow: 0 10px 30px rgba(0, 0, 0, .28);
        }

        body[data-theme="dark"] .btn-nintendo-soft,
        body[data-theme="dark"] .btn-outline-secondary,
        body[data-theme="dark"] .btn-outline-primary {
            background: var(--nps-theme-surface-soft);
            border-color: var(--nps-theme-border);
            color: #ff8f96;
        }

        body[data-theme="dark"] .btn-nintendo-soft:hover,
        body[data-theme="dark"] .btn-outline-secondary:hover,
        body[data-theme="dark"] .btn-outline-primary:hover {
            background: var(--nps-theme-surface-strong);
            color: #fff;
        }

        @media (max-width: 768px) {
            .mobile-app-bar,
            .mobile-bottom-cta {
                display: flex;
            }

            .topheader {
                display: none;
            }

            .pt-safe {
                padding-top: calc(90px + var(--safe-top)) !important;
            }

            .main-wrapper {
                padding-bottom: 92px;
            }

            .section {
                padding: 2.5rem 0;
            }

            .section-sm {
                padding: 2rem 0;
            }
        }
    </style>

    @stack('landing_styles')
    @include('partials.game_image_fallback')
</head>
<body class="@yield('body_class')">
<script>
    (function () {
        try {
            var modeKey = 'npshop_theme_mode';
            var legacyKey = 'npshop_theme';
            var forceAutoKey = 'npshop_theme_forced_auto_v1';
            var mode = localStorage.getItem(modeKey);
            var legacy = localStorage.getItem(legacyKey);

            if (!localStorage.getItem(forceAutoKey)) {
                mode = 'auto';
                localStorage.setItem(modeKey, 'auto');
                localStorage.setItem(forceAutoKey, '1');
            }

            if (mode !== 'dark' && mode !== 'light' && mode !== 'auto') {
                mode = (legacy === 'dark' || legacy === 'light') ? legacy : 'auto';
            }

            var systemTheme = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches)
                ? 'dark'
                : 'light';
            var effectiveTheme = mode === 'auto' ? systemTheme : mode;
            var root = document.documentElement;

            document.body.setAttribute('data-theme-mode', mode);
            document.body.setAttribute('data-theme', effectiveTheme);
            document.body.setAttribute('data-bs-theme', effectiveTheme);
            document.body.classList.toggle('dark', effectiveTheme === 'dark');
            root.setAttribute('data-theme-mode', mode);
            root.setAttribute('data-theme', effectiveTheme);
            root.setAttribute('data-bs-theme', effectiveTheme);
        } catch (e) {
            document.body.setAttribute('data-theme-mode', 'auto');
            document.body.setAttribute('data-theme', 'light');
            document.body.setAttribute('data-bs-theme', 'light');
            document.documentElement.setAttribute('data-theme-mode', 'auto');
            document.documentElement.setAttribute('data-theme', 'light');
            document.documentElement.setAttribute('data-bs-theme', 'light');
        }
    })();
</script>
<div class="main-wrapper">
    <div class="mobile-app-bar">
        <button type="button" class="mobile-menu-btn" id="mobileMenuToggle" aria-label="{{ __('Abrir menu') }}" aria-expanded="false">
            ☰
        </button>
        <img src="{{ $logo }}" width="32" alt="NPShop">
        <strong class="text-white">NPShop</strong>
        @guest
            <a href="{{ route('login') }}" class="btn btn-sm btn-light ms-auto">{{ __('Entrar') }}</a>
        @else
            <a href="{{ route('dashboard') }}" class="landing-userbar-chip" title="{{ __('Minha conta') }}">
                <img src="{{ auth()->user()->avatar_url }}" alt="">
                <span>{{ \Illuminate\Support\Str::limit(strtok(auth()->user()->name, ' '), 12) }}</span>
            </a>
        @endguest
    </div>
    <nav class="mobile-nav-panel" id="mobileNavPanel" aria-label="{{ __('Menu mobile') }}">
        <div class="mobile-nav-links">
            <a href="{{ route('home') }}#switch-links">{{ __('Central Switch') }}</a>
            <a href="{{ route('site.switch.hub') }}">{{ __('Guia Switch') }}</a>
            <a href="{{ route('site.switch.history') }}">{{ __('Historia') }}</a>
            <a href="{{ route('site.switch.stats') }}">{{ __('Estatisticas') }}</a>
            <a href="{{ route('site.switch.safe-links') }}">{{ __('Links seguros') }}</a>
            <a href="{{ route('site.how-it-works') }}">{{ __('Como funciona') }}</a>
            <a href="{{ route('mods.public') }}">Mod Packs</a>
            <a href="{{ route('donate.public') }}">{{ __('Contribuir') }}</a>
            <a href="{{ route('site.transparency') }}">{{ __('Transparência') }}</a>
            <a href="{{ route('site.faq') }}">FAQ</a>
            @guest
                <a href="{{ route('login') }}">{{ __('Entrar') }}</a>
                <a href="{{ route('register') }}">{{ __('Criar conta') }}</a>
            @else
                <hr style="border-color:rgba(255,255,255,.15);margin:.5rem 0;">
                <a href="{{ route('dashboard') }}"><strong>{{ __('Minha conta') }}</strong> · {{ \Illuminate\Support\Str::limit(auth()->user()->name, 18) }}</a>
                <a href="{{ route('wishlist.index') }}">{{ __('Lista de desejos') }}</a>
                <a href="{{ route('profile') }}">{{ __('Perfil') }}</a>
                <form method="POST" action="{{ route('logout') }}" class="mt-1">
                    @csrf
                    <button type="submit" style="background:none;border:none;color:#ff8a8a;font:inherit;padding:0;cursor:pointer;">{{ __('Sair') }}</button>
                </form>
            @endguest
        </div>
    </nav>

    <style>
        /* Header auth-aware (JS-free via <details>) — dá segurança ao usuário logado. */
        .landing-user { position:relative; }
        .landing-user > summary { list-style:none; cursor:pointer; display:flex; align-items:center; gap:.5rem; padding:.3rem .55rem .3rem .35rem; border:1px solid #e2e8f0; border-radius:999px; background:#fff; font-weight:700; color:#0f172a; transition:border-color .15s; }
        .landing-user > summary::-webkit-details-marker { display:none; }
        .landing-user > summary:hover, .landing-user[open] > summary { border-color:#e60012; }
        .landing-user-av { width:30px; height:30px; border-radius:50%; object-fit:cover; border:1px solid #e2e8f0; }
        .landing-user-name { font-size:.85rem; max-width:140px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .landing-user-caret { font-size:.62rem; color:#94a3b8; }
        .landing-user-menu { position:absolute; right:0; top:calc(100% + .45rem); min-width:236px; background:#fff; border:1px solid #e2e8f0; border-radius:14px; box-shadow:0 12px 34px rgba(15,23,42,.16); padding:.5rem; z-index:1050; }
        .landing-user-head { display:flex; align-items:center; gap:.6rem; padding:.5rem .55rem; border-bottom:1px solid #eef2f7; margin-bottom:.35rem; }
        .landing-user-head img { width:42px; height:42px; border-radius:50%; object-fit:cover; }
        .landing-user-head strong { display:block; font-size:.9rem; color:#0f172a; line-height:1.15; }
        .landing-user-head span { font-size:.72rem; color:#16a34a; font-weight:800; display:inline-flex; align-items:center; gap:.25rem; }
        .landing-user-menu a, .landing-user-menu button { display:flex; align-items:center; gap:.55rem; width:100%; text-align:left; padding:.5rem .6rem; border-radius:9px; font-size:.86rem; font-weight:600; color:#0f172a; text-decoration:none; background:none; border:none; cursor:pointer; }
        .landing-user-menu a:hover { background:#f8fafc; color:#e60012; }
        .landing-user-menu form { margin:.35rem 0 0; border-top:1px solid #eef2f7; padding-top:.35rem; }
        .landing-user-menu button { color:#dc2626; } .landing-user-menu button:hover { background:#fef2f2; }
        .landing-userbar-chip { display:flex; align-items:center; gap:.4rem; margin-left:auto; text-decoration:none; color:#fff; font-weight:700; font-size:.85rem; }
        .landing-userbar-chip img { width:28px; height:28px; border-radius:50%; object-fit:cover; border:1.5px solid rgba(255,255,255,.65); }
    </style>

    <header class="topheader py-3 border-bottom bg-white">
        <div class="container-fluid px-4">
            <nav class="navbar navbar-expand-md navbar-light">
                <a class="navbar-brand d-flex align-items-center gap-2" href="{{ route('home') }}">
                    <img src="{{ $logo }}" width="44" alt="NPShop">
                    <span class="h5 mb-0">NPShop</span>
                </a>

                <div class="collapse navbar-collapse">
                    <ul class="navbar-nav ms-3 align-items-center">
                        <li class="nav-item"><a class="nav-link text-secondary pe-3" href="{{ route('home') }}#switch-links">{{ __('Central Switch') }}</a></li>
                        <li class="nav-item"><a class="nav-link text-secondary pe-3" href="{{ route('site.switch.hub') }}">{{ __('Guia Switch') }}</a></li>
                        <li class="nav-item"><a class="nav-link text-secondary pe-3" href="{{ route('site.switch.history') }}">{{ __('Historia') }}</a></li>
                        <li class="nav-item"><a class="nav-link text-secondary pe-3" href="{{ route('site.switch.stats') }}">{{ __('Estatisticas') }}</a></li>
                        <li class="nav-item"><a class="nav-link text-secondary pe-3" href="{{ route('site.switch.safe-links') }}">{{ __('Links seguros') }}</a></li>
                        <li class="nav-item"><a class="nav-link text-secondary pe-3" href="{{ route('site.how-it-works') }}">{{ __('Como funciona') }}</a></li>
                        <li class="nav-item"><a class="nav-link text-secondary pe-3" href="{{ route('mods.public') }}">Mod Packs</a></li>
                        <li class="nav-item"><a class="nav-link text-secondary pe-3" href="{{ route('donate.public') }}">{{ __('Contribuir') }}</a></li>
                        <li class="nav-item"><a class="nav-link text-secondary pe-3" href="{{ route('site.transparency') }}">{{ __('Transparência') }}</a></li>
                    </ul>
                </div>

                <ul class="navbar-nav ms-auto align-items-center gap-2">
                    @guest
                        <li class="nav-item">
                            <a href="{{ route('login') }}" class="btn btn-outline-secondary btn-sm">{{ __('Entrar') }}</a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('register') }}" class="btn btn-success btn-sm">{{ __('Criar conta') }}</a>
                        </li>
                    @else
                        <li class="nav-item">
                            <details class="landing-user">
                                <summary>
                                    <img src="{{ auth()->user()->avatar_url }}" alt="" class="landing-user-av">
                                    <span class="landing-user-name">{{ \Illuminate\Support\Str::limit(auth()->user()->name, 16) }}</span>
                                    <span class="landing-user-caret">▼</span>
                                </summary>
                                <div class="landing-user-menu">
                                    <div class="landing-user-head">
                                        <img src="{{ auth()->user()->avatar_url }}" alt="">
                                        <div>
                                            <strong>{{ \Illuminate\Support\Str::limit(auth()->user()->name, 22) }}</strong>
                                            <span>● {{ __('Sessão ativa') }}</span>
                                        </div>
                                    </div>
                                    <a href="{{ route('dashboard') }}">{{ __('Minha conta') }}</a>
                                    <a href="{{ route('discover.index') }}">{{ __('Descobrir') }}</a>
                                    <a href="{{ route('wishlist.index') }}">{{ __('Lista de desejos') }}</a>
                                    <a href="{{ route('profile') }}">{{ __('Perfil') }}</a>
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <button type="submit">{{ __('Sair') }}</button>
                                    </form>
                                </div>
                            </details>
                        </li>
                    @endguest
                </ul>
            </nav>
        </div>
    </header>

    @include('partials.pinned_announcement')

    <main class="landing-main @yield('landing_main_class', 'pt-safe')">
        @hasSection('landing_content')
            @yield('landing_content')
        @else
            @include('partials.landing.home-content')
        @endif
    </main>

    <footer class="public-shell-footer py-4 text-center px-3">
        © {{ date('Y') }} NPShop.
        <a href="{{ route('site.how-it-works') }}" class="text-decoration-none ms-2">{{ __('Como funciona') }}</a>
        <span class="mx-2">|</span>
        <a href="{{ route('site.security') }}" class="text-decoration-none">{{ __('Segurança') }}</a>
        <span class="mx-2">|</span>
        <a href="{{ route('site.switch.hub') }}" class="text-decoration-none">{{ __('Guia Switch') }}</a>
        <span class="mx-2">|</span>
        <a href="{{ route('site.faq') }}" class="text-decoration-none">FAQ</a>
        <span class="mx-2">|</span>
        <a href="{{ route('site.transparency') }}" class="text-decoration-none">{{ __('Transparência') }}</a>
        <span class="mx-2">|</span>
        <a href="{{ route('terms') }}" class="text-decoration-none">{{ __('Termos') }}</a>
        <span class="mx-2">|</span>
        <a href="{{ route('privacy') }}" class="text-decoration-none">{{ __('Privacidade') }}</a>
    </footer>
</div>

<div class="mobile-bottom-cta">
    <a href="{{ route('register') }}" class="btn btn-success w-100">{{ __('Criar conta grátis') }}</a>
</div>

<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', async () => {
            try {
                const registrations = await navigator.serviceWorker.getRegistrations();
                await Promise.all(registrations.map((registration) => registration.unregister().catch(() => false)));
                if ('caches' in window) {
                    const keys = await caches.keys();
                    await Promise.all(keys.map((key) => caches.delete(key).catch(() => false)));
                }
            } catch (_) {
            }
        });
    }

    const mobileToggle = document.getElementById('mobileMenuToggle');
    const mobilePanel = document.getElementById('mobileNavPanel');

    if (mobileToggle && mobilePanel) {
        mobileToggle.addEventListener('click', () => {
            const isOpen = mobilePanel.classList.toggle('open');
            mobileToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });

        mobilePanel.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => {
                mobilePanel.classList.remove('open');
                mobileToggle.setAttribute('aria-expanded', 'false');
            });
        });

        document.addEventListener('click', (event) => {
            if (!mobilePanel.classList.contains('open')) {
                return;
            }
            const clickedInside = mobilePanel.contains(event.target) || mobileToggle.contains(event.target);
            if (!clickedInside) {
                mobilePanel.classList.remove('open');
                mobileToggle.setAttribute('aria-expanded', 'false');
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                mobilePanel.classList.remove('open');
                mobileToggle.setAttribute('aria-expanded', 'false');
            }
        });
    }
</script>
<script src="{{ asset('landing/dist/js/main.js') }}"></script>
@stack('landing_scripts')
</body>
</html>
