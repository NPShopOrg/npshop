@extends('layouts.admin')
@section('title', __('Em breve'))

@section('content')
    <style>
        .up { max-width: 1120px; margin: 0 auto; }
        .up-hero { border-radius: 24px; color: #fff; padding: 1.5rem 1.6rem; margin-bottom: 1.4rem;
            background: radial-gradient(130% 150% at 0% 0%, #0ea5e9 0%, #1d4ed8 45%, #0f172a 100%);
            box-shadow: 0 22px 50px rgba(15, 23, 42, .22); }
        .up-hero h1 { font-size: 1.55rem; font-weight: 800; margin: 0; letter-spacing: -.02em; display: flex; align-items: center; gap: .55rem; }
        .up-hero p { opacity: .9; margin: .45rem 0 0; font-size: .92rem; max-width: 640px; line-height: 1.5; }
        .up-hero a.up-wl-link { color: #fff; text-decoration: underline; font-weight: 700; }

        .up-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 1.15rem; }
        .up-card { background: #fff; border-radius: 18px; overflow: hidden; box-shadow: 0 12px 30px rgba(15,23,42,.10);
            border: 1px solid #e2e8f0; display: flex; flex-direction: column; }
        .up-card .cover { position: relative; display: block; aspect-ratio: 16 / 9; background: #0f172a; overflow: hidden; }
        .up-card .cover img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .25s ease; }
        .up-card:hover .cover img { transform: scale(1.05); }
        .up-card .date-pill { position: absolute; left: 10px; bottom: 10px; z-index: 2; background: rgba(15,23,42,.82);
            color: #fff; font-weight: 800; font-size: .72rem; padding: .28rem .6rem; border-radius: 999px; backdrop-filter: blur(4px);
            display: inline-flex; align-items: center; gap: .3rem; }
        .up-card .date-pill.soon { background: #e60012; }
        .up-body { padding: .8rem .9rem 1rem; display: flex; flex-direction: column; gap: .55rem; flex: 1; }
        .up-title { font-weight: 800; font-size: .92rem; line-height: 1.25; color: #0f172a;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; min-height: 2.3em; }
        .up-meta { font-size: .76rem; color: #64748b; margin-top: -.15rem;
            display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden; }
        .up-actions { margin-top: auto; display: flex; align-items: center; gap: .5rem; }
        .up-actions .nps-wish-btn.nps-wish-full { flex: 1; justify-content: center; }
        .up-info { color: #64748b; font-size: .95rem; padding: .35rem .5rem; border-radius: 10px; text-decoration: none;
            border: 1px solid #e2e8f0; line-height: 1; }
        .up-info:hover { color: #1d4ed8; border-color: #bfdbfe; }

        .up-empty { text-align: center; padding: 3.2rem 1rem; color: #64748b; }
        .up-empty i { font-size: 2.8rem; color: #cbd5e1; display: block; margin-bottom: .6rem; }
        .up-pag { margin-top: 1.6rem; display: flex; justify-content: center; }

        :is([data-theme="dark"],.dark,[data-bs-theme="dark"]) .up-card { background: #1e293b; border-color: #334155; }
        :is([data-theme="dark"],.dark,[data-bs-theme="dark"]) .up-title { color: #e2e8f0; }
        :is([data-theme="dark"],.dark,[data-bs-theme="dark"]) .up-info { border-color: #334155; }
        :is([data-theme="dark"],.dark,[data-bs-theme="dark"]) .up-empty { color: #94a3b8; }
    </style>

    <div class="up page-section">
        <div class="up-hero">
            <h1><i class="bi bi-calendar2-week"></i>{{ __('Em breve') }}</h1>
            <p>{{ __('Próximos lançamentos para Nintendo Switch. Toque no coração para adicionar um título à sua') }}
                <a class="up-wl-link" href="{{ route('wishlist.index') }}">{{ __('lista de desejos') }}</a>
                — {{ __('assim que o jogo entrar na biblioteca, você será notificado.') }}</p>
        </div>

        @if($entries->isEmpty())
            <div class="up-empty">
                <i class="bi bi-calendar2-week"></i>
                <div class="fw-bold" style="font-size:1.05rem">{{ __('Nenhum lançamento futuro rastreado no momento') }}</div>
                <div>{{ __('Volte em breve — a agenda de lançamentos é atualizada conforme a base de títulos.') }}</div>
            </div>
        @else
            <div class="up-grid">
                @foreach($entries as $e)
                    @php
                        $tid = strtolower(trim((string) $e->titleid));
                        $name = $e->title ?: strtoupper($tid);
                        $cover = $e->banner_url ?: $e->icon_url ?: asset('assets/nogameimage.jpg');
                        try {
                            $rd = \Carbon\Carbon::parse($e->release_date);
                            $dateLabel = $rd->translatedFormat('d M Y');
                            $soon = $rd->lessThanOrEqualTo(now()->addDays(7));
                        } catch (\Throwable $ex) {
                            $rd = null; $dateLabel = $e->release_date; $soon = false;
                        }
                        $studio = $e->publisher ?: $e->developer;
                        $searchUrl = 'https://www.google.com/search?q=' . urlencode($name . ' Nintendo Switch');
                    @endphp
                    <div class="up-card">
                        <a class="cover" href="{{ $searchUrl }}" target="_blank" rel="noopener noreferrer"
                           title="{{ __('Pesquisar sobre') }} {{ $name }}">
                            <span class="date-pill {{ $soon ? 'soon' : '' }}">
                                <i class="bi bi-calendar2-event"></i>{{ $dateLabel }}
                            </span>
                            <img src="{{ $cover }}" alt="{{ $name }}" loading="lazy"
                                 onerror="this.src='{{ asset('assets/nogameimage.jpg') }}'">
                        </a>
                        <div class="up-body">
                            <div class="up-title">{{ $name }}</div>
                            @if($studio)
                                <div class="up-meta">{{ $studio }}</div>
                            @endif
                            <div class="up-actions">
                                @include('partials.wishlist_button', ['titleid' => $tid, 'title' => $name, 'variant' => 'full'])
                                <a class="up-info" href="{{ $searchUrl }}" target="_blank" rel="noopener noreferrer"
                                   title="{{ __('Mais informações') }}"><i class="bi bi-search"></i></a>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="up-pag">
                {{ $entries->links() }}
            </div>
        @endif
    </div>
@endsection
