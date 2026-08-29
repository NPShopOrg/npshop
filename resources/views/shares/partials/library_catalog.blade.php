@php
    $pageRoute = $pageRoute ?? 'shares.community';
    $detailRoute = $detailRoute ?? 'shares.community.show';
    $pageTitle = $pageTitle ?? __('Catálogo');
    $pageSubtitle = $pageSubtitle ?? __('Consulte metadados dos jogos e use a tela Jogos para importar apenas o que for seu.');
    $pageIcon = $pageIcon ?? 'fas fa-globe-americas';
    $heroBadgeIcon = $heroBadgeIcon ?? 'bi bi-collection-fill';
    $accentButtonClass = $accentButtonClass ?? 'btn-primary';
    $accentLockClass = $accentLockClass ?? 'btn-secondary';
    $counterLabel = $counterLabel ?? __('jogos');
    $isPremiumDonor = (bool) ($isPremiumDonor ?? false);
    $canUseSysmoduleQueue = (bool) ($canUseSysmoduleQueue ?? false);
    $enableLiveQueuePanel = (bool) ($enableLiveQueuePanel ?? false);
    $sysmoduleQueueDevices = $sysmoduleQueueDevices ?? collect();
    $queuePanelDevices = collect($sysmoduleQueueDevices ?? [])->map(function ($item) {
        if (is_array($item)) {
            return [
                'device_id' => strtoupper(trim((string) ($item['device_id'] ?? ''))),
                'label' => trim((string) ($item['label'] ?? $item['name'] ?? $item['console_name'] ?? $item['device_id'] ?? '')),
            ];
        }

        return [
            'device_id' => strtoupper(trim((string) ($item->device_id ?? ''))),
            'label' => trim((string) ($item->label ?? $item->name ?? $item->console_name ?? $item->device_id ?? '')),
        ];
    })
        ->filter(fn ($item) => $item['device_id'] !== '')
        ->values();
    $premiumSupportSnapshot = $premiumSupportSnapshot ?? [
        'minimum' => 49.90,
        'support_total' => 0,
        'remaining' => 49.90,
        'valid_until' => null,
        'is_active' => false,
    ];
    $activeTab = in_array(($activeTab ?? 'all'), ['all', 'genre'], true) ? $activeTab : 'all';
    $availableGenres = collect($availableGenres ?? []);
@endphp

