@extends('layouts.landing')

@section('title', 'Segurança e Privacidade | NPShop')
@section('meta_description', 'Práticas de segurança e privacidade do NPShop, incluindo controles de acesso, tokens de integração e direitos do usuário.')
@section('canonical', route('site.security'))

@section('landing_content')
<section class="section">
    <div class="landing-page-container">
        <h1 class="nintendo-title mb-3">{{ __('Segurança e privacidade') }}</h1>
        <p class="nintendo-subtitle mb-4">{{ __('Resumo dos principais controles técnicos e operacionais adotados pelo NPShop.') }}</p>

        <div class="row g-3">
            <div class="col-md-6"><div class="landing-card nintendo-card h-100"><h2 class="h5 fw-bold">{{ __('Acesso autenticado') }}</h2><p class="text-muted mb-0">{{ __('Operações sensíveis exigem sessão válida e verificação de permissão no servidor.') }}</p></div></div>
            <div class="col-md-6"><div class="landing-card nintendo-card h-100"><h2 class="h5 fw-bold">{{ __('OAuth em nuvem') }}</h2><p class="text-muted mb-0">{{ __('Integrações com Google Drive e OneDrive usam OAuth e escopos autorizados.') }}</p></div></div>
            <div class="col-md-6"><div class="landing-card nintendo-card h-100"><h2 class="h5 fw-bold">{{ __('Minimização de dados') }}</h2><p class="text-muted mb-0">{{ __('Priorizamos metadados operacionais e evitamos coleta desnecessária.') }}</p></div></div>
            <div class="col-md-6"><div class="landing-card nintendo-card h-100"><h2 class="h5 fw-bold">{{ __('Controle do usuário') }}</h2><p class="text-muted mb-0">{{ __('Revogue permissões e solicite exclusão de dados pelos canais oficiais.') }}</p></div></div>
        </div>

        <div class="landing-card nintendo-card mt-3">
            <h2 class="h5 fw-bold">{{ __('Contato') }}</h2>
            <p class="text-muted mb-0">{{ __('Relatos de incidente e solicitações de privacidade:') }} <strong>{{ nps_support_email() }}</strong>.</p>
        </div>
    </div>
</section>
@endsection
