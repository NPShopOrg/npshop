{{-- Comportamento app-like: impede que gestos "arrastem"/estiquem o container do site
     (pull-to-refresh, bounce, drag horizontal, double-tap-zoom) sem quebrar os
     scrollers horizontais internos (prateleiras, tabelas, spotlight). --}}
<style>
    html, body {
        overscroll-behavior: none;   /* sem pull-to-refresh e sem encadear o bounce pro navegador */
        overflow-x: clip;            /* nada de arrastar a página na horizontal — clip não quebra position:sticky */
        max-width: 100%;
    }

    body {
        -webkit-tap-highlight-color: transparent;  /* sem flash cinza ao tocar */
        touch-action: manipulation;                /* remove double-tap-zoom e o delay de 300ms */
        -webkit-user-select: none;                 /* sem seleção acidental ao segurar/arrastar a UI */
        user-select: none;
    }

    /* Seleção reativada onde o usuário lê/copia de verdade (herda pros filhos) */
    input, textarea, select, [contenteditable="true"],
    p, li, dd, dt, td, th, pre, code, kbd, blockquote, figcaption,
    .selectable, .user-select-auto, .card-text,
    .post-body, .social-comment-body,
    .inbox-message, .message, .message-card, .messages-container {
        -webkit-user-select: text;
        user-select: text;
    }

    /* Long-press estilo navegador (salvar imagem / abrir link) fora de conteúdo textual → cara de app */
    .topbar, .left-sidebar, .app-nav, .nps-bottom-nav, .nps-floating-nav,
    .switch-hub, .home-dashboard, .sys-tile, .hub-tile, .hub-social-cta,
    .game-tile, .nps-spot, .social-hero {
        -webkit-touch-callout: none;
    }

    /* Scrollers horizontais: gesto lateral continua funcionando, mas não "vaza" pro container/navegador */
    .games-strip, .hub-rail, .home-hero-actions, .nps-spot,
    .table-responsive, .overflow-auto, [data-scroll-x] {
        overscroll-behavior-x: contain;
        touch-action: pan-x pan-y;
    }

    /* Campos de texto mantêm seleção/callout nativos (copiar, colar, etc.) */
    input, textarea, select, [contenteditable="true"] {
        -webkit-touch-callout: default;
        touch-action: auto;
    }
</style>
