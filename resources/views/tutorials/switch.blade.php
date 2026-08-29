@extends('layouts.landing')

@section('title', 'Tutoriais Switch | NPShop')
@section('canonical', route('tutorials.switch'))

@section('landing_content')
<section class="section">
    <div class="container-fluid px-4">
        <div class="landing-page-container">
            <div class="text-center mb-4">
                <h1 class="display-6 nintendo-title">{{ __('Dicas oficiais NPShop para o Nintendo Switch') }}</h1>
                <p class="lead nintendo-subtitle">{{ __('Fluxos de operação do app e da plataforma para organizar, sincronizar e usar backups legais inseridos pelo usuário.') }}</p>
            </div>
        </div>

        <div class="landing-page-container">
            <div class="row g-4 mb-4">
                @foreach($guides as $guide)
                    <div class="col-md-4">
                        <div class="landing-card nintendo-card h-100 d-flex flex-column">
                            <h5 class="fw-bold">{{ $guide['title'] }}</h5>
                            <p class="text-muted small mb-3">{{ $guide['summary'] }}</p>
                            <ol class="ps-3 mb-4">
                                @foreach($guide['steps'] as $step)
                                    <li class="mb-2">{{ $step }}</li>
                                @endforeach
                            </ol>
                            <a href="{{ $guide['cta_route'] }}" class="btn btn-nintendo-soft mt-auto">{{ $guide['cta'] }}</a>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="landing-card nintendo-card mb-4">
                        <h4 class="fw-bold mb-3">{{ __('Curiosidades sobre o Switch e o NPShop') }}</h4>
                        <div class="row g-3">
                            @foreach($curiosities as $curiosity)
                                <div class="col-md-6">
                                    <div class="p-3 rounded-4 border bg-light h-100">
                                        <h6>{{ $curiosity['title'] }}</h6>
                                        <p class="small text-muted mb-0">{{ $curiosity['content'] }}</p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="landing-card nintendo-card">
                        <h5 class="fw-bold text-danger">{{ __('Sobre limitações legais e sua segurança') }}</h5>
                        <p class="text-muted">{{ $disclaimer }}</p>
                        <ul class="mb-0 small text-muted ps-3">
                            <li>{{ __('Mantenha sempre a mídia física original conectada ao console durante backup/restauração.') }}</li>
                            <li>{{ __('Backups são legítimos apenas para uso pessoal e com comprovação de posse da mídia.') }}</li>
                            <li>{{ __('O NPShop não distribui jogos; a plataforma auxilia na gestão de saves e recursos da comunidade.') }}</li>
                        </ul>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="landing-card nintendo-card mb-4">
                        <h5 class="fw-bold mb-3">{{ __('Formas de operação da plataforma') }}</h5>
                        <div class="d-flex flex-column gap-3">
                            @foreach($operations as $operation)
                                <div class="border p-3 rounded-3 bg-white">
                                    <div class="fs-6 fw-bold">{{ $operation['title'] }}</div>
                                    <p class="mb-0 small text-muted">{{ $operation['content'] }}</p>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="landing-card nintendo-card">
                        <h5 class="fw-bold mb-3">{{ __('Objetivo') }}</h5>
                        <p class="small text-muted mb-0">{{ __('A plataforma orienta o usuário em processos seguros de sincronização, restauração e instalação de backups legais inseridos pelo próprio usuário.') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
