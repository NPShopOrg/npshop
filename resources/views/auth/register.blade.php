@extends('layouts.auth')
@section('content')
    <div class="card" id="loginform">
        <div class="card-body">
            <h2>{{ __('Registro') }}</h2>
            <p class="text-muted fs-4">
                {{ __('Preencha os detalhes para se cadastrar') }}
            </p>
            {{ Form::open(array('route' => 'register', 'method' => 'post', 'id' => 'loginForm', 'x-data' => '{ submitButtonDisabled: false }', '@submit' => 'submitButtonDisabled = true')) }}
            <div class="form-floating mb-3">
                {{ Form::text('name', null, ['class' => 'form-control form-input-bg' . ($errors->has('name') ? ' is-invalid' : ''), 'placeholder' => __('Digite seu nome'), 'required', 'autofocus']) }}
                <label for="name">{{ __('Nome Completo') }}</label>
                @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
                @else
                    <div class="invalid-feedback">{{ __('O nome é obrigatório') }}</div>
                    @enderror
                    <small class="text-muted">{{ __('Como deseja ser chamado na NPShop?') }}</small>
            </div>
            <div class="form-floating mb-3">
                {{ Form::email('email', null, ['class' => 'form-control form-input-bg' . ($errors->has('email') ? ' is-invalid' : ''), 'placeholder' => 'email@example.com', 'required']) }}
                <label for="email">{{ __('Email') }}</label>
                @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
                @else
                    <div class="invalid-feedback">{{ __('Digite um email válido') }}</div>
                    @enderror
                    <small class="text-muted">{{ __('Este será seu login de acesso.') }}</small>
            </div>
            <div class="form-floating mb-3">
                {{ Form::password('password', ['class' => 'form-control form-input-bg' . ($errors->has('password') ? ' is-invalid' : ''), 'id' => 'input-password', 'placeholder' => '*********', 'required']) }}
                <label for="password">{{ __('Senha') }}</label>
                @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
                @else
                    <div class="invalid-feedback">{{ __('Escolha uma senha segura') }}</div>
                    @enderror
                    <small class="text-muted">{{ __('Mínimo de 8 caracteres.') }}</small>
            </div>
            <div class="form-floating mb-3">
                {{ Form::password('password_confirmation', ['class' => 'form-control form-input-bg' . ($errors->has('password_confirmation') ? ' is-invalid' : ''), 'id' => 'confirm-input-password', 'placeholder' => __('Repita a senha acima'), 'required']) }}
                <label for="password_confirmation">{{ __('Confirmação de senha') }}</label>
                @error('password_confirmation')
                <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <div class="form-floating mb-3">
                {{ Form::text('referral_code', old('referral_code'), [
                    'class' => 'form-control form-input-bg' . ($errors->has('referral_code') ? ' is-invalid' : ''),
                    'id' => 'referral_code',
                    'placeholder' => __('Código de indicação (opcional)')
                ]) }}
                <label for="referral_code">{{ __('Código de indicação (opcional)') }}</label>

                @error('referral_code')
                <div class="invalid-feedback">{{ $message }}</div>
                @else
                    <small class="text-muted">
                        {{ __('Use um código de parceiro para desconto ou bônus em planos/pacotes elegíveis.') }}
                    </small>
                    @enderror
            </div>
            <div class="d-flex align-items-stretch button-group mt-4">
                {{ Form::submit(__('Criar minha conta'), ['class' => 'btn btn-primary btn-lg px-4 w-100', 'id' => 'saveBtn', 'x-bind:disabled'=>'submitButtonDisabled']) }}
            </div>
            {{ Form::close() }}
        </div>
    </div>
    <p class="text-center mt-3">
        {{ __('Já tem uma conta?') }} <a href="{{route('login')}}" class="text-info fw-bold">{{ __('Fazer Login') }}</a>
    </p>

    @section('script')
        <script type="text/javascript">
            $(document).ready(function () {
                @if($errors->any())
                @foreach($errors->all() as $error)
                toastr.error("{{ $error }}", "{{ __('Ops!') }}");
                @endforeach
                @endif

                document.getElementById('saveBtn').addEventListener('click', function () {
                    if (typeof fbq !== 'undefined') {
                        fbq('track', 'Subscribe');
                    }
                }, false);
            });
        </script>
    @endsection
@endsection
