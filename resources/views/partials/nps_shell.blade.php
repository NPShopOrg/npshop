{{-- Camada global "Switch format" — restyle escopado no conteúdo (.page-wrapper).
     Mobile-first, light + dark. Não toca no chrome (header/sidebar/bottom-nav). --}}
<style>
    /* Tipografia app-like (Nintendo): Nunito em toda a aplicação */
    body, .page-wrapper, .mobile-bottom-nav, .topbar, .left-sidebar, .modal {
        font-family: 'Nunito', system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif !important;
    }
    .page-wrapper h1, .page-wrapper h2, .page-wrapper h3,
    .page-wrapper h4, .page-wrapper h5, .page-wrapper h6,
    .page-wrapper .fw-bold, .page-wrapper .fw-semibold { letter-spacing: -.01em; }

    .page-wrapper {
        --nps-red: #e60012;
        --nps-red-deep: #9f0f18;
        --nps-radius: 18px;
        --nps-radius-sm: 12px;
        --nps-line: #e6ecf4;
        --nps-shadow: 0 14px 36px rgba(15, 23, 42, .08);
    }

    /* ---- Tipografia / espaçamento mobile-first ---- */
    .page-wrapper .container,
    .page-wrapper .container-fluid {
        padding-left: 14px;
        padding-right: 14px;
    }
    @media (min-width: 768px) {
        .page-wrapper .container,
        .page-wrapper .container-fluid { padding-left: 20px; padding-right: 20px; }
    }

    /* ---- Cards ---- */
    .page-wrapper .card {
        border-radius: var(--nps-radius);
        border: 1px solid var(--nps-line);
        box-shadow: var(--nps-shadow);
    }
    .page-wrapper .card .card {
        box-shadow: none;
    }
    body:not([data-theme="dark"]) .page-wrapper .card {
        background:
            radial-gradient(circle at top right, rgba(230, 0, 18, .03), transparent 24%),
            linear-gradient(180deg, #ffffff 0%, #fbfdff 100%);
    }

    /* ---- Botões: cantos + alvo de toque ---- */
    .page-wrapper .btn {
        border-radius: var(--nps-radius-sm);
        font-weight: 600;
    }
    @media (max-width: 575px) {
        .page-wrapper .btn:not(.btn-sm):not(.btn-link) { min-height: 44px; }
        .page-wrapper .btn-group .btn { min-height: 40px; }
    }
    .page-wrapper .btn-primary {
        background-color: var(--nps-red);
        border-color: var(--nps-red);
    }
    .page-wrapper .btn-primary:hover,
    .page-wrapper .btn-primary:focus {
        background-color: var(--nps-red-deep);
        border-color: var(--nps-red-deep);
    }
    .page-wrapper .btn-outline-primary {
        color: var(--nps-red);
        border-color: var(--nps-red);
    }
    .page-wrapper .btn-outline-primary:hover {
        background-color: var(--nps-red);
        border-color: var(--nps-red);
        color: #fff;
    }
    .page-wrapper a:not(.btn):not(.nps-cta) { color: var(--nps-red); }

    /* ---- Formulários ---- */
    .page-wrapper .form-control,
    .page-wrapper .form-select {
        border-radius: var(--nps-radius-sm);
        padding-top: .55rem;
        padding-bottom: .55rem;
    }
    .page-wrapper .form-control:focus,
    .page-wrapper .form-select:focus {
        border-color: var(--nps-red);
        box-shadow: 0 0 0 .2rem rgba(230, 0, 18, .15);
    }
    .page-wrapper .input-group > .form-control,
    .page-wrapper .input-group > .form-select { border-radius: var(--nps-radius-sm); }

    /* ---- Componentes diversos ---- */
    .page-wrapper .modal-content { border-radius: 20px; border: none; }
    .page-wrapper .dropdown-menu { border-radius: 14px; border: 1px solid var(--nps-line); box-shadow: var(--nps-shadow); }
    .page-wrapper .list-group { border-radius: var(--nps-radius); overflow: hidden; }
    .page-wrapper .nav-pills .nav-link.active { background-color: var(--nps-red); }
    .page-wrapper .nav-tabs .nav-link.active { border-bottom-color: var(--nps-red); color: var(--nps-red); }
    .page-wrapper .page-link { color: var(--nps-red); border-radius: 10px; margin: 0 2px; }
    .page-wrapper .page-item.active .page-link { background-color: var(--nps-red); border-color: var(--nps-red); }
    .page-wrapper .progress-bar { background-color: var(--nps-red); }
    .page-wrapper .form-check-input:checked { background-color: var(--nps-red); border-color: var(--nps-red); }

    /* ---- Refinamentos mobile-first (todas as telas) ---- */
    .page-wrapper img { max-width: 100%; height: auto; }
    .page-wrapper .table-responsive { -webkit-overflow-scrolling: touch; }
    @media (max-width: 575px) {
        .page-wrapper h1, .page-wrapper .h1 { font-size: 1.5rem; }
        .page-wrapper h2, .page-wrapper .h2 { font-size: 1.3rem; }
        .page-wrapper h3, .page-wrapper .h3 { font-size: 1.15rem; }
        .page-wrapper .card-body { padding: 1rem; }
        .page-wrapper .btn-group-justified, .page-wrapper .d-grid-mobile { display: grid; gap: .5rem; }
        .page-wrapper .table { font-size: .86rem; }
    }

    /* ---- Biblioteca: hero/busca compactos (principalmente mobile) ---- */
    .page-wrapper .library-hero, .page-wrapper .nps-page-hero { padding: 1rem 1.1rem; }
    @media (max-width: 575px) {
        .page-wrapper .library-hero, .page-wrapper .nps-page-hero { padding: .8rem .85rem !important; margin-bottom: .85rem !important; }
        .page-wrapper .library-hero h1, .page-wrapper .library-hero .h4, .page-wrapper .nps-page-hero h1 { font-size: 1.1rem !important; margin-bottom: .1rem; }
        .page-wrapper .nps-page-subtitle { display: none; }
        .page-wrapper .library-hero-meta { gap: .3rem; margin-top: .45rem; }
        .page-wrapper .library-hero-meta .hero-pill { font-size: .68rem; padding: .22rem .5rem; }
        .page-wrapper .library-hero-meta .btn { font-size: .7rem; padding: .28rem .55rem; }
        .page-wrapper .library-hero-search { margin-top: .55rem; }
        .page-wrapper .library-hero-search .form-control { padding-top: .45rem; padding-bottom: .45rem; }
        .page-wrapper .library-hero-search .btn { padding: .45rem .7rem; }
        /* Esconde a label "Buscar" longa no botão, deixa só o ícone se houver */
        .page-wrapper .letter-filter { margin-bottom: .8rem !important; }
    }

    /* ---- Modo lista: linhas limpas (catálogo + biblioteca) ---- */
    #catalogGrid.view-list .game-card-wrapper .card > .position-relative .position-absolute,
    #gamesGrid.view-list .game-card-wrapper .card > .position-relative .position-absolute { display: none !important; }
    #catalogGrid.view-list .game-card-kicker, #catalogGrid.view-list .game-card-store-links, #catalogGrid.view-list .game-card-caption, #catalogGrid.view-list .game-card-synopsis,
    #gamesGrid.view-list .game-card-kicker, #gamesGrid.view-list .game-card-store-links, #gamesGrid.view-list .game-card-caption, #gamesGrid.view-list .game-card-synopsis { display: none !important; }
    #catalogGrid.view-list .game-card-wrapper .card-body, #gamesGrid.view-list .game-card-wrapper .card-body { padding: .7rem .85rem; }
    @media (max-width: 575px) {
        #catalogGrid.view-list .game-card-wrapper .card > .position-relative,
        #gamesGrid.view-list .game-card-wrapper .card > .position-relative { width: 76px !important; min-width: 76px !important; flex: 0 0 76px !important; }
        #catalogGrid.view-list .game-card-wrapper .card-body, #gamesGrid.view-list .game-card-wrapper .card-body { padding: .5rem .65rem !important; }
        #catalogGrid.view-list h6, #gamesGrid.view-list h6 { font-size: .85rem !important; margin-bottom: .15rem; }
    }

    /* Folga inferior para a barra flutuante não cobrir conteúdo */
    @media (max-width: 767.98px) {
        .page-wrapper { padding-bottom: var(--nps-mobile-bottom-nav-space, calc(82px + env(safe-area-inset-bottom))); }
    }

    /* ---- Tema escuro (só raio/acento/linhas; superfícies ficam com o tema do layout) ---- */
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper {
        --nps-line: rgba(255, 255, 255, .08);
        --nps-shadow: 0 16px 40px rgba(8, 11, 18, .35);
    }
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper .dropdown-menu,
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper .list-group { border-color: var(--nps-line); }

    /* ---- Card clicável (capa/nome → detalhes) ---- */
    .game-card-wrapper[data-detail-href] .position-relative,
    .game-card-wrapper[data-detail-href] .card-title { cursor: pointer; }
    .game-card-wrapper[data-detail-href] .card-title:hover { color: var(--nps-red); }

    /* ---- Modo lista: ações só com ícone, divididas na linha ---- */
    #catalogGrid.view-list .card-body .mt-auto,
    #gamesGrid.view-list .card-body .mt-auto { display: flex !important; flex-direction: row; flex-wrap: wrap; gap: .4rem; align-items: center; }
    #catalogGrid.view-list .card-body .mt-auto .d-grid,
    #gamesGrid.view-list .card-body .mt-auto .d-grid { display: inline-flex !important; margin: 0 !important; }
    #catalogGrid.view-list .card-body .btn,
    #gamesGrid.view-list .card-body .btn { font-size: 0 !important; padding: .5rem .62rem !important; line-height: 1; min-height: 0 !important; }
    #catalogGrid.view-list .card-body .btn i,
    #gamesGrid.view-list .card-body .btn i { font-size: 1.05rem !important; margin: 0 !important; }
    #catalogGrid.view-list .card-body .badge,
    #gamesGrid.view-list .card-body .badge { display: none !important; }
    #catalogGrid.view-list .game-meta,
    #gamesGrid.view-list .game-meta { margin-bottom: .4rem !important; }

    /* ============ Coesão 2.0 (todas as telas) ============ */
    /* Alertas */
    .page-wrapper .alert { border: none; border-radius: 14px; border-left: 4px solid #94a3b8; }
    .page-wrapper .alert-success { border-left-color: #16a34a; }
    .page-wrapper .alert-danger { border-left-color: var(--nps-red); }
    .page-wrapper .alert-warning { border-left-color: #f59e0b; }
    .page-wrapper .alert-info, .page-wrapper .alert-primary { border-left-color: #2563eb; }

    /* Tabelas */
    .page-wrapper .table { border-color: var(--nps-line); }
    .page-wrapper .table > thead th { text-transform: uppercase; font-size: .72rem; letter-spacing: .04em; color: #64748b; border-bottom: 2px solid var(--nps-line); }
    .page-wrapper .table > tbody tr { transition: background .12s ease; }
    .page-wrapper .table-hover > tbody tr:hover { background: rgba(230, 0, 18, .03); }

    /* Breadcrumb */
    .page-wrapper .breadcrumb { background: transparent; padding: 0; margin-bottom: .85rem; font-size: .82rem; }
    .page-wrapper .breadcrumb-item.active { color: #0f172a; font-weight: 600; }
    .page-wrapper .breadcrumb a { color: #64748b; text-decoration: none; }
    .page-wrapper .breadcrumb a:hover { color: var(--nps-red); }

    /* Badges / chips */
    .page-wrapper .badge { border-radius: 8px; font-weight: 700; }

    /* Utilitários de cabeçalho/empty/loading reutilizáveis */
    .page-wrapper .nps-section-title { font-size: .72rem; text-transform: uppercase; letter-spacing: .14em; color: #94a3b8; font-weight: 800; margin: 0 0 .8rem; }
    .page-wrapper .nps-empty { color: #94a3b8; border: 1px dashed var(--nps-line); border-radius: 16px; padding: 1.6rem; text-align: center; }
    .page-wrapper .nps-skeleton { background: linear-gradient(90deg, #eef2f7 25%, #f6f9fc 37%, #eef2f7 63%); background-size: 400% 100%; animation: npsSkeleton 1.4s ease infinite; border-radius: 12px; }
    @keyframes npsSkeleton { 0% { background-position: 100% 0; } 100% { background-position: 0 0; } }

    /* Ritmo de títulos */
    .page-wrapper h1, .page-wrapper h2, .page-wrapper h3 { line-height: 1.2; }

    /* Foco acessível + seleção + scrollbar (cohesão de marca) */
    .page-wrapper a:focus-visible, .page-wrapper .btn:focus-visible,
    .page-wrapper .form-control:focus-visible, .page-wrapper .form-select:focus-visible { outline: 2px solid rgba(230, 0, 18, .55); outline-offset: 2px; }
    .page-wrapper ::selection { background: rgba(230, 0, 18, .18); }
    .page-wrapper *::-webkit-scrollbar { height: 8px; width: 8px; }
    .page-wrapper *::-webkit-scrollbar-thumb { background: var(--nps-line); border-radius: 999px; }
    .page-wrapper *::-webkit-scrollbar-track { background: transparent; }

    /* Dark — coesão */
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper .table > thead th { color: #9aa6b6; }
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper .breadcrumb-item.active { color: #eef2f7; }
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper .table-hover > tbody tr:hover { background: rgba(255, 255, 255, .04); }
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper .nps-skeleton { background: linear-gradient(90deg, #161b25 25%, #1d2533 37%, #161b25 63%); background-size: 400% 100%; }

    /* Botão de wishlist (global — tiles, detalhe, modal) */
    .nps-wish-btn{display:inline-flex;align-items:center;gap:.45rem;border:1px solid var(--nps-line,#e2e8f0);background:#fff;color:#64748b;border-radius:999px;cursor:pointer;transition:all .15s ease;line-height:1}
    .nps-wish-btn.nps-wish-icon{width:38px;height:38px;justify-content:center;padding:0;font-size:1.05rem;box-shadow:0 2px 8px rgba(15,23,42,.18)}
    .nps-wish-btn.nps-wish-full{padding:.5rem 1rem;font-weight:800;font-size:.85rem}
    .nps-wish-btn:hover{border-color:var(--nps-red,#e60012);color:var(--nps-red,#e60012);transform:translateY(-1px)}
    .nps-wish-btn.is-on{background:var(--nps-red,#e60012);border-color:var(--nps-red,#e60012);color:#fff}
    .nps-wish-btn.is-busy{opacity:.55;pointer-events:none}
    .nps-wish-btn .bi{transition:transform .2s ease}
    .nps-wish-btn.is-on .bi{transform:scale(1.1)}
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-wish-btn{background:#1e293b;border-color:#334155;color:#94a3b8}
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-wish-btn.is-on{background:var(--nps-red,#e60012);border-color:var(--nps-red,#e60012);color:#fff}
    @keyframes npsWishPop{0%{transform:scale(1)}45%{transform:scale(1.35)}100%{transform:scale(1)}}
    .nps-wish-btn.just-on .bi{animation:npsWishPop .35s ease}

    /* ============================================================
       Camada "Nintendo Today" — clean & bonito (ref. nintendo.com)
       Pílulas, section-headers com ícone, chips de spec, blocos de
       cor e CTAs grandes. Global (pílulas) + utilitários opt-in.
       ============================================================ */

    /* Botões-pílula em toda a aplicação (assinatura Nintendo) */
    .page-wrapper .btn { border-radius: 999px; }
    .page-wrapper .btn:not(.btn-sm):not(.btn-link) { font-weight: 800; padding-left: 1.15rem; padding-right: 1.15rem; }
    /* Exceção: input-group encostado mantém cantos suaves p/ não quebrar o join */
    .page-wrapper .input-group > .btn { border-radius: var(--nps-radius-sm); }
    .page-wrapper .btn-lg { padding-top: .75rem; padding-bottom: .75rem; font-size: 1.02rem; }

    /* Títulos maiores e mais fortes (respiro Nintendo) */
    .page-wrapper h1, .page-wrapper .h1 { font-weight: 900; letter-spacing: -.02em; }
    .page-wrapper h2, .page-wrapper .h2 { font-weight: 800; letter-spacing: -.015em; }

    /* Section header: ícone + título bold ("Novidades", "Jogos"…) */
    .page-wrapper .nps-heading { display: flex; align-items: center; gap: .6rem; margin: 0 0 1rem; }
    .page-wrapper .nps-heading > .nps-heading-icon {
        display: inline-flex; align-items: center; justify-content: center;
        width: 2.1rem; height: 2.1rem; flex: 0 0 auto;
        color: var(--nps-red); font-size: 1.35rem; line-height: 1;
    }
    .page-wrapper .nps-heading > h1, .page-wrapper .nps-heading > h2,
    .page-wrapper .nps-heading > h3, .page-wrapper .nps-heading > .nps-heading-text {
        margin: 0; font-weight: 900; letter-spacing: -.02em; line-height: 1.1;
    }
    .page-wrapper .nps-heading > .nps-heading-text { font-size: 1.6rem; }
    @media (max-width: 575px) { .page-wrapper .nps-heading > .nps-heading-text { font-size: 1.3rem; } }

    /* Chip de spec: rótulo + valor num chip claro (Versão · [Switch]) */
    .page-wrapper .nps-spec { display: flex; align-items: center; gap: .6rem; margin-bottom: .55rem; }
    .page-wrapper .nps-spec > .nps-spec-label { font-weight: 800; color: #64748b; font-size: .9rem; min-width: 4.2rem; }
    .page-wrapper .nps-spec > .nps-spec-value {
        display: inline-flex; align-items: center; gap: .35rem;
        background: #f1f5f9; color: #0f172a; border-radius: 999px;
        padding: .3rem .8rem; font-weight: 700; font-size: .88rem;
    }
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .page-wrapper .nps-spec > .nps-spec-value { background: rgba(255,255,255,.08); color: #eef2f7; }

    /* CTA grande — pílula. Sobre fundo claro = vermelho; sobre bloco = branco */
    .page-wrapper .nps-cta {
        display: inline-flex; align-items: center; justify-content: center; gap: .5rem;
        width: 100%; border: none; border-radius: 999px; cursor: pointer;
        background: var(--nps-red); color: #fff; font-weight: 900; font-size: 1.05rem;
        padding: .95rem 1.4rem; box-shadow: 0 10px 24px rgba(230,0,18,.28);
        transition: transform .12s ease, box-shadow .12s ease, background .12s ease;
        text-decoration: none;
    }
    .page-wrapper .nps-cta:hover { background: var(--nps-red-deep); color: #fff; transform: translateY(-1px); box-shadow: 0 14px 30px rgba(230,0,18,.34); }
    .page-wrapper .nps-cta:active { transform: translateY(0); }

    /* Bloco de cor (destaque/promo em fundo cheio, estilo eShop) */
    .page-wrapper .nps-block { border-radius: var(--nps-radius); padding: 1.6rem 1.3rem; margin: 1.2rem 0; }
    .page-wrapper .nps-block-red { background: var(--nps-red); color: #fff; }
    .page-wrapper .nps-block-red h1, .page-wrapper .nps-block-red h2, .page-wrapper .nps-block-red h3,
    .page-wrapper .nps-block-red p, .page-wrapper .nps-block-red .nps-heading-text { color: #fff; }
    .page-wrapper .nps-block-red .nps-heading-icon { color: #fff; }
    /* Dentro do bloco vermelho, o CTA vira branco com texto vermelho */
    .page-wrapper .nps-block-red .nps-cta { background: #fff; color: var(--nps-red); box-shadow: 0 10px 24px rgba(0,0,0,.16); }
    .page-wrapper .nps-block-red .nps-cta:hover { background: #fff; color: var(--nps-red-deep); }

    /* Link "Saiba mais" (vermelho, sublinhado, forte) */
    .page-wrapper .nps-link-more { color: var(--nps-red); font-weight: 900; text-decoration: underline; text-underline-offset: 4px; text-decoration-thickness: 2px; }
    .page-wrapper .nps-block-red .nps-link-more { color: #fff; }

    /* Borda serrilhada (assinatura Nintendo) — dentes triangulares embaixo */
    .page-wrapper .nps-torn-bottom {
        --nps-tooth-h: 14px;
        --nps-tooth-w: 26px;
        -webkit-mask:
            linear-gradient(#000 0 0) top / 100% calc(100% - var(--nps-tooth-h)) no-repeat,
            conic-gradient(from -45deg at bottom, #0000 25%, #000 0) bottom / var(--nps-tooth-w) var(--nps-tooth-h) repeat-x;
                mask:
            linear-gradient(#000 0 0) top / 100% calc(100% - var(--nps-tooth-h)) no-repeat,
            conic-gradient(from -45deg at bottom, #0000 25%, #000 0) bottom / var(--nps-tooth-w) var(--nps-tooth-h) repeat-x;
    }

    /* Hero em bloco de cor (eShop): fundo vermelho + arte, título forte */
    .page-wrapper .nps-hero {
        position: relative; background: var(--nps-red); color: #fff;
        border-radius: var(--nps-radius) var(--nps-radius) 0 0; overflow: hidden;
    }
    .page-wrapper .nps-hero-media { width: 100%; height: 100%; object-fit: cover; display: block; }

    /* Tira horizontal de cards (shelf) — scroll suave, snap */
    .page-wrapper .nps-shelf { display: flex; gap: .85rem; overflow-x: auto; scroll-snap-type: x mandatory; -webkit-overflow-scrolling: touch; padding: 0 4px .3rem; margin: 0 -4px; }
    .page-wrapper .nps-shelf > * { scroll-snap-align: start; flex: 0 0 auto; }
    .page-wrapper .nps-shelf::-webkit-scrollbar { height: 0; }
</style>
<script>
document.addEventListener('click', function (e) {
    if (e.target.closest('a, button, .btn, form, input, select, label, .chip, [data-bs-toggle]')) return;
    var hit = e.target.closest('.game-card-wrapper[data-detail-href] .position-relative, .game-card-wrapper[data-detail-href] .card-title');
    if (!hit) return;
    var wrap = hit.closest('.game-card-wrapper[data-detail-href]');
    var href = wrap && wrap.getAttribute('data-detail-href');
    if (href && href !== '') window.location.href = href;
});

// Wishlist (delegação global — funciona em tiles, detalhe e modais carregados via AJAX)
@auth
(function () {
    if (window.__npsWishInit) return;
    window.__npsWishInit = true;
    var WURL = @json(route('wishlist.toggle'));
    var WCSRF = @json(csrf_token());
    var L_ON = @json(__('Na lista de desejos'));
    var L_OFF = @json(__('Lista de desejos'));
    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('.nps-wish-btn');
        if (!btn) return;
        ev.preventDefault();
        ev.stopPropagation();
        if (btn.classList.contains('is-busy')) return;
        var tid = btn.getAttribute('data-wish-titleid');
        if (!tid) return;
        btn.classList.add('is-busy');
        fetch(WURL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': WCSRF },
            body: JSON.stringify({ titleid: tid })
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data || !data.ok) throw new Error('fail');
            var on = !!data.wishlisted;
            document.querySelectorAll('.nps-wish-btn[data-wish-titleid="' + tid + '"]').forEach(function (b) {
                b.classList.toggle('is-on', on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
                var ic = b.querySelector('.bi');
                if (ic) { ic.classList.toggle('bi-heart-fill', on); ic.classList.toggle('bi-heart', !on); }
                var lb = b.querySelector('.nps-wish-label');
                if (lb) lb.textContent = on ? L_ON : L_OFF;
                if (on) { b.classList.add('just-on'); setTimeout(function () { b.classList.remove('just-on'); }, 360); }
            });
            document.querySelectorAll('[data-wish-count]').forEach(function (c) { c.textContent = data.count; });
        }).catch(function () {}).finally(function () { btn.classList.remove('is-busy'); });
    }, true);
})();
@endauth
</script>
