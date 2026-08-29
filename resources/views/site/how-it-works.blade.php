@extends('layouts.landing')

@section('title', 'Como Funciona | NPShop')
@section('meta_description', 'Entenda como o NPShop conecta sua nuvem, organiza arquivos de salvamento e permite restauração segura em dispositivos autorizados.')
@section('canonical', route('site.how-it-works'))

@section('landing_content')
<section class="section">
    <div class="landing-page-container">
        <h1 class="nintendo-title mb-3">{{ __('Como o NPShop funciona') }}</h1>
        <p class="nintendo-subtitle mb-4">{{ __('Visão completa de operação do app: onboarding, sincronização, biblioteca, compartilhamento e uso de backups legais inseridos pelo usuário.') }}</p>

        <div class="row g-3">
            <div class="col-md-6">
                <div class="landing-card nintendo-card h-100">
                    <h2 class="h5 fw-bold">{{ __('1. Cadastro e autenticação') }}</h2>
                    <p class="text-muted mb-0">{{ __('Acesso por conta autenticada, com controles de sessão e permissão por usuário.') }}</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="landing-card nintendo-card h-100">
                    <h2 class="h5 fw-bold">{{ __('2. Conexão de nuvem') }}</h2>
                    <p class="text-muted mb-0">{{ __('Google Drive e OneDrive conectados via OAuth para sincronização segura de arquivos.') }}</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="landing-card nintendo-card h-100">
                    <h2 class="h5 fw-bold">{{ __('3. Biblioteca e metadados') }}</h2>
                    <p class="text-muted mb-0">{{ __('Organização por jogo, TitleID, versão e histórico para facilitar busca e rastreabilidade.') }}</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="landing-card nintendo-card h-100">
                    <h2 class="h5 fw-bold">{{ __('4. Consoles autorizados') }}</h2>
                    <p class="text-muted mb-0">{{ __('Operações liberadas por dispositivo aprovado, com possibilidade de revogação a qualquer momento.') }}</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="landing-card nintendo-card h-100">
                    <h2 class="h5 fw-bold">{{ __('5. Compartilhamento controlado') }}</h2>
                    <p class="text-muted mb-0">{{ __('Links de compartilhamento com controle de ativação e estatística de acessos.') }}</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="landing-card nintendo-card h-100">
                    <h2 class="h5 fw-bold">{{ __('6. Restauração e instalação legal') }}</h2>
                    <p class="text-muted mb-0">{{ __('Fluxos orientados para restauração e instalação de backups legais inseridos na plataforma pelo usuário.') }}</p>
                </div>
            </div>
        </div>

        <div class="landing-card nintendo-card mt-4">
            <h2 class="h5 fw-bold mb-3">{{ __('Fluxo operacional resumido') }}</h2>
            <ol class="mb-0 text-muted ps-3">
                <li>{{ __('Conecte a conta de nuvem e valide a pasta de operação.') }}</li>
                <li>{{ __('Envie backups legais e acompanhe o processamento no painel.') }}</li>
                <li>{{ __('Gerencie biblioteca, versões e compartilhamentos conforme necessidade.') }}</li>
                <li>{{ __('Restaure saves e realize a instalação de backups legais inseridos pelo usuário.') }}</li>
            </ol>
        </div>
    </div>
</section>
@endsection
