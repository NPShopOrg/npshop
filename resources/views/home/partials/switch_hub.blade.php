@php
    $hubGames = ($recentGames ?? collect())->take(8);
    $hubUser = auth()->user();
@endphp

@once
    <style>
        /* Tema claro (padrão) */
        .switch-hub {
            --hub-accent: #e60012;
            --hub-bg: radial-gradient(130% 120% at 0% 0%, rgba(230, 0, 18, .10), transparent 45%), linear-gradient(160deg, #ffffff 0%, #f4f7fb 75%);
            --hub-text: #0f172a;
            --hub-muted: #64748b;
            --hub-faint: #94a3b8;
            --hub-border: #e8edf4;
            --hub-pill: #f1f5f9;
            --hub-pill-border: #e2e8f0;
            --hub-hover: rgba(15, 23, 42, .05);
            --hub-rule: #eef2f7;
            --hub-tile-bg: #e9eef5;
            --hub-dot-ring: #f4f7fb;
            --hub-shadow: 0 16px 40px rgba(15, 23, 42, .10);

            border-radius: 26px;
            padding: 1.4rem 1.5rem 1.6rem;
            margin-bottom: 1.5rem;
            color: var(--hub-text);
            background: var(--hub-bg);
            box-shadow: var(--hub-shadow);
            border: 1px solid var(--hub-border);
        }
        /* Tema escuro */
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .switch-hub {
            --hub-bg: radial-gradient(130% 120% at 0% 0%, rgba(230, 0, 18, .22), transparent 45%), linear-gradient(160deg, #1c2230 0%, #12151c 70%);
            --hub-text: #eef2f7;
            --hub-muted: #aeb9c8;
            --hub-faint: #8b97a8;
            --hub-border: rgba(255, 255, 255, .08);
            --hub-pill: rgba(255, 255, 255, .07);
            --hub-pill-border: rgba(255, 255, 255, .1);
            --hub-hover: rgba(255, 255, 255, .07);
            --hub-rule: rgba(255, 255, 255, .05);
            --hub-tile-bg: #0b0e13;
            --hub-dot-ring: #161b25;
            --hub-shadow: 0 24px 54px rgba(8, 11, 18, .35);
            border-color: var(--hub-border);
        }

        .switch-hub-bar { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1.1rem; }
        .switch-hub-bar .hb-title { font-size: 1.05rem; font-weight: 800; letter-spacing: -.01em; display: flex; align-items: center; gap: .55rem; }
        .switch-hub-bar .hb-title i { color: var(--hub-accent); }
        .hb-profile { display: flex; align-items: center; gap: .5rem; color: var(--hub-text); text-decoration: none; padding: .3rem .6rem; border-radius: 999px; background: var(--hub-pill); border: 1px solid var(--hub-pill-border); transition: filter .15s ease; }
        .hb-profile:hover { filter: brightness(.96); color: var(--hub-text); }
        .hb-profile img { width: 28px; height: 28px; border-radius: 999px; object-fit: cover; }
        .hb-profile span { font-size: .82rem; font-weight: 600; }

        .hub-rail { display: flex; gap: .85rem; overflow-x: auto; padding: .2rem .1rem 1rem; scroll-snap-type: x mandatory; }
        .hub-rail::-webkit-scrollbar { height: 6px; }
        .hub-rail::-webkit-scrollbar-thumb { background: var(--hub-pill-border); border-radius: 999px; }
        .hub-tile { flex: 0 0 auto; width: 116px; scroll-snap-align: start; text-decoration: none; color: var(--hub-muted); }
        .hub-tile-art { width: 116px; height: 116px; border-radius: 18px; overflow: hidden; background: var(--hub-tile-bg); border: 2px solid transparent; transition: transform .16s ease, border-color .16s ease, box-shadow .16s ease; }
        .hub-tile-art img { width: 100%; height: 100%; object-fit: cover; }
        .hub-tile:hover .hub-tile-art, .hub-tile:focus-visible .hub-tile-art { transform: translateY(-4px); border-color: var(--hub-accent); box-shadow: 0 12px 26px rgba(230, 0, 18, .35); }
        .hub-tile span { display: block; font-size: .74rem; margin-top: .45rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

        /* Atalho para o board social dedicado (Notícias + Atividade dos amigos) */
        .hub-social-cta { display: flex; align-items: center; gap: .85rem; padding: .85rem 1rem; border-radius: 16px; text-decoration: none; color: var(--hub-text); background: var(--hub-pill); border: 1px solid var(--hub-pill-border); transition: filter .15s ease, transform .15s ease; }
        .hub-social-cta:hover { filter: brightness(.97); transform: translateY(-1px); color: var(--hub-text); }
        .hub-social-cta-ic { width: 38px; height: 38px; border-radius: 11px; display: grid; place-items: center; color: #fff; font-size: 1.05rem; background: linear-gradient(135deg, #e60012, #ff5a3c); flex: 0 0 auto; }
        .hub-social-cta-tx { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; }
        .hub-social-cta-tx b { font-size: .92rem; font-weight: 800; }
        .hub-social-cta-tx small { color: var(--hub-faint); font-size: .76rem; }
        .hub-social-cta-arrow { color: var(--hub-faint); flex: 0 0 auto; }

        /* Barra de saudação estilo Home do Switch */
        .hb-greet { display: flex; align-items: center; gap: .7rem; min-width: 0; }
        .hb-greet-av { width: 46px; height: 46px; border-radius: 999px; object-fit: cover; border: 2px solid var(--hub-pill-border); flex: 0 0 auto; }
        .hb-greet-hi { font-size: 1.18rem; font-weight: 900; letter-spacing: -.01em; color: var(--hub-text); line-height: 1.1; }
        .hb-greet-sub { font-size: .76rem; color: var(--hub-faint); font-weight: 600; text-transform: capitalize; }
        .hb-clock { margin-left: .2rem; font-size: 1.05rem; font-weight: 800; color: var(--hub-muted); font-variant-numeric: tabular-nums; padding: .25rem .7rem; border-radius: 999px; background: var(--hub-pill); border: 1px solid var(--hub-pill-border); }
        @media (max-width: 575px) {
            .hb-clock { display: none; }
            .hb-greet-hi { font-size: 1.02rem; }
            /* Empilha: saudação em cima, pills numa linha própria abaixo (sem sobrepor) */
            .switch-hub-bar { flex-direction: column; align-items: stretch; gap: .75rem; }
            .switch-hub-bar > .hb-greet { min-width: 0; }
            .switch-hub-bar > .hb-greet .hb-greet-hi,
            .switch-hub-bar > .hb-greet .hb-greet-sub { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .switch-hub-bar > .d-flex { width: 100%; justify-content: space-between; gap: .5rem; }
            .switch-hub-bar .hb-profile { flex: 1 1 0; min-width: 0; justify-content: center; }
            .switch-hub-bar .hb-profile span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        }

        /* Trilha de jogos "feature" (linha grande estilo Home do Switch) */
        .hub-rail-label { font-size: .82rem; font-weight: 800; color: var(--hub-text); display: flex; align-items: center; gap: .45rem; margin: .2rem 0 .65rem; }
        .hub-rail-label i { color: var(--hub-accent); }
        .hub-rail-label a { margin-left: auto; font-size: .72rem; font-weight: 700; color: var(--hub-muted); text-decoration: none; }
        .hub-rail-label a:hover { color: var(--hub-accent); }
        .hub-rail-feature .hub-tile, .hub-rail-feature .hub-tile-art { width: 152px; }
        .hub-rail-feature .hub-tile-art { height: 152px; border-radius: 22px; box-shadow: 0 12px 28px rgba(15, 23, 42, .16); }
        .hub-rail-feature .hub-tile span { font-size: .8rem; font-weight: 700; color: var(--hub-text); }

        @media (max-width: 575px) { .switch-hub { padding: 1.1rem; border-radius: 20px; } .hub-tile, .hub-tile-art { width: 96px; } .hub-tile-art { height: 96px; } .hub-rail-feature .hub-tile, .hub-rail-feature .hub-tile-art { width: 126px; } .hub-rail-feature .hub-tile-art { height: 126px; } }
    </style>
@endonce

<section class="switch-hub" aria-label="{{ __('Hub') }}">
    @php
        $hubHour = (int) now()->format('G');
        $hubGreet = $hubHour < 12 ? __('Bom dia') : ($hubHour < 18 ? __('Boa tarde') : __('Boa noite'));
        $hubFirst = $hubUser ? (explode(' ', trim((string) $hubUser->name))[0] ?? '') : '';
    @endphp
    <div class="switch-hub-bar">
        <div class="hb-greet">
            @if($hubUser)
                <img class="hb-greet-av" src="{{ $hubUser->avatar_url ?? asset('assets/logo.png') }}" alt="" onerror="this.src='{{ asset('assets/logo.png') }}'">
            @endif
            <div style="min-width:0">
                <div class="hb-greet-hi">{{ $hubGreet }}{{ $hubFirst !== '' ? ', ' . $hubFirst : '' }} 👋</div>
                <div class="hb-greet-sub">{{ now()->translatedFormat('l, d \d\e F') }}</div>
            </div>
            <span class="hb-clock" data-hub-clock>{{ now()->format('H:i') }}</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a class="hb-profile" href="{{ route('wishlist.index') }}">
                <i class="bi bi-heart-fill"></i><span>{{ __('Desejos') }}</span>
            </a>
            <a class="hb-profile" href="{{ route('friends.index') }}">
                <i class="bi bi-people-fill"></i><span>{{ __('Amigos') }}</span>
            </a>
            @if($hubUser)
                <a class="hb-profile" href="{{ route('player.profile', $hubUser->id) }}">
                    <img src="{{ $hubUser->avatar_url ?? asset('assets/logo.png') }}" alt="{{ $hubUser->name }}"
                         onerror="this.src='{{ asset('assets/logo.png') }}'">
                    <span>{{ __('Perfil') }}</span>
                </a>
            @endif
        </div>
    </div>

    @if($hubGames->isNotEmpty())
        <div class="hub-rail-label">
            <i class="bi bi-controller"></i>{{ __('Seu catálogo pessoal') }}
            <a href="{{ route('shares.community') }}">{{ __('Ver tudo') }} <i class="bi bi-chevron-right"></i></a>
        </div>
        <div class="hub-rail hub-rail-feature">
            @foreach($hubGames as $g)
                <a class="hub-tile" href="{{ isset($g->id) ? route('game.show', $g->id) : '#' }}" title="{{ $g->title ?? '' }}">
                    <div class="hub-tile-art">
                        <img src="{{ $g->image_url ?? ($g->image ?? asset('assets/nogameimage.jpg')) }}" alt="{{ $g->title ?? '' }}"
                             loading="lazy" onerror="this.src='{{ asset('assets/nogameimage.jpg') }}'">
                    </div>
                    <span>{{ $g->title ?? $g->titleid ?? '—' }}</span>
                </a>
            @endforeach
        </div>
    @endif

    @php $hubNew = ($recentCatalogGames ?? collect())->take(10); @endphp
    @if($hubNew->isNotEmpty())
        <div class="hub-feed-head">{{ __('Novidades no catálogo') }}</div>
        <div class="hub-rail">
            @foreach($hubNew as $g)
                @php
                    $hubNewImg = nps_resolve_game_assets($g->titleid ?? null, $g->console ?? 'Switch', $g->image ?? '', $g->banner ?? '')['image'];
                    $hubNewName = \App\Models\Game::resolveTitleByTitleId($g->titleid ?? null, $g->title ?? null);
                @endphp
                <a class="hub-tile" href="{{ route('shares.community.show', ['titleId' => $g->titleid]) }}" title="{{ $hubNewName }}">
                    <div class="hub-tile-art">
                        <img src="{{ $hubNewImg }}" alt="{{ $hubNewName }}"
                             loading="lazy" onerror="this.src='{{ asset('assets/nogameimage.jpg') }}'">
                    </div>
                    <span>{{ $hubNewName }}</span>
                </a>
            @endforeach
        </div>
    @endif

    <a class="hub-social-cta" href="{{ route('social.index') }}">
        <span class="hub-social-cta-ic"><i class="bi bi-rss-fill"></i></span>
        <span class="hub-social-cta-tx">
            <b>{{ __('Novidades e amigos') }}</b>
            <small>{{ __('Notícias da NPShop e a atividade da sua rede') }}</small>
        </span>
        <i class="bi bi-chevron-right hub-social-cta-arrow"></i>
    </a>
</section>

@once
<script>
// Relógio ao vivo (Home do Switch)
(function () {
    var el = document.querySelector('[data-hub-clock]');
    if (!el) return;
    function tick() {
        var d = new Date();
        el.textContent = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    }
    tick();
    setInterval(tick, 15000);
})();
</script>
@endonce
