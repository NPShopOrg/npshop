@extends('layouts.landing')

@section('title', __('Estatísticas do Nintendo Switch | NPShop'))
@section('meta_description', __('Painel público com estatísticas do Nintendo Switch, data-base explícita e links para relatórios oficiais.'))
@section('canonical', route('site.switch.stats'))

@section('landing_content')
<section class="section">
    <div class="landing-page-container">
        <span class="nintendo-pill mb-3">{{ __('Dados com data-base') }}</span>
        <h1 class="nintendo-title mb-3">{{ __('Estatísticas públicas do Nintendo Switch') }}</h1>
        <p class="nintendo-subtitle mb-4">
            {{ __('Para evitar ambiguidades, todos os números abaixo trazem referência de data e fonte. Em métricas de mercado, os valores mudam a cada trimestre fiscal.') }}
        </p>

        <div class="landing-card nintendo-card mb-4">
            <h2 class="h5 fw-bold mb-3">{{ __('Resumo oficial (data-base: 31 dezembro 2025)') }}</h2>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                    <tr>
                        <th>{{ __('Métrica') }}</th>
                        <th>{{ __('Valor') }}</th>
                        <th>{{ __('Fonte') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr>
                        <td>{{ __('Vendas acumuladas de hardware Nintendo Switch') }}</td>
                        <td>{{ __('150,86 milhões de unidades') }}</td>
                        <td>Financial Results FY ended Mar/2026 (publicado em 04/02/2026)</td>
                    </tr>
                    <tr>
                        <td>{{ __('Vendas acumuladas de software Nintendo Switch') }}</td>
                        <td>{{ __('1.391,23 milhões de unidades') }}</td>
                        <td>Financial Results FY ended Mar/2026 (publicado em 04/02/2026)</td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <div class="landing-card nintendo-card h-100">
                    <h2 class="h6 fw-bold">{{ __('Como interpretar corretamente') }}</h2>
                    <ul class="text-muted mb-0 ps-3">
                        <li>{{ __('Hardware acumulado representa total histórico de unidades vendidas no ciclo.') }}</li>
                        <li>{{ __('Software acumulado inclui first-party e third-party no ecossistema Switch.') }}</li>
                        <li>{{ __('Relatórios trimestrais podem revisar projeções para cima ou para baixo.') }}</li>
                    </ul>
                </div>
            </div>
            <div class="col-md-6">
                <div class="landing-card nintendo-card h-100">
                    <h2 class="h6 fw-bold">{{ __('Princípio editorial desta página') }}</h2>
                    <p class="text-muted mb-0">
                        {{ __('Usamos somente fonte institucional e não apresentamos estimativas não verificadas. Quando houver atualização de trimestre, a data-base precisa ser ajustada junto com os números.') }}
                    </p>
                </div>
            </div>
        </div>

        <div class="landing-card nintendo-card mt-4">
            <h2 class="h6 fw-bold mb-2">{{ __('Fontes oficiais para acompanhamento') }}</h2>
            <ul class="mb-0 small text-muted ps-3">
                <li><a href="https://www.nintendo.co.jp/ir/en/finance/hard_soft/index.html" target="_blank" rel="noopener noreferrer">Nintendo IR - Hardware / Software Sales Units</a></li>
                <li><a href="https://www.nintendo.co.jp/ir/en/finance/index.html" target="_blank" rel="noopener noreferrer">Nintendo IR - Finance (hub de relatórios)</a></li>
                <li><a href="https://www.nintendo.co.jp/ir/pdf/2026/260204e.pdf" target="_blank" rel="noopener noreferrer">Nintendo Financial Results (04 fev 2026)</a></li>
            </ul>
        </div>
    </div>
</section>
@endsection
