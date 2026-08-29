<p>{{ __('Ola') }} {{ $name }},</p>

<p>{{ __('Seu perfil foi liberado como') }} <strong>{{ __('Divulgador') }}</strong> {{ __('no NPShop.') }}</p>

<p>
    {{ __('A partir de agora voce pode compartilhar seu codigo/link de referral, acompanhar cadastros e vendas no seu dashboard, e fortalecer sua comunidade com beneficios exclusivos.') }}
</p>

<p><strong>{{ __('Como funciona o programa:') }}</strong></p>
<ul>
    <li>{{ __('Compartilhe seu link de convite e seu codigo de referral.') }}</li>
    <li>{{ __('Usuarios indicados recebem vantagem no checkout quando aplicavel.') }}</li>
    <li>{{ __('Voce acumula comissao por compras aprovadas geradas pelo seu referral.') }}</li>
    <li>{{ __('Seu desempenho fica visivel no dashboard de divulgador.') }}</li>
</ul>

<p>
    <strong>{{ __('Seu codigo:') }}</strong> {{ $referralCode !== '' ? $referralCode : 'sera gerado automaticamente no painel' }}<br>
    <strong>{{ __('Seu link:') }}</strong> <a href="{{ $referralLink }}">{{ $referralLink }}</a>
</p>

<p>
    {{ __('Configure seu perfil de criador para divulgar melhor seu canal e materiais:') }}
    <a href="{{ $settingsUrl }}">{{ __('Editar perfil de criador') }}</a>
</p>

<p>
    {{ __('Acesse sua area exclusiva:') }}
    <a href="{{ $creatorDashboardUrl }}">{{ __('Dashboard de Divulgador') }}</a>
</p>

<p>{{ __('Bem-vindo ao programa de divulgacao NPShop.') }}</p>
