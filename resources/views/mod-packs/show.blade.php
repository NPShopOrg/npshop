@extends('layouts.landing')

@section('title', $pack->name . ' — Mod Pack NPShop')
@section('meta_description', \Illuminate\Support\Str::limit(strip_tags((string) $pack->description), 150))
@section('canonical', route('mods.public.show', ['pack' => $pack->id]))

@section('content')
    @php
        $titleId = $pack->base_title_id;
        $assets = nps_resolve_game_assets($titleId, 'Switch');
        $gameLabel = \App\Models\Game::resolveTitleByTitleId($titleId, $pack->name);
    @endphp
    <div class="container-fluid px-4">
        <div class="landing-page-container">
            <a href="{{ route('mods.public') }}" class="btn btn-sm btn-light border mb-3">
                <i class="bi bi-arrow-left me-1"></i> {{ __('Voltar aos mods') }}
            </a>

            <div class="card border shadow-sm">
                <div class="card-header">
                    <h1 class="h4 fw-bold mb-0">{{ $pack->name }}</h1>
                </div>
                <div class="card-body">
                    <div class="row g-4">
                        <div class="col-md-4">
                            <img src="{{ $assets['image'] }}" class="img-fluid rounded border shadow-sm mb-3" alt="{{ $gameLabel }}"
                                 onerror="this.onerror=null;this.src='{{ asset('assets/nogameimage.jpg') }}';">
                            <div class="d-grid gap-2">
                                <div class="p-2 bg-light border rounded small">
                                    <strong>{{ __('TitleID:') }}</strong><br>
                                    <code>{{ $pack->base_title_id }}</code>
                                </div>
                                <div class="p-2 bg-light border rounded small">
                                    <strong>{{ __('Versão:') }}</strong><br>
                                    {{ $pack->version }}
                                </div>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <h6 class="fw-bold mb-2">{{ __('Descrição') }}</h6>
                            <p class="text-muted">{{ $pack->description ?: __('Sem descrição disponível.') }}</p>

                            @if(!empty($pack->target_build_ids))
                                <h6 class="fw-bold mb-2">{{ __('Build IDs Compatíveis') }}</h6>
                                <div class="d-flex flex-wrap gap-1 mb-3">
                                    @foreach($pack->target_build_ids as $bid)
                                        <span class="badge bg-dark">{{ $bid }}</span>
                                    @endforeach
                                </div>
                            @endif

                            @if(!empty($pack->install_instructions))
                                <h6 class="fw-bold mb-2">{{ __('Instruções de Instalação') }}</h6>
                                <ul class="small text-muted">
                                    @foreach($pack->install_instructions as $instruction)
                                        <li>{{ $instruction }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="card-footer bg-light d-flex justify-content-between flex-wrap gap-2">
                    <a href="{{ route('mods.public.title', ['titleId' => $titleId]) }}" class="btn btn-outline-secondary">
                        {{ __('Ver todos deste TitleID') }}
                    </a>
                    <a href="{{ route('login') }}" class="btn btn-primary">{{ __('Instalar via App') }}</a>
                </div>
            </div>
        </div>
    </div>
@endsection
