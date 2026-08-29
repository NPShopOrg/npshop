@extends('layouts.landing')

@section('landing_content')
<div class="container d-flex align-items-center justify-content-center" style="min-height: 80vh;">
    <div class="text-center landing-card nintendo-card p-4">
        <h1 class="display-1 nintendo-title text-muted">{{ __('Offline') }}</h1>
        <h2 class="mb-4">{{ __('Sem conexão com a internet') }}</h2>
        <p class="lead mb-4 text-muted">
            {{ __('Parece que você está desconectado. Verifique sua conexão e tente novamente. Algumas funcionalidades do app podem estar indisponíveis.') }}
        </p>
        <button onclick="window.location.reload()" class="btn btn-nintendo btn-pill px-4">
            {{ __('Tentar novamente') }}
        </button>
    </div>
</div>
@endsection
