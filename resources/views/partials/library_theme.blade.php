<style>
    :root {
        --nps-red: #e60012;
        --nps-red-deep: #9f0f18;
        --nps-ink: #0f172a;
        --nps-ink-soft: #334155;
        --nps-paper: #f8fafc;
        --nps-line: #dbe4f1;
        --nps-panel: #ffffff;
        --nps-shadow: 0 20px 50px rgba(15, 23, 42, .08);
    }

    .nps-library-page .library-shell,
    .nps-library-page .nps-page-card,
    .nps-library-page .nintendo-card {
        border-radius: 22px;
        border: 1px solid rgba(219, 228, 241, .92);
        box-shadow: var(--nps-shadow);
        overflow: hidden;
        background:
            radial-gradient(circle at top right, rgba(230, 0, 18, .04), transparent 22%),
            linear-gradient(180deg, #fff 0%, #fbfdff 100%);
    }

    .nps-page-hero,
    .library-hero {
        background:
            radial-gradient(circle at top left, rgba(255, 255, 255, .18), transparent 25%),
            linear-gradient(135deg, #ff6a73 0%, var(--nps-red) 42%, var(--nps-red-deep) 100%);
        color: #fff;
        padding: 1.1rem 1.25rem;
        border-bottom: 1px solid rgba(255, 255, 255, .14);
    }

    .nps-page-hero h1,
    .library-hero h1,
    .nps-page-hero h5 {
        letter-spacing: -.02em;
        margin-bottom: .2rem;
    }

    .nps-page-subtitle {
        color: rgba(255, 255, 255, .75);
        margin: 0;
        font-size: .93rem;
    }

    .hero-pill,
    .nps-stat-pill {
        display: inline-flex;
        align-items: center;
        gap: .45rem;
        border-radius: 999px;
        padding: .42rem .78rem;
        background: rgba(255, 255, 255, .14);
        color: #fff;
        border: 1px solid rgba(255, 255, 255, .24);
        font-weight: 700;
        font-size: .82rem;
        backdrop-filter: blur(10px);
    }

    .nps-toolbar-card {
        border-radius: 18px;
        border: 1px solid var(--nps-line);
        background: linear-gradient(180deg, #fff 0%, #f8fbff 100%);
        box-shadow: 0 10px 24px rgba(15, 23, 42, .04);
    }

    .shares-tabs .nav-link,
    .library-status-filter .status-chip,
    .console-pill {
        transition: transform .14s ease, box-shadow .14s ease, background .14s ease, border-color .14s ease;
    }

    .shares-tabs .nav-link {
        border-radius: 999px;
        border: 1px solid #e2e8f0;
        background: #fff;
        color: var(--nps-ink-soft);
        font-weight: 800;
        padding: .58rem .9rem;
    }

    .shares-tabs .nav-link.active {
        background: linear-gradient(135deg, var(--nps-red) 0%, #ff5e68 100%);
        border-color: var(--nps-red);
        color: #fff;
        box-shadow: 0 10px 24px rgba(230, 0, 18, .18);
    }

    .console-pill {
        background: rgba(15, 23, 42, .03);
        border-color: rgba(148, 163, 184, .3);
        color: var(--nps-ink-soft);
        font-weight: 700;
    }

    .console-pill.active {
        background: linear-gradient(135deg, rgba(230, 0, 18, .12), rgba(230, 0, 18, .08));
        border-color: rgba(230, 0, 18, .28);
        color: var(--nps-red-deep);
        box-shadow: 0 10px 24px rgba(230, 0, 18, .08);
    }

    .console-carousel-btn {
        border-color: rgba(230, 0, 18, .16);
        color: var(--nps-red);
    }

    .game-card-wrapper .card,
    .share-card-hover {
        border-radius: 18px;
        border: 1px solid rgba(219, 228, 241, .92) !important;
        box-shadow: 0 14px 34px rgba(15, 23, 42, .05);
        background: #fff;
    }

    .game-card-wrapper .card:hover,
    .share-card-hover:hover {
        transform: translateY(-4px);
        box-shadow: 0 24px 40px rgba(15, 23, 42, .14) !important;
        border-color: rgba(230, 0, 18, .18) !important;
    }

    .game-meta {
        background: linear-gradient(180deg, #f8fbff 0%, #f1f5f9 100%);
        border: 1px solid #e2e8f0;
        border-radius: 12px;
    }

    .btn-nintendo-soft,
    .btn-outline-primary {
        border-color: rgba(230, 0, 18, .28);
        color: var(--nps-red);
    }

    .btn-nintendo-soft:hover,
    .btn-outline-primary:hover {
        background: var(--nps-red);
        border-color: var(--nps-red);
        color: #fff;
    }

    .nps-mobile-panel {
        border-radius: 16px;
        border: 1px solid var(--nps-line);
        background: #fff;
    }

    body[data-theme="dark"] .nps-library-page .library-shell,
    body[data-theme="dark"] .nps-library-page .nps-page-card,
    body[data-theme="dark"] .nps-library-page .nintendo-card,
    body[data-theme="dark"] .nps-library-page .nps-toolbar-card,
    body[data-theme="dark"] .nps-library-page .game-card-wrapper .card,
    body[data-theme="dark"] .nps-library-page .share-card-hover,
    body[data-theme="dark"] .nps-library-page .nps-mobile-panel {
        border-color: var(--nps-theme-border) !important;
        background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-soft) 100%) !important;
        box-shadow: var(--nps-theme-shadow);
    }

    body[data-theme="dark"] .nps-library-page .nps-page-hero,
    body[data-theme="dark"] .nps-library-page .library-hero {
        background: linear-gradient(135deg, #0d3d88 0%, #1456c2 55%, #2f7de1 100%) !important;
        border-color: var(--nps-theme-border) !important;
        color: #eef5ff !important;
    }

    body[data-theme="dark"] .nps-library-page .nps-page-subtitle,
    body[data-theme="dark"] .nps-library-page .console-pill,
    body[data-theme="dark"] .nps-library-page .game-card-synopsis,
    body[data-theme="dark"] .nps-library-page .game-card-caption,
    body[data-theme="dark"] .nps-library-page .text-muted {
        color: var(--nps-theme-text-soft) !important;
    }

    body[data-theme="dark"] .nps-library-page :is(h1, h2, h3, h4, h5, h6, .card-title, strong) {
        color: var(--nps-theme-text) !important;
    }

    body[data-theme="dark"] .nps-library-page .hero-pill,
    body[data-theme="dark"] .nps-library-page .nps-stat-pill,
    body[data-theme="dark"] .nps-library-page .shares-tabs .nav-link,
    body[data-theme="dark"] .nps-library-page .library-status-filter .status-chip,
    body[data-theme="dark"] .nps-library-page .console-pill,
    body[data-theme="dark"] .nps-library-page .game-meta {
        border-color: var(--nps-theme-border) !important;
        background: var(--nps-theme-surface-soft) !important;
        color: var(--nps-theme-text) !important;
    }

    body[data-theme="dark"] .nps-library-page .shares-tabs .nav-link.active,
    body[data-theme="dark"] .nps-library-page .console-pill.active,
    body[data-theme="dark"] .nps-library-page .library-status-filter .status-chip.active {
        background: linear-gradient(135deg, #0d3d88 0%, #1456c2 55%, #2f7de1 100%) !important;
        border-color: #2f7de1 !important;
        color: #eef5ff !important;
    }

    body[data-theme="dark"] .nps-library-page .console-carousel-btn {
        border-color: var(--nps-theme-border) !important;
        background: var(--nps-theme-surface-soft) !important;
        color: #9fd0ff !important;
    }

    body[data-theme="dark"] .nps-library-page .btn-outline-primary,
    body[data-theme="dark"] .nps-library-page .btn-nintendo-soft {
        border-color: #3d8af0 !important;
        color: #9fd0ff !important;
        background: transparent !important;
    }

    body[data-theme="dark"] .nps-library-page .btn-outline-primary:hover,
    body[data-theme="dark"] .nps-library-page .btn-nintendo-soft:hover {
        background: #1456c2 !important;
        border-color: #1456c2 !important;
        color: #eef5ff !important;
    }

    @media (max-width: 768px) {
        .nps-page-hero,
        .library-hero {
            padding: .95rem 1rem;
            border-radius: 18px;
        }

        .shares-tabs .nav-link {
            padding: .48rem .7rem;
        }
    }
</style>
