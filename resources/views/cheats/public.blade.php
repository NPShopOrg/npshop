@extends('layouts.landing')

@section('title', 'Cheats NPShop')
@section('meta_description', 'Catálogo público de cheats validados pela comunidade NPShop.')
@section('canonical', route('cheats.public'))

@push('landing_styles')
<style>
    .cheats-hero {
        background: linear-gradient(135deg, #b3000e 0%, #e60012 65%, #ff5a5f 100%);
    }
    .game-card-wrapper .card {
        border-radius: 12px;
        overflow: hidden;
        border: 1px solid #e5e7eb !important;
        transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
    }
    .game-card-wrapper .card:hover {
        transform: translateY(-3px);
        box-shadow: 0 14px 30px rgba(15, 23, 42, .14) !important;
        border-color: #bfdbfe !important;
    }
    .game-card-wrapper img {
        transition: opacity .2s;
    }
    .game-card-wrapper:hover img {
        opacity: .95;
    }
    .game-card-kicker {
        display: flex;
        flex-wrap: wrap;
        gap: .4rem;
        margin-bottom: .75rem;
    }
    .game-card-kicker .chip {
        display: inline-flex;
        align-items: center;
        gap: .3rem;
        border-radius: 999px;
        padding: .34rem .6rem;
        background: #f3f7fb;
        border: 1px solid #dce7f2;
        color: #334155;
        font-size: .75rem;
        font-weight: 700;
        line-height: 1;
        text-decoration: none;
    }
    .cheat-snippet-preview {
        max-height: 200px;
        overflow: auto;
        background: #05060d;
        border-radius: 8px;
        border: 1px solid rgba(255, 255, 255, .05);
    }
    .cheat-meta-field {
        border-radius: 8px;
        border: 1px solid rgba(0, 0, 0, .05);
        background: #f8f9fa;
    }

    @media (max-width: 768px) {
        .cheats-head {
            flex-direction: column;
            align-items: flex-start !important;
            gap: .75rem;
        }

        .cheat-meta {
            flex-direction: column;
            gap: .25rem;
        }

        .cheat-snippet {
            max-height: 240px;
            overflow: auto;
        }
    }
</style>
@endpush

@section('landing_content')
<section class="section cheats-hero text-white">
    <div class="container-fluid px-4">
        <div class="landing-page-container">
            <div class="row g-4 align-items-center">
                <div class="col-lg-6">
                    <h1 class="display-5 fw-bold text-white">{{ __('Cheats verificados pela comunidade') }}</h1>
                    <p class="lead text-white-50 mb-4">{{ __('Compartilhe códigos testados no Nintendo Switch, valide compatibilidade e mantenha o catálogo atualizado.') }}</p>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="{{ route('login') }}" class="btn btn-light btn-pill px-4">{{ __('Entrar') }}</a>
                        <a href="{{ route('cheats.manage') }}" class="btn btn-outline-light btn-pill px-4">{{ __('Acessar painel') }}</a>
                    </div>
                </div>
                <div class="col-lg-6">
                    <img src="{{ url('landing/dist/images/banner.jpg') }}" class="img-fluid rounded-3 shadow-lg" alt="{{ __('Cheats NPShop') }}">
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
                    <form action="{{ route('cheats.public') }}" method="GET" class="row g-2">
                        <div class="col-md-6">
                            <input type="text" name="q" value="{{ $searchTerm }}" class="form-control" placeholder="{{ __('Buscar por título, PID, TitleID ou categoria') }}">
                        </div>
                        <div class="col-md-4">
                            <select name="category" class="form-select">
                                <option value="">{{ __('Todas as categorias') }}</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat }}" {{ $selectedCategory === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2 d-grid">
                            <button class="btn btn-nintendo">{{ __('Filtrar') }}</button>
                        </div>
                    </form>
                </div>
                <div class="col-lg-4">
                    <div class="landing-card nintendo-card h-100">
                        <h5 class="fw-bold">{{ __('Validadores fortes') }}</h5>
                        <p class="text-muted small mb-0">{{ __('Super admins e comunidade certificam cada cheat antes de entrar no mural.') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container-fluid px-4">
        <div class="landing-page-container">
            <div class="d-flex justify-content-between align-items-center mb-3 cheats-head">
                <div>
                    <h2 class="h4 fw-bold mb-0">{{ __('Catálogo organizado por jogo') }}</h2>
                    <p class="text-muted small mb-0">{{ __('Cada título lista builds e cheats detalhados para facilitar validação.') }}</p>
                </div>
                <a href="{{ route('cheats.manage') }}" class="btn btn-nintendo-soft btn-sm">{{ __('Ver painel completo') }}</a>
            </div>

            @include('cheats.partials.game_groups_grid', [
                'gameGroups' => $gameGroups,
                'showValidationForm' => false,
                'modalPrefix' => 'public',
                'emptyMessage' => __('Nenhum cheat disponível para os filtros atuais; tente outro termo.'),
            ])

            <div class="row">
                <div class="col-12 d-flex justify-content-center">
                    {{ $cheats->links('pagination::bootstrap-5') }}
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section-sm bg-white">
    <div class="container-fluid px-4 text-center">
        <div class="landing-page-container">
            <h3 class="fw-bold">{{ __('Ajude a manter o mural vivo') }}</h3>
            <p class="text-muted">{{ __('Crie ou valide cheats, compartilhe experiências e mantenha a NPShop forte.') }}</p>
            <a href="{{ route('donate.public') }}" class="btn btn-nintendo btn-pill px-4">{{ __('Fazer uma doação') }}</a>
        </div>
    </div>
</section>
@endsection

@push('landing_scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/js/all.min.js" integrity="sha512-CuAuK+RZFgn3CX6X1cxZV8oPZxC25f6/sOlne342XQI3/OQvPsvBLnBxxt29+rsoAhH2m6q+Up2kLTlaX2Ufg==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
    document.addEventListener('click', function (event) {
        const snippetButton = event.target.closest('[data-copy-snippet]');
        if (snippetButton) {
            copyText(snippetButton, snippetButton.dataset.copySnippet || '', event);
            return;
        }
        const fieldButton = event.target.closest('[data-copy-field]');
        if (fieldButton) {
            copyText(fieldButton, fieldButton.dataset.copyField || '', event);
        }
    });

    function copyText(button, text, event) {
        if (!text) {
            return;
        }
        event?.preventDefault();
        navigator.clipboard.writeText(text).then(function () {
            const original = button.dataset.originalText ?? button.innerHTML;
            button.dataset.originalText = original;
            button.innerHTML = '{{ __('Copiado!') }}';
            setTimeout(function () {
                button.innerHTML = original;
            }, 1500);
        });
    }
</script>
@endpush
