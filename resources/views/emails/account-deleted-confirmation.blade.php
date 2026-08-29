<x-emails.donation-layout
    :title="__('Conta excluída')"
    :preheader="__('Confirmamos a exclusão da sua conta NPShop')"
    :cta-url="url('/')"
    :cta-label="__('Visitar NPShop')"
>
    <p>Olá, {{ $name ?: 'usuário' }}.</p>

    <p>
        {{ __('Atendemos sua solicitação e excluímos sua conta NPShop associada ao e-mail') }}
        <strong>{{ $email }}</strong>.
        @if($ticketNumber)
            {{ __('O ticket') }} <strong>{{ $ticketNumber }}</strong> {{ __('foi usado como referência para este atendimento.') }}
        @endif
    </p>

    <p>
        {{ __('A exclusão removeu os registros relacionados à sua conta dentro da NPShop, incluindo sessões, tokens de serviços conectados, consoles, biblioteca, saves, shares, posts e preferências locais.') }}
        {{ __('Arquivos externos mantidos diretamente em Google Drive, OneDrive ou outro provedor sob seu controle não são apagados por nós.') }}
    </p>

    <p>
        {{ __('Obrigado por ter usado a NPShop. Desejamos tudo de bom.') }}
    </p>
</x-emails.donation-layout>
