@extends('layouts.admin')
@section('title', __('Perfil do Jogador'))

@section('content')
    @php
        $totals = $rollup['totals'] ?? [];
        $platform = $rollup['platform'] ?? ['list' => [], 'earned_count' => 0, 'total_count' => 0, 'percent' => 0];
        $recent = $rollup['recent'] ?? [];
        $titles = $rollup['titles'] ?? [];
        $playerName = trim((string) ($profileUser->name ?? '')) ?: __('Jogador');
    @endphp

    <style>
        .player-hero {
            border-radius: 24px; overflow: hidden; color: #fff;
            background: radial-gradient(120% 140% at 0% 0%, #e60012 0%, #7a0a13 42%, #0f172a 100%);
            box-shadow: 0 22px 50px rgba(15, 23, 42, .22);
            padding: 1.7rem 1.8rem;
        }
        .player-hero h1 { font-size: 1.65rem; font-weight: 800; margin: 0; letter-spacing: -.02em; }
        .player-hero .sub { opacity: .85; font-size: .9rem; }
        .player-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .8rem; margin-top: 1.3rem; }
        .player-stat { background: rgba(255, 255, 255, .12); border: 1px solid rgba(255, 255, 255, .16); border-radius: 14px; padding: .8rem .9rem; backdrop-filter: blur(4px); }
        .player-stat .n { font-size: 1.5rem; font-weight: 800; line-height: 1; }
        .player-stat .l { font-size: .68rem; text-transform: uppercase; letter-spacing: .1em; opacity: .82; margin-top: .35rem; }
        .player-section-title { font-size: 1.05rem; font-weight: 800; color: #0f172a; margin: 0 0 .9rem; display: flex; align-items: center; gap: .5rem; }
        .player-section-title .count { font-size: .8rem; font-weight: 600; color: #64748b; }

        .player-recent { display: flex; gap: .6rem; overflow-x: auto; padding-bottom: .4rem; scroll-snap-type: x mandatory; }
        .player-recent-item { flex: 0 0 auto; scroll-snap-align: start; width: 210px; border: 1px solid #e8edf4; border-radius: 14px; background: #fff; padding: .7rem .8rem; display: flex; gap: .6rem; align-items: center; }
        .player-recent-item .ico { width: 38px; height: 38px; border-radius: 10px; display: grid; place-items: center; color: #fff; font-size: 1.05rem; background: linear-gradient(135deg, #f5c33b, #e09e0b); flex: 0 0 auto; }
        .player-recent-item .ttl { font-size: .8rem; font-weight: 700; color: #0f172a; line-height: 1.15; }
        .player-recent-item .game { font-size: .7rem; color: #64748b; }

        .player-showcase { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: .9rem; }
        .player-game { display: flex; gap: .85rem; align-items: center; border: 1px solid #e8edf4; border-radius: 16px; background: #fff; padding: .85rem; text-decoration: none; transition: transform .15s ease, box-shadow .15s ease; }
        .player-game:hover { transform: translateY(-2px); box-shadow: 0 14px 30px rgba(15, 23, 42, .1); }
        .player-game .cover { width: 64px; height: 64px; border-radius: 12px; object-fit: cover; background: #0f172a; flex: 0 0 auto; }
        .player-game .info { min-width: 0; flex: 1 1 auto; }
        .player-game .name { font-size: .9rem; font-weight: 700; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .player-game .meta { font-size: .72rem; color: #64748b; margin-top: .15rem; }
        .player-ring { --p: 0; width: 46px; height: 46px; border-radius: 999px; display: grid; place-items: center; flex: 0 0 auto; background: conic-gradient(#e60012 calc(var(--p) * 1%), #e9eef5 0); position: relative; }
        .player-ring::after { content: ''; position: absolute; inset: 5px; border-radius: 999px; background: #fff; }
        .player-ring span { position: relative; z-index: 1; font-size: .72rem; font-weight: 800; color: #0f172a; }
        .player-empty { color: #94a3b8; font-size: .85rem; border: 1px dashed #d6deea; border-radius: 14px; padding: 1.2rem; text-align: center; }

        @media (max-width: 575px) { .player-stats { grid-template-columns: repeat(2, 1fr); } }

        /* Tema escuro (o hero já é vermelho em ambos) */
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .player-section-title { color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .player-section-title .count { color: #9aa6b6; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .player-recent-item,
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .player-game { background: #161b25; border-color: rgba(255, 255, 255, .08); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .player-recent-item .ttl,
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .player-game .name { color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .player-recent-item .game,
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .player-game .meta { color: #9aa6b6; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .player-ring { background: conic-gradient(#e60012 calc(var(--p) * 1%), rgba(255, 255, 255, .12) 0); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .player-ring::after { background: #161b25; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .player-ring span { color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .player-empty { border-color: rgba(255, 255, 255, .14); color: #8b97a8; }
    </style>

    <div class="container py-3">
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-3">
            <h1 class="h4 fw-bold mb-0">{{ __('Perfil do Jogador') }}</h1>
            <a href="{{ route('save.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> {{ __('Voltar para saves') }}
            </a>
        </div>

        <div class="player-hero mb-4">
            <h1>{{ $playerName }}</h1>
            <div class="sub">{{ __('Progresso e conquistas lidos dos seus saves.') }}</div>
            <div class="player-stats">
                <div class="player-stat">
                    <div class="n">{{ (int) ($totals['titles_count'] ?? 0) }}</div>
                    <div class="l">{{ __('Jogos com save') }}</div>
                </div>
                <div class="player-stat">
                    <div class="n">{{ (int) ($totals['tracked_titles_count'] ?? 0) }}</div>
                    <div class="l">{{ __('Com progresso') }}</div>
                </div>
                <div class="player-stat">
                    <div class="n">{{ (int) ($totals['game_achievements_earned'] ?? 0) }}</div>
                    <div class="l">{{ __('Conquistas') }}</div>
                </div>
                <div class="player-stat">
                    <div class="n">{{ \App\Models\Utility::human_bytes((int) ($totals['total_size_bytes'] ?? 0)) }}</div>
                    <div class="l">{{ __('Saves guardados') }}</div>
                </div>
            </div>
        </div>

        @if(!empty($recent))
            <div class="mb-4">
                <h2 class="player-section-title">{{ __('Conquistas recentes') }}</h2>
                <div class="player-recent">
                    @foreach($recent as $r)
                        <div class="player-recent-item">
                            <div class="ico"><i class="bi {{ $r['icon'] ?? 'bi-award-fill' }}"></i></div>
                            <div class="min-w-0">
                                <div class="ttl text-truncate">{{ $r['title'] ?? '' }}</div>
                                <div class="game text-truncate">{{ $r['game_name'] ?? '' }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="mb-4">
            <h2 class="player-section-title">
                {{ __('Marcos da plataforma') }}
                <span class="count">{{ (int) $platform['earned_count'] }}/{{ (int) $platform['total_count'] }}</span>
            </h2>
            @include('save.partials.medal_grid', ['items' => $platform['list'] ?? []])
        </div>

        <div class="mb-4">
            <h2 class="player-section-title">{{ __('Sua coleção') }}</h2>
            @if(!empty($titles))
                <div class="player-showcase">
                    @foreach($titles as $tid => $t)
                        @php
                            $icon = $assetsByTitle[$tid]['icon'] ?? '';
                            $name = $assetsByTitle[$tid]['title'] ?? ($t['game_name'] ?? $tid);
                            $p = $t['progress_percent'];
                            $ach = $t['achievements'] ?? [];
                        @endphp
                        <a class="player-game" href="{{ route('save.show', $tid) }}">
                            <img class="cover" src="{{ $icon }}" alt="{{ $name }}" onerror="this.style.visibility='hidden'">
                            <div class="info">
                                <div class="name">{{ $name }}</div>
                                <div class="meta">
                                    <i class="bi bi-trophy-fill"></i>
                                    {{ (int) ($ach['earned_count'] ?? 0) }}/{{ (int) ($ach['total_count'] ?? 0) }}
                                    {{ __('conquistas') }}
                                </div>
                            </div>
                            <div class="player-ring" style="--p: {{ (int) ($p ?? 0) }}">
                                <span>{{ $p !== null ? (int) $p . '%' : '—' }}</span>
                            </div>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="player-empty">{{ __('Você ainda não tem saves sincronizados. Faça um backup pelo console para começar.') }}</div>
            @endif
        </div>
    </div>
@endsection
