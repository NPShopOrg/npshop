@props(['user'])

<div class="account-header text-center">
    <div class="account-avatar-ring">
        <img
            src="{{ $user->avatar_url ?? asset('storage/upload/profile/avatar.png') }}"
            alt="{{ $user->name }}"
            class="account-avatar"
            onerror="this.onerror=null;this.src='{{ asset('storage/upload/profile/avatar.png') }}';">
    </div>

    <div class="account-header-copy">
        <span class="account-kicker">{{ __('Conta Nintendo style') }}</span>
        <h2 class="account-name">{{ $user->name }}</h2>
        <div class="account-email">{{ $user->email }}</div>
    </div>

    <a href="{{ route('settings.index') }}" class="btn btn-light account-settings">
        <i class="bi bi-gear me-2"></i>
        {{ __('Configurações da conta') }}
    </a>
</div>
