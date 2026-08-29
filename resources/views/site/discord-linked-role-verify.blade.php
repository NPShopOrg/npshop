@extends('layouts.landing')

@section('title', 'Verificação de Cargos Vinculados | NPShop')
@section('meta_description', 'Página de verificação de vínculo Discord e elegibilidade de cargos Beta Testers e Premium da NPShop.')
@section('canonical', route('discord.linked-role.verify'))

@section('landing_content')
<section class="section">
    <div class="landing-page-container">
        <div class="landing-card nintendo-card">
            <h1 class="nintendo-title mb-3">{{ __('Verificação de Cargos Vinculados (Discord)') }}</h1>
            <p class="text-muted mb-4">{{ __('Conecte sua conta Discord e valide os requisitos para cargos automáticos.') }}</p>

            <div class="mb-4">
                <h2 class="h5 fw-bold">{{ __('1. Conta Discord vinculada') }}</h2>
                @if($discordLinked)
                    <p class="mb-0 text-success">{{ __('Conta Discord vinculada com sucesso.') }}</p>
                @else
                    <p class="mb-2 text-warning">{{ __('Sua conta ainda não está vinculada ao Discord.') }}</p>
                    <a href="{{ route('social.redirect', 'discord') }}" class="btn btn-primary btn-sm">{{ __('Conectar Discord') }}</a>
                @endif
            </div>

            <div class="mb-4">
                <h2 class="h5 fw-bold">{{ __('2. Elegibilidade NPShop') }}</h2>
                <ul class="text-muted mb-0 ps-3">
                    <li>{{ __('Beta Testers') }}: <strong>{{ $isBetaEligible ? 'Elegível' : 'Não elegível' }}</strong></li>
                    <li>{{ __('Premium') }}: <strong>{{ $isPremiumEligible ? 'Elegível' : 'Não elegível' }}</strong></li>
                </ul>
            </div>

            <div class="mb-4">
                <h2 class="h5 fw-bold">{{ __('3. Status no servidor Discord') }}</h2>
                @if(!$discordConfigured)
                    <p class="text-warning mb-0">{{ __('Integração Discord ainda não configurada no servidor NPShop.') }}</p>
                @elseif(!$discordLinked)
                    <p class="text-muted mb-0">{{ __('Vincule sua conta Discord para verificar status de cargos.') }}</p>
                @else
                    <ul class="text-muted mb-2 ps-3">
                        <li>{{ __('No servidor') }}: <strong>{{ $status['in_guild'] === true ? 'Sim' : ($status['in_guild'] === false ? 'Não' : 'Indisponível') }}</strong></li>
                        <li>{{ __('Cargo Beta Testers') }}: <strong>{{ $status['has_beta_role'] === true ? 'Ativo' : ($status['has_beta_role'] === false ? 'Inativo' : 'Indisponível') }}</strong></li>
                        <li>{{ __('Cargo Premium') }}: <strong>{{ $status['has_premium_role'] === true ? 'Ativo' : ($status['has_premium_role'] === false ? 'Inativo' : 'Indisponível') }}</strong></li>
                    </ul>
                    @if(!empty($status['error']))
                        <p class="text-danger small mb-0">{{ __('Falha ao consultar Discord') }}: {{ $status['error'] }}</p>
                    @endif
                @endif
            </div>

            <div class="mb-0">
                <h2 class="h5 fw-bold">{{ __('4. Sincronização') }}</h2>
                <p class="text-muted mb-2">{{ __('Após vincular, os cargos são sincronizados automaticamente. Você também pode forçar a sincronização no perfil.') }}</p>
                <a href="{{ route('profile') }}" class="btn btn-outline-primary btn-sm">{{ __('Ir para Perfil') }}</a>
            </div>
        </div>
    </div>
</section>
@endsection

