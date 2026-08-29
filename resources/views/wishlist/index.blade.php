@extends('layouts.admin')
@section('title', __('Lista de desejos'))

@section('content')
    <style>
        .wl { max-width: 1100px; margin: 0 auto; }
        .wl-hero { border-radius: 24px; color: #fff; padding: 1.4rem 1.5rem; margin-bottom: 1.4rem;
            background: radial-gradient(130% 150% at 0% 0%, #e60012 0%, #7a0a13 45%, #0f172a 100%);
            box-shadow: 0 22px 50px rgba(15, 23, 42, .22); display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; }
        .wl-hero h1 { font-size: 1.5rem; font-weight: 800; margin: 0; letter-spacing: -.02em; display: flex; align-items: center; gap: .5rem; }
        .wl-hero p { opacity: .85; margin: .2rem 0 0; font-size: .9rem; }
        .wl-hero .wl-count { margin-left: auto; background: rgba(255,255,255,.16); border-radius: 999px;
            padding: .4rem 1rem; font-weight: 800; font-size: .95rem; }

        .wl-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 1rem; }
        .wl-card { position: relative; text-decoration: none; color: inherit; }
        .wl-card .cover { position: relative; border-radius: 16px; overflow: hidden; aspect-ratio: 1; background: #0f172a;
            box-shadow: 0 10px 26px rgba(15,23,42,.14); }
        .wl-card .cover img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .25s ease; }
        .wl-card:hover .cover img { transform: scale(1.05); }
        .wl-card .cover .wl-fav { position: absolute; top: 8px; right: 8px; z-index: 3; }
        .wl-card .nm { font-weight: 700; font-size: .82rem; margin-top: .5rem; line-height: 1.25;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }

        .wl-empty { text-align: center; padding: 3rem 1rem; color: #64748b; }
        .wl-empty i { font-size: 2.6rem; color: #cbd5e1; display: block; margin-bottom: .6rem; }
        .wl-empty .btn { margin-top: 1rem; }
        .wl-missing { font-size: .82rem; color: #94a3b8; margin-top: 1rem; }

        :is([data-theme="dark"],.dark,[data-bs-theme="dark"]) .wl-card .nm { color: #e2e8f0; }
        :is([data-theme="dark"],.dark,[data-bs-theme="dark"]) .wl-empty { color: #94a3b8; }
    </style>

    <div class="wl page-section">
        <div class="wl-hero">
            <div>
                <h1><i class="bi bi-heart-fill"></i>{{ __('Lista de desejos') }}</h1>
                <p>{{ __('Os jogos que você quer jogar — adicione pelo catálogo ou pela página do jogo.') }}</p>
            </div>
            <span class="wl-count"><span data-wish-count>{{ $availableCount }}</span> {{ __('jogos') }}</span>
        </div>

        @if($games->isEmpty())
            <div class="wl-empty">
                <i class="bi bi-heart"></i>
                <div class="fw-bold" style="font-size:1.05rem">{{ __('Sua lista de desejos está vazia') }}</div>
                <div>{{ __('Explore o catálogo e toque no coração para salvar os jogos que você quer.') }}</div>
                <a href="{{ route('discover.index') }}" class="btn btn-gradient">
                    <i class="bi bi-compass me-1"></i>{{ __('Descobrir jogos') }}
                </a>
            </div>
        @else
            <div class="wl-grid">
                @foreach($games as $g)
                    <a class="wl-card" href="{{ route('shares.community.show', ['titleId' => $g->titleid]) }}">
                        <div class="cover">
                            <div class="wl-fav">
                                @include('partials.wishlist_button', ['titleid' => $g->titleid, 'title' => $g->title])
                            </div>
                            <img src="{{ $g->image_url ?? asset('assets/nogameimage.jpg') }}"
                                 alt="{{ $g->title ?? $g->titleid }}"
                                 loading="lazy"
                                 onerror="this.src='{{ asset('assets/nogameimage.jpg') }}'">
                        </div>
                        <div class="nm">{{ $g->title ?? $g->titleid }}</div>
                    </a>
                @endforeach
            </div>

            @if($missingCount > 0)
                <div class="wl-missing">
                    <i class="bi bi-info-circle me-1"></i>{{ trans_choice('{1} :count jogo da sua lista não está mais disponível no catálogo.|[2,*] :count jogos da sua lista não estão mais disponíveis no catálogo.', $missingCount, ['count' => $missingCount]) }}
                </div>
            @endif
        @endif
    </div>
@endsection
