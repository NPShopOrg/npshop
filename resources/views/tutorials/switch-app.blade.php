@extends('layouts.landing')

@section('title', 'App para Switch | NPShop')
@section('canonical', route('tutorials.switch.app'))

@section('landing_content')
<section class="section">
    <div class="container-fluid px-4">
        <div class="landing-page-container">
            <div class="text-center mb-4">
                <h1 class="display-6 nintendo-title">{{ __('Tutorial: App para Switch') }}</h1>
                <p class="lead nintendo-subtitle">{{ __('Guia rapido para baixar o ultimo release oficial e copiar para o cartao SD do Nintendo Switch.') }}</p>
            </div>
        </div>

        <div class="landing-page-container">
            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="landing-card nintendo-card h-100">
                        <h4 class="fw-bold mb-3">{{ __('Passo a passo') }}</h4>
                        <ol class="ps-3 mb-0">
                            @foreach($steps as $step)
                                <li class="mb-2">{{ $step }}</li>
                            @endforeach
                        </ol>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="landing-card nintendo-card mb-4">
                        <h5 class="fw-bold mb-3">{{ __('Download oficial') }}</h5>
                        <p class="small text-muted">{{ __('Use sempre o release mais recente da pagina oficial do projeto.') }}</p>
                        <a href="{{ $latestReleaseUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-nintendo w-100">
                            {{ __('Baixar ultimo release') }}
                        </a>
                    </div>

                    <div class="landing-card nintendo-card">
                        <h5 class="fw-bold mb-3">{{ __('Boas praticas') }}</h5>
                        <ul class="small text-muted ps-3 mb-0">
                            @foreach($tips as $tip)
                                <li class="mb-2">{{ $tip }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
