@extends('layouts.landing')

@section('title', 'História do Nintendo Switch | NPShop')
@section('meta_description', 'Linha do tempo pública e segura do Nintendo Switch com marcos oficiais e evolução de hardware.')
@section('canonical', route('site.switch.history'))

@section('landing_content')
<section class="section">
    <div class="landing-page-container">
        <span class="nintendo-pill mb-3">{{ __('História oficial') }}</span>
        <h1 class="nintendo-title mb-3">{{ __('Linha do tempo do Nintendo Switch') }}</h1>
        <p class="nintendo-subtitle mb-4">
            {{ __('O Nintendo Switch consolidou o formato híbrido (portátil + TV) e redefiniu o ciclo de vida da plataforma Nintendo. Abaixo está uma linha do tempo com base em fontes oficiais públicas.') }}
        </p>

        <div class="landing-card nintendo-card">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                    <tr>
                        <th>{{ __('Data') }}</th>
                        <th>{{ __('Marco') }}</th>
                        <th>{{ __('Impacto') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr>
                        <td>Mar 2017</td>
                        <td>{{ __('Início da geração Nintendo Switch') }}</td>
                        <td>{{ __('Início da geração híbrida com Joy-Con destacáveis e foco em transição portátil/TV.') }}</td>
                    </tr>
                    <tr>
                        <td>20 set 2019</td>
                        <td>Nintendo Switch Lite</td>
                        <td>{{ __('Modelo focado em portabilidade, ampliando acesso por faixa de preço e perfil de uso.') }}</td>
                    </tr>
                    <tr>
                        <td>08 out 2021</td>
                        <td>Nintendo Switch OLED Model</td>
                        <td>{{ __('Tela OLED de 7", ajustes de áudio e dock com porta LAN para melhorar experiência geral.') }}</td>
                    </tr>
                    <tr>
                        <td>2017-2025</td>
                        <td>{{ __('Expansão contínua do catálogo first-party e third-party') }}</td>
                        <td>{{ __('Aumento da base ativa de jogadores e fortalecimento do ecossistema online e digital.') }}</td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="row g-3 mt-1">
            <div class="col-md-6">
                <div class="landing-card nintendo-card h-100">
                    <h2 class="h6 fw-bold">{{ __('Por que o formato híbrido foi decisivo') }}</h2>
                    <ul class="text-muted mb-0 ps-3">
                        <li>{{ __('Unificou público portátil e de console de mesa na mesma plataforma.') }}</li>
                        <li>{{ __('Facilitou estratégia de software com uma base única de hardware.') }}</li>
                        <li>{{ __('Reduziu fricção de uso: jogar na TV e continuar no modo portátil.') }}</li>
                    </ul>
                </div>
            </div>
            <div class="col-md-6">
                <div class="landing-card nintendo-card h-100">
                    <h2 class="h6 fw-bold">{{ __('Contexto institucional') }}</h2>
                    <p class="text-muted mb-0">
                        {{ __('Em comunicados a investidores, a Nintendo destaca o Switch como plataforma central da estratégia de expansão de IP e serviços de conta, com foco em ciclo longo de engajamento.') }}
                    </p>
                </div>
            </div>
        </div>

        <div class="landing-card nintendo-card mt-4">
            <h2 class="h6 fw-bold mb-2">{{ __('Fontes oficiais') }}</h2>
            <ul class="mb-0 small text-muted ps-3">
                <li><a href="https://www.nintendo.co.jp/ir/en/finance/hard_soft/index.html" target="_blank" rel="noopener noreferrer">Nintendo IR - Hardware/Software Sales Units</a></li>
                <li><a href="https://www.nintendo.co.jp/ir/pdf/2026/260204e.pdf" target="_blank" rel="noopener noreferrer">Nintendo Financial Results (FY ended March 2026, publicado em 4 fev 2026)</a></li>
                <li><a href="https://www.nintendo.co.uk/News/2021/July/Meet-the-new-Nintendo-Switch-OLED-Model-launching-on-8th-October-2021-2004851.html" target="_blank" rel="noopener noreferrer">Nintendo UK: anúncio do modelo OLED (8 out 2021)</a></li>
                <li><a href="https://www.nintendo.co.uk/News/2019/July/Introducing-Nintendo-Switch-Lite-a-new-version-of-the-Nintendo-Switch-system-that-s-optimized-for-personal-handheld-play--1594975.html" target="_blank" rel="noopener noreferrer">Nintendo UK: anúncio do Switch Lite (20 set 2019)</a></li>
            </ul>
        </div>
    </div>
</section>
@endsection
