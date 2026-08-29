@extends('layouts.auth')
@section('content')
	<div class="card" id="loginform">
		<div class="card-body">
			<div class="logo">
				<h3>{{ __('Criar nova senha') }}</h3>
				<p class="text-muted fs-4">
					{{ __('Quase lá! Escolha sua nova senha de acesso abaixo.') }}
				</p>
			</div>
			<div class="mt-4">
				{{ Form::open(['route' => 'password.update', 'method' => 'post', 'id' => 'loginForm', 'x-data' => '{ submitButtonDisabled: false }', '@submit' => 'submitButtonDisabled = true']) }}
                
                <input type="hidden" name="token" value="{{ $request->route('token') }}">

				<div class="form-floating mb-3">
					{{ Form::email('email', $request->email, ['class' => 'form-control form-input-bg' . ($errors->has('email') ? ' is-invalid' : ''), 'placeholder' => 'seu@email.com', 'required', 'readonly']) }}
					{{ Form::label('email', __('Email'), ['class' => 'form-label']) }}
                    @error('email')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
				</div>

                <div class="form-floating mb-3">
                    {{ Form::password('password', ['class' => 'form-control form-input-bg' . ($errors->has('password') ? ' is-invalid' : ''), 'placeholder' => __('Senha'), 'required', 'autofocus']) }}
					{{ Form::label('password', __('Nova Senha'), ['class' => 'form-label']) }}
                    @error('password')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <small class="text-muted">{{ __('Mínimo de 8 caracteres.') }}</small>
				</div>

                <div class="form-floating mb-3">
                    {{ Form::password('password_confirmation', ['class' => 'form-control form-input-bg', 'placeholder' => __('Confirmação'), 'required']) }}
					{{ Form::label('password_confirmation', __('Confirme a Nova Senha'), ['class' => 'form-label']) }}
				</div>

				<div class="d-flex align-items-stretch button-group mt-4">
					{{ Form::submit(__('Redefinir Senha'), ['class' => 'btn btn-primary btn-lg px-4 w-100', 'id' => 'saveBtn', 'x-bind:disabled'=>'submitButtonDisabled']) }}
				</div>
				{{ Form::close() }}
			</div>
		</div>
	</div>

    @section('script')
    <script>
        $(document).ready(function() {
            @if($errors->any())
                @foreach($errors->all() as $error)
                    toastr.error("{{ $error }}", "Erro");
                @endforeach
            @endif
        });
    </script>
    @endsection
@endsection