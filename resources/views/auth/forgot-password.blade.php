@extends('layouts.auth')
@section('content')
	<div class="card" id="loginform">
		<div class="card-body">
			<div class="logo">
				<h3>{{ __('Recuperação de senha') }}</h3>
				<p class="text-muted fs-4">
					{{ __('Não se preocupe! Digite seu e-mail e enviaremos um link para você criar uma nova senha.') }}
				</p>
			</div>
			<div class="mt-4">
				{{ Form::open(['route' => 'password.email', 'method' => 'post', 'id' => 'loginForm', 'x-data' => '{ submitButtonDisabled: false }', '@submit' => 'submitButtonDisabled = true']) }}
				<div class="form-floating mb-3">
					{{ Form::email('email', null, ['class' => 'form-control form-input-bg' . ($errors->has('email') ? ' is-invalid' : ''), 'placeholder' => 'seu@email.com', 'required', 'autofocus']) }}
					{{ Form::label('email', __('Email Cadastrado'), ['class' => 'form-label']) }}
                    @error('email')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <small class="text-muted">{{ __('Enviaremos as instruções de recuperação para este endereço.') }}</small>
				</div>
				<div class="d-flex align-items-stretch button-group mt-4">
					{{ Form::submit(__('Enviar link de recuperação'), ['class' => 'btn btn-primary btn-lg px-4 w-100', 'id' => 'saveBtn', 'x-bind:disabled'=>'submitButtonDisabled']) }}
				</div>
                <div class="text-center mt-3">
				    <a href="{{route('login')}}" id="to-login" class="text-info fw-bold">{{ __('Voltar para o Login') }}</a>
                </div>
				{{ Form::close() }}
			</div>
		</div>
	</div>

    @section('script')
    <script>
        $(document).ready(function() {
            @if(session('status'))
                toastr.success("{{ session('status') }}", "Sucesso!");
            @endif
            @if($errors->any())
                @foreach($errors->all() as $error)
                    toastr.error("{{ $error }}", "Erro");
                @endforeach
            @endif
        });
    </script>
    @endsection
@endsection