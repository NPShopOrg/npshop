@extends('layouts.landing')

@section('title', 'FAQ | NPShop')
@section('meta_description', 'Perguntas frequentes sobre contas, sincronização, segurança, privacidade e suporte no NPShop.')
@section('canonical', route('site.faq'))

@section('landing_content')
<section class="section">
    <div class="landing-page-container">
        <h1 class="nintendo-title mb-4">{{ __('Perguntas frequentes') }}</h1>

        <div class="landing-card nintendo-card mb-3">
            <h2 class="h6 fw-bold">{{ __('1. O que é o NPShop?') }}</h2>
            <p class="text-muted mb-0">{{ __('Plataforma para organizar e sincronizar arquivos de salvamento em contas de nuvem autorizadas.') }}</p>
        </div>

        <div class="landing-card nintendo-card mb-3">
            <h2 class="h6 fw-bold">{{ __('2. Quais provedores são suportados?') }}</h2>
            <p class="text-muted mb-0">{{ __('Google Drive e OneDrive.') }}</p>
        </div>

        <div class="landing-card nintendo-card mb-3">
            <h2 class="h6 fw-bold">{{ __('3. Onde meus arquivos ficam armazenados?') }}</h2>
            <p class="text-muted mb-0">{{ __('Na sua própria conta de nuvem, conforme permissões concedidas.') }}</p>
        </div>

        <div class="landing-card nintendo-card mb-3">
            <h2 class="h6 fw-bold">{{ __('4. Posso revogar o acesso?') }}</h2>
            <p class="text-muted mb-0">{{ __('Sim. No painel do NPShop e nas configurações de segurança do Google/Microsoft.') }}</p>
        </div>

        <div class="landing-card nintendo-card mb-3">
            <h2 class="h6 fw-bold">{{ __('5. Como falar com suporte?') }}</h2>
            <p class="text-muted mb-0">{{ __('Envie email para') }} <strong>{{ nps_support_email() }}</strong>.</p>
        </div>

        <div class="landing-card nintendo-card">
            <h2 class="h6 fw-bold">{{ __('6. O NPShop exibe anúncios para todos?') }}</h2>
            <p class="text-muted mb-0">{{ __('Não. A exibição pode variar conforme regras internas e histórico de apoio ao projeto.') }}</p>
        </div>
    </div>
</section>
@endsection
