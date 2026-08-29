<div class="mobile-bottom-nav d-md-none">
    @php
        $navUser = \Auth::user();
        $isSupporterNav = auth()->check() && \App\Models\Donation::where('user_id', auth()->id())
            ->where('status', 'approved')
            ->whereBetween('paid_at', [now()->subMonths(12), now()])
            ->exists();
        $isSuperAdminNav = $navUser?->isSuperAdmin() ?? false;
        $canSeeCreatorDashboard = ($navUser?->isDivulgador() ?? false) || $isSuperAdminNav;
        $adminSections = \App\Support\AdminGovernance::sectionsForUser($navUser);
        $routeExists = static fn (string $name): bool => \Illuminate\Support\Facades\Route::has($name);
    @endphp
    <!-- 1. Home -->
    <a href="{{ route('dashboard') }}" class="nav-item {{ Request::routeIs('dashboard') ? 'active' : '' }} position-relative">
        <i class="feather-sm" data-feather="home"></i>
        <span>Home</span>
        @if($isSupporterNav)
            <span class="supporter-dot position-absolute top-0 start-50 translate-middle"></span>
        @endif
    </a>

    <!-- 2. Jogos -->
    <a href="{{ route('game.index') }}" class="nav-item {{ Request::routeIs('game.*') ? 'active' : '' }}">
        <i class="feather-sm" data-feather="grid"></i>
        <span>{{ __('Jogos') }}</span>
    </a>

    <!-- 3. Catalogo (atalho rapido) -->
    <a href="{{ route('shares.community') }}" class="nav-item {{ Request::routeIs('shares.community') || Request::routeIs('shares.premium') ? 'active' : '' }}">
        <i class="feather-sm" data-feather="book"></i>
        <span>{{ __('Catálogo') }}</span>
    </a>

    <!-- 4. SCAN (Central e Grande) -->
    <a href="{{ route('devices.index') }}" class="nav-item scan-button {{ Request::routeIs('devices.index') ? 'active' : '' }}">
        <div class="scan-circle">
            <i class="fas fa-gamepad"></i>
        </div>
        <span>{{ __('Consoles') }}</span>
    </a>

    <!-- 5. Saves -->
    <a href="{{ route('save.index') }}" class="nav-item {{ Request::routeIs('save.*') ? 'active' : '' }}">
        <i class="feather-sm" data-feather="save"></i>
        <span>Saves</span>
    </a>

    <!-- 6. Settings -->
    <a href="{{ route('settings.index') }}" class="nav-item {{ Request::routeIs('settings.*') ? 'active' : '' }}">
        <i class="feather-sm" data-feather="settings"></i>
        <span>{{ __('Ajustes') }}</span>
    </a>

    <!-- 7. Outros -->
    <div class="nav-item more-menu-item" id="more-menu-trigger">
        <button type="button" class="nav-item-button more-menu-toggle" aria-expanded="false" aria-controls="mobile-more-panel">
            <i class="feather-sm" data-feather="menu"></i>
            <span>{{ __('Outros') }}</span>
        </button>
        <div id="mobile-more-panel" class="more-menu-panel" hidden>
            <div class="more-menu-columns">
                <div class="more-menu-column more-menu-column-main">
                    {{-- Categorias estilo Nintendo: cada card abre seus itens (accordion). --}}
                    <div class="more-menu-cat is-primary is-open">
                        <button type="button" class="more-menu-cat-head" aria-expanded="true">
                            <span class="more-menu-cat-icon"><i class="feather-sm" data-feather="user"></i></span>
                            <span class="more-menu-cat-title">{{ __('Você') }}</span>
                            <i class="more-menu-cat-chevron" data-feather="chevron-down"></i>
                        </button>
                        <div class="more-menu-cat-body">
                            <a class="more-menu-link" href="{{ route('profile') }}"><i class="feather-sm me-2" data-feather="user"></i> {{ __('Meu Perfil') }}</a>
                            @php $nphAllowedNav = (array) config('services.nphome.allowed_uids', []); @endphp
                            @if(empty($nphAllowedNav) || in_array((int) optional($navUser)->id, $nphAllowedNav, true))
                            <a class="more-menu-link" href="{{ route('nphome.index') }}"><i class="feather-sm me-2" data-feather="box"></i> {{ __('Pokémon Home') }}</a>
                            @endif
                            <a class="more-menu-link" href="{{ route('friends.index') }}"><i class="feather-sm me-2" data-feather="users"></i> {{ __('Amigos') }}</a>
                            <a class="more-menu-link" href="{{ route('plans.index') }}"><i class="feather-sm me-2" data-feather="award"></i> {{ __('Planos') }}</a>
                            <a class="more-menu-link" href="{{ route('inbox.index') }}"><i class="feather-sm me-2" data-feather="send"></i> Inbox</a>
                            <a class="more-menu-link" href="{{ route('support.tickets.index') }}"><i class="feather-sm me-2" data-feather="life-buoy"></i> {{ __('Meus Tickets') }}</a>
                        </div>
                    </div>

                    <div class="more-menu-cat">
                        <button type="button" class="more-menu-cat-head" aria-expanded="false">
                            <span class="more-menu-cat-icon"><i class="feather-sm" data-feather="message-circle"></i></span>
                            <span class="more-menu-cat-title">{{ __('Comunidade') }}</span>
                            <i class="more-menu-cat-chevron" data-feather="chevron-down"></i>
                        </button>
                        <div class="more-menu-cat-body" hidden>
                            <a class="more-menu-link" href="{{ route('posts.index') }}"><i class="feather-sm me-2" data-feather="message-circle"></i> {{ __('Mural') }}</a>
                            <a class="more-menu-link" href="{{ route('upcoming.index') }}"><i class="feather-sm me-2" data-feather="calendar"></i> {{ __('Em breve') }}</a>
                            @if($canSeeCreatorDashboard)
                            <a class="more-menu-link" href="{{ route('creator.dashboard') }}"><i class="feather-sm me-2" data-feather="mic"></i> {{ __('Painel Divulgador') }}</a>
                            @endif
                            @if(auth()->check() && auth()->user()->isSuperAdmin())
                            <a class="more-menu-link" href="{{ route('admin.social.dashboard') }}"><i class="feather-sm me-2" data-feather="trending-up"></i> {{ __('Painel Social') }}</a>
                            @endif
                        </div>
                    </div>

                    <div class="more-menu-cat">
                        <button type="button" class="more-menu-cat-head" aria-expanded="false">
                            <span class="more-menu-cat-icon"><i class="feather-sm" data-feather="heart"></i></span>
                            <span class="more-menu-cat-title">NPShop</span>
                            <i class="more-menu-cat-chevron" data-feather="chevron-down"></i>
                        </button>
                        <div class="more-menu-cat-body" hidden>
                            <a class="more-menu-link" href="{{ route('donate.public') }}"><i class="feather-sm me-2" data-feather="heart"></i> {{ __('Doar') }}</a>
                            <a class="more-menu-link" href="{{ route('site.transparency') }}"><i class="feather-sm me-2" data-feather="file-text"></i> {{ __('Transparência') }}</a>
                            <a class="more-menu-link" href="{{ route('tutorials.switch.app') }}"><i class="feather-sm me-2" data-feather="download"></i> {{ __('App para Switch') }}</a>
                            <a class="more-menu-link" href="{{ route('app-updates.index') }}"><i class="feather-sm me-2" data-feather="download-cloud"></i> {{ __('Atualizações do App') }}</a>
                            <a class="more-menu-link" href="https://discord.gg/tPGBesvz5G" target="_blank" rel="noopener"><i class="feather-sm me-2" data-feather="message-square"></i> Discord</a>
                        </div>
                    </div>

                    <div class="more-menu-cat">
                        <button type="button" class="more-menu-cat-head" aria-expanded="false">
                            <span class="more-menu-cat-icon"><i class="feather-sm" data-feather="tool"></i></span>
                            <span class="more-menu-cat-title">{{ __('Ferramentas') }}</span>
                            <i class="more-menu-cat-chevron" data-feather="chevron-down"></i>
                        </button>
                        <div class="more-menu-cat-body" hidden>
                            <a class="more-menu-link" href="{{ route('cheats.manage') }}"><i class="feather-sm me-2" data-feather="zap"></i> Cheats</a>
                            @if(auth()->check() && auth()->user()->isSuperAdmin())
                            <a class="more-menu-link" href="{{ route('translations.manage') }}"><i class="feather-sm me-2" data-feather="globe"></i> {{ __('Traduções') }}</a>
                            @endif
                        </div>
                    </div>

                    <div class="more-menu-cat">
                        <button type="button" class="more-menu-cat-head" aria-expanded="false">
                            <span class="more-menu-cat-icon"><i class="feather-sm" data-feather="globe"></i></span>
                            <span class="more-menu-cat-title">{{ __('Idioma') }}</span>
                            <i class="more-menu-cat-chevron" data-feather="chevron-down"></i>
                        </button>
                        <div class="more-menu-cat-body" hidden>
                            @foreach(['pt' => 'Português', 'en' => 'English', 'es' => 'Español', 'fr' => 'Français', 'de' => 'Deutsch', 'it' => 'Italiano'] as $lc => $lname)
                            <a class="more-menu-link {{ app()->getLocale() === $lc ? 'active' : '' }}" href="{{ route('change.lang', $lc) }}"><i class="feather-sm me-2" data-feather="{{ app()->getLocale() === $lc ? 'check' : 'globe' }}"></i> {{ $lname }}</a>
                            @endforeach
                        </div>
                    </div>

                    {{-- Admin colapsado numa única tela: o Dashboard agrega os módulos por permissão do usuário. --}}
                    @if($adminSections->isNotEmpty())
                        <div class="more-menu-admin-sep">{{ __('Administração') }}</div>
                        <a class="more-menu-link more-menu-link-admin" href="{{ route('admin.dashboard') }}">
                            <i class="feather-sm me-2" data-feather="grid"></i> {{ __('Dashboard') }}
                        </a>
                    @endif
                </div>
            </div>

            <div class="more-menu-divider"></div>
            <div class="more-menu-footer">
                <a class="more-menu-link more-menu-link-danger" href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form-mobile').submit();">
                    <i class="feather-sm me-2" data-feather="log-out"></i> {{ __('Sair') }}
                </a>
                <form id="logout-form-mobile" action="{{ route('logout') }}" method="POST" class="d-none">
                    @csrf
                </form>
            </div>
        </div>
    </div>
