@php
	$logo = url('assets/logo.png');
@endphp

<head>
    @include('partials.analytics.gtag')
	<meta charset="utf-8" />
	<meta http-equiv="X-UA-Compatible" content="IE=edge" />
	<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover" />
    <meta name="theme-color" content="#f6f8fc" id="nps-theme-color-meta" />
	<meta name="keywords"
		content="npshop nintendo switch saves" />
	<meta name="description" content="NPShop é a ferramenta que o seu switch precisa!" />
	<meta name="robots" content="noindex,nofollow" />
	<title>NPShop</title>
	<link rel="canonical" href="{{ url('/') }}" />
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
	<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
	<!-- Favicon icon -->
	<link rel="icon" type="image/png" sizes="16x16" href="{{secure_url('favicon.ico')}}" />

    <!-- Icons / PWA -->
    <link rel="icon" type="image/png" sizes="32x32" href="{{ $logo }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ $logo }}">
    <link rel="manifest" href="{{secure_url('manifest.json')}}">

    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="NPShop">
    <link rel="apple-touch-icon" href="{{ $logo }}">


    <!-- this page js -->


	<!-- Vector CSS -->
	<link rel="stylesheet" href="{{secure_url('dist/libs/jvectormap/jquery-jvectormap.css')}}">
	<link rel="stylesheet" href="{{secure_url('dist/libs/datatables.net-bs5/css/dataTables.bootstrap5.min.css')}}">
	<link rel="stylesheet" href="{{secure_url('dist/libs/prismjs/themes/prism-okaidia.min.css')}}">
	<link rel="stylesheet" href="{{secure_url('dist/libs/dropzone/dist/min/dropzone.min.css')}}">
	<link href="{{secure_url('dist/css/style.min.css')}}" rel="stylesheet" />
	<link href="{{ asset('css/system-refine.css') }}" rel="stylesheet" />
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
    @stack('styles')
    @stack('head')
	<!-- HTML5 Shim and Respond.js IE8 support of HTML5 elements and media queries -->
	<!-- WARNING: Respond.js doesn't work if you view the page via file:// --><!--[if lt IE 9]>
	<script src="https://oss.maxcdn.com/libs/html5shiv/3.7.0/html5shiv.js"></script>
    <script src="https://oss.maxcdn.com/libs/respond.js/1.4.2/respond.min.js"></script><![endif]-->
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

                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                var effectiveTheme = mode === 'auto' ? (prefersDark ? 'dark' : 'light') : mode;
                var bgColor = effectiveTheme === 'dark' ? '#121820' : '#f6f8fc';

                var doc = document.documentElement;
                doc.setAttribute('data-theme-mode', mode);
                doc.setAttribute('data-theme', effectiveTheme);
                doc.setAttribute('data-bs-theme', effectiveTheme);
                doc.style.backgroundColor = bgColor;
                doc.classList.add('nps-page-enter');

                var themeMeta = document.getElementById('nps-theme-color-meta');
                if (themeMeta) {
                    themeMeta.setAttribute('content', bgColor);
                }

                window.addEventListener('pageshow', function () {
                    requestAnimationFrame(function () {
                        doc.classList.add('nps-page-ready');
                    });
                });
            } catch (e) {
                document.documentElement.style.backgroundColor = '#f6f8fc';
            }
        })();
    </script>
    <style>
        html, body {
            background-color: #f6f8fc;
        }

        html[data-theme="dark"], html[data-theme="dark"] body {
            background-color: #121820 !important;
        }

        @media (prefers-color-scheme: dark) {
            html, body {
                background-color: #121820;
            }
        }

        @media (prefers-reduced-motion: no-preference) {
            html.nps-page-enter .page-wrapper {
                opacity: .985;
                transform: translateY(2px);
                transition: opacity .18s ease, transform .22s ease;
            }

            html.nps-page-enter.nps-page-ready .page-wrapper {
                opacity: 1;
                transform: none;
            }
        }

        :root {
            --bs-body-bg: #f4f6f9;
            --bs-card-bg: #ffffff;
            --bs-text-main: #3e5569;
        }
        [data-theme="dark"] {
            --bs-body-bg: #121212;
            --bs-card-bg: #1e1e1e;
            --bs-text-main: #e0e0e0;
            --bs-border-color: #2d2d2d;
            --bs-primary-dark: #3b82f6; /* Example brighter blue for dark mode if needed */
        }
        [data-theme="dark"] body,
        [data-theme="dark"] .page-wrapper,
        [data-theme="dark"] #main-wrapper {
            background-color: var(--bs-body-bg) !important;
            color: var(--bs-text-main) !important;
        }

        /* CARDS */
        [data-theme="dark"] .card {
            background-color: var(--bs-card-bg) !important;
            border-color: var(--bs-border-color) !important;
            color: var(--bs-text-main);
        }
        [data-theme="dark"] .card-header,
        [data-theme="dark"] .card-footer {
            background-color: rgba(255, 255, 255, 0.05) !important;
            border-color: var(--bs-border-color) !important;
        }

        /* TEXTS & UTILS */
        [data-theme="dark"] .text-dark,
        [data-theme="dark"] .text-body,
        [data-theme="dark"] h1, [data-theme="dark"] h2, [data-theme="dark"] h3,
        [data-theme="dark"] h4, [data-theme="dark"] h5, [data-theme="dark"] h6 {
            color: #f1f1f1 !important;
        }
        [data-theme="dark"] .text-muted { color: #adb5bd !important; }
        [data-theme="dark"] .bg-light { background-color: #2c2c2c !important; }
        [data-theme="dark"] .bg-white { background-color: #1e1e1e !important; }
        [data-theme="dark"] .border, [data-theme="dark"] .border-top, [data-theme="dark"] .border-bottom,
        [data-theme="dark"] .border-start, [data-theme="dark"] .border-end {
            border-color: var(--bs-border-color) !important;
        }

        /* TOPBAR & SIDEBAR SPECIFIC OVERRIDES */
        [data-theme="dark"] .topbar { background: #1a1a1a !important; border-bottom: 1px solid #333; }
        [data-theme="dark"] .topbar .navbar-header { background: #1a1a1a !important; }
        [data-theme="dark"] .topbar .navbar-collapse { background-color: #1a1a1a !important; }

        /* FORCE WHITE ICONS IN HEADER ON DARK MODE */
        [data-theme="dark"] .topbar .nav-link svg,
        [data-theme="dark"] .topbar .nav-link i {
            color: #fff !important;
        }

        /* SIDEBAR CONTAINER OVERRIDES (PerfectScrollbar) */
        [data-theme="dark"] .left-sidebar,
        [data-theme="dark"] .scroll-sidebar,
        [data-theme="dark"] .sidebar-nav,
        [data-theme="dark"] .ps-container,
        [data-theme="dark"] .ps-theme-default {
            background: #1a1a1a !important;
            border-right: 1px solid #333;
        }

        /* Explicitly force internal sidebar elements */
        [data-theme="dark"] #sidebarnav {
            background-color: #1a1a1a !important;
        }

        /* TABLES - Force transparency or dark bg */
        [data-theme="dark"] .table {
            color: #e0e0e0;
            --bs-table-hover-color: #fff;
            --bs-table-hover-bg: rgba(255, 255, 255, 0.05);
            background-color: transparent !important;
            border-color: var(--bs-border-color);
        }
        [data-theme="dark"] .table thead th {
            background-color: transparent !important;
            border-bottom-color: var(--bs-border-color);
            color: #ccc;
        }
        [data-theme="dark"] .table tbody td {
            background-color: transparent !important;
        }

        /* Table Striped override if used */
        [data-theme="dark"] .table-striped > tbody > tr:nth-of-type(odd) > * {
            --bs-table-accent-bg: rgba(255, 255, 255, 0.03);
            color: var(--bs-text-main);
        }

        /* CARD HEADER SPECIFIC (Sometimes h5 inside card header has weird bg) */
        [data-theme="dark"] .card-header {
             background-color: rgba(255, 255, 255, 0.05) !important;
        }

        /* Sidebar Links */
        [data-theme="dark"] .sidebar-nav ul .sidebar-item .sidebar-link {
            color: #cdcdcd;
        }
        [data-theme="dark"] .sidebar-nav ul .sidebar-item .sidebar-link:hover,
        [data-theme="dark"] .sidebar-nav ul .sidebar-item .sidebar-link.active {
            color: #fff;
        }
        [data-theme="dark"] .sidebar-nav ul .sidebar-item .sidebar-link i {
            color: #a0a0a0;
        }
        [data-theme="dark"] .sidebar-nav ul .sidebar-item .sidebar-link:hover i,
        [data-theme="dark"] .sidebar-nav ul .sidebar-item .sidebar-link.active i {
            color: #fff;
        }

        /* FORM INPUTS */
        [data-theme="dark"] .form-control, [data-theme="dark"] .form-select {
            background-color: #252525;
            border-color: #333;
            color: #fff;
        }
        [data-theme="dark"] .form-control:focus { background-color: #2b2b2b; color: #fff; border-color: #555; }
        [data-theme="dark"] .input-group-text { background-color: #333; border-color: #333; color: #eee; }

        /* DROPDOWNS & MODALS */
        [data-theme="dark"] .dropdown-menu { background-color: #1e1e1e; border-color: #333; }
        [data-theme="dark"] .dropdown-item { color: #ccc; }
        [data-theme="dark"] .dropdown-item:hover { background-color: #333; color: #fff; }

        [data-theme="dark"] .modal-content { background-color: #1e1e1e; border-color: #333; }
        [data-theme="dark"] .modal-header, [data-theme="dark"] .modal-footer { border-color: #333; }
        [data-theme="dark"] .btn-close { filter: invert(1) grayscale(100%) brightness(200%); }

        /* Custom Avatars for Home */
        [data-theme="dark"] .bg-light-primary { background-color: rgba(59, 130, 246, 0.2) !important; color: #60a5fa !important; }
        [data-theme="dark"] .bg-light-success { background-color: rgba(16, 185, 129, 0.2) !important; color: #34d399 !important; }
        [data-theme="dark"] .bg-light-warning { background-color: rgba(245, 158, 11, 0.2) !important; color: #fbbf24 !important; }
        [data-theme="dark"] .bg-light-info { background-color: rgba(6, 182, 212, 0.2) !important; color: #22d3ee !important; }
        [data-theme="dark"] .bg-light-secondary { background-color: rgba(107, 114, 128, 0.2) !important; color: #9ca3af !important; }
        [data-theme="dark"] .bg-light-danger { background-color: rgba(239, 68, 68, 0.2) !important; color: #f87171 !important; }
        [data-theme="dark"] .bg-light-purple { background-color: rgba(139, 92, 246, 0.2) !important; color: #a78bfa !important; }
    </style>
    @include('partials.admin.app_feel')
    @include('partials.game_image_fallback')
</head>
