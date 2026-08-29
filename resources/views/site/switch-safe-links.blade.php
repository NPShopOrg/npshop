@extends('layouts.landing')

@section('title', 'Links Úteis e Seguros do Nintendo Switch | NPShop')
@section('meta_description', 'Coleção curada de links úteis, institucionais e seguros sobre Nintendo Switch, privacidade, conta e proteção do consumidor.')
@section('canonical', route('site.switch.safe-links'))

@section('landing_content')
<section class="section">
    <div class="landing-page-container">
        <span class="nintendo-pill mb-3">{{ __('Links verificados') }}</span>
        <h1 class="nintendo-title mb-3">{{ __('Links úteis e politicamente seguros') }}</h1>
        <p class="nintendo-subtitle mb-4">
            {{ __('Seleção de fontes institucionais e oficiais para suporte, segurança da conta, privacidade, classificação indicativa e defesa do consumidor.') }}
        </p>

        <div class="row g-3">
            <div class="col-lg-6">
                <div class="landing-card nintendo-card h-100">
                    <h2 class="h6 fw-bold mb-3">{{ __('Nintendo oficial') }}</h2>
                    <ul class="mb-0 ps-3">
                        <li><a href="https://www.nintendo.com/us/switch/" target="_blank" rel="noopener noreferrer">{{ __('Nintendo Switch (site oficial)') }}</a></li>
                        <li><a href="https://en-americas-support.nintendo.com/" target="_blank" rel="noopener noreferrer">{{ __('Central de Suporte Nintendo') }}</a></li>
                        <li><a href="https://accounts.nintendo.com/" target="_blank" rel="noopener noreferrer">Nintendo Account</a></li>
                        <li><a href="https://www.nintendo.com/us/switch/online/" target="_blank" rel="noopener noreferrer">Nintendo Switch Online</a></li>
                        <li><a href="https://www.nintendo.com/us/switch/parental-controls/" target="_blank" rel="noopener noreferrer">Parental Controls</a></li>
                    </ul>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="landing-card nintendo-card h-100">
                    <h2 class="h6 fw-bold mb-3">{{ __('Privacidade e segurança digital') }}</h2>
                    <ul class="mb-0 ps-3">
                        <li><a href="https://www.nintendo.com/us/privacy-policy/" target="_blank" rel="noopener noreferrer">Nintendo Privacy Policy</a></li>
                        <li><a href="https://www.nintendo.com/us/terms-of-use/" target="_blank" rel="noopener noreferrer">Nintendo Terms of Use</a></li>
                        <li><a href="https://www.esrb.org/" target="_blank" rel="noopener noreferrer">{{ __('ESRB (classificação e recursos para famílias)') }}</a></li>
                        <li><a href="https://www.gov.br/anpd/pt-br" target="_blank" rel="noopener noreferrer">{{ __('ANPD (proteção de dados no Brasil)') }}</a></li>
                        <li><a href="https://www.gov.br/consumidor/pt-br" target="_blank" rel="noopener noreferrer">{{ __('Consumidor.gov.br (mediação de conflitos)') }}</a></li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="landing-card nintendo-card mt-4">
            <h2 class="h6 fw-bold mb-3">{{ __('Checklist rápido de segurança de conta') }}</h2>
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="p-3 rounded-3 bg-light border h-100">
                        <h3 class="h6 fw-bold">{{ __('1. Conta') }}</h3>
                        <p class="text-muted small mb-0">{{ __('Senha forte, exclusiva e atualização periódica de e-mail de recuperação.') }}</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 rounded-3 bg-light border h-100">
                        <h3 class="h6 fw-bold">{{ __('2. Família') }}</h3>
                        <p class="text-muted small mb-0">{{ __('Parental Controls ativo para tempo de jogo, compras e classificação etária.') }}</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 rounded-3 bg-light border h-100">
                        <h3 class="h6 fw-bold">{{ __('3. Compras') }}</h3>
                        <p class="text-muted small mb-0">{{ __('Preferir canais oficiais (eShop, varejo autorizado) para reduzir riscos de fraude.') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
