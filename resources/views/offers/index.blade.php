@extends('layouts.admin')

@section('page-title')
    {{ __('Promocoes & Ofertas') }}
@endsection

@section('content')
    @include('partials.library_theme')
    <style>
        .offers-hero {
            background:
                radial-gradient(circle at top left, rgba(230, 0, 18, .16), transparent 34%),
                linear-gradient(135deg, #fff 0%, #fff8f8 40%, #f7fafc 100%);
            border: 1px solid #e9eef5;
            border-radius: 22px;
            padding: 1.4rem;
            margin-bottom: 1.25rem;
        }

        .offers-pill {
            display: inline-flex;
            align-items: center;
            gap: .45rem;
            border-radius: 999px;
            padding: .38rem .7rem;
            background: #fff;
            border: 1px solid #dbe5f0;
            color: #334155;
            font-weight: 700;
            font-size: .78rem;
        }

        .offers-card {
            border: 1px solid #e8edf4;
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 12px 30px rgba(15, 23, 42, .06);
            height: 100%;
        }

        .offers-card-media {
            aspect-ratio: 16 / 10;
            background: linear-gradient(135deg, #f8fafc 0%, #eef2f7 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            position: relative;
        }

        .offers-card-media img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .offers-card-media.is-loading::before {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(90deg, rgba(255,255,255,0) 0%, rgba(255,255,255,.55) 50%, rgba(255,255,255,0) 100%);
            transform: translateX(-100%);
            animation: offers-shimmer 1.6s infinite;
            z-index: 1;
        }

        @keyframes offers-shimmer {
            100% {
                transform: translateX(100%);
            }
        }

        .offers-card-preview {
            width: 100%;
            height: 100%;
            padding: 1rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: #fff;
            position: relative;
            overflow: hidden;
        }

        .offers-card-preview.provider-amazon {
            background: linear-gradient(135deg, #111827 0%, #232f3e 55%, #ff9900 100%);
        }

        .offers-card-preview.provider-mercadolivre {
            background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 40%, #ffe600 100%);
            color: #0f172a;
        }


        .offers-card-preview .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            font-size: .78rem;
            font-weight: 800;
            letter-spacing: .04em;
            text-transform: uppercase;
        }

        .offers-card-preview .headline {
            font-size: 1.05rem;
            font-weight: 800;
            line-height: 1.2;
            max-width: 18ch;
        }

        .offers-card-preview .meta {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            font-size: .8rem;
            font-weight: 700;
            opacity: .9;
        }

        .offers-card-preview .topline {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: .75rem;
        }

        .offers-card-preview .badge-stack {
            display: flex;
            flex-wrap: wrap;
            gap: .45rem;
        }

        .offers-card-preview .badge-stack span,
        .offers-card-preview .ribbon {
            display: inline-flex;
            align-items: center;
            gap: .3rem;
            padding: .35rem .6rem;
            border-radius: 999px;
            font-size: .72rem;
            font-weight: 800;
            backdrop-filter: blur(8px);
        }

        .offers-card-preview .badge-stack span {
            background: rgba(255, 255, 255, .18);
            border: 1px solid rgba(255, 255, 255, .24);
        }

        .offers-card-preview.provider-mercadolivre .badge-stack span,
        .offers-card-preview.provider-mercadolivre .ribbon {
            background: rgba(255, 255, 255, .45);
            border: 1px solid rgba(15, 23, 42, .12);
        }


        .offers-card-preview .ribbon {
            background: rgba(15, 23, 42, .28);
            border: 1px solid rgba(255, 255, 255, .18);
        }

        .offers-card-preview .price-line {
            display: flex;
            align-items: baseline;
            gap: .55rem;
            flex-wrap: wrap;
        }

        .offers-card-preview .price-line .current {
            font-size: 1.05rem;
            font-weight: 900;
        }

        .offers-card-preview .price-line .old {
            font-size: .8rem;
            text-decoration: line-through;
            opacity: .8;
        }

        .offers-store-mark {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 1.4rem;
            height: 1.4rem;
            border-radius: 999px;
            font-size: .68rem;
            font-weight: 900;
            letter-spacing: .02em;
            background: rgba(255, 255, 255, .24);
            border: 1px solid rgba(255,255,255,.24);
        }

        .offers-store-mark.amazon {
            background: rgba(17, 24, 39, .45);
            color: #fff;
        }

        .offers-store-mark.mercadolivre {
            background: rgba(255, 230, 0, .92);
            color: #0f172a;
            border-color: rgba(15, 23, 42, .15);
        }


        .offers-store-mark.generic {
            background: rgba(148, 163, 184, .22);
            color: #fff;
        }

        .offers-card-body {
            padding: 1rem;
        }

        .offers-provider {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            font-size: .76rem;
            font-weight: 800;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: .06em;
        }

        .offers-price {
            display: flex;
            align-items: baseline;
            gap: .55rem;
            flex-wrap: wrap;
        }

        .offers-price .current {
            font-size: 1.25rem;
            font-weight: 800;
            color: #0f172a;
        }

        .offers-price .old {
            color: #94a3b8;
            text-decoration: line-through;
            font-weight: 600;
        }

        .offers-chip-list {
            display: flex;
            flex-wrap: wrap;
            gap: .45rem;
        }

        .offers-chip-list a,
        .offers-chip-list span {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            border-radius: 999px;
            padding: .4rem .7rem;
            background: #f8fafc;
            border: 1px solid #dce5f0;
            color: #334155;
            text-decoration: none;
            font-weight: 700;
            font-size: .8rem;
        }

        .offers-quick-card {
            border: 1px solid #e8edf4;
            border-radius: 18px;
            padding: 1rem;
            background: #fff;
            box-shadow: 0 12px 30px rgba(15, 23, 42, .05);
            height: 100%;
        }

        .offers-auto-card {
            border: 1px solid #e8edf4;
            border-radius: 18px;
            background: linear-gradient(180deg, #fff 0%, #fbfdff 100%);
            box-shadow: 0 12px 30px rgba(15, 23, 42, .05);
            height: 100%;
        }

        .offers-action-row {
            display: flex;
            gap: .65rem;
            margin-top: auto;
        }

        .offers-action-row .btn {
            flex: 1 1 auto;
        }
    </style>

    <div class="container-fluid px-0">
        <div class="offers-hero">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
                <div>
                    <h1 class="h4 fw-bold mb-1">{{ __('Promocoes & Ofertas Nintendo') }}</h1>
                    <p class="text-muted mb-0">{{ __('Consoles, acessorios, jogos e buscas afiliadas em marketplaces. Agora a pagina monta buscas automaticas para Amazon e Mercado Livre a partir dos termos monitorados ou da busca manual.') }}</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="offers-pill"><i class="bi bi-tags-fill text-danger"></i> {{ $offers->total() }} {{ __('ofertas') }}</span>
                    <span class="offers-pill"><i class="bi bi-shop"></i> Amazon + Mercado Livre</span>
                    @if(auth()->user()?->isSuperAdmin())
                        <a href="{{ route('offers.monitoring.index') }}" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-radar me-1"></i> {{ __('Monitoramento') }}
                        </a>
                    @endif
                </div>
            </div>
        </div>

        <form action="{{ route('offers.index') }}" method="GET" class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold text-secondary">{{ __('Buscar') }}</label>
                        <input type="text" class="form-control" name="q" value="{{ $search }}" placeholder="{{ __('Nintendo, Joy-Con, Zelda, OLED...') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold text-secondary">{{ __('Loja') }}</label>
                        <select name="provider" class="form-select">
                            <option value="">{{ __('Todas') }}</option>
                            @foreach($providers as $key => $label)
                                <option value="{{ $key }}" @selected($activeProvider === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold text-secondary">{{ __('Categoria') }}</label>
                        <select name="category" class="form-select">
                            <option value="">{{ __('Todas') }}</option>
                            @foreach($categories as $category)
                                <option value="{{ $category }}" @selected($activeCategory === $category)>{{ $category }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-1 d-grid">
                        <button class="btn btn-primary">{{ __('Filtrar') }}</button>
                    </div>
                </div>
            </div>
        </form>



        @if(count($officialOffers))
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div>
                    <h2 class="h5 fw-bold mb-1">{{ __('Ofertas com preco real') }}</h2>
                    <p class="text-muted mb-0">{{ __('Resultados oficiais encontrados por API de marketplace.') }}</p>
                </div>
            </div>


        @elseif($search && !$officialMarketplaceReady)
            <div class="alert alert-light border mb-4">
                <strong>{{ __('Preco real por API oficial ainda nao ativo.') }}</strong>
                {{ __('Para Mercado Livre, configure AFFILIATE_MERCADOLIVRE_ACCESS_TOKEN. Amazon exige credenciais oficiais da Product Advertising API / Creators API alem da tag.') }}
            </div>
        @endif

        <div class="row g-3 mb-4">
            @foreach($quickSections as $section)
                <div class="col-lg-4">
                    <div class="offers-quick-card">
                        <h2 class="h6 fw-bold mb-3">{{ $section['title'] }}</h2>
                        <div class="d-flex flex-column gap-3">
                            @foreach($section['items'] as $item)
                                <div>
                                    <div class="fw-semibold mb-2">{{ $item['label'] }}</div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @if($offers->count())
            <div class="row g-3">
                @foreach($offers as $offer)
                    @php
                        $current = $offer->price_amount !== null ? app(\App\Services\GameStorefrontService::class)->formatMoney((float) $offer->price_amount, (string) ($offer->currency ?? '')) : null;
                        $old = $offer->compare_at_amount !== null ? app(\App\Services\GameStorefrontService::class)->formatMoney((float) $offer->compare_at_amount, (string) ($offer->currency ?? '')) : null;
                        $hasDiscount = $offer->price_amount !== null && $offer->compare_at_amount !== null && (float) $offer->compare_at_amount > (float) $offer->price_amount;
                        $discountPercent = $hasDiscount ? (int) round((1 - ((float) $offer->price_amount / (float) $offer->compare_at_amount)) * 100) : null;
                    @endphp
                    <div class="col-md-6 col-xl-4">
                        <div class="offers-card">
                            <div class="offers-card-media">
                                @if(!empty($offer->resolved_image_url))
                                    <div class="offers-card-media is-loading">
                                        <img src="{{ $offer->resolved_image_url }}" alt="{{ $offer->title }}" loading="lazy" onload="this.parentElement.classList.remove('is-loading')" onerror="this.onerror=null;this.src='{{ asset('images/switch.png') }}';this.parentElement.classList.remove('is-loading')">
                                    </div>
                                @else
                                    <div class="offers-card-preview provider-{{ $offer->provider }}">
                                        <div class="topline">
                                            <div class="badge-stack">
                                                <span>@include('partials.offers.store_mark', ['provider' => $offer->provider]) {{ ucfirst((string) $offer->provider) }}</span>
                                                <span><i class="bi bi-grid"></i> {{ $offer->category ?: 'Nintendo' }}</span>
                                            </div>
                                            <span class="ribbon">{{ $discountPercent ? ('-' . $discountPercent . '%') : __('Oferta') }}</span>
                                        </div>
                                        <div class="headline">{{ $offer->title }}</div>
                                        @if($current)
                                            <div class="price-line">
                                                <span class="current">{{ $current }}</span>
                                                @if($old)
                                                    <span class="old">{{ $old }}</span>
                                                @endif
                                            </div>
                                        @endif
                                        <div class="meta">
                                            <i class="bi bi-box-arrow-up-right"></i> {{ __('Abrir anuncio') }}
                                        </div>
                                    </div>
                                @endif
                            </div>
                            <div class="offers-card-body d-flex flex-column gap-3">
                                <div class="offers-provider">
                                    <i class="bi bi-shop"></i> {{ ucfirst((string) $offer->provider) }}
                                    @if($offer->category)
                                        <span class="text-muted">{{ $offer->category }}</span>
                                    @endif
                                </div>
                                <div>
                                    <h3 class="h6 fw-bold mb-1">{{ $offer->title }}</h3>
                                    @if($offer->platform)
                                        <div class="text-muted small">{{ $offer->platform }}</div>
                                    @endif
                                </div>
                                <div class="offers-price">
                                    @if($current)
                                        <span class="current">{{ $current }}</span>
                                    @endif
                                    @if($old)
                                        <span class="old">{{ $old }}</span>
                                    @endif
                                    @if($discountPercent)
                                        <span class="badge bg-danger">-{{ $discountPercent }}%</span>
                                    @endif
                                </div>
                                <div class="offers-chip-list">
                                    @if($offer->is_affiliate)
                                        <span><i class="bi bi-link-45deg"></i> {{ __('Afiliado') }}</span>
                                    @endif
                                    @if($offer->updated_at)
                                        <span><i class="bi bi-clock-history"></i> {{ $offer->updated_at->format('d/m H:i') }}</span>
                                    @endif
                                </div>
                                <div class="offers-action-row">
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="d-flex justify-content-center mt-4">
                {{ $offers->links('pagination::bootstrap-5') }}
            </div>
        @else
            <div class="card border-0 shadow-sm">
                <div class="card-body py-5 text-center">
                    <i class="bi bi-search-heart fs-1 text-muted mb-3"></i>
                    <h2 class="h5 fw-bold mb-2">{{ __('Nenhuma oferta cadastrada ainda') }}</h2>
                    <p class="text-muted mb-0">{{ __('A base da pagina ja esta pronta. Enquanto isso, use as buscas rapidas acima para abrir Amazon e Mercado Livre com seu afiliado.') }}</p>
                </div>
            </div>
        @endif
    </div>
@endsection
