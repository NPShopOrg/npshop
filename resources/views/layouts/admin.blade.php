<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="">
@php
    $logo = url('assets/logo.png');
@endphp
<meta name="csrf-token" content="{{ csrf_token() }}">
@include('partials.admin.head')
<body>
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
            document.body.classList.remove('dark');
            document.documentElement.setAttribute('data-theme-mode', 'auto');
            document.documentElement.setAttribute('data-theme', 'light');
            document.documentElement.setAttribute('data-bs-theme', 'light');
        }
    })();
</script>
<!-- Google Tag Manager (noscript) -->
<noscript>
    <iframe src="https://www.googletagmanager.com/ns.html?id=GTM-T5WMMF4S"
            height="0" width="0" style="display:none;visibility:hidden"></iframe>
</noscript>
<!-- End Google Tag Manager (noscript) -->

<style>
    :root {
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
        --nps-preloader-bg: #f6f8fc;
        --nps-preloader-icon: #2962ff;
        --nps-safe-top: env(safe-area-inset-top, 0px);
        --nps-safe-bottom: env(safe-area-inset-bottom, 0px);
    }

    body[data-theme="dark"] {
        --nps-theme-surface: #161f2d;
        --nps-theme-surface-soft: #1b2636;
        --nps-theme-surface-strong: #223247;
        --nps-theme-text: #ecf3ff;
        --nps-theme-text-soft: #b7c6da;
        --nps-theme-text-faint: #8ea0ba;
        --nps-theme-border: #2d3b4f;
        --nps-theme-shadow: 0 14px 34px rgba(0, 0, 0, 0.28);
        --nps-preloader-bg: #0e1622;
        --nps-preloader-icon: #7aa2ff;
    }

    @media (prefers-color-scheme: dark) {
        body:not([data-theme="light"]) {
            --nps-preloader-bg: #0e1622;
            --nps-preloader-icon: #7aa2ff;
        }
    }

    .preloader {
        background: var(--nps-preloader-bg) !important;
        transition: opacity .2s ease, background-color .2s ease;
    }

    .preloader svg {
        color: var(--nps-preloader-icon);
    }

    .preloader .nps-gamepad-body {
        fill: currentColor;
        fill-opacity: .14;
        stroke: currentColor;
    }

    .preloader .nps-gamepad-detail {
        stroke: currentColor;
        fill: none;
    }

    .preloader .nps-gamepad-button {
        fill: currentColor;
    }

    body:not([data-theme="dark"]),
    body:not([data-theme="dark"]) #main-wrapper,
    body:not([data-theme="dark"]) .page-wrapper {
        background: linear-gradient(180deg, #fff 0%, var(--nintendo-bg) 100%);
        color: var(--nintendo-ink);
    }

    body:not([data-theme="dark"]) .topbar,
    body:not([data-theme="dark"]) .navbar-header {
        background: linear-gradient(90deg, var(--nintendo-red-dark) 0%, var(--nintendo-red) 60%, #ff5a5f 100%) !important;
    }

    body:not([data-theme="dark"]) .left-sidebar,
    body:not([data-theme="dark"]) .scroll-sidebar,
    body:not([data-theme="dark"]) .sidebar-nav,
    body:not([data-theme="dark"]) #sidebarnav,
    body:not([data-theme="dark"]) .sidebar-nav ul,
    body:not([data-theme="dark"]) .sidebar-nav ul.collapse,
    body:not([data-theme="dark"]) .sidebar-nav ul.first-level {
        background: #ffffff !important;
        border-right: 1px solid var(--nintendo-line);
    }

    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .first-level {
        background: #ffffff !important;
    }

    body:not([data-theme="dark"]) .sidebar-nav ul .nav-small-cap,
    body:not([data-theme="dark"]) .sidebar-nav ul .nav-small-cap i,
    body:not([data-theme="dark"]) .sidebar-nav ul .nav-small-cap .hide-menu {
        color: #64748b !important;
    }

    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link {
        color: #334155 !important;
    }

    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link .hide-menu {
        color: #334155 !important;
    }

    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link i {
        color: #475569 !important;
    }
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link svg,
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link .feather-icon {
        color: #475569 !important;
        stroke: #475569 !important;
    }

    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link.active,
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item.selected > .sidebar-link,
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link:hover {
        background: rgba(230, 0, 18, 0.08) !important;
        color: var(--nintendo-red) !important;
    }

    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link.active .hide-menu,
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item.selected > .sidebar-link .hide-menu,
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link:hover .hide-menu {
        color: var(--nintendo-red) !important;
    }

    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link.active i,
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item.selected > .sidebar-link i,
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link:hover i {
        color: var(--nintendo-red) !important;
    }
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link.active svg,
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item.selected > .sidebar-link svg,
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link:hover svg,
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link.active .feather-icon,
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item.selected > .sidebar-link .feather-icon,
    body:not([data-theme="dark"]) .sidebar-nav ul .sidebar-item .sidebar-link:hover .feather-icon {
        color: var(--nintendo-red) !important;
        stroke: var(--nintendo-red) !important;
    }

    body:not([data-theme="dark"]) .card {
        background: var(--nintendo-surface);
        border: 1px solid var(--nintendo-line);
        border-radius: 14px;
        box-shadow: 0 10px 26px rgba(15, 23, 42, 0.06);
    }

    body:not([data-theme="dark"]) .btn-primary,
    body:not([data-theme="dark"]) .btn-gradient,
    body:not([data-theme="dark"]) .bg-primary {
        background: linear-gradient(135deg, var(--nintendo-red) 0%, #ff4d57 100%) !important;
        border-color: var(--nintendo-red) !important;
        color: #fff !important;
    }

    body:not([data-theme="dark"]) .btn-primary:hover,
    body:not([data-theme="dark"]) .btn-gradient:hover {
        background: linear-gradient(135deg, #c40010 0%, #e03f47 100%) !important;
        border-color: #c40010 !important;
    }

    body:not([data-theme="dark"]) .btn-outline-primary {
        color: var(--nintendo-red);
        border-color: rgba(230, 0, 18, 0.45);
    }

    body:not([data-theme="dark"]) .btn-outline-primary:hover {
        color: #fff;
        background: var(--nintendo-red);
        border-color: var(--nintendo-red);
    }

    body:not([data-theme="dark"]) .badge.bg-secondary {
        background: #334155 !important;
    }

    body:not([data-theme="dark"]) .badge.bg-danger {
        background-color: var(--nintendo-red) !important;
    }

    body:not([data-theme="dark"]) .text-danger {
        color: var(--nintendo-red) !important;
    }

    body:not([data-theme="dark"]) .form-control:focus,
    body:not([data-theme="dark"]) .form-select:focus {
        border-color: rgba(230, 0, 18, 0.45);
        box-shadow: 0 0 0 .2rem rgba(230, 0, 18, 0.15);
    }

    body:not([data-theme="dark"]) .mobile-bottom-nav {
        border-top: 1px solid var(--nintendo-line);
    }

    body:not([data-theme="dark"]) .mobile-bottom-nav .nav-item.active {
        color: var(--nintendo-red);
    }

    body:not([data-theme="dark"]) .mobile-bottom-nav .scan-button .scan-circle {
        background: linear-gradient(135deg, var(--nintendo-red) 0%, #ff4d57 100%);
        box-shadow: 0 8px 20px rgba(230, 0, 18, 0.4);
    }

    body:not([data-theme="dark"]) .footer {
        border-top: 1px solid var(--nintendo-line);
        background: #fff;
    }

    body:not([data-theme="dark"]) .page-wrapper .card,
    body:not([data-theme="dark"]) .page-wrapper .bg-white,
    body:not([data-theme="dark"]) .page-wrapper .bg-light,
    body:not([data-theme="dark"]) .page-wrapper .table-light,
    body:not([data-theme="dark"]) .page-wrapper .dropdown-menu,
    body:not([data-theme="dark"]) .page-wrapper .list-group-item,
    body:not([data-theme="dark"]) .page-wrapper .modal-content {
        color: var(--nps-theme-text);
    }

    body:not([data-theme="dark"]) .page-wrapper .text-muted,
    body:not([data-theme="dark"]) .page-wrapper .small.text-muted,
    body:not([data-theme="dark"]) .page-wrapper .text-white-50,
    body:not([data-theme="dark"]) .page-wrapper .text-white-75 {
        color: var(--nps-theme-text-soft) !important;
    }

    body:not([data-theme="dark"]) .page-wrapper .bg-white,
    body:not([data-theme="dark"]) .page-wrapper .card-header.bg-white,
    body:not([data-theme="dark"]) .page-wrapper .card-footer.bg-white,
    body:not([data-theme="dark"]) .page-wrapper .dropdown-menu,
    body:not([data-theme="dark"]) .page-wrapper .modal-content,
    body:not([data-theme="dark"]) .page-wrapper .list-group-item {
        background-color: var(--nps-theme-surface) !important;
        border-color: var(--nps-theme-border) !important;
    }

    body:not([data-theme="dark"]) .page-wrapper .bg-light,
    body:not([data-theme="dark"]) .page-wrapper .table-light,
    body:not([data-theme="dark"]) .page-wrapper .list-group-item.bg-light,
    body:not([data-theme="dark"]) .page-wrapper pre.bg-light,
    body:not([data-theme="dark"]) .page-wrapper code.bg-light {
        background-color: var(--nps-theme-surface-soft) !important;
        color: var(--nps-theme-text) !important;
        border-color: var(--nps-theme-border) !important;
    }

    body:not([data-theme="dark"]) .page-wrapper .table-light th,
    body:not([data-theme="dark"]) .page-wrapper .table-light td,
    body:not([data-theme="dark"]) .page-wrapper .dropdown-item,
    body:not([data-theme="dark"]) .page-wrapper .list-group-item,
    body:not([data-theme="dark"]) .page-wrapper code,
    body:not([data-theme="dark"]) .page-wrapper pre {
        color: var(--nps-theme-text);
    }

    body:not([data-theme="dark"]) .page-wrapper .form-control,
    body:not([data-theme="dark"]) .page-wrapper .form-select,
    body:not([data-theme="dark"]) .page-wrapper .input-group-text {
        background-color: #ffffff;
        color: var(--nps-theme-text);
        border-color: var(--nps-theme-border);
    }

    body[data-theme="dark"] .page-wrapper,
    body[data-theme="dark"] #main-wrapper {
        color: var(--nps-theme-text);
    }

    body[data-theme="dark"] .page-wrapper .card,
    body[data-theme="dark"] .page-wrapper .bg-white,
    body[data-theme="dark"] .page-wrapper .card-header.bg-white,
    body[data-theme="dark"] .page-wrapper .card-footer.bg-white,
    body[data-theme="dark"] .page-wrapper .dropdown-menu,
    body[data-theme="dark"] .page-wrapper .modal-content,
    body[data-theme="dark"] .page-wrapper .list-group-item {
        background-color: var(--nps-theme-surface) !important;
        border-color: var(--nps-theme-border) !important;
        color: var(--nps-theme-text) !important;
        box-shadow: var(--nps-theme-shadow);
    }

    body[data-theme="dark"] .page-wrapper .bg-light,
    body[data-theme="dark"] .page-wrapper .table-light,
    body[data-theme="dark"] .page-wrapper .list-group-item.bg-light,
    body[data-theme="dark"] .page-wrapper pre.bg-light,
    body[data-theme="dark"] .page-wrapper code.bg-light {
        background-color: var(--nps-theme-surface-soft) !important;
        border-color: var(--nps-theme-border) !important;
        color: var(--nps-theme-text) !important;
    }

    body[data-theme="dark"] .page-wrapper .text-dark,
    body[data-theme="dark"] .page-wrapper .text-body,
    body[data-theme="dark"] .page-wrapper .table,
    body[data-theme="dark"] .page-wrapper .table td,
    body[data-theme="dark"] .page-wrapper .table th,
    body[data-theme="dark"] .page-wrapper .dropdown-item,
    body[data-theme="dark"] .page-wrapper .form-label,
    body[data-theme="dark"] .page-wrapper .list-group-item,
    body[data-theme="dark"] .page-wrapper code,
    body[data-theme="dark"] .page-wrapper pre {
        color: var(--nps-theme-text) !important;
    }

    body[data-theme="dark"] .page-wrapper .text-muted,
    body[data-theme="dark"] .page-wrapper .small.text-muted,
    body[data-theme="dark"] .page-wrapper .text-white-50,
    body[data-theme="dark"] .page-wrapper .text-white-75,
    body[data-theme="dark"] .page-wrapper .table-light th,
    body[data-theme="dark"] .page-wrapper .table-light td {
        color: var(--nps-theme-text-soft) !important;
    }

    body[data-theme="dark"] .page-wrapper .form-control,
    body[data-theme="dark"] .page-wrapper .form-select,
    body[data-theme="dark"] .page-wrapper .input-group-text {
        background-color: var(--nps-theme-surface-soft) !important;
        border-color: var(--nps-theme-border) !important;
        color: var(--nps-theme-text) !important;
    }

    body[data-theme="dark"] .page-wrapper .form-control::placeholder,
    body[data-theme="dark"] .page-wrapper .form-select::placeholder {
        color: var(--nps-theme-text-faint) !important;
    }

    body[data-theme="dark"] .page-wrapper .dropdown-item:hover,
    body[data-theme="dark"] .page-wrapper .dropdown-item:focus,
    body[data-theme="dark"] .page-wrapper .list-group-item:hover {
        background-color: var(--nps-theme-surface-strong) !important;
        color: #ffffff !important;
    }

    body[data-theme="dark"] .page-wrapper .badge.bg-light {
        background-color: var(--nps-theme-surface-strong) !important;
        color: var(--nps-theme-text) !important;
        border-color: var(--nps-theme-border) !important;
    }

    body[data-theme="dark"] .page-wrapper .table-hover tbody tr:hover > * {
        --bs-table-bg-state: rgba(255, 255, 255, 0.05);
        --bs-table-color-state: #ffffff;
    }

    /* Dark-mode fallback for custom pages that still hardcode light surfaces */
    body[data-theme="dark"] .page-wrapper :is(
        [class$="-surface"],
        [class*="-surface "],
        [class$="-panel"],
        [class*="-panel "],
        [class$="-card"],
        [class*="-card "]
    ) {
        background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-soft) 100%) !important;
        border-color: var(--nps-theme-border) !important;
        color: var(--nps-theme-text) !important;
        box-shadow: var(--nps-theme-shadow);
    }

    body[data-theme="dark"] .page-wrapper [style*="background:#fff"],
    body[data-theme="dark"] .page-wrapper [style*="background: #fff"],
    body[data-theme="dark"] .page-wrapper [style*="background-color:#fff"],
    body[data-theme="dark"] .page-wrapper [style*="background-color: #fff"],
    body[data-theme="dark"] .page-wrapper [style*="background:#ffffff"],
    body[data-theme="dark"] .page-wrapper [style*="background: #ffffff"],
    body[data-theme="dark"] .page-wrapper [style*="background-color:#ffffff"],
    body[data-theme="dark"] .page-wrapper [style*="background-color: #ffffff"] {
        background: var(--nps-theme-surface-soft) !important;
        border-color: var(--nps-theme-border) !important;
        color: var(--nps-theme-text) !important;
    }

    body[data-theme="dark"] .page-wrapper :is(.btn-light, .btn-outline-light) {
        background: var(--nps-theme-surface-soft) !important;
        border-color: var(--nps-theme-border) !important;
        color: var(--nps-theme-text) !important;
    }

    body[data-theme="dark"] .page-wrapper :not(.btn):not(.badge).text-white {
        color: var(--nps-theme-text) !important;
    }

    /* Extra global normalization for custom page blocks (prevents mixed light/dark surfaces) */
    body[data-theme="dark"] .page-wrapper :is(
        [class$="-hero"],
        [class*="-hero "],
        [class$="-stat"],
        [class*="-stat "],
        [class$="-item"],
        [class*="-item "],
        [class$="-box"],
        [class*="-box "],
        [class$="-note"],
        [class*="-note "],
        [class$="-tile"],
        [class*="-tile "],
        [class$="-row"],
        [class*="-row "],
        [class$="-list"],
        [class*="-list "]
    ):not(.btn):not(.badge):not(.alert):not(.dropdown-item):not(.pagination):not(.page-item):not(.page-link) {
        border-color: var(--nps-theme-border) !important;
    }

    body[data-theme="dark"] .page-wrapper :is(
        [class$="-hero"],
        [class*="-hero "],
        [class$="-panel"],
        [class*="-panel "],
        [class$="-surface"],
        [class*="-surface "],
        [class$="-card"],
        [class*="-card "],
        [class$="-item"],
        [class*="-item "],
        [class$="-box"],
        [class*="-box "],
        [class$="-tile"],
        [class*="-tile "],
        [class$="-note"],
        [class*="-note "],
        [class$="-empty"],
        [class*="-empty "]
    ):not(.btn):not(.badge):not(.alert):not(.dropdown-menu):not(.modal-content) {
        background-color: var(--nps-theme-surface-soft) !important;
        color: var(--nps-theme-text) !important;
    }

    body[data-theme="dark"] .page-wrapper :is(
        h1, h2, h3, h4, h5, h6, strong, b,
        [class*="-title"],
        [class*="-value"],
        [class*="-name"],
        [class*="-label"]
    ) {
        color: var(--nps-theme-text) !important;
    }

    body[data-theme="dark"] .page-wrapper :is(
        p, small,
        [class*="-copy"],
        [class*="-meta"],
        [class*="-sub"],
        [class*="-hint"],
        [class*="-desc"],
        [class*="-muted"]
    ) {
        color: var(--nps-theme-text-soft) !important;
    }

    /* Canonical dark selectors for admin (supports multiple theme flags) */
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) #main-wrapper {
        color: var(--nps-theme-text) !important;
        background: var(--nps-theme-surface-soft) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper :is(
        .card,
        .nintendo-card,
        .bg-white,
        .bg-light,
        .table-light,
        .dropdown-menu,
        .modal-content,
        .list-group-item,
        .alert-light,
        .input-group-text
    ) {
        background: var(--nps-theme-surface) !important;
        border-color: var(--nps-theme-border) !important;
        color: var(--nps-theme-text) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper :is(
        .table,
        .table td,
        .table th,
        .form-label,
        .text-body,
        .text-dark,
        .dropdown-item,
        .list-group-item
    ) {
        color: var(--nps-theme-text) !important;
        border-color: var(--nps-theme-border) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper :is(
        .text-muted,
        .small.text-muted,
        .text-secondary,
        .text-white-50,
        .text-white-75
    ) {
        color: var(--nps-theme-text-soft) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper :is(
        .form-control,
        .form-select,
        textarea,
        select,
        input
    ) {
        background-color: var(--nps-theme-surface-soft) !important;
        border-color: var(--nps-theme-border) !important;
        color: var(--nps-theme-text) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper :is(
        .form-control::placeholder,
        textarea::placeholder,
        input::placeholder
    ) {
        color: var(--nps-theme-text-faint) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper :is(
        .dropdown-item:hover,
        .dropdown-item:focus,
        .list-group-item:hover,
        .table-hover tbody tr:hover > *
    ) {
        background: var(--nps-theme-surface-strong) !important;
        color: var(--nps-theme-text) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper :is(
        .btn-light,
        .btn-outline-light
    ) {
        background: var(--nps-theme-surface-soft) !important;
        border-color: var(--nps-theme-border) !important;
        color: var(--nps-theme-text) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper :not(.btn):not(.badge).text-white {
        color: var(--nps-theme-text) !important;
    }

    .nps-sidebar-brand {
        border-bottom: 1px solid var(--nintendo-line);
        background: #fff;
    }

    .nps-sidebar-brand-link {
        display: inline-flex;
        align-items: center;
        gap: .7rem;
        color: #0f172a;
        font-weight: 800;
        font-size: 1rem;
        letter-spacing: -.02em;
    }

    .nps-sidebar-brand-link:hover {
        color: var(--nintendo-red);
    }

    .nps-sidebar-brand-link img {
        display: block;
        border-radius: 10px;
        flex-shrink: 0;
    }

    .topbar .navbar-brand {
        display: inline-flex !important;
        align-items: center;
        gap: .7rem;
        flex-wrap: nowrap;
        min-width: 0;
    }

    .topbar .navbar-brand .logo-icon,
    .topbar .navbar-brand .logo-icon img {
        display: inline-flex !important;
        flex-shrink: 0;
    }

    .topbar .navbar-brand .logo-text {
        display: inline-flex;
        min-width: 0;
        align-items: center;
    }

    .topbar .navbar-brand .logo-text h3 {
        white-space: nowrap;
        font-size: 1.2rem;
    }

    /* Nintendo UI Kit (global helpers) */
    .nintendo-card {
        border: 1px solid var(--nintendo-line);
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 10px 26px rgba(15, 23, 42, 0.06);
    }

    .nintendo-title {
        font-weight: 800;
        letter-spacing: -0.2px;
        color: var(--nintendo-ink);
    }

    .nintendo-subtitle {
        color: #64748b;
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

    .console-platform-icon--svg {
        filter: brightness(0) saturate(100%);
    }

    body[data-theme="dark"] .console-platform-icon--svg,
    body.dark .console-platform-icon--svg,
    body[data-bs-theme="dark"] .console-platform-icon--svg {
        filter: brightness(0) saturate(100%) invert(1);
    }

    /* Global modal/table normalization */
    body:not([data-theme="dark"]) .modal-content {
        border: 1px solid var(--nintendo-line);
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 20px 40px rgba(15, 23, 42, 0.18);
    }

    body:not([data-theme="dark"]) .modal-header {
        background: linear-gradient(90deg, #fff 0%, #fff5f6 100%);
        border-bottom: 1px solid var(--nintendo-line);
    }

    body:not([data-theme="dark"]) .modal-footer {
        border-top: 1px solid var(--nintendo-line);
        background: #fff;
    }

    .topbar,
    header.topbar,
    .topbar .top-navbar {
        position: relative !important;
        top: auto !important;
        z-index: 1035 !important;
    }

    .page-wrapper,
    #main-wrapper[data-layout="vertical"] .page-wrapper {
        padding-top: 0 !important;
    }

    /* Fullscreen details modal: no sticky regions, modal shell handles scrolling */
    .nps-detail-modal {
        z-index: 2005;
    }

    .nps-detail-modal .modal-dialog {
        width: min(1180px, calc(100vw - 1.5rem));
        max-width: min(1180px, calc(100vw - 1.5rem));
        margin: 1rem auto;
        min-height: calc(100dvh - 2rem);
    }

    .nps-detail-modal .modal-dialog.modal-dialog-scrollable {
        height: calc(100dvh - 2rem) !important;
    }

    .nps-detail-modal .modal-dialog-scrollable .modal-content {
        max-height: none;
        height: 100%;
        display: flex;
        flex-direction: column;
    }

    .nps-detail-modal .modal-content {
        min-height: calc(100dvh - 2rem);
        max-height: calc(100dvh - 2rem);
        border-radius: 0 !important;
        overflow: hidden;
    }

    .nps-detail-modal .detail-modal-shell {
        height: 100%;
        min-height: 0;
        max-height: none;
        border-radius: 0 !important;
        overflow: visible;
        -webkit-overflow-scrolling: touch;
        overscroll-behavior: contain;
    }

    .nps-detail-modal .modal-body {
        flex: 1 1 auto;
        min-height: 0;
        overflow: visible !important;
    }

    .nps-detail-modal .detail-modal-rating-card {
        border-radius: 22px;
        padding: 1rem 1.1rem;
        background: linear-gradient(135deg, rgba(255, 255, 255, 0.16), rgba(255, 255, 255, 0.08));
        border: 1px solid rgba(255, 255, 255, 0.18);
        backdrop-filter: blur(12px);
    }

    .nps-detail-modal .detail-modal-rating-label {
        display: block;
        font-size: .72rem;
        text-transform: uppercase;
        letter-spacing: .08em;
        color: rgba(255, 255, 255, .72);
        margin-bottom: .35rem;
    }

    .nps-detail-modal .detail-modal-rating-value {
        display: flex;
        align-items: baseline;
        gap: .5rem;
        color: #fff;
    }

    .nps-detail-modal .detail-modal-rating-score {
        font-size: clamp(1.8rem, 2vw, 2.4rem);
        line-height: 1;
        font-weight: 800;
        letter-spacing: -.04em;
    }

    .nps-detail-modal .detail-modal-rating-meta {
        color: rgba(255, 255, 255, .76);
        font-size: .8rem;
    }

    .nps-detail-modal .detail-modal-section {
        border-radius: 22px;
        border: 1px solid #e6edf6;
        background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.05);
    }

    .nps-detail-modal .detail-modal-section-title {
        font-size: .86rem;
        font-weight: 800;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: #0f172a;
        margin-bottom: .85rem;
    }

    .nps-detail-modal .detail-modal-copy {
        color: #475569;
        line-height: 1.72;
        font-size: .97rem;
        margin-bottom: 0;
    }

    .nps-detail-modal .detail-modal-copy + .detail-modal-copy {
        margin-top: .9rem;
    }

    .nps-detail-modal .detail-modal-tag-list {
        display: flex;
        flex-wrap: wrap;
        gap: .55rem;
    }

    .nps-detail-modal .detail-modal-tag {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        padding: .55rem .8rem;
        border-radius: 999px;
        background: #eef4fb;
        border: 1px solid #d7e3f1;
        color: #0f172a;
        font-size: .84rem;
        font-weight: 700;
    }

    .nps-age-rating {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 1.8rem;
        height: 1.8rem;
        padding: 0 .42rem;
        border-radius: .36rem;
        border: 1px solid rgba(255, 255, 255, .35);
        font-size: .78rem;
        font-weight: 900;
        line-height: 1;
        letter-spacing: .02em;
        box-shadow: 0 .18rem .42rem rgba(15, 23, 42, .28);
        color: #fff;
    }

    .nps-age-rating--l { background: #00a651; }
    .nps-age-rating--10 { background: #00a8e8; }
    .nps-age-rating--12 { background: #f8c146; color: #1f2937; border-color: rgba(31, 41, 55, .3); }
    .nps-age-rating--14 { background: #ef7e2f; }
    .nps-age-rating--16 { background: #dd3a32; }
    .nps-age-rating--18 { background: #111827; }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-shell {
        background:
            radial-gradient(circle at top left, rgba(47, 125, 225, .14), transparent 42%),
            linear-gradient(180deg, #111a28 0%, #162235 100%) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-top {
        border-bottom-color: var(--nps-theme-border) !important;
        background: transparent !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-summary {
        background: linear-gradient(135deg, rgba(10, 19, 33, .96) 0%, rgba(20, 32, 52, .95) 48%, rgba(24, 74, 150, .92) 100%) !important;
        color: var(--nps-theme-text) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .modal-title,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-section-title,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-copy,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-tag,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-content-main strong {
        color: var(--nps-theme-text) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-description,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .text-muted,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .small.text-muted,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-fact .label,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-rating-label,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-rating-meta {
        color: var(--nps-theme-text-soft) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-section,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-tag,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-content-column,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-content-heading,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-content-item,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-gallery img {
        border-color: var(--nps-theme-border) !important;
        background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-soft) 100%) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-console-card,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-fact,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-rating-card {
        background: rgba(15, 23, 38, .52) !important;
        border-color: var(--nps-theme-border) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-fact .value,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-rating-value,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-rating-score {
        color: var(--nps-theme-text) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .table,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .table th,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .table td {
        border-color: var(--nps-theme-border) !important;
        color: var(--nps-theme-text) !important;
        background: transparent !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .btn-light {
        background: var(--nps-theme-surface-soft) !important;
        border-color: var(--nps-theme-border) !important;
        color: var(--nps-theme-text) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .badge.bg-light.text-dark {
        background: #2a3b53 !important;
        color: #ecf3ff !important;
        border-color: #3a506d !important;
    }

    @media (max-width: 767.98px) {
        body.modal-open,
        .modal,
        .modal-dialog,
        .modal-content,
        .modal-body {
            max-width: 100%;
            overflow-x: hidden !important;
            overscroll-behavior-x: none;
        }

        .modal,
        .modal-dialog,
        .modal-content,
        .modal-body,
        .nps-detail-modal,
        .nps-detail-modal .detail-modal-shell {
            touch-action: pan-y pinch-zoom;
        }

        .nps-detail-modal {
            padding-right: 0 !important;
        }

        .nps-detail-modal .modal-dialog,
        .nps-detail-modal .modal-dialog.modal-fullscreen-sm-down {
            margin: 0;
            width: 100vw;
            min-height: 100%;
            min-width: 100vw;
            max-width: 100vw;
        }

        .nps-detail-modal .modal-content {
            width: 100vw;
            min-height: 100%;
            height: auto;
            max-height: none;
        }

        .nps-detail-modal .detail-modal-shell {
            max-height: none;
            overflow-x: clip !important;
            padding-top: max(0px, env(safe-area-inset-top));
            padding-bottom: max(1rem, var(--nps-mobile-bottom-nav-space, calc(82px + env(safe-area-inset-bottom))));
        }

        .nps-detail-modal .detail-modal-top,
        .nps-detail-modal .detail-modal-summary,
        .nps-detail-modal .detail-modal-section,
        .nps-detail-modal .detail-modal-gallery {
            max-width: 100%;
            overflow-x: hidden;
        }
    }

    .nps-detail-modal .detail-modal-close {
        position: absolute;
        top: calc(.75rem + max(0px, env(safe-area-inset-top)));
        right: .75rem;
        z-index: 6;
        width: 2.6rem;
        height: 2.6rem;
        border-radius: 999px;
        background: #e60012;
        border: 1px solid rgba(255, 255, 255, .5);
        box-shadow: 0 8px 24px rgba(0, 0, 0, .35);
        opacity: 1;
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        backdrop-filter: blur(4px);
    }

    .nps-detail-modal .detail-modal-close:hover {
        background: #b3000e;
        color: #fff;
        opacity: 1;
    }

    body:not([data-theme="dark"]) .table {
        --bs-table-bg: transparent;
        border-color: #edf1f7;
    }

    body:not([data-theme="dark"]) .table thead th {
        border-bottom: 1px solid #e7ecf3;
        color: #334155;
        font-size: .78rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .3px;
    }

    body:not([data-theme="dark"]) .table tbody td {
        vertical-align: middle;
        border-bottom: 1px solid #f1f5f9;
    }

    body:not([data-theme="dark"]) .table-hover tbody tr:hover > * {
        --bs-table-bg-state: #fff8f8;
        --bs-table-color-state: #111827;
    }

    /* Fix Topbar Mobile */
    @media (max-width: 767.98px) {
        html,
        body,
        #main-wrapper,
        .page-wrapper {
            height: auto !important;
            min-height: 0 !important;
            overflow: visible !important;
            transform: none !important;
            filter: none !important;
            perspective: none !important;
            contain: none !important;
            backdrop-filter: none !important;
            -webkit-backdrop-filter: none !important;
        }

        #main-wrapper {
            width: 100% !important;
        }

        /* Force Topbar full width */
        header.topbar {
            width: 100% !important;
            min-width: 100% !important;
            padding-top: max(0px, var(--nps-safe-top));
            z-index: 1038 !important;
        }

        /* Navbar Header (Logo area) full width to contain togglers */
        header.topbar .navbar-header {
            width: 100% !important;
            display: flex !important;
            justify-content: space-between !important;
            align-items: center !important;
        }

        header.topbar .top-navbar {
            min-height: calc(56px + max(0px, var(--nps-safe-top))) !important;
        }

        /* Prevent Sidebar from pushing header */
        .page-wrapper {
            margin-left: 0 !important;
        }

        .nps-sidebar-brand {
            display: none;
        }
    }

    /* === Transição de página estilo Switch (respeita reduced-motion) === */
    @media (prefers-reduced-motion: no-preference) {
        .page-wrapper { animation: npsPageFade .28s ease both; }
        @keyframes npsPageFade { from { opacity: 0; } to { opacity: 1; } }
    }

    /* === Fix: nav flutuante / fade da página não podem cobrir modais abertos ===
       A bottom-nav fixa (z-index 10040) e o fade da .page-wrapper (que vira
       contexto de empilhamento enquanto roda) deixavam o backdrop/nav por cima
       do conteúdo do modal no mobile — inputs ficavam inacessíveis. */
    body.modal-open .mobile-bottom-nav,
    body.modal-open .mobile-bottom-nav .more-menu-panel {
        z-index: 1040 !important;
    }
    body.modal-open .page-wrapper {
        animation: none !important;
    }
</style>
@include("partials.nps_shell")

<div class="preloader">
    <svg class="tea lds-ripple" width="52" height="52" viewBox="0 0 64 64" fill="none"
         xmlns="http://www.w3.org/2000/svg">
        <path class="nps-gamepad-body"
              d="M20 22H44C52.4 22 58.8 29.4 57.9 37.7L56.7 48.1C56 54.4 48.6 57.4 43.7 53.4L36.5 47.5H27.5L20.3 53.4C15.4 57.4 8 54.4 7.3 48.1L6.1 37.7C5.2 29.4 11.6 22 20 22Z"
              stroke-width="2.8"/>
        <path class="nps-gamepad-detail" d="M20 36H30" stroke-width="2.8" stroke-linecap="round"/>
        <path class="nps-gamepad-detail" d="M25 31V41" stroke-width="2.8" stroke-linecap="round"/>
        <circle class="nps-gamepad-button" cx="43.5" cy="34" r="2.7"/>
        <circle class="nps-gamepad-button" cx="49" cy="39.5" r="2.7"/>
        <circle class="nps-gamepad-button" cx="39.5" cy="39.5" r="2.7"/>
        <circle class="nps-gamepad-button" cx="45" cy="45" r="2.7"/>
    </svg>
</div>

<div id="main-wrapper">
    @include('partials.admin.header')
    @include('partials.admin.menu')

    <div class="page-wrapper">
        @include('partials.pinned_announcement')
        {{-- O modal detalhado fica SOMENTE em páginas que o incluam (ex.: home). --}}
        @include('layouts.modal')
        @include('partials.admin.content')

        <footer class="footer text-center">
            <p>&copy; 2023 - 2026 NPShop. {{ __('Todos os direitos reservados. Feito com') }} <i
                        class="fas fa-heart text-danger"></i>
                {{ __('pela comunidade.') }}</p>
        </footer>
    </div>
</div>

{{-- Nav inferior fixa (app-like). Fora do page-wrapper: ancora no viewport, não num pai com transform. --}}
@include('partials.admin.bottom_nav')

<div class="chat-windows"></div>

{{-- [modelo torrent] Modal "Seu Trial Premium Esta Ativo" REMOVIDO: nao ha mais
     franquia de banda nem plano premium para a biblioteca. A concessao do
     first_device_trial tambem foi desligada (config/homebrew.php). --}}


<!-- Vendor libs -->
<script src="{{ url('dist/libs/jquery/dist/jquery.min.js') }}"></script>
<script src="{{ url('dist/libs/bootstrap/dist/js/bootstrap.bundle.min.js') }}"></script>
<script src="{{ url('dist/js/app.min.js') }}"></script>
<script src="{{ url('dist/js/app.init.js') }}"></script>
<script src="{{ url('dist/js/app-style-switcher.js') }}"></script>
<script src="{{ url('dist/libs/perfect-scrollbar/dist/js/perfect-scrollbar.jquery.js') }}"></script>
<script src="{{ url('dist/libs/jquery-sparkline/jquery.sparkline.min.js') }}"></script>
<script src="{{ url('dist/js/waves.js') }}"></script>
<script src="{{ url('dist/js/sidebarmenu.js') }}"></script>
<script src="{{ url('dist/js/feather.min.js') }}"></script>
<script>
    (function () {
        if (!window.feather || typeof window.feather.replace !== 'function') {
            return;
        }

        const originalReplace = window.feather.replace.bind(window.feather);
        const safeIcons = window.feather.icons || {};
        const shouldWarnInvalidFeather = @json((bool) config('app.debug'));

        window.NPS = window.NPS || {};
        window.NPS.safeFeatherReplace = function (root) {
            const scope = root && root.querySelectorAll ? root : document;
            const invalid = [];

            scope.querySelectorAll('[data-feather]').forEach(function (node) {
                const iconName = (node.getAttribute('data-feather') || '').trim();
                if (iconName && !safeIcons[iconName]) {
                    invalid.push(iconName);
                    node.removeAttribute('data-feather');
                }
            });

            if (invalid.length && shouldWarnInvalidFeather) {
                console.warn('[NPS] Feather icons inválidos ignorados:', Array.from(new Set(invalid)));
            }

            try {
                originalReplace();
            } catch (error) {
                console.warn('[NPS] feather.replace falhou, seguindo sem bloquear a tela.', error);
            }
        };

        window.feather.replace = function () {
            window.NPS.safeFeatherReplace(document);
        };
    })();
</script>
<script src="{{ url('dist/js/custom.min.js') }}"></script>
<script src="{{ url('dist/js/plugins/sweetalert2.all.min.js') }}"></script>
<script src="{{ url('dist/libs/jvectormap/jquery-jvectormap.min.js') }}"></script>
<script src="{{ url('assets/extra-libs/jvectormap/jquery-jvectormap-us-aea-en.js') }}"></script>
<script src="{{ url('dist/js/pages/dashboards/dashboard3.js') }}"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
<script>
    toastr.options = {
        "closeButton": true,
        "debug": false,
        "newestOnTop": true,
        "progressBar": true,
        "positionClass": "toast-top-right",
        "preventDuplicates": false,
        "onclick": null,
        "showDuration": "300",
        "hideDuration": "1000",
        "timeOut": "5000",
        "extendedTimeOut": "1000",
        "showEasing": "swing",
        "hideEasing": "linear",
        "showMethod": "fadeIn",
        "hideMethod": "fadeOut"
    };
</script>
<script src="{{ url('dist/libs/datatables.net/js/jquery.dataTables.min.js') }}"></script>
<script src="{{ url('dist/js/pages/datatable/datatable-basic.init.js') }}"></script>
<script src="{{ url('dist/libs/prismjs/prism.js') }}"></script>
<script src="{{ url('dist/js/pages/widget/card-custom.js') }}"></script>
<script src="{{ url('dist/js/modals.js') }}"></script>
<script src="{{ url('dist/libs/dropzone/dist/min/dropzone.min.js') }}"></script>
<script src="{{ url('dist/libs/inputmask/dist/jquery.inputmask.min.js') }}"></script>
<script src="{{ url('dist/js/pages/forms/mask/mask.init.js') }}"></script>
@yield('script')

@if(Session::has('success'))
    <script> $(function () {
            toastr.success("{{ Session::get('success') }}");
        }) </script>
@endif
@if(Session::has('error'))
    <script> $(function () {
            toastr.error("{{ Session::get('error') }}");
        }) </script>
@endif
@if(Session::has('warning'))
    <script> $(function () {
            toastr.warning("{{ Session::get('warning') }}");
        }) </script>
@endif
@if(Session::has('info'))
    <script> $(function () {
            toastr.info("{{ Session::get('info') }}");
        }) </script>
@endif
@if(!empty($googleReconnectNotice))
    <script>
        $(function () {
            const notice = @json($googleReconnectNotice);
            const toast = toastr.warning(notice.message, notice.title, {
                closeButton: true,
                progressBar: false,
                timeOut: 0,
                extendedTimeOut: 0,
                tapToDismiss: false,
                onclick: function () {
                    window.location.href = notice.url;
                }
            });

            if (toast) {
                $(toast).css('cursor', 'pointer');
            }
        });
    </script>
@endif
<script>
    (function () {
        const revealAdminShell = function () {
            const preloader = document.querySelector('.preloader');
            const pageWrappers = document.querySelectorAll('.page-wrapper');

            if (preloader) {
                preloader.style.opacity = '0';
                preloader.style.pointerEvents = 'none';
                preloader.style.display = 'none';
            }

            pageWrappers.forEach(function (wrapper) {
                wrapper.style.display = 'block';
                wrapper.style.visibility = 'visible';
                wrapper.style.opacity = '1';
            });
        };

        if (document.readyState === 'interactive' || document.readyState === 'complete') {
            revealAdminShell();
        } else {
            document.addEventListener('DOMContentLoaded', revealAdminShell, {once: true});
        }

        window.addEventListener('load', revealAdminShell, {once: true});
        window.setTimeout(revealAdminShell, 1200);
    })();
</script>
<script>
    (function () {
        window.NPS = window.NPS || {};

        const CURRENT_USER_ID = @json((int) optional(Auth::user())->id);
        const LS_KEY = `npshop:job:id:${CURRENT_USER_ID}`;
        let timer = null;
        let runningToast = null;
        let notFoundRetries = 0;
        let pollingJobId = null;
        let pollingStartedAt = 0;

        /* ==============================
         * TOAST FIXO (ÚNICO)
         * ============================== */

        function showRunningToast(message) {
            if (runningToast) {
                const $msg = runningToast.find('.toast-message');
                if ($msg.length) $msg.html(message);
                return;
            }

            runningToast = toastr.info(
                message,
                '{{ __('Processamento em andamento') }}',
                {
                    timeOut: 0,
                    extendedTimeOut: 0,
                    closeButton: false,
                    tapToDismiss: false,
                    progressBar: true,
                    positionClass: 'toast-top-right',
                    newestOnTop: true,
                    escapeHtml: false
                }
            );
        }

        function clearRunningToast() {
            if (runningToast) {
                toastr.clear(runningToast);
                runningToast = null;
            }
        }

        /* ==============================
         * NORMALIZAÇÃO DO BACKEND
         * ============================== */

        function normalizeProgress(j) {
            const total = Number(j.total ?? 0);
            const processed = Number(j.processed ?? j.done ?? 0);
            const ok = Number(j.ok ?? 0);
            const err = Number(j.err ?? 0);

            return {
                ...j, // Garante que logs, errors e metadados extras passem para o onProgressUpdate
                status: (j.status ?? 'running').toLowerCase(),
                total,
                processed,
                ok,
                err,
                current: j.current ?? null,
                percent: total > 0 ? Math.floor((processed / total) * 100) : 0
            };
        }

        /* ==============================
         * POLLING
         * ============================== */

        async function tick(jobId) {
            try {
                const res = await fetch(`/jobs/${encodeURIComponent(jobId)}`, {
                    headers: {'Accept': 'application/json'},
                    credentials: 'same-origin'
                });

                if (res.status === 419) {
                    stop();
                    toastr.error('Sessão expirada. Recarregue a página.');
                    return;
                }

                if (res.status === 403) {
                    stop();
                    return;
                }

                if (res.status === 404) {
                    const elapsedMs = Date.now() - pollingStartedAt;
                    const withinGraceWindow = pollingJobId === jobId && elapsedMs < 15000 && notFoundRetries < 10;
                    if (withinGraceWindow) {
                        notFoundRetries++;
                        return;
                    }

                    stop();
                    if (typeof window.NPS.clearProgressUI === 'function') {
                        window.NPS.clearProgressUI();
                    }
                    if (!window._npsJobNotFoundNotified) {
                        window._npsJobNotFoundNotified = true;
                        toastr.info('{{ __('Processamento não encontrado (expirado/finalizado).') }}');
                    }
                    return;
                }

                if (!res.ok) return;

                notFoundRetries = 0;

                const raw = await res.json();
                const st = normalizeProgress(raw);

                // 🔥 BroadCast progress to any listener (e.g. home.blade.php)
                if (typeof window.NPS.onProgressUpdate === 'function') {
                    window.NPS.onProgressUpdate(st);
                }

                if (['running', 'queued', 'pending', 'syncing'].includes(st.status)) {

                    let currentItem = st.current;
                    if (currentItem && typeof currentItem === 'object') {
                        currentItem = currentItem.name || currentItem.filename || currentItem.title || '{{ __('Arquivo desconhecido') }}';
                    }
                    showRunningToast(
                        currentItem
                            ? `⏳ {{ __('Processamento em andamento') }}: ${currentItem}`
                            : '⏳ {{ __('Processamento em andamento') }}…'
                    );
                }

                if (['done', 'failed', 'canceled'].includes(st.status)) {
                    clearRunningToast();

                    toastr[
                        st.status === 'done'
                            ? 'success'
                            : st.status === 'canceled'
                                ? 'info'
                                : 'error'
                        ](
                        st.status === 'done'
                            ? '{{ __('Processamento concluído.') }}'
                            : st.status === 'canceled'
                                ? '{{ __('Processamento cancelado.') }}'
                                : '{{ __('Falha no processamento.') }}'
                    );

                    // Para o polling completamente quando o job termina
                    stop();
                }

            } catch (e) {
                console.warn('[NPS] polling error:', e);
            }
        }

        /* ==============================
         * CONTROLE
         * ============================== */

        function start(jobId) {
            stop();

            pollingJobId = jobId;
            pollingStartedAt = Date.now();
            notFoundRetries = 0;

            try {
                localStorage.setItem(LS_KEY, JSON.stringify({job_id: jobId, user_id: CURRENT_USER_ID}));
            } catch {
            }

            // Limpa a flag de fechamento manual para permitir que o modal abra para o novo job
            window._npsProgressClosedByUser = false;

            // 🔥 MOSTRA IMEDIATAMENTE
            showRunningToast('⏳ {{ __('Inicializando processamento…') }}');

            tick(jobId);
            timer = setInterval(() => tick(jobId), 1500);
        }

        function stop() {
            if (timer) clearInterval(timer);
            timer = null;
            pollingJobId = null;
            pollingStartedAt = 0;
            notFoundRetries = 0;

            try {
                localStorage.removeItem(LS_KEY);
            } catch {
            }

            clearRunningToast();
        }

        /* ==============================
         * API PÚBLICA
         * ============================== */

        window.NPS.startOrResumePolling = function (jobId) {
            if (!jobId) return;
            start(jobId);
        };

        window.NPS.stopPolling = stop;

        /* ==============================
         * AUTO-RESUME
         * ============================== */

        try {
            const saved = JSON.parse(localStorage.getItem(LS_KEY) || 'null');
            if (saved?.job_id) start(saved.job_id);
        } catch {
        }

    })();

    (function () {
        const currentUserId = Number(@json((int) optional(Auth::user())->id));
        if (!currentUserId) return;

        const seenKey = `npshop:push:seen:${currentUserId}`;
        let seen = new Set();
        try {
            seen = new Set(JSON.parse(sessionStorage.getItem(seenKey) || '[]'));
        } catch {
            seen = new Set();
        }
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

        function persistSeen() {
            sessionStorage.setItem(seenKey, JSON.stringify(Array.from(seen).slice(-80)));
        }

        async function markRead(id) {
            try {
                await fetch(`/push-notifications/${encodeURIComponent(id)}/read`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                });
            } catch {
            }
        }

        function normalizeInAppActionUrl(rawUrl) {
            if (!rawUrl || typeof rawUrl !== 'string') return '/dashboard';
            try {
                const current = window.location;
                const resolved = new URL(rawUrl, current.origin);
                const currentHost = current.hostname.replace(/^www\./i, '').toLowerCase();
                const targetHost = resolved.hostname.replace(/^www\./i, '').toLowerCase();
                if (currentHost !== targetHost) return '/dashboard';
                return `${resolved.pathname}${resolved.search}${resolved.hash}`;
            } catch {
                return rawUrl.startsWith('/') ? rawUrl : '/dashboard';
            }
        }

        function showBrowserNotification(item) {
            if (!('Notification' in window)) return;
            if (Notification.permission !== 'granted') return;
            const actionUrl = normalizeInAppActionUrl(item.action_url || '');

            const notice = new Notification(item.title || 'NPShop', {
                body: item.message || '',
            });

            notice.onclick = () => {
                window.focus();
                window.location.href = actionUrl;
                notice.close();
            };
        }

        function showInAppNotification(item) {
            const text = item.message || 'Você recebeu uma novidade.';
            const actionUrl = normalizeInAppActionUrl(item.action_url || '');
            const toast = toastr.info(text, item.title || 'Novidade', {
                timeOut: 9000,
                extendedTimeOut: 2000,
                closeButton: true,
                onclick: actionUrl ? function () { window.location.href = actionUrl; } : null,
            });

            if (toast && actionUrl) {
                toast.css('cursor', 'pointer');
            }
        }

        async function pollPushNotifications() {
            try {
                const response = await fetch('/push-notifications/pull', {
                    credentials: 'same-origin',
                    headers: {'Accept': 'application/json'},
                });

                if (!response.ok) return;
                const data = await response.json();
                const items = Array.isArray(data?.items) ? data.items : [];

                for (const item of items) {
                    const id = Number(item?.id || 0);
                    if (!id || seen.has(id)) continue;

                    seen.add(id);
                    persistSeen();

                    showInAppNotification(item);
                    showBrowserNotification(item);
                    markRead(id);
                }
            } catch {
            }
        }

        let pushPollTimer = null;
        const schedulePushPoll = (delayMs) => {
            if (pushPollTimer) {
                clearTimeout(pushPollTimer);
            }
            pushPollTimer = setTimeout(async () => {
                await pollPushNotifications();
                schedulePushPoll(document.visibilityState === 'visible' ? 30000 : 120000);
            }, delayMs);
        };

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                pollPushNotifications();
                schedulePushPoll(30000);
            } else {
                schedulePushPoll(120000);
            }
        });

        schedulePushPoll(30000);
        pollPushNotifications();
    })();

    /* ==============================
     * LOGOUT (POST PADRAO LARAVEL)
     * ============================== */
    document.addEventListener('submit', function (e) {
        if (!(e.target && e.target.action && e.target.action.includes('/logout'))) return;

        // Garante _token no form caso algum template antigo nao tenha incluido.
        const form = e.target;
        let tokenInput = form.querySelector('input[name="_token"]');
        if (!tokenInput) {
            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            if (token) {
                tokenInput = document.createElement('input');
                tokenInput.type = 'hidden';
                tokenInput.name = '_token';
                tokenInput.value = token;
                form.appendChild(tokenInput);
            }
        }
        // Sem preventDefault: deixa o browser enviar o POST tradicional.
    });
</script>
<script src="{{secure_url('pwa-runtime.js')}}"></script>
<script src="{{secure_url('pwa-install.js')}}"></script>
<script>
    window.NPS = window.NPS || {};

    (function () {
        const vapidPublicKey = @json((string) config('services.webpush.vapid_public_key'));
        const pushEnabledPref = @json((bool) (optional(Auth::user())->notify_push_enabled ?? true));
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

        function urlBase64ToUint8Array(base64String) {
            const padding = '='.repeat((4 - base64String.length % 4) % 4);
            const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
            const rawData = atob(base64);
            const outputArray = new Uint8Array(rawData.length);
            for (let i = 0; i < rawData.length; ++i) {
                outputArray[i] = rawData.charCodeAt(i);
            }
            return outputArray;
        }

        async function registerServiceWorker() {
            if (window.NPS && typeof window.NPS.disableServiceWorkerCaching === 'function') {
                return window.NPS.disableServiceWorkerCaching();
            }
            return window.NPS.swRegistrationPromise;
        }

        async function syncSubscription(subscription) {
            if (!subscription) return;
            try {
                await fetch('/push-subscriptions', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify(subscription.toJSON()),
                });
            } catch {
            }
        }

        async function unregisterPushSubscription(registration) {
            if (!registration || !registration.pushManager) return;
            const sub = await registration.pushManager.getSubscription();
            if (!sub) return;

            const endpoint = sub.endpoint;
            try {
                await sub.unsubscribe();
            } catch {
            }

            if (!endpoint) return;
            try {
                await fetch('/push-subscriptions', {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({endpoint}),
                });
            } catch {
            }
        }

        async function ensurePushSubscription(forcePermissionRequest = false) {
            if (!('Notification' in window) || !('PushManager' in window) || !vapidPublicKey) {
                return false;
            }

            const registration = await registerServiceWorker();
            if (!registration) return false;

            if (!pushEnabledPref) {
                await unregisterPushSubscription(registration);
                return false;
            }

            if (Notification.permission === 'denied') {
                return false;
            }

            if (Notification.permission === 'default' && forcePermissionRequest) {
                const permission = await Notification.requestPermission();
                if (permission !== 'granted') return false;
            }

            if (Notification.permission !== 'granted') return false;

            let subscription = await registration.pushManager.getSubscription();
            if (!subscription) {
                subscription = await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(vapidPublicKey),
                });
            }

            await syncSubscription(subscription);
            return true;
        }

        window.NPS.enableNativePush = async function () {
            const ok = await ensurePushSubscription(true);
            if (ok) {
                toastr.success('Notificações push ativadas neste dispositivo.');
            } else {
                toastr.info('Não foi possível ativar notificações agora.');
            }
            return ok;
        };

        const PUSH_SNOOZE_KEY = 'npshop:push:prompt-snooze:v1';
        const PUSH_SNOOZE_MS = 1000 * 60 * 60 * 24 * 7; // 7 dias

        function pushPromptSnoozed() {
            try {
                const raw = localStorage.getItem(PUSH_SNOOZE_KEY);
                if (!raw) return false;
                const ts = Number(raw);
                if (!ts) return false;
                return (Date.now() - ts) < PUSH_SNOOZE_MS;
            } catch (_) {
                return false;
            }
        }

        function snoozePushPrompt() {
            try {
                localStorage.setItem(PUSH_SNOOZE_KEY, String(Date.now()));
            } catch (_) {
            }
        }

        function showProactivePushPrompt() {
            if (document.querySelector('.nps-push-prompt')) return;

            const card = document.createElement('div');
            card.className = 'nps-push-prompt';
            card.setAttribute('role', 'dialog');
            card.setAttribute('aria-label', 'Ativar notificações');
            card.innerHTML = `
                <button type="button" class="nps-push-prompt__close" aria-label="Fechar" data-push-prompt="dismiss">&times;</button>
                <div class="nps-push-prompt__icon"><img src="/assets/logo.png" alt="" width="40" height="40"></div>
                <div class="nps-push-prompt__body">
                    <h6>Ativar notificações</h6>
                    <p>Receba avisos como <strong>jogo instalado</strong> e novidades, mesmo com o app fechado.</p>
                    <div class="nps-push-prompt__actions">
                        <button type="button" class="btn btn-primary" data-push-prompt="enable">Ativar</button>
                        <button type="button" class="btn btn-ghost" data-push-prompt="dismiss">Agora não</button>
                    </div>
                </div>
            `;

            const style = document.createElement('style');
            style.textContent = `
                .nps-push-prompt {
                    position: fixed;
                    right: 16px;
                    bottom: calc(18px + env(safe-area-inset-bottom));
                    left: auto;
                    z-index: 2147483601;
                    width: min(340px, calc(100vw - 28px));
                    display: flex;
                    gap: 12px;
                    padding: 14px 14px 14px 14px;
                    background: rgba(15, 23, 42, .98);
                    color: #f8fafc;
                    border: 1px solid rgba(148, 163, 184, .26);
                    border-radius: 18px;
                    box-shadow: 0 18px 44px rgba(2, 6, 23, .5);
                    opacity: 0;
                    transform: translateY(14px);
                    transition: opacity .22s ease, transform .22s ease;
                }
                .nps-push-prompt.is-visible { opacity: 1; transform: translateY(0); }
                .nps-push-prompt__icon img { border-radius: 10px; display: block; }
                .nps-push-prompt__body { flex: 1 1 auto; min-width: 0; }
                .nps-push-prompt__body h6 { margin: 0 0 3px; font-size: .95rem; font-weight: 800; }
                .nps-push-prompt__body p { margin: 0; font-size: .82rem; line-height: 1.4; color: #cbd5e1; }
                .nps-push-prompt__actions { margin-top: 11px; display: flex; gap: 8px; flex-wrap: wrap; }
                .nps-push-prompt .btn {
                    border: 0; border-radius: 999px; padding: 7px 14px;
                    font-size: .8rem; font-weight: 800; cursor: pointer;
                }
                .nps-push-prompt .btn-primary { background: #e60012; color: #fff; }
                .nps-push-prompt .btn-ghost { background: rgba(148, 163, 184, .2); color: #f8fafc; }
                .nps-push-prompt__close {
                    position: absolute; top: 6px; right: 10px;
                    background: transparent; border: 0; color: #94a3b8;
                    font-size: 1.2rem; line-height: 1; cursor: pointer; padding: 2px 6px;
                }
                @media (max-width: 520px) {
                    .nps-push-prompt { right: 12px; left: 12px; width: auto; }
                }
            `;
            document.head.appendChild(style);
            document.body.appendChild(card);
            requestAnimationFrame(() => card.classList.add('is-visible'));

            function close() {
                card.classList.remove('is-visible');
                setTimeout(() => card.remove(), 240);
            }

            card.addEventListener('click', async (event) => {
                const action = event.target && event.target.getAttribute
                    ? event.target.getAttribute('data-push-prompt')
                    : '';
                if (!action) return;

                if (action === 'dismiss') {
                    snoozePushPrompt();
                    close();
                    return;
                }

                if (action === 'enable') {
                    const enableBtn = card.querySelector('[data-push-prompt="enable"]');
                    if (enableBtn) enableBtn.disabled = true;
                    const ok = await window.NPS.enableNativePush();
                    if (ok) {
                        close();
                    } else {
                        snoozePushPrompt();
                        if (enableBtn) enableBtn.disabled = false;
                    }
                }
            });
        }

        window.addEventListener('load', async () => {
            await registerServiceWorker();
            await ensurePushSubscription(false);

            const supported = ('Notification' in window) && ('PushManager' in window) && ('serviceWorker' in navigator);
            if (!supported || !vapidPublicKey || !pushEnabledPref) return;
            if (Notification.permission !== 'default') return;
            if (pushPromptSnoozed()) return;

            setTimeout(showProactivePushPrompt, 2500);
        });
    })();
</script>
@stack('script-page')

</body>
</html>