</div>

<style>
    :root {
        --nps-mobile-bottom-nav-height: 62px;
        /* nav fixa app-like: reserva espaço no rodapé pra o conteúdo NUNCA passar por baixo */
        --nps-mobile-bottom-nav-space: calc(70px + env(safe-area-inset-bottom));
    }

    /* CSS para Mobile Bottom Nav */
    .mobile-bottom-nav {
        position: fixed;         /* sempre visível no rodapé, mas o conteúdo reserva espaço (não sobrepõe) */
        bottom: 0; left: 0; right: 0;
        z-index: 10040;
        background: #ffffff;
        border-top: 1px solid #e2e8f0;
        display: flex;
        justify-content: space-around;
        align-items: center;
        height: calc(var(--nps-mobile-bottom-nav-height) + env(safe-area-inset-bottom));
        padding-bottom: env(safe-area-inset-bottom);
        box-shadow: 0 -4px 20px rgba(0,0,0,0.08);
        overflow: visible;
        transform: none !important;
        filter: none !important;
        will-change: auto !important;
    }

    .mobile-bottom-nav .nav-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        color: #64748b;
        text-decoration: none;
        font-size: 11px;
        font-weight: 500;
        flex: 1; /* Distribuição igual */
        height: 100%;
        position: relative;
        cursor: pointer;
        min-width: 0;
    }

    .mobile-bottom-nav .nav-item-button {
        appearance: none;
        background: transparent;
        border: 0;
        color: inherit;
        display: flex;
        flex: 1;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 0;
        width: 100%;
        height: 100%;
        padding: 0 .1rem;
        font: inherit;
        line-height: inherit;
    }

    .mobile-bottom-nav .more-menu-badge {
        position: absolute;
        top: 7px;
        right: 8px;
        min-width: 17px;
        height: 17px;
        padding: 0 4px;
        border-radius: 999px;
        background: #ffedf0;
        color: #b42318;
        border: 1px solid rgba(255,255,255,.7);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: .64rem;
        font-weight: 800;
        line-height: 1;
    }

    /* Ícones normais */
    .mobile-bottom-nav .nav-item svg,
    .mobile-bottom-nav .nav-item i {
        width: 22px;
        height: 22px;
        margin-bottom: 5px;
        transition: all 0.2s ease;
    }

    /* Item Ativo */
    .mobile-bottom-nav .nav-item.active {
        color: #2962ff;
    }
    .mobile-bottom-nav .nav-item.active svg,
    .mobile-bottom-nav .nav-item.active i {
        transform: translateY(-2px);
        stroke-width: 2.5px;
    }

    .supporter-dot {
        width: 10px;
        height: 10px;
        background: #22c55e;
        border-radius: 50%;
        border: 2px solid #fff;
        box-shadow: 0 0 10px rgba(34, 197, 94, 0.4);
    }

    /* === BOTÃO DE SCAN CENTRAL === */
    .mobile-bottom-nav .scan-button {
        overflow: visible; /* Permite sair da caixa */
    }

    .mobile-bottom-nav .scan-button .scan-circle {
        position: absolute;
        top: -25px; /* Sobe para fora da barra */
        left: 50%;
        transform: translateX(-50%);
        background: #2962ff;
        width: 58px; /* Tamanho maior */
        height: 58px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        box-shadow: 0 8px 20px rgba(41, 98, 255, 0.5); /* Sombra difusa */
        border: 4px solid #fff; /* Borda grossa pra cortar a barra */
        transition: all 0.2s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        overflow: visible;
    }

    /* Hover/Active no botão scan */
    .mobile-bottom-nav .scan-button:active .scan-circle {
        transform: translateX(-50%) scale(0.95);
        box-shadow: 0 2px 10px rgba(41, 98, 255, 0.4);
    }

    .mobile-bottom-nav .scan-button i {
        font-size: 26px;
        width: auto !important;
        height: auto !important;
        margin: 0 !important;
        color: #ffffff !important;
        line-height: 1;
        display: block;
    }

    .mobile-bottom-nav .scan-button span {
        margin-top: 28px; /* Empurra o texto pra baixo pra não ficar em cima da bola */
        display: block;
    }

    /* === Menu 'Outros' (More) === */
    .mobile-bottom-nav .more-menu-panel {
        position: fixed;
        right: .5rem;
        left: .5rem;
        bottom: calc(74px + env(safe-area-inset-bottom));   /* logo acima da barra fixa */
        width: auto;
        max-width: calc(100vw - 1rem);
        padding: .75rem;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 1rem;
        box-shadow: 0 20px 45px rgba(15, 23, 42, .18);
        z-index: 10060;
        overflow: hidden;
        max-height: min(70vh, 640px);
        overflow-y: auto;
    }

    .mobile-bottom-nav .more-menu-panel.has-admin {
        width: auto;
        max-width: calc(100vw - 1rem);
    }

    .mobile-bottom-nav .more-menu-columns {
        display: block;
        width: 100%;
    }

    .mobile-bottom-nav .more-menu-columns.has-admin {
        display: block; /* mobile: empilha em 1 coluna (era flex 2 colunas apertadas) */
    }

    .mobile-bottom-nav .more-menu-column {
        min-width: 0;
        width: 100%;
    }

    .mobile-bottom-nav .more-menu-column-admin {
        flex: none;
        width: 100%;
        max-width: 100%;
        padding-right: 0;
        border-right: none;
        border-top: 1px solid #e2e8f0;
        margin-top: .75rem;
        padding-top: .5rem;
    }

    .mobile-bottom-nav .more-menu-column-main {
        flex: none;
        width: 100%;
        max-width: 100%;
        min-width: 0;
    }

    .mobile-bottom-nav .more-menu-heading {
        padding: 0 .35rem .4rem;
        font-size: .8rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .05em;
        color: #0f172a;
    }

    .mobile-bottom-nav .more-menu-subheading {
        padding: .5rem .35rem .25rem;
        font-size: .72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: #64748b;
    }

    .mobile-bottom-nav .more-menu-link {
        display: flex;
        align-items: flex-start;
        min-height: 48px;
        padding: .6rem .65rem;
        border-radius: .8rem;
        color: #0f172a;
        text-decoration: none;
        white-space: normal;
        line-height: 1.25;
        font-size: .86rem;
        gap: .25rem;
    }

    .mobile-bottom-nav .more-menu-link-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 22px;
        height: 22px;
        padding: 0 .35rem;
        border-radius: 999px;
        background: rgba(230, 0, 18, .08);
        color: #e60012;
        font-size: .72rem;
        font-weight: 800;
        line-height: 1;
    }

    .mobile-bottom-nav .more-menu-link:hover,
    .mobile-bottom-nav .more-menu-link:focus {
        background: #f8fafc;
        color: #e60012;
    }

    .mobile-bottom-nav .more-menu-link-danger {
        color: #dc2626;
    }

    .mobile-bottom-nav .more-menu-divider {
        height: 1px;
        margin: .5rem 0;
        background: #e2e8f0;
    }

    .mobile-bottom-nav .more-menu-footer {
        width: 100%;
    }

    body[data-theme="dark"] .mobile-bottom-nav {
        background: var(--nps-theme-surface);
        border-top-color: var(--nps-theme-border);
        box-shadow: 0 -8px 24px rgba(0, 0, 0, 0.35);
    }

    body[data-theme="dark"] .mobile-bottom-nav .nav-item,
    body[data-theme="dark"] .mobile-bottom-nav .nav-item-button {
        color: var(--nps-theme-text-soft);
    }

    body[data-theme="dark"] .mobile-bottom-nav .nav-item.active {
        color: #9fd0ff;
    }

    body[data-theme="dark"] .mobile-bottom-nav .scan-button .scan-circle {
        border-color: var(--nps-theme-surface);
        box-shadow: 0 8px 20px rgba(20, 86, 194, 0.5);
        background: linear-gradient(135deg, #1456c2 0%, #2f7de1 100%);
    }

    body[data-theme="dark"] .mobile-bottom-nav .more-menu-panel {
        background: var(--nps-theme-surface);
        border-color: var(--nps-theme-border);
        box-shadow: 0 20px 45px rgba(0, 0, 0, 0.45);
    }

    body[data-theme="dark"] .mobile-bottom-nav .more-menu-column-admin {
        border-right-color: var(--nps-theme-border);
    }

    body[data-theme="dark"] .mobile-bottom-nav .more-menu-heading {
        color: var(--nps-theme-text);
    }

    body[data-theme="dark"] .mobile-bottom-nav .more-menu-subheading {
        color: var(--nps-theme-text-soft);
    }

    body[data-theme="dark"] .mobile-bottom-nav .more-menu-link {
        color: var(--nps-theme-text);
    }

    body[data-theme="dark"] .mobile-bottom-nav .more-menu-link:hover,
    body[data-theme="dark"] .mobile-bottom-nav .more-menu-link:focus {
        background: var(--nps-theme-surface-soft);
        color: #9fd0ff;
    }

    body[data-theme="dark"] .mobile-bottom-nav .more-menu-divider {
        background: var(--nps-theme-border);
    }

    /* Esconder Sidebar no Mobile (App Like) */
    @media (max-width: 767.98px) {
        .mobile-bottom-nav {
            width: 100%;
            max-width: 100vw;
            overflow: visible;
        }

        .mobile-bottom-nav .nav-item {
            min-width: 0;
            padding: 0 .1rem;
        }

        .mobile-bottom-nav .nav-item > span,
        .mobile-bottom-nav .nav-item-button span {
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .mobile-bottom-nav .more-menu-panel {
            right: .5rem !important;
            left: .5rem !important;
            max-width: calc(100vw - 1rem) !important;
        }

        /* Sidebar container */
        .left-sidebar {
            display: none !important;
        }
        /* Page wrapper full width + espaço reservado pra nav fixa não sobrepor o conteúdo */
        #main-wrapper .page-wrapper {
            margin-left: 0 !important;
            padding-bottom: var(--nps-mobile-bottom-nav-space) !important;
        }
        /* Remove o botão de toggle da sidebar no header já que não tem sidebar */
        .nav-toggler, .sidebartoggler {
            display: none !important;
        }
        /* Ajuste fino do logo se precisar */
        header.topbar .navbar-header {
            width: 100% !important;
            justify-content: center;
        }
    }

    /* === Redesenho Switch (light + dark) === */
    .mobile-bottom-nav { border-top-left-radius: 22px; border-top-right-radius: 22px; }
    .mobile-bottom-nav a.nav-item:not(.scan-button) > i,
    .mobile-bottom-nav a.nav-item:not(.scan-button) > svg,
    .mobile-bottom-nav a.nav-item:not(.scan-button) > span { position: relative; z-index: 1; }
    .mobile-bottom-nav a.nav-item:not(.scan-button)::before {
        content: ''; position: absolute; top: 6px; left: 50%;
        transform: translateX(-50%) scale(.7);
        width: 48px; height: 32px; border-radius: 13px; background: transparent;
        transition: background .18s ease, transform .18s ease; z-index: 0;
    }
    .mobile-bottom-nav a.nav-item.active:not(.scan-button) { color: #e60012; }
    .mobile-bottom-nav a.nav-item.active:not(.scan-button)::before {
        background: rgba(230, 0, 18, .12); transform: translateX(-50%) scale(1);
    }
    .mobile-bottom-nav a.nav-item.active:not(.scan-button) i,
    .mobile-bottom-nav a.nav-item.active:not(.scan-button) svg { transform: translateY(-2px); }

    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .mobile-bottom-nav {
        background: #11151c; border-top-color: rgba(255, 255, 255, .08);
        box-shadow: 0 -6px 26px rgba(0, 0, 0, .45);
    }
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .mobile-bottom-nav .nav-item { color: #aeb9c8; }
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .mobile-bottom-nav a.nav-item.active:not(.scan-button) { color: #ff6b6b; }
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .mobile-bottom-nav a.nav-item.active:not(.scan-button)::before { background: rgba(230, 0, 18, .24); }
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .mobile-bottom-nav .more-menu-badge { background: rgba(230, 0, 18, .2); color: #ffb4b4; border-color: rgba(255, 255, 255, .1); }

    /* Barra fixa app-like: encostada no rodapé, cantos superiores arredondados */
    .mobile-bottom-nav {
        height: calc(62px + env(safe-area-inset-bottom));
        border-radius: 18px 18px 0 0;
        border: 1px solid #e8edf4; border-bottom: 0;
        box-shadow: 0 -8px 24px rgba(15, 23, 42, .12);
    }
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .mobile-bottom-nav { border-color: rgba(255, 255, 255, .08); }

    /* ===== Cards de categoria (estilo Nintendo) no painel "Outros" ===== */
    .mobile-bottom-nav .more-menu-cat { margin-bottom: .55rem; }
    .mobile-bottom-nav .more-menu-cat-head {
        display: flex; align-items: center; gap: .7rem; width: 100%;
        background: #fff; border: 1px solid #e8edf4; border-radius: 16px;
        padding: .85rem 1rem; cursor: pointer; text-align: left;
        font-weight: 800; color: #0f172a; font-size: .98rem;
        transition: background .12s ease, border-color .12s ease, box-shadow .12s ease;
    }
    .mobile-bottom-nav .more-menu-cat-head:hover { border-color: #dbe4f1; box-shadow: 0 6px 16px rgba(15,23,42,.06); }
    .mobile-bottom-nav .more-menu-cat-icon {
        display: inline-flex; align-items: center; justify-content: center;
        width: 2rem; height: 2rem; flex: 0 0 auto; border-radius: 10px;
        background: rgba(230,0,18,.08); color: #e60012;
    }
    .mobile-bottom-nav .more-menu-cat-icon .feather-sm { width: 18px; height: 18px; }
    .mobile-bottom-nav .more-menu-cat-title { flex: 1 1 auto; }
    .mobile-bottom-nav .more-menu-cat-chevron { width: 18px; height: 18px; color: #94a3b8; transition: transform .18s ease; flex: 0 0 auto; }
    .mobile-bottom-nav .more-menu-cat.is-open .more-menu-cat-chevron { transform: rotate(180deg); }
    /* Card em destaque (primário, estilo "Jogos" vermelho) */
    .mobile-bottom-nav .more-menu-cat.is-primary .more-menu-cat-head { background: #e60012; border-color: #e60012; color: #fff; }
    .mobile-bottom-nav .more-menu-cat.is-primary .more-menu-cat-icon { background: rgba(255,255,255,.2); color: #fff; }
    .mobile-bottom-nav .more-menu-cat.is-primary .more-menu-cat-chevron { color: rgba(255,255,255,.85); }
    /* Corpo (itens) — recuado, aparece ao abrir */
    .mobile-bottom-nav .more-menu-cat-body { padding: .35rem .25rem .1rem; display: flex; flex-direction: column; }
    .mobile-bottom-nav .more-menu-cat-body[hidden] { display: none; }
    /* Separador + cards de admin (abaixo das categorias de usuário) */
    .mobile-bottom-nav .more-menu-admin-sep { display: flex; align-items: center; gap: .5rem; margin: 1rem .1rem .55rem; font-size: .68rem; text-transform: uppercase; letter-spacing: .12em; font-weight: 800; color: #94a3b8; }
    .mobile-bottom-nav .more-menu-admin-sep::after { content: ""; flex: 1 1 auto; height: 1px; background: #e8edf4; }
    .mobile-bottom-nav .more-menu-cat-admin .more-menu-cat-icon { background: rgba(100,116,139,.14); color: #64748b; }
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .mobile-bottom-nav .more-menu-admin-sep::after { background: #334155; }
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .mobile-bottom-nav .more-menu-cat-head { background: #1e293b; border-color: #334155; color: #eef2f7; }
    :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .mobile-bottom-nav .more-menu-cat.is-primary .more-menu-cat-head { background: #e60012; border-color: #e60012; }
</style>
<script>
    // Accordion dos cards de categoria do painel "Outros".
    // Capture phase (true): o painel faz stopPropagation no bubble, então um
    // listener bubble no document nunca receberia o clique nos cards. Capture
    // dispara antes, garantindo a expansão no mobile.
    (function () {
        document.addEventListener('click', function (ev) {
            const head = ev.target.closest('.mobile-bottom-nav .more-menu-cat-head');
            if (!head) return;
            ev.preventDefault();
            const cat = head.closest('.more-menu-cat');
            const body = cat && cat.querySelector('.more-menu-cat-body');
            if (!body) return;
            const willOpen = !cat.classList.contains('is-open');
            // Single-open: fecha todas as outras seções ao abrir esta.
            const scope = cat.closest('.more-menu-panel') || document;
            scope.querySelectorAll('.more-menu-cat.is-open').forEach(function (other) {
                if (other === cat) return;
                other.classList.remove('is-open');
                const ob = other.querySelector('.more-menu-cat-body');
                if (ob) ob.hidden = true;
                const oh = other.querySelector('.more-menu-cat-head');
                if (oh) oh.setAttribute('aria-expanded', 'false');
            });
            cat.classList.toggle('is-open', willOpen);
            body.hidden = !willOpen;
            head.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        }, true);
    })();
</script>
<script>
    (function () {
        const trigger = document.getElementById('more-menu-trigger');
        if (!trigger) return;

        const button = trigger.querySelector('.more-menu-toggle');
        const panel = document.getElementById('mobile-more-panel');
        if (!button || !panel) return;

        const openPanel = function () {
            trigger.classList.add('is-open');
            panel.hidden = false;
            button.setAttribute('aria-expanded', 'true');
            if (window.NPS && typeof window.NPS.safeFeatherReplace === 'function') {
                window.NPS.safeFeatherReplace(panel);
            }
        };

        const closePanel = function () {
            trigger.classList.remove('is-open');
            panel.hidden = true;
            button.setAttribute('aria-expanded', 'false');
        };

        button.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            if (trigger.classList.contains('is-open')) {
                closePanel();
            } else {
                openPanel();
            }
        });

        panel.addEventListener('click', function (event) {
            event.stopPropagation();
        });

        document.addEventListener('click', function (event) {
            if (!trigger.contains(event.target)) {
                closePanel();
            }
        });

        window.addEventListener('resize', closePanel);
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closePanel();
            }
        });
    })();
</script>
<script>
    /* iOS Safari: a barra dinâmica do navegador desloca o viewport visível e o
       nav fixo (bottom:0) parece "rolar"/sumir atrás da barra. Reposiciona via
       Visual Viewport pra ficar sempre colado na base VISÍVEL. Usa `bottom`
       (não transform — transform no nav quebraria o painel "Outros" fixo filho). */
    (function () {
        var nav = document.querySelector('.mobile-bottom-nav');
        var vv = window.visualViewport;
        if (!nav || !vv) return;
        var raf = null;
        function apply() {
            raf = null;
            var offset = Math.round(window.innerHeight - vv.height - vv.offsetTop);
            nav.style.bottom = offset > 1 ? offset + 'px' : '';
        }
        function sync() { if (raf === null) raf = requestAnimationFrame(apply); }
        vv.addEventListener('resize', sync);
        vv.addEventListener('scroll', sync);
        window.addEventListener('orientationchange', sync);
        sync();
    })();
</script>
<script>
(function () {
    if (localStorage.getItem('nps_nav_sound') === 'off') return;
    var ctx = null;
    function blip() {
        try {
            ctx = ctx || new (window.AudioContext || window.webkitAudioContext)();
            if (ctx.state === 'suspended') { ctx.resume(); }
            var o = ctx.createOscillator(), g = ctx.createGain();
            o.type = 'triangle';
            o.frequency.setValueAtTime(680, ctx.currentTime);
            g.gain.setValueAtTime(0.0001, ctx.currentTime);
            g.gain.exponentialRampToValueAtTime(0.06, ctx.currentTime + 0.012);
            g.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.12);
            o.connect(g).connect(ctx.destination);
            o.start();
            o.stop(ctx.currentTime + 0.13);
        } catch (e) {}
    }
    document.querySelectorAll('.mobile-bottom-nav a.nav-item, .mobile-bottom-nav .nav-item-button').forEach(function (el) {
        el.addEventListener('pointerdown', blip, { passive: true });
    });
})();
</script>
