@extends('layouts.landing')

@section('title', 'Termos de Serviço do Bot Discord | NPShop')
@section('meta_description', 'Termos de Serviço do Bot Discord da NPShop para verificação de vínculo e sincronização de cargos.')
@section('canonical', route('discord.bot.terms'))

@section('landing_content')
<section class="section">
    <div class="landing-page-container">
        <div class="landing-card nintendo-card">
            <h1 class="nintendo-title mb-3">{{ __('Termos de Serviço do Bot Discord (NPShop)') }}</h1>
            <p class="text-muted mb-4">{{ __('Última atualização:') }} {{ date('d/m/Y') }}</p>

            <section class="mb-4">
                <h2 class="h5 fw-bold">{{ __('1. Aceite') }}</h2>
                <p class="text-muted mb-0">{{ __('Ao usar o bot no servidor Discord da NPShop, você concorda com estes termos.') }}</p>
            </section>

            <section class="mb-4">
                <h2 class="h5 fw-bold">{{ __('2. Funcionalidade') }}</h2>
                <p class="text-muted mb-0">{{ __('O bot executa verificação de vínculo de conta e sincronização de cargos com base nas regras da plataforma NPShop.') }}</p>
            </section>

            <section class="mb-4">
                <h2 class="h5 fw-bold">{{ __('3. Condições de uso') }}</h2>
                <ul class="text-muted mb-0 ps-3">
                    <li>{{ __('Não tentar burlar critérios de elegibilidade de cargos.') }}</li>
                    <li>{{ __('Não abusar de fluxos de autenticação ou automações do bot.') }}</li>
                    <li>{{ __('Cumprir as regras do servidor Discord e da plataforma NPShop.') }}</li>
                </ul>
            </section>

            <section class="mb-4">
                <h2 class="h5 fw-bold">{{ __('4. Limitações') }}</h2>
                <p class="text-muted mb-0">{{ __('A disponibilidade do bot pode variar por manutenção, limitações técnicas da API Discord ou medidas de segurança.') }}</p>
            </section>

            <section class="mb-0">
                <h2 class="h5 fw-bold">{{ __('5. Contato') }}</h2>
                <p class="text-muted mb-0">{{ __('Para suporte:') }} <strong>{{ nps_support_email() }}</strong>.</p>
            </section>
        </div>
    </div>
</section>
@endsection

