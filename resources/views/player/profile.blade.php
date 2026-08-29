@extends('layouts.admin')
@section('title', $profileUser->name . ' — ' . __('Perfil'))

@section('content')
    @php
        $u = $profileUser;
        $avatar = $u->avatar_url ?? asset('assets/logo.png');
        $rank = $level['rank_name'] ?? 'Rookie';
        $primary = $u->primaryBadge ?? null;
    @endphp

    <style>
        .player2 { max-width: 1040px; margin: 0 auto; }
        .p2-hero {
            position: relative; border-radius: 26px; overflow: hidden; color: #fff;
            padding: 1.6rem 1.6rem 1.4rem;
            background: radial-gradient(130% 150% at 0% 0%, #e60012 0%, #7a0a13 45%, #0f172a 100%);
            box-shadow: 0 24px 54px rgba(15, 23, 42, .25);
        }
        .p2-hero-top { display: flex; gap: 1.2rem; align-items: center; flex-wrap: wrap; }
        .p2-avatar { width: 104px; height: 104px; border-radius: 999px; object-fit: cover; border: 4px solid rgba(255,255,255,.25); box-shadow: 0 8px 24px rgba(0,0,0,.3); flex: 0 0 auto; background: #0b0e13; }
        .p2-id { flex: 1 1 240px; min-width: 0; }
        .p2-id h1 { font-size: 1.7rem; font-weight: 800; margin: 0; letter-spacing: -.02em; }
        .p2-id .p2-chips { display: flex; gap: .4rem; flex-wrap: wrap; margin-top: .45rem; }
        .p2-chip { display: inline-flex; align-items: center; gap: .35rem; background: rgba(255,255,255,.16); border: 1px solid rgba(255,255,255,.22); border-radius: 999px; padding: .25rem .6rem; font-size: .76rem; font-weight: 700; }
        .p2-actions { flex: 0 0 auto; }
        .p2-actions .btn { border-radius: 999px; font-weight: 700; }
        .p2-xp { margin-top: 1.1rem; }
        .p2-xp-head { display: flex; justify-content: space-between; font-size: .76rem; font-weight: 700; opacity: .92; margin-bottom: .3rem; }
        .p2-xp-bar { height: 10px; border-radius: 999px; background: rgba(255,255,255,.18); overflow: hidden; }
        .p2-xp-bar > span { display: block; height: 100%; border-radius: 999px; background: linear-gradient(90deg, #fff, #ffd6da); }
        .p2-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: .7rem; margin-top: 1.2rem; }
        .p2-stat { background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.16); border-radius: 14px; padding: .7rem; text-align: center; }
        .p2-stat .n { font-size: 1.35rem; font-weight: 800; line-height: 1; }
        .p2-stat .l { font-size: .64rem; text-transform: uppercase; letter-spacing: .08em; opacity: .82; margin-top: .35rem; }

        .p2-section { margin-top: 1.5rem; }
        .p2-section-title { font-size: .72rem; text-transform: uppercase; letter-spacing: .14em; color: #94a3b8; font-weight: 800; margin: 0 0 .8rem; display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
        .p2-section-title a { font-size: .72rem; color: #e60012; text-decoration: none; font-weight: 700; }

        .p2-badges { display: flex; flex-wrap: wrap; gap: .5rem; }
        .p2-badge { display: inline-flex; align-items: center; gap: .45rem; border-radius: 999px; padding: .4rem .7rem; font-size: .8rem; font-weight: 700; border: 1px solid #e8edf4; background: #fff; }

        .p2-rail { display: flex; gap: .8rem; overflow-x: auto; padding-bottom: .4rem; }
        .p2-tile { flex: 0 0 auto; width: 120px; text-decoration: none; color: #475569; }
        .p2-tile-art { width: 120px; height: 120px; border-radius: 16px; overflow: hidden; background: #0b0e13; border: 2px solid transparent; transition: transform .15s ease, border-color .15s ease; }
        .p2-tile-art img { width: 100%; height: 100%; object-fit: cover; }
        .p2-tile:hover .p2-tile-art { transform: translateY(-3px); border-color: #e60012; }
        .p2-tile span { display: block; font-size: .74rem; margin-top: .4rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

        .p2-act { display: grid; gap: .4rem; }
        .p2-act-item { display: flex; align-items: center; gap: .7rem; padding: .6rem .7rem; border-radius: 12px; border: 1px solid #e8edf4; background: #fff; color: #0f172a; text-decoration: none; }
        .p2-act-item:hover { background: #f8fafc; }
        .p2-act-ico { width: 30px; height: 30px; border-radius: 9px; display: grid; place-items: center; color: #fff; flex: 0 0 auto; font-size: .9rem; }
        .p2-act-ico.type-achievement { background: linear-gradient(135deg, #f5c33b, #e09e0b); }
        .p2-act-ico.type-progress { background: linear-gradient(135deg, #e60012, #ff5a3c); }
        .p2-act-ico.type-post { background: linear-gradient(135deg, #6d28d9, #8b5cf6); }
        .p2-act-ico.type-library { background: linear-gradient(135deg, #16a34a, #22c55e); }
        .p2-act-body .line { font-size: .85rem; }
        .p2-act-body small { color: #94a3b8; font-size: .72rem; }
        .p2-act-game { font-size: .72rem; font-weight: 700; background: #f1f5f9; border-radius: 7px; padding: .05rem .4rem; }

        .p2-friends { display: flex; flex-wrap: wrap; gap: .5rem; }
        .p2-friend { width: 48px; height: 48px; border-radius: 999px; object-fit: cover; border: 2px solid #fff; box-shadow: 0 2px 8px rgba(15,23,42,.12); }
        .p2-empty { color: #94a3b8; font-size: .85rem; border: 1px dashed #d6deea; border-radius: 14px; padding: 1.1rem; text-align: center; }

        @media (max-width: 575px) {
            .p2-hero { padding: 1.2rem 1.1rem; border-radius: 20px; }
            .p2-id h1 { font-size: 1.35rem; }
            .p2-avatar { width: 84px; height: 84px; }
            .p2-stats { grid-template-columns: repeat(2, 1fr); }
        }

        /* Tema escuro */
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .p2-badge,
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .p2-act-item { background: #161b25; border-color: rgba(255,255,255,.08); color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .p2-act-item:hover { background: #1b2230; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .p2-act-game { background: rgba(255,255,255,.1); color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .p2-friend { border-color: #161b25; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .p2-empty { border-color: rgba(255,255,255,.14); }
    </style>

    <div class="container py-3 player2">
        <div class="p2-hero">
            <div class="p2-hero-top">
                <img class="p2-avatar" src="{{ $avatar }}" alt="{{ $u->name }}" onerror="this.src='{{ asset('assets/logo.png') }}'">
                <div class="p2-id">
                    <h1>{{ $u->name }}</h1>
                    <div class="p2-chips">
                        <span class="p2-chip"><i class="bi bi-stars"></i> {{ __('Nível') }} {{ $level['level'] ?? 1 }} · {{ $rank }}</span>
                        @if($primary)
                            <span class="p2-chip"><i class="bi {{ $primary->icon ?? 'bi-award-fill' }}"></i> {{ $primary->name }}</span>
                        @endif
                        <span class="p2-chip"><i class="bi bi-calendar3"></i> {{ __('Desde') }} {{ optional($u->created_at)->format('m/Y') }}</span>
                    </div>
                </div>
                <div class="p2-actions">
                    @if($isSelf)
                        <a href="{{ route('save.profile') }}" class="btn btn-light btn-sm"><i class="bi bi-graph-up me-1"></i>{{ __('Meu progresso') }}</a>
                    @elseif(auth()->check())
                        <form method="POST" action="{{ route('posts.follow', $u->id) }}">
                            @csrf
                            <button class="btn btn-sm {{ $isFollowing ? 'btn-light' : 'btn-light text-danger fw-bold' }}">
                                <i class="bi {{ $isFollowing ? 'bi-check2' : 'bi-person-plus-fill' }} me-1"></i>
                                {{ $isFollowing ? __('Seguindo') : __('Seguir') }}
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            <div class="p2-xp">
                <div class="p2-xp-head">
                    <span>{{ __('Nível') }} {{ $level['level'] ?? 1 }}</span>
                    <span>{{ $level['xp_current'] ?? 0 }} / {{ $level['xp_per_level'] ?? 250 }} XP</span>
                </div>
                <div class="p2-xp-bar"><span style="width: {{ (int) ($level['xp_percent'] ?? 0) }}%"></span></div>
            </div>

            <div class="p2-stats">
                <div class="p2-stat"><div class="n">{{ $stats['library'] }}</div><div class="l">{{ __('Jogos') }}</div></div>
                <div class="p2-stat"><div class="n">{{ $stats['achievements'] }}</div><div class="l">{{ __('Conquistas') }}</div></div>
                <div class="p2-stat"><div class="n">{{ $stats['badges'] }}</div><div class="l">{{ __('Badges') }}</div></div>
                <div class="p2-stat"><div class="n">{{ $stats['followers'] }}</div><div class="l">{{ __('Seguidores') }}</div></div>
            </div>
        </div>

        @if($isPrivate)
            <div class="p2-section">
                <div class="p2-empty"><i class="bi bi-lock-fill me-1"></i>{{ __('Este perfil é privado. Siga o jogador para ver o progresso completo.') }}</div>
            </div>
        @else
            @if(!empty($recentAchievements))
                <div class="p2-section">
                    <h2 class="p2-section-title">{{ __('Conquistas em destaque') }}</h2>
                    @include('save.partials.medal_grid', ['items' => $recentAchievements])
                </div>
            @endif

            @if($badges->isNotEmpty())
                <div class="p2-section">
                    <h2 class="p2-section-title">{{ __('Badges') }}</h2>
                    <div class="p2-badges">
                        @foreach($badges as $b)
                            <span class="p2-badge" style="color: {{ $b->color ?? '#0f172a' }}; background: {{ $b->bg_color ?? '#fff' }};" title="{{ $b->description }}">
                                <i class="bi {{ $b->icon ?? 'bi-award-fill' }}"></i> {{ $b->name }}
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif

            @if($libraryGames->isNotEmpty())
                <div class="p2-section">
                    <h2 class="p2-section-title">{{ __('Biblioteca em destaque') }}</h2>
                    <div class="p2-rail">
                        @foreach($libraryGames as $g)
                            <a class="p2-tile" href="{{ route('shares.community.show', ['titleId' => $g->titleid]) }}" title="{{ $g->title }}">
                                <div class="p2-tile-art">
                                    <img src="{{ $g->image_url ?? asset('assets/nogameimage.jpg') }}" alt="{{ $g->title }}" loading="lazy" onerror="this.src='{{ asset('assets/nogameimage.jpg') }}'">
                                </div>
                                <span>{{ $g->title ?? $g->titleid }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            @if(!empty($activity))
                <div class="p2-section">
                    <h2 class="p2-section-title">{{ __('Atividade recente') }}</h2>
                    <div class="p2-act">
                        @foreach($activity as $e)
                            <a class="p2-act-item" href="{{ $e['link'] ?? '#' }}">
                                <span class="p2-act-ico type-{{ $e['type'] ?? 'post' }}"><i class="bi {{ $e['icon'] ?? 'bi-dot' }}"></i></span>
                                <div class="p2-act-body">
                                    <div class="line">{{ $e['text'] ?? '' }}
                                        @if(!empty($e['game']['title']))<span class="p2-act-game">{{ $e['game']['title'] }}</span>@endif
                                    </div>
                                    <small>{{ optional($e['at'] ?? null)?->diffForHumans() }}</small>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            @if($friends->isNotEmpty())
                <div class="p2-section">
                    <h2 class="p2-section-title">
                        {{ __('Amigos') }}
                        @if($isSelf)<a href="{{ route('friends.index') }}">{{ __('ver todos') }}</a>@endif
                    </h2>
                    <div class="p2-friends">
                        @foreach($friends as $fr)
                            <a href="{{ route('player.profile', $fr->id) }}" title="{{ $fr->name }}">
                                <img class="p2-friend" src="{{ $fr->avatar_url ?? asset('assets/logo.png') }}" alt="{{ $fr->name }}" onerror="this.src='{{ asset('assets/logo.png') }}'">
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        @endif
    </div>
@endsection