@include('partials.library_theme')
<style>
    /* Hero: bloco vermelho arredondado (sem serrilhado — visual mais clean) */
    .library-hero.clean-hero {
        background: var(--nps-red, #e60012);
        color: #fff;
        border: none;
        box-shadow: 0 10px 30px rgba(230, 0, 18, .18);
        border-radius: 24px !important;
        padding-bottom: 1.5rem !important;
    }

    .library-hero.clean-hero h1 {
        color: #fff;
    }

    .library-hero.clean-hero .nps-page-subtitle {
        color: rgba(255, 255, 255, .9);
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

    .library-hero.clean-hero .hero-pill {
        background: rgba(255, 255, 255, .18);
        color: #fff;
        border: 1px solid rgba(255, 255, 255, .28);
        backdrop-filter: none;
        font-weight: 800;
    }

    .library-hero-search {
        margin-top: 1rem;
        width: 100%;
    }

    .library-hero-search .input-group {
        display: flex;
        align-items: stretch;
        width: 100%;
        border-radius: 999px;
        overflow: hidden;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.12);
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

    .library-queue-panel {
        border: 1px solid #dbe4f1;
        border-radius: 18px;
        padding: 1rem;
        margin-bottom: 1rem;
        background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
    }

    .library-queue-panel + .library-queue-panel {
        margin-top: .8rem;
    }

    .library-queue-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .7rem;
        margin-bottom: .7rem;
    }

    .library-queue-head strong {
        color: #0f172a;
    }

    .library-queue-device-label {
        color: #475569;
        font-size: .82rem;
        margin-left: .3rem;
    }

    .device-install-queue-list {
        display: grid;
        gap: .42rem;
    }

    .device-install-queue-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .65rem;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 11px;
        padding: .45rem .55rem;
    }

    .device-install-queue-main {
        min-width: 0;
        display: grid;
        gap: .1rem;
    }

    .device-install-title-row {
        display: flex;
        align-items: center;
        gap: .45rem;
        min-width: 0;
    }

    .device-install-game-icon {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        object-fit: cover;
        border: 1px solid #dbe2ea;
        background: #e2e8f0;
        flex-shrink: 0;
    }

    .device-install-game-title {
        font-size: .92rem;
        font-weight: 700;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .device-install-progress {
        margin-top: .35rem;
        height: 8px;
        border-radius: 999px;
        background: #e8eef8;
        overflow: hidden;
    }

    .device-install-progress-fill {
        height: 100%;
        border-radius: inherit;
        background: linear-gradient(90deg, #2563eb 0%, #0ea5e9 100%);
        transition: width .22s ease;
    }

    .device-install-progress-meta,
    .device-install-queue-main small {
        color: #64748b;
        font-size: .74rem;
        line-height: 1.2;
    }

    .device-install-queue-meta {
        text-align: right;
        min-width: 88px;
    }

    .device-install-status {
        display: inline-flex;
        align-items: center;
        border-radius: 999px;
        padding: .18rem .5rem;
        font-size: .72rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .04em;
        border: 1px solid #cbd5e1;
        color: #334155;
        background: #fff;
    }

    .device-install-status.running {
        background: #eff6ff;
        border-color: #bfdbfe;
        color: #1d4ed8;
    }

    .device-install-status.downloaded,
    .device-install-status.installed {
        background: #ecfdf5;
        border-color: #bbf7d0;
        color: #15803d;
    }

    .device-install-status.failed {
        background: #fef2f2;
        border-color: #fecaca;
        color: #b91c1c;
    }

    .device-install-status.canceled {
        background: #f8fafc;
        border-color: #cbd5e1;
        color: #475569;
    }

    .device-install-status.queued {
        background: #fff7ed;
        border-color: #fed7aa;
        color: #b45309;
    }

    .game-card-wrapper .card {
        border-radius: 20px;
        overflow: hidden;
        border: 1px solid #e7ecf3 !important;
        transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
        background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
        box-shadow: 0 14px 34px rgba(15, 23, 42, 0.05);
    }

    .game-card-wrapper .card:hover {
        transform: translateY(-3px);
        box-shadow: 0 18px 42px rgba(15, 23, 42, .10) !important;
        border-color: #dbe4f1 !important;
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
        background: #f3f7fb;
        border: 1px solid #dce7f2;
        color: #334155;
        font-size: .75rem;
        font-weight: 700;
        line-height: 1;
        text-decoration: none;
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

    .game-card-wrapper img {
        transition: opacity .2s;
    }

    .game-card-wrapper:hover img {
        opacity: .95;
    }

    .community-modal .modal-dialog {
        max-width: min(1180px, calc(100vw - 1.5rem));
        margin: 1rem auto;
        min-height: auto !important;
    }

    .community-modal.nps-detail-modal .detail-modal-dialog.modal-dialog-scrollable {
        height: auto !important;
        max-height: calc(100dvh - 2rem);
    }

    .community-modal.nps-detail-modal .detail-modal-dialog > .modal-content {
        min-height: min(82dvh, 860px);
        max-height: calc(100dvh - 2rem);
    }

    .community-modal .modal-content {
        height: auto;
        min-height: 100%;
        max-height: none;
    }

    .community-modal .modal-body {
        overflow: visible !important;
    }

    .community-modal .detail-modal-shell {
        height: auto;
        min-height: 100%;
        max-height: none;
        position: relative;
        border-radius: 28px;
        overflow: visible;
        -webkit-overflow-scrolling: touch;
        background: radial-gradient(circle at top left, rgba(230, 0, 18, .08), transparent 38%),
        linear-gradient(180deg, #ffffff 0%, #f7fafc 100%);
    }

    .community-modal .detail-modal-top {
        display: grid;
        grid-template-columns: minmax(340px, 46%) 1fr;
        min-height: 320px;
        flex: 0 0 auto;
        border-bottom: 1px solid #e9eef5;
        background: transparent;
    }

    .community-modal .detail-modal-banner {
        background: #0f172a;
        min-height: 320px;
        overflow: hidden;
    }

    .community-modal .detail-modal-banner-media {
        width: 100%;
        height: 100%;
        object-fit: cover;
        opacity: .9;
    }

    .community-modal .detail-modal-summary {
        background: linear-gradient(135deg, rgba(15, 23, 42, .98) 0%, rgba(30, 41, 59, .96) 40%, rgba(230, 0, 18, .9) 100%);
        color: #fff;
    }

    .community-modal .detail-modal-summary-grid {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(160px, 220px);
        gap: 1rem;
        align-items: start;
    }

    .community-modal .detail-modal-console-card {
        border-radius: 24px;
        padding: 1rem;
        background: rgba(255, 255, 255, .09);
        border: 1px solid rgba(255, 255, 255, .16);
        text-align: center;
        backdrop-filter: blur(12px);
    }

    .community-modal .detail-modal-console-card small {
        display: block;
        color: rgba(255, 255, 255, .7);
        text-transform: uppercase;
        letter-spacing: .08em;
        margin-bottom: .45rem;
    }

    .community-modal .detail-modal-console-art {
        width: min(160px, 100%);
        height: 120px;
        object-fit: contain;
        filter: drop-shadow(0 20px 40px rgba(15, 23, 42, .35));
        margin: 0 auto .6rem;
    }

    .community-modal .detail-modal-chip-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .45rem;
        margin-bottom: .9rem;
    }

    .community-modal .detail-modal-chip-row .badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 999px;
        padding: .5rem .72rem;
        border: 1px solid rgba(255, 255, 255, .16);
        line-height: 1.1;
        vertical-align: middle;
    }

    .community-modal .detail-modal-chip-row .badge .d-inline-flex {
        align-items: center !important;
        gap: .35rem !important;
    }

    .community-modal .detail-modal-chip-row .badge .console-platform-icon,
    .community-modal .detail-modal-chip-row .badge .console-platform-icon--svg {
        width: 1rem !important;
        height: 1rem !important;
        min-width: 1rem !important;
        min-height: 1rem !important;
        object-fit: contain;
    }

    .community-modal .detail-modal-description {
        color: rgba(255, 255, 255, .88);
        max-width: 70ch;
        margin-bottom: 0;
    }

    .community-modal .detail-modal-fact-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: .75rem;
        margin-top: 1rem;
    }

    .community-modal .detail-modal-fact {
        border-radius: 18px;
        padding: .85rem .95rem;
        background: rgba(255, 255, 255, .1);
        border: 1px solid rgba(255, 255, 255, .14);
    }

    .community-modal .detail-modal-fact .label {
        display: block;
        font-size: .72rem;
        text-transform: uppercase;
        letter-spacing: .08em;
        color: rgba(255, 255, 255, .66);
        margin-bottom: .25rem;
    }

    .community-modal .detail-modal-fact .value {
        display: block;
        font-weight: 700;
        color: #fff;
        line-height: 1.25;
    }

    .community-modal .detail-modal-gallery {
        display: flex;
        gap: .75rem;
        overflow: auto;
        padding-bottom: .3rem;
    }

    .community-modal .detail-modal-gallery img {
        width: 240px;
        height: 136px;
        object-fit: cover;
        border-radius: 16px;
        border: 1px solid #dbe5f0;
    }

    .community-modal .detail-modal-content-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1rem;
    }

    .community-modal .detail-modal-content-column {
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        background: #fff;
        overflow: hidden;
    }

    .community-modal .detail-modal-content-heading {
        padding: .65rem .75rem;
        border-bottom: 1px solid #e2e8f0;
        background: #f8fafc;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: .5rem;
    }

    .community-modal .detail-modal-content-list {
        max-height: 340px;
        overflow: auto;
    }

    .community-modal .detail-modal-content-item {
        display: grid;
        grid-template-columns: auto 1fr;
        gap: .6rem;
        align-items: start;
        padding: .65rem .75rem;
        border-bottom: 1px solid #f1f5f9;
    }

    .community-modal .detail-modal-content-item:last-child {
        border-bottom: 0;
    }

    .community-modal .detail-modal-content-main strong {
        display: block;
        color: #0f172a;
        line-height: 1.3;
        margin-bottom: .15rem;
    }

    .community-modal .detail-modal-close {
        position: fixed;
        top: calc(.75rem + max(0px, env(safe-area-inset-top)));
        right: .75rem;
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

    .community-modal .detail-modal-close:hover {
        background: #b3000e;
        opacity: 1;
        color: #fff;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .detail-modal-shell {
        background: radial-gradient(circle at top left, rgba(47, 125, 225, .14), transparent 42%),
        linear-gradient(180deg, #111a28 0%, #162235 100%) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .detail-modal-top {
        border-bottom-color: var(--nps-theme-border) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .detail-modal-summary {
        background: linear-gradient(135deg, rgba(10, 19, 33, .96) 0%, rgba(20, 32, 52, .95) 48%, rgba(24, 74, 150, .92) 100%) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .detail-modal-description,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .detail-modal-fact .label {
        color: var(--nps-theme-text-soft) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .detail-modal-console-card,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .detail-modal-fact {
        background: rgba(15, 23, 38, .52) !important;
        border-color: var(--nps-theme-border) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .detail-modal-console-card small,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .text-muted,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .small.text-muted {
        color: var(--nps-theme-text-soft) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .detail-modal-content-column,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .detail-modal-content-heading,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .detail-modal-content-item {
        border-color: var(--nps-theme-border) !important;
        background: var(--nps-theme-surface-soft) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .detail-modal-content-main strong,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .modal-title,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .detail-modal-fact .value {
        color: var(--nps-theme-text) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .table,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .table th,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .table td {
        border-color: var(--nps-theme-border) !important;
        color: var(--nps-theme-text) !important;
        background: transparent !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .btn-light {
        background: var(--nps-theme-surface-soft) !important;
        border-color: var(--nps-theme-border) !important;
        color: var(--nps-theme-text) !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .badge.bg-light.text-dark {
        background: #2a3b53 !important;
        color: #ecf3ff !important;
        border-color: #3a506d !important;
    }

    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .badge.bg-info.text-dark,
    body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .community-modal .badge.bg-warning.text-dark {
        color: #0f172a !important;
    }

    .console-carousel {
        position: relative;
    }

    .console-mobile-select {
        display: none;
    }

    .console-mobile-dropdown .dropdown-toggle {
        min-height: 56px;
        border-radius: 12px;
        border: 1px solid #dbe4f1;
        background: #fff;
        font-weight: 600;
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
        border-radius: 999px;
        border: 1px solid var(--chip-border);
        background: var(--chip-bg);
        cursor: pointer;
        transition: transform .08s ease, box-shadow .08s ease;
        font-size: .96rem;
        font-weight: 600;
        color: #0d6efd;
        box-shadow: none;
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

    /* O partial console_icon usa img 5.4em (bom p/ cards grandes, mas gigante no chip);
       aqui, dentro do pill, reduz p/ caber ao lado do nome sem sobrepor. */
    .console-pill .console-pill-icon .console-platform-icon {
        width: 1.7em !important;
        height: 1.7em !important;
    }

    .library-active-filters {
        display: flex;
        flex-wrap: wrap;
        gap: .6rem;
        margin-bottom: 1rem;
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

    .pagination svg, nav[role="navigation"] svg {
        width: 20px !important;
        height: 20px !important;
    }

    .pagination .flex.justify-between.flex-1 {
        display: none;
    }

    @media (max-width: 768px) {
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

        .community-modal .modal-dialog {
            max-width: 100vw;
            margin: 0;
            min-height: 100dvh;
        }

        .community-modal .detail-modal-shell {
            max-height: none;
            border-radius: 0;
            padding-top: max(0px, env(safe-area-inset-top));
            padding-bottom: max(1rem, var(--nps-mobile-bottom-nav-space, calc(82px + env(safe-area-inset-bottom)))) !important;
        }

        .community-modal.nps-detail-modal .detail-modal-dialog > .modal-content {
            min-height: 100%;
            max-height: none;
        }

        .community-modal .detail-modal-top {
            grid-template-columns: 1fr;
            min-height: unset;
        }

        .community-modal .detail-modal-banner {
            min-height: 200px;
        }

        .community-modal .detail-modal-summary {
            padding: 0 !important;
        }

        .community-modal .detail-modal-summary .w-100 {
            padding: 1rem !important;
        }

        .community-modal .detail-modal-summary-grid {
            grid-template-columns: 1fr;
        }

        .community-modal .detail-modal-console-card {
            display: flex;
            align-items: center;
            gap: .85rem;
            text-align: left;
        }

        .community-modal .detail-modal-console-art {
            width: 88px;
            height: 72px;
            margin: 0;
        }

        .community-modal .detail-modal-fact-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .55rem;
        }

        .community-modal .detail-modal-fact {
            padding: .75rem .8rem;
        }

        .community-modal .detail-modal-content-grid {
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
        .library-active-filters .console-pill {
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

        .library-queue-head {
            flex-direction: column;
            align-items: flex-start;
        }
    }
</style>

<div class="row nps-library-page">
    <div class="col-12 mb-4">
        <div class="card border-0 shadow-sm library-shell">
            <div class="card-body">
                <div class="library-hero rounded-3 mb-4 clean-hero">
                    <div class="library-hero-top">
                        <div class="library-hero-copy">
                            <h1 class="h4 fw-bold mb-1"><i class="{{ $pageIcon }} me-2"></i> {{ $pageTitle }}</h1>
                            <p class="nps-page-subtitle">{{ $pageSubtitle }}</p>
                        </div>
                        <div class="library-hero-meta">
                            <span class="hero-pill"><i
                                        class="{{ $heroBadgeIcon }}"></i> {{ $shares->total() }} {{ $counterLabel }}</span>
                            <span class="hero-pill"><i
                                        class="bi bi-grid-3x3-gap"></i> {{ count($allConsoles ?? []) }} {{ __('consoles') }}</span>
                            <a href="{{ route('games.requests.index') }}"
                               class="btn btn-sm btn-outline-warning fw-semibold">
                                <i class="bi bi-chat-square-text me-1"></i> {{ __('Catálogo / Registro informativo') }}
                            </a>
                            {{-- [modelo torrent] O selo "Informativo" saiu: o catalogo
                                 nao e mais so referencia, os downloads voltaram e sao
                                 livres para todos. O selo de apoiador continua, mas
                                 como agradecimento -- nao como nivel de acesso. --}}
                            @if($isPremiumDonor)
                                <span class="badge rounded-pill bg-warning text-dark fw-semibold px-3 py-2" title="{{ __('Obrigado por apoiar a NPShop') }}">
                                    <i class="fas fa-heart me-1"></i> {{ __('Apoiador') }}
                                </span>
                            @endif
                        </div>
                    </div>
                    <form action="{{ route($pageRoute) }}" method="GET" class="library-hero-search">
                        @if(request('console'))
                            <input type="hidden" name="console" value="{{ request('console') }}">
                        @endif
                        @if(request('letter'))
                            <input type="hidden" name="letter" value="{{ request('letter') }}">
                        @endif
                        @if(!empty($activeTab))
                            <input type="hidden" name="tab" value="{{ $activeTab }}">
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
                        <div class="input-group">
                            <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
                            <input type="search" name="q" class="form-control border-start-0 ps-0"
                                   placeholder="{{ __('Nome ou TitleID...') }}"
                                   value="{{ request('q') }}">
                            <button class="btn btn-primary" type="submit">{{ __('Buscar') }}</button>
                        </div>
                    </form>
                </div>

                @if($isPremiumDonor)
                    <div class="alert alert-info border-0 shadow-sm d-flex align-items-center" role="alert">
                        <i class="fas fa-stars text-info-emphasis me-3 fa-2x"></i>
                        <div>
                            <h5 class="alert-heading fw-bold h6 mb-1">{{ __('Seu apoio anual') }}</h5>
                            <p class="mb-0 small">
                                {{ !empty($premiumSupportSnapshot['valid_until']) ? __('Sua conta está marcada como apoiadora até :date. Obrigado por ajudar a manter a NPShop ativa.', ['date' => \Illuminate\Support\Carbon::parse($premiumSupportSnapshot['valid_until'])->format('d/m/Y')]) : __('Sua conta está marcada como apoiadora. Obrigado por ajudar a manter a NPShop ativa.') }}
                            </p>
                        </div>
                    </div>
                @else
                    <div class="alert alert-info border-0 shadow-sm d-flex align-items-center" role="alert">
                        <i class="bi bi-magnet-fill text-info-emphasis me-3 fa-2x"></i>
                        <div>
                            <h5 class="alert-heading fw-bold h6 mb-1">{{ __('Biblioteca gratuita para todos') }}</h5>
                            <p class="mb-1 small">
                                {{ __('Os downloads agora são por torrent, livres para todos e sem limite de velocidade. Como os arquivos ficam com o swarm e não conosco, a qualidade e a velocidade variam.') }}
                            </p>
                            <p class="mb-0 small">
                                {{ __('Você também pode ajudar a montar a biblioteca:') }}
                                <a href="{{ route('community.torrents.create') }}" class="fw-bold text-decoration-underline">{{ __('enviar torrents') }}</a>.
                            </p>
                        </div>
                    </div>
                @endif


                <div class="d-flex gap-2 flex-wrap mb-3">
                    <a href="{{ route($pageRoute, array_merge(request()->except(['page', 'tab']), ['tab' => 'all'])) }}"
                       class="btn btn-sm {{ $activeTab === 'all' ? 'btn-primary' : 'btn-outline-secondary' }}">
                        <i class="bi bi-grid-3x3-gap me-1"></i> {{ __('Todos') }}
                    </a>
                    <a href="{{ route($pageRoute, array_merge(request()->except(['page', 'tab']), ['tab' => 'genre'])) }}"
                       class="btn btn-sm {{ $activeTab === 'genre' ? 'btn-primary' : 'btn-outline-secondary' }}">
                        <i class="bi bi-tags me-1"></i> {{ __('Por gênero') }}
                    </a>
                </div>

                @if($activeTab === 'genre')
                    <div class="letter-filter d-flex flex-nowrap gap-2 overflow-auto py-2 mb-4">
                        <a class="btn btn-sm {{ empty($activeGenre) ? 'btn-primary' : 'btn-outline-secondary' }}"
                           href="{{ route($pageRoute, array_merge(request()->except(['genre', 'page']), ['tab' => 'genre'])) }}">
                            {{ __('Todos os gêneros') }}
                        </a>
                        @foreach($availableGenres as $genreItem)
                            @php
                                $genreName = trim((string) ($genreItem->genre ?? ''));
                                if ($genreName === '') continue;
                            @endphp
                            <a class="btn btn-sm {{ $activeGenre === $genreName ? 'btn-primary' : 'btn-outline-secondary' }}"
                               href="{{ route($pageRoute, array_merge(request()->except(['genre', 'page']), ['tab' => 'genre', 'genre' => $genreName, 'page' => 1])) }}">
                                {{ \Illuminate\Support\Str::limit($genreName, 30) }}
                                <span class="ms-1 badge text-bg-light">{{ (int) ($genreItem->games_count ?? 0) }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif

                <div class="console-carousel mb-4" data-console-carousel>
                    <button type="button" class="console-carousel-btn prev" data-carousel-dir="-1"
                            aria-label="{{ __('Anterior') }}">
                        <i class="bi bi-chevron-left"></i>
                    </button>
                    <div class="console-carousel-track" data-carousel-track>
                        <a href="{{ route($pageRoute, request()->except(['console', 'page'])) }}"
                           class="console-pill {{ !$activeConsole ? 'active' : '' }}">
                            @include('partials.console_icon', [
                                'console' => 'Todos',
                                'label' => __('Todos'),
                                'showText' => true,
                                'class' => 'console-pill-icon',
                            ])
                        </a>
                        @foreach($allConsoles as $console)
                            <a href="{{ route($pageRoute, array_merge(request()->except('page'), ['console' => $console])) }}"
                               class="console-pill {{ $activeConsole == $console ? 'active' : '' }}">
                                @include('partials.console_icon', [
                                    'console' => $console,
                                    'label' => $console,
                                    'showText' => true,
                                    'preferSymbol' => true,
                                    'class' => 'console-pill-icon',
                                ])
                            </a>
                        @endforeach
                    </div>
                    <button type="button" class="console-carousel-btn next" data-carousel-dir="1"
                            aria-label="{{ __('Próximo') }}">
                        <i class="bi bi-chevron-right"></i>
                    </button>
                </div>

                <div class="console-mobile-select mb-4">
                    @php $mobileConsole = $activeConsole ?: 'Switch'; @endphp
                    <label class="form-label small fw-semibold text-secondary mb-1">{{ __('Console') }}</label>
                    <div class="dropdown console-mobile-dropdown">
                        <button class="btn btn-light w-100 dropdown-toggle d-flex align-items-center justify-content-between"
                                type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="d-inline-flex align-items-center gap-2">
                                @include('partials.console_icon', [
                                    'console' => $mobileConsole,
                                    'label' => $mobileConsole,
                                    'showText' => true,
                                ])
                            </span>
                        </button>
                        <ul class="dropdown-menu shadow-sm">
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2 {{ !$activeConsole ? 'active' : '' }}"
                                   href="{{ route($pageRoute, request()->except(['console', 'page'])) }}">
                                    @include('partials.console_icon', ['console' => 'Todos', 'label' => __('Todos'), 'showText' => true])
                                </a>
                            </li>
                            @foreach($allConsoles as $console)
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2 {{ $activeConsole == $console ? 'active' : '' }}"
                                       href="{{ route($pageRoute, array_merge(request()->except('page'), ['console' => $console])) }}">
                                        @include('partials.console_icon', [
                                            'console' => $console,
                                            'label' => $console,
                                            'showText' => true,
                                        ])
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>

                @if(!empty($letters))
                    <div class="letter-filter d-flex flex-nowrap gap-2 overflow-auto py-2 mb-4">
                        <a class="btn btn-sm {{ is_null($activeLetter) ? 'btn-primary' : 'btn-outline-secondary' }}"
                           href="{{ route($pageRoute, request()->except(['page', 'letter'])) }}">
                            {{ __('Todos') }}
                        </a>
                        @foreach($letters as $letter)
                            <a class="btn btn-sm {{ $activeLetter === $letter ? 'btn-primary' : 'btn-outline-secondary' }}"
                               href="{{ route($pageRoute, array_merge(request()->except(['page', 'letter']), ['letter' => $letter, 'page' => 1])) }}">
                                {{ $letter }}
                            </a>
                        @endforeach
                    </div>
                @endif

                @php
                    $catalogAdvancedCount = count($selectedGenres ?? [])
                        + (!empty($activeYear) ? 1 : 0)
                        + (!empty($activeYearRange) ? 1 : 0)
                        + (!empty($activeSizeBucket) ? 1 : 0)
                        + (!empty($activeAgeRating) ? 1 : 0)
                        + (!empty($activeEshop) ? 1 : 0);
                    $catalogFilterSummary = collect([
                        !empty($activeYearRange) && ($yearRangeOptions[$activeYearRange] ?? null) ? $yearRangeOptions[$activeYearRange] : null,
                        !empty($activeSizeBucket) && ($sizeBucketOptions[$activeSizeBucket] ?? null) ? $sizeBucketOptions[$activeSizeBucket] : null,
                        !empty($activeAgeRating) ? __('Classificação: :rating', ['rating' => $activeAgeRating]) : null,
                        !empty($activeEshop) ? match($activeEshop) {
                            'br' => __('eShop BR'),
                            'priced' => __('Com preço'),
                            'missing' => __('Sem BR'),
                            default => (string) $activeEshop,
                        } : null,
                        !empty($activeYear) ? (string) $activeYear : null,
                        !empty($selectedGenres) ? __(':count gênero(s)', ['count' => count($selectedGenres)]) : null,
                    ])->filter()->implode(' · ');
                @endphp
                <div class="catalog-sortbar">
                    <div class="dropdown">
                        <button class="btn btn-light border dropdown-toggle catalog-sort-btn" type="button"
                                data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="d-inline-flex align-items-center gap-2 min-w-0">
                                <i class="bi bi-arrow-down-up"></i>
                                <span class="sort-label">{{ __('Ordenar:') }}</span>
                                <span class="sort-value">{{ $sortOptions[$activeSort ?? 'featured'] ?? __('Ordenar') }}</span>
                            </span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            @foreach(($sortOptions ?? []) as $sortValue => $sortLabel)
                                <li>
                                    <a class="dropdown-item {{ ($activeSort ?? 'featured') === $sortValue ? 'active' : '' }}"
                                       href="{{ route($pageRoute, array_merge(request()->except(['page', 'sort']), ['sort' => $sortValue, 'page' => 1])) }}">
                                        {{ $sortLabel }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="catalog-view-toggle" data-view-toggle>
                        <button type="button" class="cv-btn" data-view="grid" aria-label="{{ __('Grade') }}"><i class="bi bi-grid-3x3-gap-fill"></i></button>
                        <button type="button" class="cv-btn" data-view="list" aria-label="{{ __('Lista') }}"><i class="bi bi-list-ul"></i></button>
                    </div>
                </div>
                <div class="library-filter-panel p-3 p-lg-4 mb-4">
                    <form method="GET" action="{{ route($pageRoute) }}">
                        @if(request('q'))
                            <input type="hidden" name="q" value="{{ request('q') }}">
                        @endif
                        @if($activeConsole)
                            <input type="hidden" name="console" value="{{ $activeConsole }}">
                        @endif
                        @if($activeLetter)
                            <input type="hidden" name="letter" value="{{ $activeLetter }}">
                        @endif
                        @if($activeTab)
                            <input type="hidden" name="tab" value="{{ $activeTab }}">
                        @endif
                        <details class="library-advanced-details" {{ $catalogAdvancedCount > 0 ? 'open' : '' }}>
                            <summary>
                                <span class="library-advanced-summary">
                                    <i class="bi bi-sliders"></i> {{ __('Filtros') }}
                                    @if($catalogAdvancedCount > 0)
                                        <span class="library-advanced-badge">{{ $catalogAdvancedCount }}</span>
                                    @endif
                                </span>
                                <span class="text-muted small">{{ $catalogAdvancedCount > 0 ? $catalogFilterSummary : __('toque para expandir') }}</span>
                            </summary>
                            <div class="library-advanced-body">
                                <div class="library-filter-stack">
                                    <div class="library-filter-grid">
                                        @if($activeTab === 'genre')
                                            <div>
                                                <label class="form-label small fw-semibold text-secondary mb-1">{{ __('Gênero') }}</label>
                                                <select name="genres[]" class="form-select" multiple size="6"
                                                        onchange="this.form.submit()">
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
                                            <label class="form-label small fw-semibold text-secondary mb-1">{{ __('Faixa de tamanho') }}</label>
                                            <select name="size_bucket" class="form-select"
                                                    onchange="this.form.submit()">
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
                            @if(request()->hasAny(['genre', 'genres', 'year', 'year_range', 'size_bucket', 'age_rating', 'eshop']))
                                <a class="status-chip"
                                   href="{{ route($pageRoute, request()->except(['page', 'genre', 'genres', 'year', 'year_range', 'size_bucket', 'age_rating', 'eshop'])) }}">
                                    <i class="bi bi-x-circle"></i> {{ __('Limpar filtros') }}
                                </a>
                            @endif
                        </div>
                    </form>
                </div>

                @if($activeTab === 'genre')
                    <div class="library-filter-panel p-3 mb-4">
                        <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap mb-2">
                            <div>
                                <div class="small text-uppercase text-secondary fw-semibold">{{ __('Gêneros em destaque') }}</div>
                                <div class="text-muted small">{{ __('Clique para compor o filtro por gênero com o metadata dos jogos.') }}</div>
                            </div>
                            @if(!empty($selectedGenres))
                                <a class="status-chip"
                                   href="{{ route($pageRoute, request()->except(['page', 'genre', 'genres'])) }}">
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
                                       href="{{ route($pageRoute, $genreParams) }}">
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

                @if(!empty($selectedGenres) || !empty($activeYear) || !empty($activeYearRange) || !empty($activeSizeBucket) || !empty($activeAgeRating) || !empty($activeEshop))
                    <div class="library-active-filters">
                        @foreach(($selectedGenres ?? []) as $selectedGenre)
                            <a class="console-pill active"
                               href="{{ route($pageRoute, request()->except(['genre', 'genres', 'page'])) }}">
                                <i class="bi bi-tags"></i> {{ $selectedGenre }}
                            </a>
                        @endforeach
                        @if(!empty($activeYear))
                            <a class="console-pill active"
                               href="{{ route($pageRoute, request()->except(['year', 'page'])) }}">
                                <i class="bi bi-calendar-event"></i> {{ $activeYear }}
                            </a>
                        @endif
                        @if(!empty($activeYearRange) && ($yearRangeOptions[$activeYearRange] ?? null))
                            <a class="console-pill active"
                               href="{{ route($pageRoute, request()->except(['year_range', 'page'])) }}">
                                <i class="bi bi-calendar-range"></i> {{ $yearRangeOptions[$activeYearRange] }}
                            </a>
                        @endif
                        @if(!empty($activeSizeBucket) && ($sizeBucketOptions[$activeSizeBucket] ?? null))
                            <a class="console-pill active"
                               href="{{ route($pageRoute, request()->except(['size_bucket', 'page'])) }}">
                                <i class="bi bi-device-hdd"></i> {{ $sizeBucketOptions[$activeSizeBucket] }}
                            </a>
                        @endif
                        @if(!empty($activeAgeRating))
                            <a class="console-pill active"
                               href="{{ route($pageRoute, request()->except(['age_rating', 'page'])) }}">
                                <i class="bi bi-shield-check"></i> {{ __('Classificação') }}: {{ $activeAgeRating }}
                            </a>
                        @endif
                        @if(!empty($activeEshop))
                            <a class="console-pill active"
                               href="{{ route($pageRoute, request()->except(['eshop', 'page'])) }}">
                                <i class="bi bi-shop"></i>
                                {{ match($activeEshop) {
                                    'br' => __('eShop BR'),
                                    'priced' => __('Com preço oficial'),
                                    'missing' => __('Sem eShop BR'),
                                    default => (string) $activeEshop,
                                } }}
                            </a>
                        @endif
                    </div>
                @endif

                @if($shares->count())
                    <div class="row g-3" id="catalogGrid">
                        @foreach($shares as $item)
                            @php
                                $game = $item->representative_game;
                                if (!$game) continue;

                                $titleId = trim((string) ($item->titleid ?: ($game->titleid ?? '')));
                                $title = $game->title ?? $game->filename;
                                $updatesCount = $game->updates->count();
                                $dlcsCount = $game->dlcs->count();
                                $totalSize = ($game->fileSize ?? 0) + $game->updates->sum('size_bytes') + $game->dlcs->sum('size_bytes');
                                $human = function ($bytes) {
                                    if (!$bytes || $bytes === 0) {
                                        return '0 B';
                                    }
                                    $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
                                    $i = 0;
                                    while ($bytes >= 1024 && $i < count($units) - 1) {
                                        $bytes /= 1024;
                                        $i++;
                                    }
                                    return number_format($bytes, 1) . ' ' . $units[$i];
                                };
                                $consoleName = trim((string) ($game->console ?? 'Switch')) ?: 'Switch';
                                $metadata = $item->metadata ?? [];
                                $repGame = $item->representative_game;
                                $detailMeta = nps_resolve_detail_metadata(
                                    $repGame?->gameData,
                                    $repGame?->retroMetadata,
                                    $title,
                                    (string) $titleId,
                                    (string) ($repGame->eshop_nsuid ?? ''),
                                    (string) ($repGame->eshop_region ?? ''),
                                    $consoleName
                                );
                                $assets = nps_resolve_game_assets(
                                    titleId: $game->titleid,
                                    console: $game->console,
                                    image: $game->image,
                                    banner: $game->banner
                                );
                                $storefront = app(\App\Services\GameStorefrontService::class)->forGame($repGame);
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
                                $hasGame = $item->userHasGame;
                                $mirrorsCount = $item->mirrors_count;
                                $downloadsCount = (int) ($item->download_grants_count ?? 0);
                                $title = $detailMeta['title'] ?: $title;
                                $ageRating = strtoupper(trim((string)($game->age_rating ?? data_get($metadata, 'age_rating') ?? data_get($game->gameData, 'age_rating') ?? '')));
                                $genreChips = collect(preg_split('/\\s*[,\\/|]\\s*/', (string) (data_get($detailMeta, 'genre') ?? '')))
                                    ->map(fn ($genre) => trim((string) $genre))
                                    ->filter()
                                    ->unique()
                                    ->take(3)
                                    ->values();
                                $cardSynopsis = $detailMeta['description']
                                    ?? $detailMeta['storyline']
                                    ?? ($metadata['description_pt'] ?? null)
                                    ?? ($metadata['description'] ?? null);
                                $detailModalUrl = $titleId !== ''
                                    ? route($detailRoute, ['titleId' => $titleId])
                                    : null;
                                $saveProgress = ($saveProgressByTitle ?? collect())->get(strtoupper(trim((string) $titleId)));
                                // Status de conversão v3: base + (update se houver) + (todas as dlcs se houver)
                                $baseChunked = (bool) $game->chunked_at;
                                $updOk = $updatesCount === 0 || (bool) $game->update_chunked_at;
                                $dlcOk = $dlcsCount === 0 || $game->dlcs->every(fn ($d) => $d->chunked_at !== null);
                                $convFull = $baseChunked && $updOk && $dlcOk;
                                $convPartial = $baseChunked && !$convFull;
                            @endphp

                            <div class="col-sm-6 col-md-4 col-lg-3 game-card-wrapper" data-detail-href="{{ $detailModalUrl }}">
                                <div class="card h-100 shadow-sm border {{ $hasGame ? 'border-success' : '' }}">
                                    <div class="position-relative">
                                        <div class="ratio ratio-1x1">
                                            <img src="{{ $img }}" class="card-img-top object-fit-cover"
                                                 alt="{{ $title }}" loading="lazy"
                                                 onerror="this.src='{{ asset('assets/nogameimage.jpg') }}';">
                                        </div>
                                        <div class="position-absolute top-0 start-0 m-2 d-flex gap-1 flex-wrap">
                                            <span class="badge bg-dark bg-opacity-75">{{ __('BASE') }}</span>
                                            @if($convFull)
                                                <span class="badge" style="background:#16a34a;color:#fff;" title="{{ __('Convertido — base, update e DLC organizados para referência interna') }}">
                                                    <i class="bi bi-lightning-charge-fill me-1"></i>{{ __('Convertido') }}
                                                </span>
                                            @elseif($convPartial)
                                                <span class="badge" style="background:#f59e0b;color:#111827;" title="{{ __('Parcialmente convertido — parte do material já está organizada para referência interna') }}">
                                                    <i class="bi bi-lightning-charge me-1"></i>{{ __('Parcial') }}
                                                </span>
                                            @endif
                                            @include('partials.age_rating_badge', ['rating' => $ageRating])
                                            @if($updatesCount)
                                                <span class="badge bg-primary bg-opacity-75">
                                                    <i class="bi bi-arrow-up-circle"></i> {{ $updatesCount }}
                                                </span>
                                            @endif
                                            @if($dlcsCount)
                                                <span class="badge bg-info text-dark bg-opacity-75">
                                                    <i class="bi bi-archive"></i> {{ $dlcsCount }}
                                                </span>
                                            @endif
                                            @if($saveProgress !== null)
                                                <span class="badge" style="background:#16a34a;color:#fff;" title="{{ __('Progresso do seu save') }}"><i class="bi bi-trophy-fill me-1"></i>{{ (int) $saveProgress }}%</span>
                                            @endif
                                        </div>
                                        <div class="position-absolute bottom-0 start-0 m-2">
                                            <span class="badge bg-secondary bg-opacity-75">
                                                @include('partials.console_icon', ['console' => $consoleName, 'label' => $consoleName, 'showText' => true])
                                            </span>
                                        </div>
                                        <div class="position-absolute bottom-0 end-0 m-2">
                                            <span class="badge bg-light text-dark shadow-sm">
                                                <i class="fas fa-server me-1"></i> {{ $mirrorsCount }} {{ __('fontes') }}
                                            </span>
                                        </div>
                                        @if($hasGame)
                                            <div class="position-absolute top-0 end-0 m-2">
                                                <span class="badge bg-success">
                                                    <i class="fas fa-check"></i>
                                                </span>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="card-body d-flex flex-column p-3">
                                        <h6 class="card-title text-truncate fw-bold mb-1"
                                            title="{{ $title }}">{{ $title }}</h6>
                                        <div class="game-meta small text-muted mb-3 d-flex justify-content-between align-items-center">
                                            <code class="mb-0">{{ $titleId }}</code>
                                            <span class="fw-semibold">{{ $human($totalSize) }}</span>
                                        </div>
                                        <div class="game-card-kicker">
                                            @if(!empty($detailMeta['rating_value']))
                                                <span class="chip">
                                                    <i class="bi bi-star-fill text-warning"></i>
                                                    {{ number_format((float) $detailMeta['rating_value'], 0) }}
                                                </span>
                                            @endif
                                            @if($downloadsCount > 0)
                                                <span class="chip" title="{{ __('Histórico de atividade') }}">
                                                    <i class="bi bi-activity text-primary"></i>
                                                    {{ number_format($downloadsCount) }}
                                                </span>
                                            @endif
                                            @if(!empty(data_get($detailMeta, 'release_year')))
                                                <a class="chip"
                                                   href="{{ route($pageRoute, array_merge(request()->except(['page']), ['year' => data_get($detailMeta, 'release_year'), 'page' => 1])) }}">
                                                    {{ data_get($detailMeta, 'release_year') }}
                                                </a>
                                            @endif
                                            @if($activeTab === 'genre')
                                                @foreach($genreChips as $genreChip)
                                                    <a class="chip"
                                                       href="{{ route($pageRoute, array_merge(request()->except(['page', 'genre', 'genres']), ['genres' => [$genreChip], 'page' => 1])) }}">
                                                        {{ \Illuminate\Support\Str::limit($genreChip, 18) }}
                                                    </a>
                                                @endforeach
                                            @endif
                                            @if(!empty($offer['display_amount']))
                                                <span class="chip">
                                                    <i class="bi bi-tag-fill text-danger"></i>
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
                                        @if($purchaseLinks->isNotEmpty())
                                            <div class="game-card-store-links">
                                            </div>
                                        @endif
                                        <div class="d-flex align-items-center gap-2 flex-wrap mb-3">
                                            @if(($eshop['region'] ?? '') === 'BR')
                                                <span class="badge bg-success-subtle text-success-emphasis border">{{ __('eShop BR') }}</span>
                                            @elseif(!empty($eshop['region']))
                                                <span class="badge bg-light text-dark border">{{ __('eShop') }} {{ $eshop['region'] }}</span>
                                            @endif
                                            <span class="badge {{ $hasGame ? 'bg-success text-white' : 'bg-warning text-dark' }}">
                                                {{ $hasGame ? __('Importado em Jogos') : __('Metadado disponível') }}
                                            </span>
                                        </div>
                                        <div class="mt-auto d-grid gap-2">
                                            @if($detailModalUrl)
                                                <a href="{{ $detailModalUrl }}"
                                                   class="btn btn-sm btn-outline-primary fw-semibold">
                                                    <i class="bi bi-joystick me-1"></i> {{ __('Abrir Detalhes') }}
                                                </a>
                                            @else
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-secondary fw-semibold"
                                                        disabled>
                                                    <i class="fas fa-info-circle me-1"></i> {{ __('Detalhes indisponíveis') }}
                                                </button>
                                            @endif
                                            {{-- [colecao pessoal] "Adicionar a biblioteca" vincula o
                                                 titleid em user_titles. Nao copia arquivo nem cria
                                                 linha em games -- e so a marca de posse do usuario. --}}
                                            @if($hasGame)
                                                <a href="{{ route('game.index', ['q' => $titleId]) }}"
                                                   class="btn btn-sm btn-outline-success fw-semibold">
                                                    <i class="fas fa-check-circle me-1"></i> {{ __('Na sua biblioteca') }}
                                                </a>
                                                <form method="POST" action="{{ route('shares.remove-from-library', $titleId) }}" class="d-inline">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-secondary fw-semibold">
                                                        <i class="bi bi-dash-circle me-1"></i> {{ __('Remover') }}
                                                    </button>
                                                </form>
                                            @else
                                                <form method="POST" action="{{ route('shares.add-to-library', $titleId) }}" class="d-inline">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm {{ $accentButtonClass }} fw-semibold">
                                                        <i class="bi bi-plus-circle me-1"></i> {{ __('Adicionar à biblioteca') }}
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="d-flex justify-content-center mt-4">
                        {{ $shares->appends(request()->all())->links('pagination::bootstrap-5') }}
                    </div>
                @else
                    <div class="alert alert-info text-center py-5">
                        <i class="fas fa-search fa-2x mb-3 opacity-50"></i>
                        <p class="mb-0">{{ __('Nenhum jogo encontrado com os filtros atuais.') }}</p>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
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

    });
</script>

@include('partials.sysmodule_queue_script', [
    'sysmoduleQueueDevices' => $sysmoduleQueueDevices,
])

@once
<style>
.catalog-view-toggle { display: inline-flex; gap: .25rem; background: #f1f5f9; border-radius: 12px; padding: .2rem; }
.catalog-view-toggle .cv-btn { border: none; background: transparent; width: 38px; height: 34px; border-radius: 9px; color: #64748b; cursor: pointer; display: grid; place-items: center; font-size: 1rem; transition: background .15s ease, color .15s ease; }
.catalog-view-toggle .cv-btn.active { background: #fff; color: #e60012; box-shadow: 0 2px 6px rgba(15, 23, 42, .12); }
.catalog-sortbar { display: flex; align-items: center; justify-content: space-between; gap: .6rem; flex-wrap: wrap; }
#catalogGrid.view-list { display: flex; flex-direction: column; gap: .6rem; }
#catalogGrid.view-list .game-card-wrapper { width: 100%; max-width: 100%; flex: 0 0 100%; }
#catalogGrid.view-list .game-card-wrapper .card { flex-direction: row; align-items: stretch; }
#catalogGrid.view-list .game-card-wrapper .card > .position-relative { width: 120px; min-width: 120px; flex: 0 0 120px; }
#catalogGrid.view-list .game-card-wrapper .card-body { flex: 1 1 auto; }
#catalogGrid.view-list .game-card-wrapper .game-card-synopsis { display: none; }
@media (max-width: 575px) {
    #catalogGrid.view-list .game-card-wrapper .card > .position-relative { width: 84px; min-width: 84px; flex: 0 0 84px; }
    #catalogGrid.view-list .game-card-wrapper .card-body { padding: .7rem .8rem; }
}
:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .catalog-view-toggle { background: rgba(255, 255, 255, .08); }
:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .catalog-view-toggle .cv-btn { color: #aeb9c8; }
:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .catalog-view-toggle .cv-btn.active { background: #11151c; color: #ff6b6b; }
</style>
<script>
(function () {
    var grid = document.getElementById('catalogGrid');
    var toggle = document.querySelector('[data-view-toggle]');
    if (!grid || !toggle) return;
    var KEY = 'nps_catalog_view';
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
