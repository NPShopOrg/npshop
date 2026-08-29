@extends('layouts.admin')
@section('title', __('Jogos'))
@section('content')
    @php
        $isPremiumDonor = (bool) ($isPremiumDonor ?? false);
        $canUseSysmoduleQueue = (bool) ($canUseSysmoduleQueue ?? false);
        $sysmoduleQueueDevices = $sysmoduleQueueDevices ?? collect();
        $hasLibraryFiltersActive = request()->hasAny([
            'q',
            'console',
            'letter',
            'genre',
            'genres',
            'year',
            'year_range',
            'size_bucket',
            'age_rating',
            'eshop',
            'source_filter',
        ]);
        $showEmptyLibraryGuide = ($games->total() ?? 0) === 0
            && !$hasLibraryFiltersActive
            && ((int) request()->query('page', 1) <= 1);
    @endphp
    @include('partials.library_theme')
    <style>
        :root {
            --nintendo-red: #e60012;
            --nintendo-red-dark: #b3000e;
            --nintendo-ink: #1f2937;
            --nintendo-soft: #f8fafc;
        }

        /* Shared Games Styling */
        .card.border-info {
            box-shadow: 0 0 0 2px rgba(13, 202, 240, 0.1) !important;
        }

        .card.border-info:hover {
            box-shadow: 0 0 0 3px rgba(13, 202, 240, 0.2), 0 8px 24px rgba(0, 0, 0, 0.12) !important;
        }

        .badge.bg-info {
            background: linear-gradient(135deg, #0dcaf0 0%, #0aa2c0 100%) !important;
        }

        .library-shell {
            border-radius: 24px;
            overflow: hidden;
            border: 1px solid #e7ecf3;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.06);
            background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
        }

        .library-hero {
            background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
            color: #111827;
            padding: 1.2rem 1.25rem;
            border: 1px solid #e7ecf3;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.06);
        }

        .library-hero-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
        }

        .library-hero-copy {
            min-width: 0;
        }

        .library-hero-meta {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: .55rem;
            min-width: 0;
        }

        .library-hero h1 {
            letter-spacing: -0.03em;
            color: #111827;
        }

        .library-hero-search {
            margin-top: 1rem;
            width: 100%;
        }

        .library-hero-search .input-group {
            display: flex;
            align-items: stretch;
            width: 100%;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.06);
        }

        .library-hero-search .input-group-text,
        .library-hero-search .form-control {
            min-height: 52px;
            border-color: #dbe4f1;
            background: #fff;
        }

        .library-hero-search .form-control {
            font-size: .95rem;
        }

        .library-hero-search .btn {
            min-width: 112px;
            font-weight: 700;
            white-space: nowrap;
        }

        .library-hero .hero-pill {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            border-radius: 999px;
            padding: .42rem .72rem;
            background: #fff;
            border: 1px solid #dbe4f1;
            color: #334155;
            font-size: .78rem;
            font-weight: 700;
        }
        .cheat-dropdown-preview {
            background: #0b1223;
            border: 1px solid rgba(255, 255, 255, 0.08);
        }

        .cheat-dropdown-preview pre {
            max-height: 140px;
            overflow: auto;
            background: transparent;
            border: 1px solid rgba(255, 255, 255, 0.08);
            margin-bottom: 0;
            white-space: pre-wrap;
        }

        .console-carousel {
            position: relative;
        }

        .console-mobile-select {
            display: none;
        }

        .console-mobile-dropdown .dropdown-toggle {
            min-height: 56px;
            border-radius: 16px;
            border: 1px solid #dbe4f1;
            background: #fff;
            font-weight: 600;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.05);
        }

        .console-mobile-dropdown .dropdown-menu {
            max-height: 55vh;
            overflow-y: auto;
            border-radius: 12px;
            width: 100%;
        }

        .console-mobile-dropdown .dropdown-item {
            padding: .6rem .85rem;
            font-weight: 500;
        }

        .console-carousel-track {
            display: flex;
            gap: .75rem;
            overflow-x: auto;
            padding: .35rem 2.65rem .55rem;
            scroll-snap-type: x mandatory;
            scrollbar-width: thin;
        }

        .console-carousel-track::-webkit-scrollbar {
            height: 8px;
        }

        .console-carousel-track::-webkit-scrollbar-thumb {
            background: rgba(0, 0, 0, .16);
            border-radius: 999px;
        }

        .console-carousel-btn {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            z-index: 3;
            width: 2.15rem;
            height: 2.15rem;
            border-radius: 999px;
            border: 1px solid rgba(13, 110, 253, .25);
            background: #fff;
            color: #0d6efd;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 6px 20px rgba(2, 6, 23, .12);
        }

        .console-carousel-btn.prev {
            left: .2rem;
        }

        .console-carousel-btn.next {
            right: .2rem;
        }

        .console-pill {
            --chip-bg: rgba(13, 110, 253, 0.05);
            --chip-border: rgba(13, 110, 253, 0.2);
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            min-height: 52px;
            padding: .6rem .95rem;
            border-radius: 16px;
            border: 1px solid var(--chip-border);
            background: var(--chip-bg);
            cursor: pointer;
            transition: transform .08s ease, box-shadow .08s ease;
            font-size: .96rem;
            font-weight: 600;
            color: #0d6efd;
            box-shadow: 0 8px 22px rgba(15, 23, 42, 0.04);
            user-select: none;
            text-decoration: none;
            scroll-snap-align: start;
            white-space: nowrap;
        }

        .console-pill:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(13, 110, 253, 0.06);
            color: #0a58ca;
        }

        .console-pill.active {
            background: linear-gradient(90deg, rgba(13, 110, 253, 0.12), rgba(13, 110, 253, 0.14));
            border-color: rgba(13, 110, 253, 0.28);
            color: #063b9a;
            box-shadow: 0 8px 24px rgba(13, 110, 253, 0.08);
        }

        .console-pill .console-pill-icon {
            font-size: 1.12rem;
        }

        .game-card-wrapper .card {
            border-radius: 20px;
            overflow: hidden;
            border: 1px solid #e7ecf3 !important;
            transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
            background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
            box-shadow: 0 14px 34px rgba(15, 23, 42, 0.05);
        }

        .game-card-wrapper.dense .card {
            border-radius: 8px;
        }

        .game-card-wrapper img {
            transition: opacity .2s;
        }

        .game-card-wrapper:hover img {
            opacity: .95;
        }

        .game-card-wrapper .card:hover {
            transform: translateY(-3px);
            box-shadow: 0 18px 42px rgba(15, 23, 42, .10) !important;
            border-color: #dbe4f1 !important;
        }

        .game-card-wrapper .btn-outline-primary {
            border-color: rgba(230, 0, 18, .4);
            color: var(--nintendo-red);
        }

        .game-card-wrapper .btn-outline-primary:hover {
            background: var(--nintendo-red);
            color: #fff;
            border-color: var(--nintendo-red);
        }

        .game-card-wrapper .btn-outline-danger {
            border-color: #fed7d7;
        }

        .game-meta {
            background: #f8fafc;
            border: 1px solid #e7ecf3;
            border-radius: 12px;
            padding: .45rem .65rem;
        }

        .game-card-kicker {
            display: flex;
            flex-wrap: wrap;
            gap: .4rem;
            margin-bottom: .75rem;
        }

        .game-card-kicker .chip {
            display: inline-flex;
            align-items: center;
            gap: .3rem;
            border-radius: 999px;
            padding: .34rem .6rem;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            color: #334155;
            font-size: .75rem;
            font-weight: 700;
            line-height: 1;
            text-decoration: none;
        }

        .library-filter-panel {
            background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
            border: 1px solid #e7ecf3;
            border-radius: 22px;
            box-shadow: 0 14px 34px rgba(15, 23, 42, 0.05);
        }

        .library-filter-grid {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: .9rem;
        }

        .letter-filter .btn {
            border-radius: 999px;
            min-width: 2.5rem;
            min-height: 2.5rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding-inline: .9rem;
            white-space: nowrap;
            font-weight: 700;
        }

        .letter-filter .btn-letter-all {
            min-width: 3.8rem;
        }

        .game-card-synopsis {
            color: #64748b;
            font-size: .84rem;
            line-height: 1.5;
            min-height: 2.55rem;
            margin-bottom: .9rem;
        }

        .game-card-caption {
            color: #475569;
            font-size: .8rem;
            margin-bottom: .9rem;
        }

        .game-card-store-links {
            display: flex;
            flex-wrap: wrap;
            gap: .45rem;
            margin-bottom: .9rem;
        }

        .game-card-store-links a {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            border-radius: 999px;
            padding: .34rem .65rem;
            background: #fff7ed;
            border: 1px solid #fed7aa;
            color: #9a3412;
            font-size: .76rem;
            font-weight: 700;
            text-decoration: none;
        }

        .library-status-filter {
            display: flex;
            flex-wrap: wrap;
            gap: .6rem;
        }

        .library-filter-stack {
            display: grid;
            gap: .95rem;
        }

        .library-filter-group {
            display: grid;
            gap: .55rem;
        }

        .library-filter-group-label {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            font-size: .75rem;
            font-weight: 800;
            letter-spacing: .06em;
            text-transform: uppercase;
            color: #64748b;
        }

        .library-filter-scroller {
            display: flex;
            flex-wrap: wrap;
            gap: .6rem;
        }

        .library-active-filters {
            display: flex;
            flex-wrap: wrap;
            gap: .6rem;
            margin-bottom: 1.1rem;
        }

        .library-status-filter .status-chip {
            display: inline-flex;
            align-items: center;
            gap: .45rem;
            padding: .6rem .95rem;
            border-radius: 999px;
            border: 1px solid #d8e0ec;
            background: #fff;
            color: #334155;
            text-decoration: none;
            font-weight: 700;
            font-size: .88rem;
        }

        .library-status-filter .status-chip.active {
            background: #0f172a;
            border-color: #0f172a;
            color: #fff;
        }

        .library-advanced-details {
            margin-top: 1rem;
            border-top: 1px solid #e7ecf3;
            padding-top: 1rem;
        }

        .library-advanced-details summary {
            list-style: none;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
            cursor: pointer;
            font-weight: 800;
            color: #0f172a;
        }

        .library-advanced-details summary::-webkit-details-marker {
            display: none;
        }

        .library-advanced-summary {
            display: inline-flex;
            align-items: center;
            gap: .55rem;
        }

        .library-advanced-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.5rem;
            min-height: 1.5rem;
            padding: 0 .45rem;
            border-radius: 999px;
            background: #e2e8f0;
            color: #0f172a;
            font-size: .76rem;
            font-weight: 800;
        }

        .library-advanced-body {
            padding-top: 1rem;
        }

        .catalog-sortbar {
            display: flex;
            justify-content: flex-end;
            margin-bottom: .75rem;
        }

        .catalog-sort-btn {
            min-width: 220px;
            display: inline-flex;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
            border-radius: 999px;
            padding: .65rem .95rem;
            font-weight: 700;
        }

        .catalog-sort-btn .sort-label {
            color: #64748b;
            font-size: .82rem;
            font-weight: 700;
        }

        .catalog-sort-btn .sort-value {
            color: #0f172a;
            font-size: .88rem;
            font-weight: 800;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .card.border-info {
            box-shadow: 0 0 0 2px rgba(13, 202, 240, 0.1) !important;
        }

        .card.border-info:hover {
            box-shadow: 0 0 0 3px rgba(13, 202, 240, 0.2), 0 8px 24px rgba(0, 0, 0, 0.12) !important;
        }

        .badge.bg-info {
            background: linear-gradient(135deg, #0dcaf0 0%, #0aa2c0 100%) !important;
        }

        .detail-modal-dialog {
            max-width: min(1180px, calc(100vw - 1.5rem));
            margin: 1rem auto;
            min-height: auto !important;
        }

        .nps-detail-modal .detail-modal-dialog.modal-dialog-scrollable {
            height: auto !important;
            max-height: calc(100dvh - 2rem);
        }

        .nps-detail-modal .detail-modal-dialog > .modal-content {
            min-height: min(82dvh, 860px);
            max-height: calc(100dvh - 2rem);
        }

        .nps-detail-modal .modal-content {
            height: auto;
            min-height: 100%;
            max-height: none;
        }

        .detail-modal-shell {
            height: auto;
            min-height: 100%;
            max-height: none;
            position: relative;
            border-radius: 28px;
            overflow: visible;
            -webkit-overflow-scrolling: touch;
            background:
                radial-gradient(circle at top left, rgba(230, 0, 18, .08), transparent 38%),
                linear-gradient(180deg, #ffffff 0%, #f7fafc 100%);
        }

        .detail-modal-top {
            display: grid;
            grid-template-columns: minmax(340px, 46%) 1fr;
            min-height: 320px;
            flex: 0 0 auto;
            border-bottom: 1px solid #e9eef5;
            background: transparent;
        }

        .detail-modal-banner {
            background: #0f172a;
            min-height: 320px;
            position: relative;
            overflow: hidden;
        }

        .detail-modal-banner-media {
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: .9;
        }

        .detail-modal-summary {
            background:
                linear-gradient(135deg, rgba(15, 23, 42, .98) 0%, rgba(30, 41, 59, .96) 40%, rgba(230, 0, 18, .9) 100%);
            color: #fff;
        }

        .detail-modal-summary-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(160px, 220px);
            gap: 1rem;
            align-items: start;
        }

        .detail-modal-console-card {
            border-radius: 24px;
            padding: 1rem;
            background: rgba(255, 255, 255, .09);
            border: 1px solid rgba(255, 255, 255, .16);
            text-align: center;
            backdrop-filter: blur(12px);
        }

        .detail-modal-console-card small {
            display: block;
            color: rgba(255, 255, 255, .7);
            text-transform: uppercase;
            letter-spacing: .08em;
            margin-bottom: .45rem;
        }

        .detail-modal-console-art {
            width: min(160px, 100%);
            height: 120px;
            object-fit: contain;
            filter: drop-shadow(0 20px 40px rgba(15, 23, 42, .35));
            margin: 0 auto .6rem;
        }

        .detail-modal-chip-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .45rem;
            margin-bottom: .9rem;
        }

        .detail-modal-chip-row .badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            padding: .5rem .72rem;
            border: 1px solid rgba(255, 255, 255, .16);
            line-height: 1.1;
            vertical-align: middle;
        }

        .detail-modal-chip-row .badge .d-inline-flex {
            align-items: center !important;
            gap: .35rem !important;
        }

        .detail-modal-chip-row .badge .console-platform-icon,
        .detail-modal-chip-row .badge .console-platform-icon--svg {
            width: 1rem !important;
            height: 1rem !important;
            min-width: 1rem !important;
            min-height: 1rem !important;
            object-fit: contain;
        }

        .detail-modal-description {
            color: rgba(255, 255, 255, .88);
            max-width: 70ch;
            margin-bottom: 0;
        }

        .detail-modal-fact-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: .75rem;
            margin-top: 1rem;
        }

        .detail-modal-fact {
            border-radius: 18px;
            padding: .85rem .95rem;
            background: rgba(255, 255, 255, .1);
            border: 1px solid rgba(255, 255, 255, .14);
        }

        .detail-modal-fact .label {
            display: block;
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .08em;
            color: rgba(255, 255, 255, .66);
            margin-bottom: .25rem;
        }

        .detail-modal-fact .value {
            display: block;
            font-weight: 700;
            color: #fff;
            line-height: 1.25;
        }

        .detail-modal-gallery {
            display: flex;
            gap: .75rem;
            overflow: auto;
            padding-bottom: .3rem;
        }

        .detail-modal-gallery img {
            width: 240px;
            height: 136px;
            object-fit: cover;
            border-radius: 16px;
            border: 1px solid #dbe5f0;
        }

        .detail-modal-content-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1rem;
        }

        .detail-modal-content-column {
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #fff;
            overflow: hidden;
        }

        .detail-modal-content-heading {
            padding: .65rem .75rem;
            border-bottom: 1px solid #e2e8f0;
            background: #f8fafc;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: .5rem;
        }

        .detail-modal-content-list {
            max-height: 340px;
            overflow: auto;
        }

        .detail-modal-content-item {
            display: grid;
            grid-template-columns: auto 1fr;
            gap: .6rem;
            align-items: start;
            padding: .65rem .75rem;
            border-bottom: 1px solid #f1f5f9;
        }

        .detail-modal-content-item:last-child {
            border-bottom: 0;
        }

        .detail-modal-content-main strong {
            display: block;
            color: #0f172a;
            line-height: 1.3;
            margin-bottom: .15rem;
        }

        .nps-detail-modal .modal-body {
            overflow: visible !important;
        }

        /* Empty-library modal must keep scroll inside modal on mobile. */
        #emptyLibraryInfoModal .modal-content {
            height: min(100dvh, 100%);
        }

        #emptyLibraryInfoModal .detail-modal-shell {
            height: 100%;
            max-height: 100dvh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        #emptyLibraryInfoModal .modal-body {
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
        }

        #emptyLibraryInfoModal .modal-header,
        #emptyLibraryInfoModal .modal-footer {
            flex: 0 0 auto;
        }

        .detail-modal-close {
            position: fixed;
            top: calc(.75rem + max(0px, env(safe-area-inset-top)));
            right: .75rem !important;
            left: auto !important;
            z-index: 2200;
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

        .modal .detail-modal-close {
            right: .75rem !important;
            left: auto !important;
            inset-inline-end: .75rem !important;
            inset-inline-start: auto !important;
        }

        .detail-modal-close:hover {
            background: #b3000e;
            opacity: 1;
            color: #fff;
        }

        body[data-theme="dark"] .library-shell,
        body[data-theme="dark"] .library-hero,
        body[data-theme="dark"] .library-filter-panel,
        body[data-theme="dark"] .game-card-wrapper .card,
        body[data-theme="dark"] .detail-modal-content-column,
        body[data-theme="dark"] .detail-modal-gallery img {
            border-color: var(--nps-theme-border) !important;
            background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-soft) 100%) !important;
        }

        body[data-theme="dark"] .library-hero .input-group-text.bg-white {
            background: var(--nps-theme-surface-soft) !important;
            border-color: var(--nps-theme-border) !important;
            color: var(--nps-theme-text-soft) !important;
        }

        body[data-theme="dark"] .library-hero-search .input-group {
            box-shadow: none;
        }

        body[data-theme="dark"] .game-card-kicker .chip,
        body[data-theme="dark"] .library-status-filter .status-chip,
        body[data-theme="dark"] .game-card-store-links a,
        body[data-theme="dark"] .game-meta {
            border-color: var(--nps-theme-border) !important;
            background: var(--nps-theme-surface-soft) !important;
            color: var(--nps-theme-text-soft) !important;
        }

        body[data-theme="dark"] .library-status-filter .status-chip.active {
            background: linear-gradient(135deg, #0d3d88 0%, #1456c2 55%, #2f7de1 100%) !important;
            border-color: #2f7de1 !important;
            color: #eef5ff !important;
        }

        body[data-theme="dark"] .game-card-synopsis,
        body[data-theme="dark"] .game-card-caption {
            color: var(--nps-theme-text-soft) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-shell {
            background:
                radial-gradient(circle at top left, rgba(47, 125, 225, .14), transparent 42%),
                linear-gradient(180deg, #111a28 0%, #162235 100%) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-top {
            border-bottom-color: var(--nps-theme-border) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-summary {
            background: linear-gradient(135deg, rgba(10, 19, 33, .96) 0%, rgba(20, 32, 52, .95) 48%, rgba(24, 74, 150, .92) 100%) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-description,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-fact .label {
            color: var(--nps-theme-text-soft) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-console-card,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-fact {
            background: rgba(15, 23, 38, .52) !important;
            border-color: var(--nps-theme-border) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-console-card small,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .text-muted,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .small.text-muted {
            color: var(--nps-theme-text-soft) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-content-column,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-content-heading,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-content-item {
            border-color: var(--nps-theme-border) !important;
            background: var(--nps-theme-surface-soft) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-content-main strong,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .modal-title,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-fact .value {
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

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .badge.bg-info.text-dark,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .badge.bg-warning.text-dark {
            color: #0f172a !important;
        }

        @media (max-width: 768px) {
            .library-hero {
                padding: 1rem;
            }

            .library-hero-top {
                flex-direction: column;
                align-items: stretch;
            }

            .library-hero-meta {
                justify-content: flex-start;
            }

            .library-hero-search .btn {
                min-width: 96px;
            }

            .detail-modal-dialog {
                max-width: 100vw;
                margin: 0;
                min-height: 100dvh;
            }

            .detail-modal-shell {
                max-height: none;
                border-radius: 0;
                padding-top: max(0px, env(safe-area-inset-top));
                padding-bottom: max(1rem, var(--nps-mobile-bottom-nav-space, calc(82px + env(safe-area-inset-bottom)))) !important;
            }

            .nps-detail-modal .detail-modal-dialog > .modal-content {
                min-height: 100%;
                max-height: none;
            }

            .detail-modal-top {
                grid-template-columns: 1fr;
                min-height: unset;
            }

            .detail-modal-banner {
                min-height: 156px;
            }

            .detail-modal-summary {
                padding: 0 !important;
            }

            .detail-modal-summary .w-100 {
                padding: 1rem !important;
            }

            .detail-modal-summary-grid {
                grid-template-columns: 1fr;
            }

            .detail-modal-console-card {
                display: flex;
                align-items: center;
                gap: .85rem;
                text-align: left;
            }

            .detail-modal-console-card small {
                margin-bottom: .2rem;
            }

            .detail-modal-console-art {
                width: 88px;
                height: 72px;
                margin: 0;
            }

            .detail-modal-fact-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: .55rem;
            }

            .detail-modal-fact {
                padding: .75rem .8rem;
            }

            .detail-modal-content-grid {
                grid-template-columns: 1fr;
            }

            .console-carousel-track {
                padding-left: 2.35rem;
                padding-right: 2.35rem;
                gap: .6rem;
            }

            .console-pill {
                min-height: 56px;
                padding: .65rem .95rem;
                font-size: .98rem;
            }

            .console-carousel {
                display: none;
            }

            .console-mobile-select {
                display: block;
            }

            .library-filter-grid {
                grid-template-columns: 1fr;
            }

            .library-filter-scroller,
            .library-status-filter,
            .library-active-filters {
                flex-wrap: nowrap;
                overflow-x: auto;
                padding-bottom: .15rem;
                scrollbar-width: thin;
            }

            .library-filter-scroller .status-chip,
            .library-status-filter .status-chip,
            .library-active-filters .status-chip {
                white-space: nowrap;
            }

            .library-filter-panel {
                padding: 1rem !important;
            }

            .catalog-sortbar {
                justify-content: stretch;
            }

            .catalog-sort-btn {
                width: 100%;
                min-width: 0;
            }
        }
    </style>
    <div class="row nps-library-page">
        <div class="col-12">
            <div class="library-shell">
                <div class="card-body p-3 p-md-4">
                    <div class="container-fluid px-0">

                        <div class="library-hero mb-4">
                            <div class="library-hero-top">
                                <div class="library-hero-copy">
                                    <h1 class="h4 mb-1 fw-bold">{{ __('Jogos') }}</h1>
                                    <small class="text-muted">{{ __('Importe seus próprios arquivos e use esta tela como catálogo-base de metadados do seu acervo.') }}</small>
                                </div>
                                <div class="library-hero-meta">
                                    <span class="hero-pill"><i class="bi bi-collection-fill"></i> {{ $games->total() }} {{ __('títulos') }}</span>
                                </div>
                            </div>
                            {{-- [modelo torrent] Botoes de importar do Google Drive/OneDrive
                                 REMOVIDOS: essas contas sao EXCLUSIVAS de saves agora. A
                                 colecao pessoal se monta por "adicionar a biblioteca" no
                                 Catalogo, que grava em user_titles. --}}
                            <form action="{{ route('game.index') }}" method="GET" class="library-hero-search">
                                @if(request('console'))
                                    <input type="hidden" name="console" value="{{ request('console') }}">
                                @endif
                                @if(request('letter'))
                                    <input type="hidden" name="letter" value="{{ request('letter') }}">
                                @endif
                                @if(!empty($activeGenre))
                                    <input type="hidden" name="genre" value="{{ $activeGenre }}">
                                @endif
                                @foreach(($selectedGenres ?? []) as $selectedGenre)
                                    <input type="hidden" name="genres[]" value="{{ $selectedGenre }}">
                                @endforeach
                                @if(!empty($activeYear))
                                    <input type="hidden" name="year" value="{{ $activeYear }}">
                                @endif
                                @if(!empty($activeYearRange))
                                    <input type="hidden" name="year_range" value="{{ $activeYearRange }}">
                                @endif
                                @if(!empty($activeSizeBucket))
                                    <input type="hidden" name="size_bucket" value="{{ $activeSizeBucket }}">
                                @endif
                                @if(!empty($activeEshop))
                                    <input type="hidden" name="eshop" value="{{ $activeEshop }}">
                                @endif
                                @if(!empty($activeSort))
                                    <input type="hidden" name="sort" value="{{ $activeSort }}">
                                @endif
                                @if(!empty($sourceFilter))
                                    <input type="hidden" name="source_filter" value="{{ $sourceFilter }}">
                                @endif
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                                    <input name="q" type="search" class="form-control border-start-0 ps-0"
                                           value="{{ request('q') }}"
                                           placeholder="{{ __('Buscar por nome, TitleID ou arquivo...') }}">
                                    <button class="btn btn-primary" type="submit">{{ __('Buscar') }}</button>
                                </div>
                            </form>
                        </div>

                        {{-- Título + Filtros de Console (Tabs) --}}
                        <div class="d-flex flex-column gap-3 mb-4">
                            @php
                                $activeConsole = request('console');
                                $consoles = $allConsoles;
                            @endphp

                            <div class="console-carousel" data-console-carousel>
                                <button type="button" class="console-carousel-btn prev" data-carousel-dir="-1" aria-label="{{ __('Anterior') }}">
                                    <i class="bi bi-chevron-left"></i>
                                </button>
                                <div class="console-carousel-track" data-carousel-track>
                                    <a class="console-pill {{ !$activeConsole ? 'active' : '' }}"
                                       href="{{ route('game.index', request()->except(['console', 'page'])) }}">
                                        @include('partials.console_icon', [
                                            'console' => 'Todos',
                                            'label' => __('Todos'),
                                            'showText' => true,
                                            'class' => 'console-pill-icon',
                                        ])
                                    </a>
                                    @foreach($consoles as $console)
                                        <a class="console-pill {{ $activeConsole == $console ? 'active' : '' }}"
                                           href="{{ route('game.index', array_merge(request()->all(), ['console' => $console, 'page' => 1])) }}">
                                            @include('partials.console_icon', [
                                                'console' => $console,
                                                'label' => $consoleLabels[$console] ?? $console,
                                                'showText' => true,
                                                'class' => 'console-pill-icon',
                                            ])
                                        </a>
                                    @endforeach
                                </div>
                                <button type="button" class="console-carousel-btn next" data-carousel-dir="1" aria-label="{{ __('Próximo') }}">
                                    <i class="bi bi-chevron-right"></i>
                                </button>
                            </div>
                            <div class="console-mobile-select">
                                @php $mobileConsole = $activeConsole ?: 'Switch'; @endphp
                                <label class="form-label small fw-semibold text-secondary mb-1">{{ __('Console') }}</label>
                                <div class="dropdown console-mobile-dropdown">
                                    <button class="btn btn-light w-100 dropdown-toggle d-flex align-items-center justify-content-between" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        <span class="d-inline-flex align-items-center gap-2">
                                            @include('partials.console_icon', [
                                                'console' => $mobileConsole,
                                                'label' => $consoleLabels[$mobileConsole] ?? $mobileConsole,
                                                'showText' => true,
                                            ])
                                        </span>
                                    </button>
                                    <ul class="dropdown-menu shadow-sm">
                                        <li>
                                            <a class="dropdown-item d-flex align-items-center gap-2 {{ !$activeConsole ? 'active' : '' }}"
                                               href="{{ route('game.index', request()->except(['console', 'page'])) }}">
                                                @include('partials.console_icon', ['console' => 'Todos', 'label' => __('Todos'), 'showText' => true])
                                            </a>
                                        </li>
                                        @foreach($consoles as $console)
                                            <li>
                                                <a class="dropdown-item d-flex align-items-center gap-2 {{ $activeConsole == $console ? 'active' : '' }}"
                                                   href="{{ route('game.index', array_merge(request()->all(), ['console' => $console, 'page' => 1])) }}">
                                                    @include('partials.console_icon', [
                                                        'console' => $console,
                                                        'label' => $consoleLabels[$console] ?? $console,
                                                        'showText' => true,
                                                    ])
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                            <div class="letter-filter d-flex flex-nowrap gap-2 overflow-auto py-2 mt-3">
                                <a class="btn btn-sm btn-letter-all {{ is_null($activeLetter) ? 'btn-primary' : 'btn-outline-secondary' }}"
                                   href="{{ route('game.index', request()->except(['page', 'letter'])) }}">
                                    {{ __('Todos') }}
                                </a>
                                @foreach($letters as $letter)
                                    <a class="btn btn-sm {{ $activeLetter === $letter ? 'btn-primary' : 'btn-outline-secondary' }}"
                                       href="{{ route('game.index', array_merge(request()->except(['page', 'letter']), ['letter' => $letter, 'page' => 1])) }}">
                                        {{ $letter }}
                                    </a>
                                @endforeach
                            </div>

                            <div class="library-status-filter mt-2">
                                <a class="status-chip {{ empty($sourceFilter) ? 'active' : '' }}"
                                   href="{{ route('game.index', request()->except(['source_filter', 'page'])) }}">
                                    <i class="bi bi-collection"></i> {{ __('Todos os imports') }}
                                </a>
                                <a class="status-chip {{ $sourceFilter === 'google' ? 'active' : '' }}"
                                   href="{{ route('game.index', array_merge(request()->except(['page']), ['source_filter' => 'google', 'page' => 1])) }}">
                                    <i class="bi bi-google"></i> {{ __('Google Drive') }}
                                </a>
                                <a class="status-chip {{ $sourceFilter === 'onedrive' ? 'active' : '' }}"
                                   href="{{ route('game.index', array_merge(request()->except(['page']), ['source_filter' => 'onedrive', 'page' => 1])) }}">
                                    <i class="bi bi-cloud-arrow-down"></i> {{ __('OneDrive') }}
                                </a>
                            </div>
                        </div>

                        @php
                            $libraryAdvancedCount = count($selectedGenres ?? [])
                                + (!empty($activeYear) ? 1 : 0)
                                + (!empty($activeYearRange) ? 1 : 0)
                                + (!empty($activeSizeBucket) ? 1 : 0)
                                + (!empty($activeAgeRating) ? 1 : 0)
                                + (!empty($activeEshop) ? 1 : 0)
                                + (!empty($includeMatureCategory) ? 1 : 0)
                                + (!empty($shareStatus) ? 1 : 0)
                                + (!empty($sourceFilter) ? 1 : 0);
                            $libraryFilterSummary = collect([
                                !empty($shareStatus) ? match($shareStatus) {
                                    'imported' => __('Importados'),
                                    default => (string) $shareStatus,
                                } : null,
                                !empty($sourceFilter) ? match($sourceFilter) {
                                    'google' => __('Google Drive'),
                                    'onedrive' => __('OneDrive'),
                                    default => (string) $sourceFilter,
                                } : null,
                                !empty($activeYearRange) && ($yearRangeOptions[$activeYearRange] ?? null) ? $yearRangeOptions[$activeYearRange] : null,
                                !empty($activeSizeBucket) && ($sizeBucketOptions[$activeSizeBucket] ?? null) ? $sizeBucketOptions[$activeSizeBucket] : null,
                                !empty($activeAgeRating) ? __('Classificação: :rating', ['rating' => $activeAgeRating]) : null,
                                !empty($activeEshop) ? match($activeEshop) {
                                    'br' => 'eShop BR',
                                    'priced' => __('Com preço'),
                                    'missing' => __('Sem BR'),
                                    default => (string) $activeEshop,
                                } : null,
                                !empty($includeMatureCategory) ? __('Categoria 18+') : null,
                                !empty($activeYear) ? (string) $activeYear : null,
                                !empty($selectedGenres) ? __(':count gênero(s)', ['count' => count($selectedGenres)]) : null,
                            ])->filter()->implode(' · ');
                        @endphp
                        <div class="catalog-sortbar">
                            <div class="dropdown">
                                <button class="btn btn-light border dropdown-toggle catalog-sort-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    <span class="d-inline-flex align-items-center gap-2 min-w-0">
                                        <i class="bi bi-arrow-down-up"></i>
                                        <span class="sort-label">{{ __('Ordenar:') }}</span>
                                        <span class="sort-value">{{ $sortOptions[$activeSort ?? 'title_asc'] ?? __('Ordenar') }}</span>
                                    </span>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                    @foreach(($sortOptions ?? []) as $sortValue => $sortLabel)
                                        @continue($sortValue === 'relevance' && !request('q'))
                                        <li>
                                            <a class="dropdown-item {{ ($activeSort ?? 'title_asc') === $sortValue ? 'active' : '' }}"
                                               href="{{ route('game.index', array_merge(request()->except(['page', 'sort']), ['sort' => $sortValue, 'page' => 1])) }}">
                                                {{ $sortLabel }}
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                            <div class="catalog-view-toggle" data-view-toggle="games">
                                <button type="button" class="cv-btn" data-view="grid" aria-label="{{ __('Grade') }}"><i class="bi bi-grid-3x3-gap-fill"></i></button>
                                <button type="button" class="cv-btn" data-view="list" aria-label="{{ __('Lista') }}"><i class="bi bi-list-ul"></i></button>
                            </div>
                        </div>
                        <div class="library-filter-panel p-3 p-lg-4 mb-4">
                            <form action="{{ route('game.index') }}" method="GET">
                                @if(request('q'))
                                    <input type="hidden" name="q" value="{{ request('q') }}">
                                @endif
                                @if($activeConsole)
                                    <input type="hidden" name="console" value="{{ $activeConsole }}">
                                @endif
                                @if($activeLetter)
                                    <input type="hidden" name="letter" value="{{ $activeLetter }}">
                                @endif
                                <details class="library-advanced-details" {{ $libraryAdvancedCount > 0 ? 'open' : '' }}>
                                    <summary>
                                        <span class="library-advanced-summary">
                                            <i class="bi bi-sliders"></i> {{ __('Filtros') }}
                                            @if($libraryAdvancedCount > 0)
                                                <span class="library-advanced-badge">{{ $libraryAdvancedCount }}</span>
                                            @endif
                                        </span>
                                        <span class="text-muted small">{{ $libraryAdvancedCount > 0 ? $libraryFilterSummary : __('toque para expandir') }}</span>
                                    </summary>
                                    <div class="library-advanced-body">
                                        <div class="library-filter-stack">
                                            <div class="library-filter-grid">
                                                @if(!empty($selectedGenres))
                                                <div>
                                                    <label class="form-label small fw-semibold text-secondary mb-1">{{ __('Gênero') }}</label>
                                                    <select name="genres[]" class="form-select" multiple size="6" onchange="this.form.submit()">
                                                        @foreach(($availableGenres ?? collect()) as $genreItem)
                                                            @php $genreName = trim((string) ($genreItem->genre ?? '')); @endphp
                                                            @continue($genreName === '')
                                                            <option value="{{ $genreName }}" {{ in_array($genreName, ($selectedGenres ?? []), true) ? 'selected' : '' }}>
                                                                {{ \Illuminate\Support\Str::limit($genreName, 40) }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                @endif
                                                <div>
                                                    <label class="form-label small fw-semibold text-secondary mb-1">{{ __('Ano de lançamento') }}</label>
                                                    <select name="year" class="form-select" onchange="this.form.submit()">
                                                        <option value="">{{ __('Todos os anos') }}</option>
                                                        @foreach(($availableYears ?? collect()) as $yearOption)
                                                            <option value="{{ $yearOption }}" {{ (int) ($activeYear ?? 0) === (int) $yearOption ? 'selected' : '' }}>
                                                                {{ $yearOption }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="form-label small fw-semibold text-secondary mb-1">{{ __('Faixa de ano') }}</label>
                                                    <select name="year_range" class="form-select" onchange="this.form.submit()">
                                                        <option value="">{{ __('Todas as faixas') }}</option>
                                                        @foreach(($yearRangeOptions ?? []) as $rangeValue => $rangeLabel)
                                                            <option value="{{ $rangeValue }}" {{ ($activeYearRange ?? null) === $rangeValue ? 'selected' : '' }}>
                                                                {{ $rangeLabel }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="form-label small fw-semibold text-secondary mb-1">{{ __('Origem') }}</label>
                                                    <select name="source_filter" class="form-select" onchange="this.form.submit()">
                                                        <option value="">{{ __('Todas as origens') }}</option>
                                                        <option value="google" {{ ($sourceFilter ?? null) === 'google' ? 'selected' : '' }}>{{ __('Google Drive') }}</option>
                                                        <option value="onedrive" {{ ($sourceFilter ?? null) === 'onedrive' ? 'selected' : '' }}>{{ __('OneDrive') }}</option>
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="form-label small fw-semibold text-secondary mb-1">{{ __('Faixa de tamanho') }}</label>
                                                    <select name="size_bucket" class="form-select" onchange="this.form.submit()">
                                                        <option value="">{{ __('Todos os tamanhos') }}</option>
                                                        @foreach(($sizeBucketOptions ?? []) as $bucketValue => $bucketLabel)
                                                            <option value="{{ $bucketValue }}" {{ ($activeSizeBucket ?? null) === $bucketValue ? 'selected' : '' }}>
                                                                {{ $bucketLabel }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="form-label small fw-semibold text-secondary mb-1">{{ __('Classificação indicativa') }}</label>
                                                    <select name="age_rating" class="form-select" onchange="this.form.submit()">
                                                        <option value="">{{ __('Todas as classificações') }}</option>
                                                        @foreach(($ageRatingOptions ?? []) as $ratingOption)
                                                            @continue($ratingOption === '')
                                                            <option value="{{ $ratingOption }}" {{ ($activeAgeRating ?? null) === $ratingOption ? 'selected' : '' }}>
                                                                {{ $ratingOption }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="form-label small fw-semibold text-secondary mb-1">{{ __('Segurança') }}</label>
                                                    <div class="form-check pt-2">
                                                        <input class="form-check-input" type="checkbox" id="include_mature" name="include_mature" value="1" {{ !empty($includeMatureCategory) ? 'checked' : '' }} onchange="this.form.submit()">
                                                        <label class="form-check-label" for="include_mature">
                                                            {{ __('Categoria 18+ (desativada por padrão)') }}
                                                        </label>
                                                    </div>
                                                </div>
                                                <div>
                                                    <label class="form-label small fw-semibold text-secondary mb-1">{{ __('eShop') }}</label>
                                                    <select name="eshop" class="form-select" onchange="this.form.submit()">
                                                        <option value="">{{ __('Todas as condições') }}</option>
                                                        <option value="br" {{ ($activeEshop ?? null) === 'br' ? 'selected' : '' }}>{{ __('eShop BR') }}</option>
                                                        <option value="priced" {{ ($activeEshop ?? null) === 'priced' ? 'selected' : '' }}>{{ __('Com preço oficial') }}</option>
                                                        <option value="missing" {{ ($activeEshop ?? null) === 'missing' ? 'selected' : '' }}>{{ __('Sem eShop BR') }}</option>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </details>
                                <div class="library-status-filter mt-3">
                                    @if(request()->hasAny(['genre', 'genres', 'year', 'year_range', 'size_bucket', 'age_rating', 'eshop', 'source_filter', 'include_mature']))
                                        <a class="status-chip" href="{{ route('game.index', request()->except(['page', 'genre', 'genres', 'year', 'year_range', 'size_bucket', 'age_rating', 'eshop', 'source_filter', 'include_mature'])) }}">
                                            <i class="bi bi-x-circle"></i> {{ __('Limpar filtros') }}
                                        </a>
                                    @endif
                                </div>
                            </form>
                        </div>

                        @if(!empty($selectedGenres))
                        <div class="library-filter-panel p-3 mb-4">
                            <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap mb-2">
                                <div>
                                    <div class="small text-uppercase text-secondary fw-semibold">{{ __('Gêneros em destaque') }}</div>
                                    <div class="text-muted small">{{ __('Monte o filtro clicando nos gêneros vindos do catálogo-base de metadados.') }}</div>
                                </div>
                                @if(!empty($selectedGenres))
                                    <a class="status-chip" href="{{ route('game.index', request()->except(['page', 'genre', 'genres'])) }}">
                                        <i class="bi bi-x-circle"></i> {{ __('Limpar gêneros') }}
                                    </a>
                                @endif
                            </div>
                            @if(!empty($availableGenres) && count($availableGenres) > 0)
                                <div class="library-status-filter">
                                    @foreach(($availableGenres ?? collect())->take(24) as $genreItem)
                                        @php
                                            $genreName = trim((string) ($genreItem->genre ?? ''));
                                            if ($genreName === '') continue;
                                            $currentGenres = collect($selectedGenres ?? []);
                                            $nextGenres = $currentGenres->contains($genreName)
                                                ? $currentGenres->reject(fn ($genre) => $genre === $genreName)->values()->all()
                                                : $currentGenres->push($genreName)->unique()->take(6)->values()->all();
                                            $genreParams = array_merge(request()->except(['page', 'genre', 'genres']), ['page' => 1]);
                                            if (!empty($nextGenres)) {
                                                $genreParams['genres'] = $nextGenres;
                                            }
                                        @endphp
                                        <a class="status-chip {{ in_array($genreName, ($selectedGenres ?? []), true) ? 'active' : '' }}"
                                           href="{{ route('game.index', $genreParams) }}">
                                            <i class="bi bi-tags"></i> {{ \Illuminate\Support\Str::limit($genreName, 26) }}
                                            <span class="badge text-bg-light">{{ (int) ($genreItem->games_count ?? 0) }}</span>
                                        </a>
                                    @endforeach
                                </div>
                            @else
                                <div class="text-muted small">
                                    {{ __('Nenhum gênero foi encontrado no metadata para os filtros atuais. Tente mudar o console ou limpar alguns filtros.') }}
                                </div>
                            @endif
                        </div>
                        @endif

                        @if(!empty($selectedGenres) || !empty($activeYear) || !empty($activeYearRange) || !empty($activeSizeBucket) || !empty($activeAgeRating) || !empty($activeEshop) || !empty($includeMatureCategory) || !empty($shareStatus) || !empty($sourceFilter))
                            <div class="library-active-filters">
                                @foreach(($selectedGenres ?? []) as $selectedGenre)
                                    <a class="status-chip active"
                                       href="{{ route('game.index', request()->except(['genre', 'genres', 'page'])) }}">
                                        <i class="bi bi-tags"></i> {{ $selectedGenre }}
                                    </a>
                                @endforeach
                                @if(!empty($sourceFilter))
                                    <a class="status-chip active"
                                       href="{{ route('game.index', request()->except(['source_filter', 'page'])) }}">
                                        <i class="bi bi-funnel"></i>
                                        {{ match($sourceFilter) {
                                            'google' => __('Google Drive'),
                                            'onedrive' => __('OneDrive'),
                                            default => (string) $sourceFilter,
                                        } }}
                                    </a>
                                @endif
                                @if(!empty($activeYear))
                                    <a class="status-chip active"
                                       href="{{ route('game.index', request()->except(['year', 'page'])) }}">
                                        <i class="bi bi-calendar-event"></i> {{ $activeYear }}
                                    </a>
                                @endif
                                @if(!empty($activeYearRange) && ($yearRangeOptions[$activeYearRange] ?? null))
                                    <a class="status-chip active"
                                       href="{{ route('game.index', request()->except(['year_range', 'page'])) }}">
                                        <i class="bi bi-calendar-range"></i> {{ $yearRangeOptions[$activeYearRange] }}
                                    </a>
                                @endif
                                @if(!empty($activeSizeBucket) && ($sizeBucketOptions[$activeSizeBucket] ?? null))
                                    <a class="status-chip active"
                                       href="{{ route('game.index', request()->except(['size_bucket', 'page'])) }}">
                                        <i class="bi bi-device-hdd"></i> {{ $sizeBucketOptions[$activeSizeBucket] }}
                                    </a>
                                @endif
                                @if(!empty($activeAgeRating))
                                    <a class="status-chip active"
                                       href="{{ route('game.index', request()->except(['age_rating', 'page'])) }}">
                                        <i class="bi bi-shield-check"></i> {{ __('Classificação') }}: {{ $activeAgeRating }}
                                    </a>
                                @endif
                                @if(!empty($activeEshop))
                                    <a class="status-chip active"
                                       href="{{ route('game.index', request()->except(['eshop', 'page'])) }}">
                                        <i class="bi bi-shop"></i>
                                        {{ match($activeEshop) {
                                            'br' => 'eShop BR',
                                            'priced' => __('Com preço oficial'),
                                            'missing' => __('Sem eShop BR'),
                                            default => (string) $activeEshop,
                                        } }}
                                    </a>
                                @endif
                                @if(!empty($includeMatureCategory))
                                    <a class="status-chip active"
                                       href="{{ route('game.index', request()->except(['include_mature', 'page'])) }}">
                                        <i class="bi bi-shield-exclamation"></i> {{ __('Categoria 18+') }}
                                    </a>
                                @endif
                            </div>
                        @endif

                        {{-- Grid de Cartões --}}
                        <div class="row g-3" id="gamesGrid">
                            @forelse ($games as $game)
                                @php
                                    $updates = $game->updates ?? collect();
                                    $dlcs    = $game->dlcs ?? collect();
                                    $countUpdates = $updates->count();
                                    $countDlcs    = $dlcs->count();

                                    $latestLocal    = (int) ($updates->max('version_int') ?? 0);
                                    $latestUpstream = (int) ($game->latest_version_int ?? 0);
                                    $isLatest       = $latestUpstream === 0 || $latestLocal >= $latestUpstream;

                                    $statusTags = [];
                                    if($isLatest) $statusTags[] = 'is-latest'; else $statusTags[] = 'is-outdated';
                                    if($countDlcs > 0) $statusTags[] = 'is-complete'; else $statusTags[] = 'is-missing';

                                    $orderName   = \Str::lower($game->title ?? $game->filename);
                                    $orderUpdate = $latestLocal;
                                    $orderSize   = (int) $game->fileSize + (int) $updates->sum('size_bytes') + (int) $dlcs->sum('size_bytes');

                                    $human = function($bytes) {
                                        $bytes = (float) max(0, $bytes);
                                        if ($bytes <= 0) return '0 B';
                                        $units = ['B','KB','MB','GB','TB'];
                                        $i = 0;
                                        while ($bytes >= 1024 && $i < count($units) - 1) {
                                            $bytes /= 1024;
                                            $i++;
                                        }
                                        return number_format($bytes, $i ? 1 : 0) . ' ' . $units[$i];
                                    };

                                    $consoleName = trim((string)($game->console ?? 'Switch')) ?: 'Switch';
                                    $consoleLabel = $consoleLabels[$consoleName] ?? $consoleName;
                                    $gameMeta = $game->gameData;
                                    $retroMeta = $game->retroMetadata;
                                    $detailMeta = nps_resolve_detail_metadata(
                                        $gameMeta,
                                        $retroMeta,
                                        $game->title,
                                        $game->titleid,
                                        $game->eshop_nsuid,
                                        $game->eshop_region,
                                        $consoleName
                                    );
                                    $assets = nps_resolve_game_assets(
                                        titleId: $game->titleid,
                                        console: $game->console,
                                        image: $game->image,
                                        banner: $game->banner
                                    );
                                    $storefront = app(\App\Services\GameStorefrontService::class)->forGame($game);
                                    $eshop = $storefront['eshop'] ?? null;
                                    $offer = $storefront['offer'] ?? null;
                                    $purchaseLinks = collect($storefront['links'] ?? [])
                                        ->reject(fn ($link) => strtolower((string) ($link['provider'] ?? '')) === 'rakuten')
                                        ->sortBy(fn ($link) => match (strtolower((string) ($link['provider'] ?? ''))) {
                                            'mercadolivre' => 0,
                                            'amazon' => 1,
                                            'eshop' => 9,
                                            default => 5,
                                        })
                                        ->take(2)
                                        ->values();
                                    $img = (string) ($assets['image'] ?? asset('assets/nogameimage.jpg'));
                                    $banner = $assets['banner'];
                                    $baseVerInt = (int) ($game->version ?? 0);
                                    $baseVerStr = 'v'.$baseVerInt;
                                    $latestBadgeText = $latestUpstream ? 'v'.($latestUpstream/65536) : '?';
                                    $gameCheats = $cheatsByTitleId[$game->titleid] ?? collect();
                                    $providerKey = strtolower(trim((string)($game->storage_provider ?? 'google')));
                                    $providerLabelMap = [
                                        'google' => 'Google',
                                        'onedrive' => 'OneDrive',
                                        'b2' => 'Premium',
                                    ];
                                    $providerLabel = $providerLabelMap[$providerKey] ?? ucfirst($providerKey ?: 'Google');
                                    $mirrorMeta = $mirrorMetaByTitleId[$game->titleid] ?? ['mirrors_count' => 0, 'providers' => []];
                                    $mirrorProviders = collect($mirrorMeta['providers'] ?? [])
                                        ->map(fn($p) => $providerLabelMap[$p] ?? ucfirst($p))
                                        ->values()
                                        ->all();
                                    $genreChips = collect(preg_split('/\\s*[,\\/|]\\s*/', (string) (data_get($detailMeta, 'genre') ?? '')))
                                        ->map(fn ($genre) => trim((string) $genre))
                                        ->filter()
                                        ->unique()
                                        ->take(3)
                                        ->values();
                                    $openBrokenCount = (int)($game->open_broken_reports_count ?? 0);
                                    $confirmedBrokenCount = (int)($game->confirmed_broken_reports_count ?? 0);
                                    $consoleArt = nps_console_media_asset($consoleName);
                                    $modalTitle = $detailMeta['title'] ?: $game->title;
                                    $modalDescription = $detailMeta['description'];
                                    $modalScreenshots = $detailMeta['screenshots'] ?? [];
                                    $cardSynopsis = $detailMeta['description']
                                        ?? $detailMeta['storyline']
                                        ?? null;
                                    $modalFacts = collect([
                                        ['label' => __('Console'), 'value' => $consoleLabel],
                                        ['label' => __('Fonte'), 'value' => $detailMeta['source_label'] ?? $providerLabel],
                                        ['label' => __('Publicadora'), 'value' => data_get($detailMeta, 'publisher')],
                                        ['label' => __('Desenvolvedora'), 'value' => data_get($detailMeta, 'developer')],
                                        ['label' => __('Genero'), 'value' => data_get($detailMeta, 'genre')],
                                        ['label' => __('Lancamento'), 'value' => data_get($detailMeta, 'release_year')],
                                        ['label' => __('Idiomas'), 'value' => data_get($detailMeta, 'languages')],
                                        ['label' => __('Tamanho'), 'value' => $detailMeta['size'] ?? $human($orderSize)],
                                    ])->filter(fn($entry) => filled($entry['value']))->take(8)->values();
                                    $ageRating = strtoupper(trim((string)($game->age_rating ?? data_get($gameMeta, 'age_rating') ?? '')));
                                @endphp

                                <div class="col-sm-6 col-md-4 col-lg-3 game-card-wrapper" data-detail-href="{{ route('game.show', $game->id) }}"
                                     data-console="{{ $consoleName }}"
                                     data-tags="{{ \Illuminate\Support\Str::lower(($game->title ?? '').' '.$game->filename.' '.$game->titleid) }}"                                     data-status="{{ implode(' ', $statusTags) }}"
                                     data-order-name="{{ $orderName }}"
                                     data-order-update="{{ $orderUpdate }}"
                                     data-order-size="{{ $orderSize }}">

                                    <div
                                        class="card h-100 shadow-sm border">
                                        <div class="position-relative">
                                            <img src="{{ $img }}" class="card-img-top" alt="{{ $game->title }}"
                                                 loading="lazy"
                                                 onerror="this.onerror=null;this.src='{{ asset('assets/nogameimage.jpg') }}';"
                                                 style="aspect-ratio:1/1;object-fit:cover;">

                                            <div class="position-absolute top-0 start-0 m-2 d-flex gap-1 flex-wrap"
                                                 style="max-width: 80%">
                                                <span class="badge bg-dark bg-opacity-75 backdrop-blur">{{ __('BASE') }}</span>
                                                @php($__sp = ($saveProgressByTitle ?? collect())->get(strtoupper(trim((string) $game->titleid))))
                                                @if($__sp !== null)
                                                    <span class="badge backdrop-blur" style="background:#16a34a;color:#fff;" title="{{ __('Progresso do seu save') }}"><i class="bi bi-trophy-fill me-1"></i>{{ (int) $__sp }}%</span>
                                                @endif
                                                <span class="badge bg-light text-dark border" title="{{ __('Provedor principal') }}">
                                                    {{ $providerLabel }}
                                                </span>
                                                @include('partials.age_rating_badge', ['rating' => $ageRating])
                                                @if($countUpdates > 0)
                                                    <span class="badge bg-primary bg-opacity-75"
                                                          title="{{ $countUpdates }} {{ __('Updates') }}">
                                                        <i class="bi bi-arrow-up-circle"></i> {{ $countUpdates }}
                                                    </span>
                                                @endif
                                                @if($countDlcs > 0)
                                                    <span class="badge bg-info text-dark bg-opacity-75"
                                                          title="{{ $countDlcs }} {{ __('DLCs') }}">
                                                        <i class="bi bi-archive"></i> {{ $countDlcs }}
                                                    </span>
                                                @endif
                                                @if(($mirrorMeta['mirrors_count'] ?? 0) > 0)
                                                    <span class="badge bg-secondary bg-opacity-75"
                                                          title="{{ __('Mirrors ativos testáveis') }}: {{ implode(', ', $mirrorProviders) }}">
                                                        <i class="bi bi-diagram-3"></i> {{ (int)$mirrorMeta['mirrors_count'] }}
                                                    </span>
                                                @endif
                                                @if($openBrokenCount > 0)
                                                    <span class="badge bg-danger shadow-sm"
                                                          title="{{ __('Suspeita de link quebrado') }}">
                                                        <i class="bi bi-exclamation-octagon me-1"></i>{{ $openBrokenCount }}
                                                    </span>
                                                @endif
                                            </div>

                                            @if(!$isLatest)
                                                <div class="position-absolute top-0 end-0 m-2">
                                                    <span class="badge bg-warning text-dark shadow-sm"
                                                          title="{{ __('Upstream mais recente disponível') }}">
                                                        <i class="bi bi-exclamation-circle"></i>
                                                    </span>
                                                </div>
                                            @endif
                                        </div>

                                        <div class="card-body d-flex flex-column p-3">
                                            <h6 class="card-title text-truncate fw-bold mb-1"
                                                title="{{ $game->title }}">
                                                {{ $game->title }}
                                            </h6>
                                            <div class="game-meta small text-muted mb-3 d-flex justify-content-between align-items-center">
                                                <code class="mb-0">{{ $game->titleid }}</code>
                                                <span class="fw-semibold">{{ $human($orderSize) }}</span>
                                            </div>
                                            <div class="game-card-kicker">
                                                @if(!empty($detailMeta['rating_value']))
                                                    <span class="chip">
                                                        <i class="bi bi-star-fill text-warning"></i>
                                                        {{ number_format((float) data_get($detailMeta, 'rating_value'), 0) }}
                                                    </span>
                                                @endif
                                                @if(!empty(data_get($detailMeta, 'release_year')))
                                                    <a class="chip"
                                                       href="{{ route('game.index', array_merge(request()->except(['page']), ['year' => data_get($detailMeta, 'release_year'), 'page' => 1])) }}">
                                                        {{ data_get($detailMeta, 'release_year') }}
                                                    </a>
                                                @endif
                                            @if(!empty($selectedGenres))
                                                @foreach($genreChips as $genreChip)
                                                    <a class="chip"
                                                       href="{{ route('game.index', array_merge(request()->except(['page', 'genre', 'genres']), ['genres' => [$genreChip], 'page' => 1])) }}">
                                                        {{ \Illuminate\Support\Str::limit($genreChip, 18) }}
                                                    </a>
                                                @endforeach
                                            @endif
                                                @if(!empty($offer['display_amount']))
                                                    <span class="chip">
                                                        <i class="bi bi-bag-check"></i>
                                                        {{ $offer['display_amount'] }}
                                                        @if(($offer['region'] ?? '') === 'BR')
                                                            <span class="text-success">{{ __('oficial BR') }}</span>
                                                        @endif
                                                        @if(!empty($offer['discount_percent']))
                                                            <span class="text-danger">-{{ $offer['discount_percent'] }}%</span>
                                                        @endif
                                                    </span>
                                                @endif
                                            </div>
                                            @if($cardSynopsis)
                                                <p class="game-card-synopsis">{{ \Illuminate\Support\Str::limit($cardSynopsis, 92) }}</p>
                                            @endif
                                            @if(!empty($detailMeta['publisher']))
                                                <div class="game-card-caption">
                                                    <strong>{{ __('Publicadora:') }}</strong> {{ \Illuminate\Support\Str::limit(data_get($detailMeta, 'publisher'), 36) }}
                                                </div>
                                            @endif
                                            <div class="d-flex align-items-center gap-2 flex-wrap mb-3">
                                                <span class="badge bg-light text-dark border">
                                                    @include('partials.console_icon', [
                                                        'console' => $consoleName,
                                                        'label' => $consoleLabel,
                                                        'showText' => true,
                                                    ])
                                                </span>
                                                <span class="badge {{ $isLatest ? 'bg-success text-white' : 'bg-warning text-dark' }}">
                                                    {{ $isLatest ? __('Atualizado') : __('Atualização disponível') }}
                                                </span>
                                                @if(($eshop['region'] ?? '') === 'BR')
                                                    <span class="badge bg-success-subtle text-success-emphasis border">
                                                        {{ __('eShop BR') }}
                                                    </span>
                                                @elseif(!empty($eshop['region']))
                                                    <span class="badge bg-light text-dark border">
                                                        {{ __('eShop') }} {{ $eshop['region'] }}
                                                    </span>
                                                @endif
                                                @if($confirmedBrokenCount > 0)
                                                    <span class="badge bg-danger text-white">
                                                        {{ __('Quebra confirmada') }}
                                                    </span>
                                                @endif
                                            </div>

                                            {{-- Ações Rápidas --}}
                                            <div class="mt-auto d-grid gap-2">
                                                <a class="btn btn-sm btn-outline-primary fw-semibold"
                                                   href="{{ route('game.show', $game->id) }}">
                                                    <i class="bi bi-joystick me-1"></i> {{ __('Abrir Detalhes') }}
                                                </a>
                                                <button type="button" class="btn btn-sm btn-outline-danger js-del-game"
                                                        data-id="{{ $game->id }}"
                                                        data-title="{{ $game->title }}">
                                                    <i class="bi bi-trash me-1"></i> {{ __('Remover') }}
                                                </button>
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-warning js-report-broken"
                                                        data-id="{{ $game->id }}"
                                                        data-title="{{ $game->title }}"
                                                        data-url="{{ url('/api/games/'.$game->id.'/report-broken') }}">
                                                    <i class="bi bi-flag me-1"></i> {{ __('Reportar quebrado') }}
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <div class="col-12 text-center py-5 text-muted">
                                    <i class="bi bi-joystick display-1 opacity-25"></i>
                                    <p class="mt-3">{{ __('Nenhum jogo importado foi encontrado ainda.') }}</p>
                                </div>
                            @endforelse
                        </div>
                        
                        {{-- Paginação --}}
                        <div class="d-flex justify-content-center mt-5">
                            {{ $games->appends(request()->all())->links() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade nps-detail-modal" id="emptyLibraryInfoModal" tabindex="-1" aria-labelledby="emptyLibraryInfoModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen-sm-down modal-xl modal-dialog-centered modal-dialog-scrollable detail-modal-dialog">
            <div class="modal-content border-0">
                <div class="detail-modal-shell">
                    <div class="modal-header">
                        <h5 class="modal-title" id="emptyLibraryInfoModalLabel">{{ __('Seu catálogo de jogos ainda está vazio') }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Fechar') }}"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">
                            {{ __('A tela Jogos concentra a importação dos seus próprios arquivos e funciona como fonte principal de metadados do seu acervo.') }}
                        </p>
                        <ul class="mb-3 ps-3">
                            <li>{{ __('Conecte Google Drive ou OneDrive em Configurações e volte aqui para importar seus próprios jogos.') }}</li>
                            <li>{{ __('Depois da importação, este catálogo passa a ser sua ground truth de metadados para base, updates e DLCs.') }}</li>
                        </ul>
                        <div class="alert alert-warning py-2">
                            <strong>{{ __('Aviso:') }}</strong>
                            {{ __('Esta área não é fluxo de compra nem de adição comunitária. Ela organiza somente o acervo que você próprio disponibilizar para a plataforma.') }}
                        </div>

                        <h6 class="fw-bold mb-2">{{ __('Apoio à plataforma') }}</h6>
                        <p class="mb-3">
                            {{ __('As contribuições ajudam a manter a NPShop ativa. Alguns estados de conta são calculados automaticamente pelo histórico de apoio, mas esta tela não representa compra de download ou suporte.') }}
                        </p>

                        <div class="alert alert-warning mb-0">
                            <strong>{{ __('Importante:') }}</strong>
                            {{ __('A Biblioteca passa a ser referência de metadados. A importação operacional de jogos fica centralizada nesta tela.') }}
                        </div>
                    </div>
                    <div class="modal-footer d-flex gap-2 justify-content-between">
                        <div class="d-flex gap-2 flex-wrap">
                            <a href="{{ route('settings.index') }}" class="btn btn-primary">
                                <i class="bi bi-gear me-1"></i>{{ __('Abrir Configurações') }}
                            </a>
                            <a href="{{ route('shares.community') }}" class="btn btn-outline-primary">
                                <i class="bi bi-book me-1"></i>{{ __('Ver catálogo público') }}
                            </a>
                        </div>
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Fechar') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const showEmptyLibraryGuide = @json($showEmptyLibraryGuide);
            const emptyLibraryInfoModalEl = document.getElementById('emptyLibraryInfoModal');

            [emptyLibraryInfoModalEl].forEach((modalEl) => {
                if (!modalEl || modalEl.dataset.portalReady === '1') {
                    return;
                }
                document.body.appendChild(modalEl);
                modalEl.dataset.portalReady = '1';
            });

            if (showEmptyLibraryGuide && emptyLibraryInfoModalEl && typeof bootstrap !== 'undefined') {
                const emptyLibraryModal = bootstrap.Modal.getOrCreateInstance(emptyLibraryInfoModalEl);
                emptyLibraryModal.show();
            }

            // Delete confirmation
            const grid = document.getElementById('gamesGrid');
            if (grid) {
                grid.addEventListener('click', function (e) {
                    const btn = e.target.closest('.js-del-game');
                    if (btn) {
                        const id = btn.getAttribute('data-id');
                        const title = btn.getAttribute('data-title') || 'este jogo';
                        const form = document.getElementById('del-form-' + id);
                        if (!form) {
                            const newForm = document.createElement('form');
                            newForm.action = '{{ route("game.destroy", ":id") }}'.replace(':id', id);
                            newForm.method = 'POST';
                            newForm.innerHTML = '@csrf @method("DELETE")';
                            document.body.appendChild(newForm);
                            confirmDelete(title, newForm);
                        } else {
                            confirmDelete(title, form);
                        }
                        return;
                    }

                    const reportBtn = e.target.closest('.js-report-broken');
                    if (reportBtn) {
                        const reportUrl = reportBtn.getAttribute('data-url');
                        const title = reportBtn.getAttribute('data-title') || 'este jogo';
                        if (!reportUrl) return;

                        reportBtn.disabled = true;
                        fetch(reportUrl, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=\"csrf-token\"]')?.getAttribute('content') || ''
                            }
                        })
                            .then(async (res) => {
                                const data = await res.json().catch(() => ({}));
                                if (!res.ok || !data.ok) throw new Error('report_failed');
                                if (typeof Swal !== 'undefined') {
                                    Swal.fire({
                                        icon: 'success',
                                        title: '{{ __('Relatório enviado') }}',
                                        text: `{{ __('Obrigado. Vamos validar o link de') }} ${title}.`,
                                        timer: 1800,
                                        showConfirmButton: false
                                    });
                                }
                            })
                            .catch(() => {
                                if (typeof Swal !== 'undefined') {
                                    Swal.fire({
                                        icon: 'error',
                                        title: '{{ __('Falha ao reportar') }}',
                                        text: '{{ __('Tente novamente em alguns segundos.') }}'
                                    });
                                }
                            })
                            .finally(() => {
                                reportBtn.disabled = false;
                            });
                        return;
                    }

                });
            }

            const cheatDropdowns = document.querySelectorAll('[data-cheat-dropdown]');
            cheatDropdowns.forEach((select) => {
                const previewId = select.dataset.previewId;
                const preview = document.getElementById(previewId);
                if (!preview) {
                    return;
                }
                const titleEl = document.getElementById(`${previewId}-title`);
                const metaEl = document.getElementById(`${previewId}-meta`);
                const buildEl = document.getElementById(`${previewId}-build`);
                const buildNotesEl = document.getElementById(`${previewId}-build-notes`);
                const descEl = document.getElementById(`${previewId}-description`);
                const snippetEl = document.getElementById(`${previewId}-snippet`);
                if (!titleEl || !metaEl || !descEl || !snippetEl) {
                    return;
                }
                select.addEventListener('change', () => {
                    const selected = select.selectedOptions[0];
                    if (!selected || !selected.value) {
                        preview.classList.add('d-none');
                        return;
                    }
                    const chips = [];
                    if (selected.dataset.titleid) {
                        chips.push(`TitleID ${selected.dataset.titleid}`);
                    }
                    if (selected.dataset.buildLabel) {
                        chips.push(selected.dataset.buildLabel);
                    }
                    if (selected.dataset.pid) {
                        chips.push(`PID ${selected.dataset.pid}`);
                    }
                    if (selected.dataset.visibility) {
                        chips.push(selected.dataset.visibility.toUpperCase());
                    }
                    const works = selected.dataset.works ?? '0';
                    const fails = selected.dataset.fails ?? '0';
                    chips.push(`${works}✓ / ${fails}✗`);
                    titleEl.textContent = selected.dataset.title || selected.text;
                    metaEl.textContent = chips.filter(Boolean).join(' · ');
                    if (buildEl) {
                        const buildLabel = selected.dataset.buildLabel;
                        if (buildLabel) {
                            buildEl.textContent = `Build: ${buildLabel}`;
                            buildEl.classList.remove('d-none');
                        } else {
                            buildEl.textContent = '';
                            buildEl.classList.add('d-none');
                        }
                    }
                    if (buildNotesEl) {
                        const notes = selected.dataset.buildNotes;
                        if (notes) {
                            buildNotesEl.textContent = `Notas: ${notes}`;
                            buildNotesEl.classList.remove('d-none');
                        } else {
                            buildNotesEl.textContent = '';
                            buildNotesEl.classList.add('d-none');
                        }
                    }
                    descEl.textContent = selected.dataset.description || 'Sem descrição';
                    snippetEl.textContent = selected.dataset.snippet || '';
                    preview.classList.remove('d-none');
                });
            });

            document.querySelectorAll('[data-console-carousel]').forEach((root) => {
                const track = root.querySelector('[data-carousel-track]');
                if (!track) return;
                root.querySelectorAll('[data-carousel-dir]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const dir = Number(btn.getAttribute('data-carousel-dir') || '1');
                        const offset = Math.max(220, Math.floor(track.clientWidth * 0.65));
                        track.scrollBy({ left: dir * offset, behavior: 'smooth' });
                    });
                });
            });

            function confirmDelete(title, form) {
                if (typeof Swal === 'undefined') {
                    if (confirm(`{{ __('Tem certeza que deseja remover') }} ${title}?`)) form.submit();
                    return;
                }
                Swal.fire({
                    title: '{{ __('Remover jogo?') }}',
                    text: `{{ __('Você irá remover') }} ${title} {{ __('do seu catálogo de jogos.') }}`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    confirmButtonText: '{{ __('Sim, remover') }}',
                    cancelButtonText: '{{ __('Cancelar') }}'
                }).then((r) => {
                    if (r.isConfirmed) form.submit();
                });
            }
        });
    </script>
@endsection

@if(!empty($googleConnected))
    @include('partials.google_picker_script')
@endif

@include('partials.sysmodule_queue_script', [
    'sysmoduleQueueDevices' => $sysmoduleQueueDevices,
])

@once
<style>
.catalog-sortbar { display: flex; align-items: center; justify-content: space-between; gap: .6rem; flex-wrap: wrap; }
.catalog-view-toggle { display: inline-flex; gap: .25rem; background: #f1f5f9; border-radius: 12px; padding: .2rem; }
.catalog-view-toggle .cv-btn { border: none; background: transparent; width: 38px; height: 34px; border-radius: 9px; color: #64748b; cursor: pointer; display: grid; place-items: center; font-size: 1rem; transition: background .15s ease, color .15s ease; }
.catalog-view-toggle .cv-btn.active { background: #fff; color: #e60012; box-shadow: 0 2px 6px rgba(15, 23, 42, .12); }
#gamesGrid.view-list { display: flex; flex-direction: column; gap: .6rem; }
#gamesGrid.view-list .game-card-wrapper { width: 100%; max-width: 100%; flex: 0 0 100%; }
#gamesGrid.view-list .game-card-wrapper .card { flex-direction: row; align-items: stretch; }
#gamesGrid.view-list .game-card-wrapper .card > .position-relative { width: 120px; min-width: 120px; flex: 0 0 120px; }
#gamesGrid.view-list .game-card-wrapper .card-body { flex: 1 1 auto; }
@media (max-width: 575px) {
    #gamesGrid.view-list .game-card-wrapper .card > .position-relative { width: 84px; min-width: 84px; flex: 0 0 84px; }
}
:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .catalog-view-toggle { background: rgba(255, 255, 255, .08); }
:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .catalog-view-toggle .cv-btn { color: #aeb9c8; }
:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .catalog-view-toggle .cv-btn.active { background: #11151c; color: #ff6b6b; }
</style>
<script>
(function () {
    var grid = document.getElementById('gamesGrid');
    var toggle = document.querySelector('[data-view-toggle="games"]');
    if (!grid || !toggle) return;
    var KEY = 'nps_games_view';
    function apply(v) {
        grid.classList.toggle('view-list', v === 'list');
        toggle.querySelectorAll('.cv-btn').forEach(function (b) { b.classList.toggle('active', b.getAttribute('data-view') === v); });
    }
    apply(localStorage.getItem(KEY) === 'list' ? 'list' : 'grid');
    toggle.querySelectorAll('.cv-btn').forEach(function (b) {
        b.addEventListener('click', function () { var v = b.getAttribute('data-view'); localStorage.setItem(KEY, v); apply(v); });
    });
})();
</script>
@endonce
