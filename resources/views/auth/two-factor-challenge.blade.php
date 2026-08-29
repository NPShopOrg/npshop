@extends('layouts.auth')
@section('content')
    <div class="card" id="loginform">
        <div class="card-body">
            <h2>{{ __('Verificação em duas etapas') }}</h2>
            <p class="text-muted fs-5 mb-4">
                {{ __('Informe o código de 6 dígitos do seu app autenticador para concluir o login.') }}
            </p>

            {{ Form::open(['route' => 'two-factor.verify', 'method' => 'post', 'id' => 'twoFactorForm', 'class' => 'form-horizontal', 'x-data' => '{ submitButtonDisabled: false }', '@submit' => 'submitButtonDisabled = true']) }}
            <div class="form-floating mb-3">
                {{ Form::text('code', null, ['class' => 'form-control form-input-bg' . ($errors->has('code') ? ' is-invalid' : ''), 'placeholder' => '000000', 'maxlength' => 16, 'required', 'autofocus']) }}
                <label for="code">{{ __('Código 2FA') }}</label>
                @error('code')
                <div class="invalid-feedback">{{ $message }}</div>
                @else
                <div class="invalid-feedback">{{ __('Digite um código válido.') }}</div>
                @enderror
            </div>

            <div class="d-grid mt-3">
                {{ Form::button(__('Validar e Entrar'), ['type' => 'submit', 'class' => 'btn btn-primary btn-lg', 'x-bind:disabled'=>'submitButtonDisabled']) }}
            </div>
            {{ Form::close() }}

            <div class="text-center mt-3">
                <a href="{{ route('login') }}" class="text-info fw-bold">{{ __('Voltar ao login') }}</a>
            </div>
        </div>
    </div>
@endsection

