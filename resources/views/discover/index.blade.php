@extends('layouts.admin')
@section('title', __('Descobrir'))

@section('content')
    <style>
        .disc { max-width: 1100px; margin: 0 auto; }
        .disc-hero { border-radius: 24px; color: #fff; padding: 1.4rem 1.5rem; margin-bottom: 1.4rem;
            background: radial-gradient(130% 150% at 0% 0%, #e60012 0%, #7a0a13 45%, #0f172a 100%);
            box-shadow: 0 22px 50px rgba(15, 23, 42, .22); }
        .disc-hero h1 { font-size: 1.5rem; font-weight: 800; margin: 0; letter-spacing: -.02em; }
        .disc-hero p { opacity: .85; margin: .2rem 0 0; font-size: .9rem; }

        .disc-rail { margin-bottom: 1.6rem; }
        .disc-rail-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: .8rem; }
        .disc-rail-head h2 { font-size: 1.02rem; font-weight: 800; margin: 0; display: flex; align-items: center; gap: .5rem; color: #0f172a; }
        .disc-rail-head h2 i { color: #e60012; }
        .disc-row { display: flex; gap: .9rem; overflow-x: auto; padding-bottom: .5rem; scroll-snap-type: x mandatory; }
        .disc-row::-webkit-scrollbar { height: 7px; }
        .disc-row::-webkit-scrollbar-thumb { background: #d6deea; border-radius: 999px; }
        .disc-card { flex: 0 0 auto; width: 150px; scroll-snap-align: start; text-decoration: none; color: inherit; }
        .disc-cover { width: 150px; height: 150px; border-radius: 18px; overflow: hidden; background: #0b0e13; border: 2px solid transparent; box-shadow: 0 8px 22px rgba(15, 23, 42, .12); transition: transform .16s ease, border-color .16s ease, box-shadow .16s ease; }
        .disc-cover img { width: 100%; height: 100%; object-fit: cover; }
        .disc-cover { position: relative; }
        .disc-fav { position: absolute; top: 7px; right: 7px; z-index: 3; }
        .disc-card:hover .disc-cover { transform: translateY(-4px); border-color: #e60012; box-shadow: 0 16px 32px rgba(230, 0, 18, .3); }
        .disc-title { font-size: .82rem; font-weight: 700; color: #0f172a; margin-top: .5rem; line-height: 1.2; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }

        .disc-because { border-radius: 18px; border: 1px solid #e8edf4; background: #fff; padding: 1rem 1.1rem; margin-bottom: 1.6rem; }
        .disc-because-seed { display: flex; align-items: center; gap: .8rem; margin-bottom: .9rem; }
        .disc-because-seed img { width: 56px; height: 56px; border-radius: 12px; object-fit: cover; }
        .disc-because-seed .lbl { font-size: .7rem; text-transform: uppercase; letter-spacing: .1em; color: #94a3b8; font-weight: 800; }
        .disc-because-seed .nm { font-weight: 800; color: #0f172a; }

        .disc-empty { color: #94a3b8; font-size: .9rem; border: 1px dashed #d6deea; border-radius: 16px; padding: 1.4rem; text-align: center; }

        @media (max-width: 575px) {
            .disc-hero { padding: 1.1rem; border-radius: 18px; }
            .disc-card, .disc-cover { width: 120px; }
            .disc-cover { height: 120px; }
        }

        /* Tema escuro */
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .disc-rail-head h2,
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .disc-title,
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .disc-because-seed .nm { color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .disc-because { background: #161b25; border-color: rgba(255,255,255,.08); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .disc-empty { border-color: rgba(255,255,255,.14); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .disc-row::-webkit-scrollbar-thumb { background: rgba(255,255,255,.18); }

        /* === Spotlight estilo eShop (hero rotativo de destaque) === */
        .disc-spot { position: relative; border-radius: 24px; overflow: hidden; margin-bottom: 1.6rem;
            box-shadow: 0 26px 60px rgba(15, 23, 42, .28); background: #0b0e13; aspect-ratio: 16 / 7; min-height: 240px; }
        .disc-spot-slide { position: absolute; inset: 0; opacity: 0; transition: opacity .7s ease; display: block; text-decoration: none; color: #fff; }
        .disc-spot-slide.is-active { opacity: 1; z-index: 2; }
        .disc-spot-slide .bg { position: absolute; inset: 0; background-size: cover; background-position: center; transform: scale(1.04); transition: transform 7s ease; }
        .disc-spot-slide.is-active .bg { transform: scale(1.12); }
        .disc-spot-slide .veil { position: absolute; inset: 0;
            background: linear-gradient(90deg, rgba(7,10,15,.92) 0%, rgba(7,10,15,.6) 42%, rgba(7,10,15,.05) 75%),
                        linear-gradient(0deg, rgba(7,10,15,.85) 0%, rgba(7,10,15,0) 55%); }
        .disc-spot-body { position: absolute; left: 0; bottom: 0; padding: 1.5rem 1.7rem; max-width: 620px; z-index: 3; }
        .disc-spot-tag { display: inline-flex; align-items: center; gap: .4rem; font-size: .68rem; font-weight: 800;
            text-transform: uppercase; letter-spacing: .12em; background: var(--nps-red, #e60012); color: #fff;
            padding: .3rem .7rem; border-radius: 999px; margin-bottom: .7rem; }
        .disc-spot-body h2 { font-size: 1.9rem; font-weight: 900; letter-spacing: -.02em; margin: 0 0 .35rem; line-height: 1.05;
            text-shadow: 0 2px 18px rgba(0,0,0,.5); }
        .disc-spot-meta { font-size: .85rem; opacity: .82; margin-bottom: .9rem; display: flex; gap: .7rem; flex-wrap: wrap; }
        .disc-spot-actions { display: flex; align-items: center; gap: .6rem; }
        .disc-spot-cta { background: #fff; color: #0f172a; font-weight: 800; border: none; border-radius: 999px;
            padding: .6rem 1.3rem; font-size: .9rem; text-decoration: none; display: inline-flex; align-items: center; gap: .45rem;
            transition: transform .15s ease, box-shadow .15s ease; }
        .disc-spot-cta:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(255,255,255,.2); color: #0f172a; }
        .disc-spot-dots { position: absolute; right: 1.3rem; bottom: 1.3rem; z-index: 4; display: flex; gap: .4rem; }
        .disc-spot-dots button { width: 9px; height: 9px; border-radius: 999px; border: none; cursor: pointer;
            background: rgba(255,255,255,.4); padding: 0; transition: all .2s ease; }
        .disc-spot-dots button.is-active { background: #fff; width: 22px; border-radius: 999px; }
        @media (max-width: 575px) {
            .disc-spot { aspect-ratio: 4 / 5; min-height: 360px; }
            .disc-spot-slide .veil { background: linear-gradient(0deg, rgba(7,10,15,.95) 6%, rgba(7,10,15,.2) 60%, rgba(7,10,15,.4) 100%); }
            .disc-spot-body { padding: 1.2rem; max-width: 100%; }
            .disc-spot-body h2 { font-size: 1.45rem; }
        }

        /* === Chart "Mais baixados" (ranking) === */
        .disc-chart { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem .9rem; }
        @media (max-width: 640px) { .disc-chart { grid-template-columns: 1fr; } }
        .disc-chart-item { display: flex; align-items: center; gap: .8rem; padding: .5rem .6rem; border-radius: 14px;
            text-decoration: none; color: inherit; transition: background .14s ease; }
        .disc-chart-item:hover { background: rgba(230, 0, 18, .05); }
        .disc-chart-rank { font-size: 1.35rem; font-weight: 900; width: 1.7rem; text-align: center; flex: 0 0 auto;
            color: #cbd5e1; font-variant-numeric: tabular-nums; }
        .disc-chart-item:nth-child(1) .disc-chart-rank, .disc-chart-item:nth-child(2) .disc-chart-rank,
        .disc-chart-item:nth-child(3) .disc-chart-rank { color: var(--nps-red, #e60012); }
        .disc-chart-cover { width: 52px; height: 52px; border-radius: 11px; object-fit: cover; flex: 0 0 auto; background: #0b0e13; }
        .disc-chart-nm { font-weight: 700; font-size: .88rem; line-height: 1.2; overflow: hidden;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
        .disc-chart-dl { font-size: .72rem; color: #94a3b8; margin-top: .1rem; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .disc-chart-rank { color: #475569; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .disc-chart-nm { color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .disc-chart-item:hover { background: rgba(255,255,255,.05); }
    </style>

    @php
        $discCard = function ($g) {
            return [
                'href' => route('shares.community.show', ['titleId' => $g->titleid]),
                'img' => $g->image_url ?? asset('assets/nogameimage.jpg'),
                'title' => $g->title ?? $g->titleid,
            ];
        };
    @endphp

    <div class="container py-3 disc">
        @if($featured->isNotEmpty())
            <div class="disc-spot" id="discSpot">
                @foreach($featured as $i => $g)
                    @php $spotBg = $g->banner_url ?? $g->image_url ?? asset('assets/nogameimage.jpg'); @endphp
                    <a class="disc-spot-slide {{ $i === 0 ? 'is-active' : '' }}"
                       href="{{ route('shares.community.show', ['titleId' => $g->titleid]) }}" data-spot-slide="{{ $i }}">
                        <div class="bg" style="background-image:url('{{ $spotBg }}')"></div>
                        <div class="veil"></div>
                        <div class="disc-spot-body">
                            <span class="disc-spot-tag"><i class="bi bi-star-fill"></i>{{ __('Em destaque') }}</span>
                            <h2>{{ $g->title ?? $g->titleid }}</h2>
                            <div class="disc-spot-meta">
                                <span><i class="bi bi-controller me-1"></i>{{ $g->console ?? 'Switch' }}</span>
                            </div>
                            <div class="disc-spot-actions">
                                <span class="disc-spot-cta"><i class="bi bi-arrow-right-circle-fill"></i>{{ __('Ver jogo') }}</span>
                                @auth @include('partials.wishlist_button', ['titleid' => $g->titleid]) @endauth
                            </div>
                        </div>
                    </a>
                @endforeach
                @if($featured->count() > 1)
                    <div class="disc-spot-dots">
                        @foreach($featured as $i => $g)
                            <button type="button" class="{{ $i === 0 ? 'is-active' : '' }}" data-spot-dot="{{ $i }}" aria-label="{{ __('Destaque') }} {{ $i + 1 }}"></button>
                        @endforeach
                    </div>
                @endif
            </div>
        @else
            <div class="disc-hero">
                <h1><i class="bi bi-compass me-2"></i>{{ __('Descobrir') }}</h1>
                <p>{{ __('Recomendações, tendências e coleções pra achar seu próximo jogo.') }}</p>
            </div>
        @endif

        @if($charts->isNotEmpty())
            <div class="disc-rail">
                <div class="disc-rail-head"><h2><i class="bi bi-bar-chart-fill"></i> {{ __('Mais baixados') }}</h2></div>
                <div class="disc-chart">
                    @foreach($charts as $i => $g)
                        <a class="disc-chart-item" href="{{ route('shares.community.show', ['titleId' => $g->titleid]) }}">
                            <span class="disc-chart-rank">{{ $i + 1 }}</span>
                            <img class="disc-chart-cover" src="{{ $g->image_url ?? asset('assets/nogameimage.jpg') }}"
                                 alt="{{ $g->title ?? $g->titleid }}" loading="lazy" onerror="this.src='{{ asset('assets/nogameimage.jpg') }}'">
                            <div style="min-width:0">
                                <div class="disc-chart-nm">{{ $g->title ?? $g->titleid }}</div>
                                @if((int)($g->dl_count ?? 0) > 0)
                                    <div class="disc-chart-dl"><i class="bi bi-download me-1"></i>{{ number_format((int) $g->dl_count) }} {{ __('downloads') }}</div>
                                @endif
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        @if($because)
            <div class="disc-because">
                <div class="disc-because-seed">
                    <img src="{{ $because['seed']->image_url ?? asset('assets/nogameimage.jpg') }}" alt="{{ $because['seed']->title }}" onerror="this.src='{{ asset('assets/nogameimage.jpg') }}'">
                    <div>
                        <div class="lbl">{{ __('Porque você jogou') }}</div>
                        <div class="nm">{{ $because['seed']->title ?? $because['seed']->titleid }}</div>
                    </div>
                </div>
                <div class="disc-row">
                    @foreach($because['games'] as $g)
                        @php($c = $discCard($g))
                        <a class="disc-card" href="{{ $c['href'] }}" title="{{ $c['title'] }}">
                            <div class="disc-cover">@auth<div class="disc-fav">@include('partials.wishlist_button', ['titleid' => $g->titleid])</div>@endauth<img src="{{ $c['img'] }}" alt="{{ $c['title'] }}" loading="lazy" onerror="this.src='{{ asset('assets/nogameimage.jpg') }}'"></div>
                            <div class="disc-title">{{ $c['title'] }}</div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        @foreach($rails as $rail)
            @if($rail['games']->isNotEmpty())
                <div class="disc-rail">
                    <div class="disc-rail-head">
                        <h2><i class="bi {{ $rail['icon'] }}"></i> {{ $rail['title'] }}</h2>
                    </div>
                    <div class="disc-row">
                        @foreach($rail['games'] as $g)
                            @php($c = $discCard($g))
                            <a class="disc-card" href="{{ $c['href'] }}" title="{{ $c['title'] }}">
                                <div class="disc-cover">@auth<div class="disc-fav">@include('partials.wishlist_button', ['titleid' => $g->titleid])</div>@endauth<img src="{{ $c['img'] }}" alt="{{ $c['title'] }}" loading="lazy" onerror="this.src='{{ asset('assets/nogameimage.jpg') }}'"></div>
                                <div class="disc-title">{{ $c['title'] }}</div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        @endforeach

        @foreach($collections as $col)
            <div class="disc-rail">
                <div class="disc-rail-head">
                    <h2><i class="bi bi-collection-fill"></i> {{ $col['title'] }}</h2>
                    <a href="{{ route('shares.community', ['genres' => [$col['title']]]) }}" class="btn btn-sm btn-outline-primary">{{ __('Ver tudo') }}</a>
                </div>
                <div class="disc-row">
                    @foreach($col['games'] as $g)
                        @php($c = $discCard($g))
                        <a class="disc-card" href="{{ $c['href'] }}" title="{{ $c['title'] }}">
                            <div class="disc-cover">@auth<div class="disc-fav">@include('partials.wishlist_button', ['titleid' => $g->titleid])</div>@endauth<img src="{{ $c['img'] }}" alt="{{ $c['title'] }}" loading="lazy" onerror="this.src='{{ asset('assets/nogameimage.jpg') }}'"></div>
                            <div class="disc-title">{{ $c['title'] }}</div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach

        @if(collect($rails)->every(fn($r) => $r['games']->isEmpty()) && empty($collections) && !$because)
            <div class="disc-empty">{{ __('Ainda não há recomendações. Volte quando o catálogo crescer.') }}</div>
        @endif
    </div>

    <script>
    (function () {
        var spot = document.getElementById('discSpot');
        if (!spot) return;
        var slides = spot.querySelectorAll('[data-spot-slide]');
        var dots = spot.querySelectorAll('[data-spot-dot]');
        if (slides.length < 2) return;
        var idx = 0, timer = null;
        function go(n) {
            idx = (n + slides.length) % slides.length;
            slides.forEach(function (s, i) { s.classList.toggle('is-active', i === idx); });
            dots.forEach(function (d, i) { d.classList.toggle('is-active', i === idx); });
        }
        function start() { stop(); timer = setInterval(function () { go(idx + 1); }, 6000); }
        function stop() { if (timer) { clearInterval(timer); timer = null; } }
        dots.forEach(function (d) {
            d.addEventListener('click', function (e) { e.preventDefault(); go(parseInt(d.getAttribute('data-spot-dot'), 10)); start(); });
        });
        spot.addEventListener('mouseenter', stop);
        spot.addEventListener('mouseleave', start);
        start();
    })();
    </script>
@endsection
