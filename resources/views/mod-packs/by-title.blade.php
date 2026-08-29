@extends('layouts.landing')

@section('title', 'Mod Packs por TitleID | NPShop')
@section('meta_description', 'Mods disponíveis para um TitleID específico no NPShop.')
@section('canonical', route('mods.public.title', ['titleId' => $titleId]))

@section('landing_content')
<section class="section-sm bg-light border-bottom">
    <div class="container-fluid px-4">
        <div class="landing-page-container d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h1 class="h3 fw-bold mb-1">{{ __('Mods do jogo') }}</h1>
                <p class="text-muted mb-0">TitleID: <code>{{ $titleId }}</code></p>
            </div>
            <a href="{{ route('mods.public', ['q' => $titleId]) }}" class="btn btn-outline-primary">{{ __('Voltar ao catálogo') }}</a>
        </div>
    </div>
</section>

<section class="section">
    <div class="container-fluid px-4">
        <div class="landing-page-container">
            <div class="row g-4">
                @forelse($packs as $pack)
                    @php
                        $assets = nps_resolve_game_assets($pack->base_title_id, 'Switch');
                        $gameLabel = \App\Models\Game::resolveTitleByTitleId($pack->base_title_id, $pack->name);
                    @endphp
                    <div class="col-sm-6 col-md-4 col-lg-3">
                        <div class="card h-100 shadow-sm border">
                            <div class="ratio ratio-1x1">
                                <img src="{{ $assets['image'] }}" class="card-img-top object-fit-cover" alt="{{ $gameLabel }}" loading="lazy"
                                     onerror="this.onerror=null;this.src='{{ asset('assets/nogameimage.jpg') }}';">
                            </div>
                            <div class="card-body d-flex flex-column">
                                <h6 class="card-title fw-bold mb-1 text-truncate">{{ $pack->name }}</h6>
                                <p class="small text-muted mb-2"><code>{{ $pack->base_title_id }}</code></p>
                                <p class="small text-muted mb-3 flex-grow-1">{{ \Illuminate\Support\Str::limit($pack->description, 100) }}</p>
                                <div class="d-flex gap-2 flex-wrap">
                                    <span class="badge bg-dark">{{ $pack->version }}</span>
                                    <span class="badge bg-secondary">{{ count($pack->target_build_ids ?? []) }} BIDs</span>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12 text-center py-5 text-muted">
                        <i class="bi bi-box-seam display-1 opacity-25"></i>
                        <p class="mt-3">{{ __('Nenhum mod pack encontrado para este TitleID.') }}</p>
                    </div>
                @endforelse
            </div>

            <div class="mt-5 d-flex justify-content-center">
                {{ $packs->links('pagination::bootstrap-5') }}
            </div>
        </div>
    </div>
</section>
@endsection
