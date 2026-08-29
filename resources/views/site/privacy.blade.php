@extends('layouts.landing')

@section('title', 'Política de Privacidade | NPShop')
@section('meta_description', 'Política de Privacidade da NPShop com informações sobre coleta, uso, segurança e direitos do usuário.')
@section('canonical', route('privacy'))

@section('landing_content')
<section class="section">
    <div class="landing-page-container">
        <div class="landing-card nintendo-card">
            <h1 class="nintendo-title mb-3">{{ __('Política de Privacidade') }}</h1>
            <p class="text-muted mb-4">{{ __('Última atualização:') }} {{ date('d/m/Y') }}</p>

            <section class="mb-4">
                <h2 class="h5 fw-bold">{{ __('1. Informações gerais') }}</h2>
                <p class="text-muted mb-0">{{ __('Esta política explica como coletamos, usamos e protegemos dados dos usuários na utilização da plataforma NPShop.') }}</p>
            </section>

            <section class="mb-4">
                <h2 class="h5 fw-bold">{{ __('2. Coleta de informações') }}</h2>
                <ul class="text-muted mb-0 ps-3">
                    <li>{{ __('Nome e e-mail fornecidos no cadastro.') }}</li>
                    <li>{{ __('Tokens e metadados de integração com Google Drive e OneDrive.') }}</li>
                </ul>
            </section>

            <section class="mb-4">
                <h2 class="h5 fw-bold">{{ __('3. Uso das informações') }}</h2>
                <ul class="text-muted mb-0 ps-3">
                    <li>{{ __('Permitir autenticação e operação da conta.') }}</li>
                    <li>{{ __('Executar sincronização e gerenciamento de arquivos autorizados.') }}</li>
                    <li>{{ __('Oferecer suporte técnico e comunicações operacionais.') }}</li>
                </ul>
            </section>

            <section class="mb-4">
                <h2 class="h5 fw-bold">{{ __('4. Compartilhamento') }}</h2>
                <p class="text-muted mb-0">{{ __('Não vendemos dados pessoais. O compartilhamento ocorre apenas quando necessário para prestação do serviço ou por obrigação legal.') }}</p>
            </section>

            <section class="mb-4">
                <h2 class="h5 fw-bold">{{ __('5. Segurança') }}</h2>
                <p class="text-muted mb-0">{{ __('Aplicamos controles técnicos e organizacionais para reduzir risco de acesso indevido, alteração ou perda de dados.') }}</p>
            </section>

            <section class="mb-0">
                <h2 class="h5 fw-bold">{{ __('6. Contato') }}</h2>
                <p class="text-muted mb-0">{{ __('Para dúvidas ou solicitações:') }} <strong>{{ nps_support_email() }}</strong>.</p>
            </section>
        </div>
    </div>
</section>
@endsection
