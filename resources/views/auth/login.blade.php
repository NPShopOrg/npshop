@extends('layouts.auth')
@section('content')
	<div class="card" id="loginform">
		<div class="card-body">
			<h2>{{ __('Bem-vindo à NPShop') }}</h2>
			<p class="text-muted fs-4">
				{{ __('Novo por aqui?') }} <a href="{{route('register')}}" id="to-register">{{ __('Criar uma conta') }}</a>
			</p>
			{{ Form::open(array('route' => 'login', 'method' => 'post', 'id' => 'loginForm', 'class' => 'form-horizontal mt-3', 'x-data' => '{ submitButtonDisabled: false }', '@submit' => 'submitButtonDisabled = true')) }}
            
            <!-- Social Login (Priority) -->
            <div class="mb-4">
                <div class="d-grid gap-2">
                    <a href="{{ route('social.redirect', 'google') }}" class="btn btn-outline-danger">
                        <i class="fab fa-google me-2"></i> {{ __('Entrar com Google') }}
                    </a>
                    <a href="{{ route('social.redirect', 'microsoft') }}" class="btn btn-outline-primary">
                        <i class="fab fa-microsoft me-2"></i> {{ __('Entrar com Microsoft') }}
                    </a>
                    <a href="{{ route('social.redirect', 'github') }}" class="btn btn-outline-dark">
                        <i class="fab fa-github me-2"></i> {{ __('Entrar com GitHub') }}
                    </a>
                    <a href="{{ route('social.redirect', 'twitch') }}" class="btn btn-outline-secondary">
                        <i class="fab fa-twitch me-2"></i> {{ __('Entrar com Twitch') }}
                    </a>
                </div>
            </div>

            <!-- Divider -->
            <div class="position-relative text-center my-4">
                <hr class="border-secondary opacity-25">
                <span class="position-absolute top-50 start-50 translate-middle bg-white px-2 text-muted small">{{ __('OU') }}</span>
            </div>

            <!-- Email Login Toggle -->
            <div class="d-grid gap-2 mb-3" id="btn-show-email-container">
                <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('email-login-fields').style.display='block'; document.getElementById('btn-show-email-container').style.display='none';">
                    <i data-feather="mail" class="me-2" style="width: 16px; height: 16px;"></i> {{ __('Entrar com usuário e senha') }}
                </button>
            </div>

            <!-- Email Login Fields (Hidden by default) -->
            <div id="email-login-fields" style="display: none;">
                <div class="form-floating mb-3">
                    {{ Form::email('email', null, ['class' => 'form-control form-input-bg' . ($errors->has('email') ? ' is-invalid' : ''), 'placeholder' => 'nome@exemplo.com.br', 'required', 'autofocus']) }}
                    <label for="email">{{ __('Email') }}</label>
                    @error('email')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @else
                        <div class="invalid-feedback">{{ __('Digite um email válido') }}</div>
                    @enderror
                </div>

                <div class="form-floating mb-3">
                    {{ Form::password('password', ['class' => 'form-control form-input-bg' . ($errors->has('password') ? ' is-invalid' : ''), 'placeholder' => '*****', 'required']) }}
                    <label for="password">{{ __('Senha') }}</label>
                    @error('password')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @else
                        <div class="invalid-feedback">{{ __('Digite sua senha') }}</div>
                    @enderror
                </div>

                <div class="d-flex align-items-center mb-3">
                    <div class="form-check">
                        {{ Form::checkbox('remember', '1', null, ['class' => 'form-check-input', 'id' => 'remember']) }}
                        <label class="form-check-label" for="remember">{{ __('Lembrar de mim') }}</label>
                    </div>
                    <div class="ms-auto">
                        <a href="{{route('password.request')}}" id="to-recover" class="fw-bold text-info">{{ __('Esqueceu a senha?') }}</a>
                    </div>
                </div>

                <div class="d-grid mt-4">
                    {{ Form::button(__('Entrar'), ['type' => 'submit', 'class' => 'btn btn-primary btn-lg', 'id' => 'saveBtn', 'x-bind:disabled'=>'submitButtonDisabled']) }}
                </div>
            </div>
			{{ Form::close() }}
		</div>
	</div>

    @section('script')
        <script>
            $(document).ready(function() {
                @if($errors->any())
                    @foreach($errors->all() as $error)
                        toastr.error("{{ $error }}", "{{ __('Erro de Validação') }}");
                    @endforeach
                @endif

                @if(session('error'))
                    toastr.error("{{ session('error') }}", "{{ __('Erro') }}");
                @endif
            });
        </script>
    @endsection

	<!-- -------------------------------------------------------------- -->
	<!-- Login box.scss -->
	<!-- -------------------------------------------------------------- -->
@endsection
