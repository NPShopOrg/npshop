@extends('layouts.landing')

@section('title', 'Traduções NPShop')
@section('meta_description', 'Catálogo de traduções validadas por TitleID para instalação via homebrew, com BID opcional quando aplicável.')
@section('canonical', route('translations.public'))

@push('landing_styles')
<style>
    .translations-hero { background: linear-gradient(135deg, #0f172a 0%, #1d4ed8 55%, #38bdf8 100%); }
    .game-card-wrapper .card { border-radius: 12px; overflow: hidden; border: 1px solid #e5e7eb !important; transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease; }
    .game-card-wrapper .card:hover { transform: translateY(-3px); box-shadow: 0 14px 30px rgba(15, 23, 42, .14) !important; border-color: #bfdbfe !important; }
    .game-card-wrapper img { transition: opacity .2s; }
    .game-card-wrapper:hover img { opacity: .95; }
    .game-card-kicker { display:flex; flex-wrap:wrap; gap:.4rem; margin-bottom:.75rem; }
    .game-card-kicker .chip { display:inline-flex; align-items:center; gap:.3rem; border-radius:999px; padding:.34rem .6rem; background:#f3f7fb; border:1px solid #dce7f2; color:#334155; font-size:.75rem; font-weight:700; line-height:1; text-decoration:none; }
    .cheat-meta-field { border-radius: 8px; border: 1px solid rgba(0,0,0,.05); background: #f8f9fa; }
</style>
@endpush

@section('landing_content')
<section class="section translations-hero text-white">
    <div class="container-fluid px-4">
        <div class="landing-page-container">
            <div class="row g-4 align-items-center">
                <div class="col-lg-6">
                    <h1 class="display-5 fw-bold text-white">{{ __('Traduções validadas por TitleID') }}</h1>
                    <p class="lead text-white-50 mb-4">{{ __('Pacotes prontos para instalação via homebrew. Quando houver informação de build, os BIDs compatíveis também aparecem como referência.') }}</p>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="{{ route('login') }}" class="btn btn-light btn-pill px-4">{{ __('Entrar') }}</a>
                        @if(auth()->check() && auth()->user()->isSuperAdmin())
                            <a href="{{ route('translations.manage') }}" class="btn btn-outline-light btn-pill px-4">{{ __('Acessar painel') }}</a>
                        @endif
                    </div>
                </div>
                <div class="col-lg-6">
                    <img src="{{ url('landing/dist/images/banner.jpg') }}" class="img-fluid rounded-3 shadow-lg" alt="{{ __('Traduções NPShop') }}">
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section-sm bg-light">
    <div class="container-fluid px-4">
        <div class="landing-page-container">
            <div class="row g-3">
                <div class="col-lg-8">
                    <form action="{{ route('translations.public') }}" method="GET" class="row g-2">
                        <div class="col-md-9">
                            <input type="text" name="q" value="{{ $searchTerm }}" class="form-control" placeholder="{{ __('Buscar por título, descrição ou TitleID') }}">
                        </div>
                        <div class="col-md-3 d-grid">
                            <button class="btn btn-nintendo">{{ __('Filtrar') }}</button>
                        </div>
                    </form>
                </div>
                <div class="col-lg-4">
                    <div class="landing-card nintendo-card h-100">
                        <h5 class="fw-bold">{{ __('Compatibilidade por pacote') }}</h5>
                        <p class="text-muted small mb-0">{{ __('O critério obrigatório é o `TitleID` do pacote. Os BIDs são complementares e aparecem quando cadastrados.') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container-fluid px-4">
        <div class="landing-page-container">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h2 class="h4 fw-bold mb-1">{{ __('Catálogo de traduções') }}</h2>
                    <p class="text-muted small mb-0">{{ __('Cada jogo lista os pacotes disponíveis e, quando informado, também mostra os BIDs compatíveis.') }}</p>
                </div>
                @if(auth()->check() && auth()->user()->isSuperAdmin())
                    <a href="{{ route('translations.manage') }}" class="btn btn-nintendo-soft btn-sm">{{ __('Ver painel completo') }}</a>
                @endif
            </div>
            @include('translations.partials.game_groups_grid', [
                'gameGroups' => $gameGroups,
                'modalPrefix' => 'public-translations',
                'emptyMessage' => __('Nenhuma tradução disponível para os filtros atuais.'),
            ])
            <div class="mt-4">
                {{ $translations->links('pagination::bootstrap-5') }}
            </div>
        </div>
    </div>
</section>
@endsection
