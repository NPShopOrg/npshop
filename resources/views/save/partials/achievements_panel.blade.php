@php
    /**
     * Painel de progresso + conquistas de um título.
     * Espera $achievements = resultado de SaveAchievementAggregator::forTitle()
     *   ['context' => ['progress_percent' => ?int, ...], 'achievements' => [...]]
     */
    $ctx = is_array($achievements['context'] ?? null) ? $achievements['context'] : [];
    $ach = is_array($achievements['achievements'] ?? null) ? $achievements['achievements'] : [];
    $progress = $ctx['progress_percent'] ?? null;
    $hasProgress = $progress !== null;
    $progressInt = (int) ($progress ?? 0);
    $earned = is_array($ach['earned'] ?? null) ? $ach['earned'] : [];
    $locked = is_array($ach['locked'] ?? null) ? $ach['locked'] : [];
    $earnedCount = (int) ($ach['earned_count'] ?? 0);
    $totalCount = (int) ($ach['total_count'] ?? 0);
    $achPercent = (int) ($ach['percent'] ?? 0);
    $ordered = array_merge($earned, $locked);
    $tierLabels = ['bronze' => __('Bronze'), 'silver' => __('Prata'), 'gold' => __('Ouro'), 'platinum' => __('Platina')];
@endphp

@once
    <style>
        .save-ach-panel {
            --ach-accent: #e60012;
            border: 1px solid #e8edf4;
            border-radius: 22px;
            background:
                radial-gradient(120% 90% at 100% 0%, rgba(230, 0, 18, .06), transparent 46%),
                linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            box-shadow: 0 16px 40px rgba(15, 23, 42, .07);
            padding: 1.4rem 1.5rem;
        }
        .save-ach-top { display: flex; gap: 1.4rem; align-items: center; flex-wrap: wrap; }
        .save-ach-ring {
            --p: 0;
            flex: 0 0 auto;
            width: 116px; height: 116px;
            border-radius: 999px;
            display: grid; place-items: center;
            background: conic-gradient(var(--ach-accent) calc(var(--p) * 1%), #e9eef5 0);
            position: relative;
        }
        .save-ach-ring::after { content: ''; position: absolute; inset: 10px; border-radius: 999px; background: #fff; box-shadow: inset 0 1px 3px rgba(15,23,42,.08); }
        .save-ach-ring-inner { position: relative; z-index: 1; text-align: center; line-height: 1; }
        .save-ach-ring-inner .pct { display: block; font-size: 1.7rem; font-weight: 800; color: #0f172a; letter-spacing: -.02em; }
        .save-ach-ring-inner .lbl { display: block; font-size: .62rem; font-weight: 700; text-transform: uppercase; letter-spacing: .12em; color: #94a3b8; margin-top: .2rem; }
        .save-ach-ring.is-empty { background: #eef2f7; }
        .save-ach-ring.is-empty .pct { color: #cbd5e1; }
        .save-ach-head { flex: 1 1 240px; min-width: 220px; }
        .save-ach-head h3 { font-size: 1.05rem; font-weight: 800; margin: 0 0 .15rem; color: #0f172a; }
        .save-ach-head .save-ach-count { font-size: .85rem; color: #475569; font-weight: 600; }
        .save-ach-head .save-ach-count b { color: var(--ach-accent); }
        .save-ach-bar { height: 8px; border-radius: 999px; background: #e9eef5; overflow: hidden; margin: .6rem 0 .5rem; }
        .save-ach-bar > span { display: block; height: 100%; border-radius: 999px; background: linear-gradient(90deg, #e60012, #ff5a3c); transition: width .5s ease; }
        .save-ach-sub { font-size: .8rem; color: #94a3b8; margin: 0; }
        .save-ach-panel .save-ach-grid { margin-top: 1.2rem; }
        @media (max-width: 575px) { .save-ach-panel { padding: 1.1rem; } }

        /* Tema escuro */
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-panel {
            background:
                radial-gradient(120% 90% at 100% 0%, rgba(230, 0, 18, .14), transparent 46%),
                linear-gradient(180deg, #161b25 0%, #12151c 100%);
            border-color: rgba(255, 255, 255, .08);
            box-shadow: 0 16px 40px rgba(8, 11, 18, .35);
        }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-ring { background: conic-gradient(var(--ach-accent) calc(var(--p) * 1%), rgba(255, 255, 255, .12) 0); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-ring::after { background: #12151c; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-ring-inner .pct { color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-ring.is-empty { background: rgba(255, 255, 255, .08); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-ring.is-empty .pct { color: #5b6677; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-head h3 { color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-head .save-ach-count { color: #aeb9c8; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-bar { background: rgba(255, 255, 255, .1); }
    </style>
@endonce

<div class="save-ach-panel mb-4" aria-label="{{ __('Progresso e conquistas') }}">
    <div class="save-ach-top">
        <div class="save-ach-ring {{ $hasProgress ? '' : 'is-empty' }}" style="--p: {{ $progressInt }}"
             role="img" aria-label="{{ $hasProgress ? __(':p% de progresso', ['p' => $progressInt]) : __('Sem leitura de progresso') }}">
            <div class="save-ach-ring-inner">
                <span class="pct">{{ $hasProgress ? $progressInt . '%' : '—' }}</span>
                <span class="lbl">{{ __('Progresso') }}</span>
            </div>
        </div>
        <div class="save-ach-head">
            <h3>{{ __('Conquistas') }}</h3>
            <div class="save-ach-count">{!! __('<b>:e</b> de :t desbloqueadas', ['e' => $earnedCount, 't' => $totalCount]) !!}</div>
            <div class="save-ach-bar"><span style="width: {{ $achPercent }}%"></span></div>
            <p class="save-ach-sub">
                @if($hasProgress)
                    {{ __('Lidas automaticamente a partir do seu save.') }}
                @else
                    {{ __('Sincronize um save com leitura de progresso para desbloquear mais.') }}
                @endif
            </p>
        </div>
    </div>

    @include('save.partials.medal_grid', ['items' => $ordered])
</div>
