@extends('layouts.admin')
@section('title', __('Vincular perfil Nintendo'))

@section('content')
<div class="container py-4" style="max-width: 640px;">
    <h1 class="h3 mb-1">{{ __('Vincular perfil') }}</h1>
    <p class="text-muted mb-4">
        {{ __('Digite o código exibido no seu Nintendo Switch para vincular o perfil à sua conta NPShop.') }}
    </p>

    @if ($errors->has('user_code'))
        <div class="alert alert-danger">{{ $errors->first('user_code') }}</div>
    @endif
    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if (session('info'))
        <div class="alert alert-info">{{ session('info') }}</div>
    @endif

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="POST" action="{{ route('profiles.link.approve') }}">
                @csrf
                <label for="user_code" class="form-label fw-semibold">
                    {{ __('Código do perfil (exibido no console)') }}
                </label>
                <input id="user_code" name="user_code"
                       class="form-control form-control-lg text-center text-uppercase"
                       style="letter-spacing:.3em; font-variant-numeric: tabular-nums;"
                       placeholder="ABCD-EFGH" autocomplete="one-time-code"
                       value="{{ $q }}" maxlength="9" required>
                <div class="form-text">{{ __('Formato ABCD-EFGH.') }}</div>
                <button class="btn btn-primary btn-lg w-100 mt-3">
                    {{ __('Vincular perfil') }}
                </button>
            </form>
        </div>
    </div>

    <p class="text-muted small mt-3 mb-0">
        {{ __('Cada perfil vira uma conta Nintendo própria na sua conta NPShop — você pode ter vários perfis, em um ou mais consoles.') }}
    </p>
</div>
@endsection
