@extends('layouts.auth')

@section('content')
	<div class="card" id="loginform">
		<div class="card-body">
			<div class="logo">
				<h3>{{ __('Confirmar Senha') }}</h3>
				<p class="text-muted fs-4">
					{{ __('Esta é uma área segura do aplicativo. Por favor, confirme sua senha antes de continuar.') }}
				</p>
			</div>
			<div class="mt-4">
				{{ Form::open(['route' => 'password.confirm', 'method' => 'post', 'id' => 'loginForm', 'x-data' => '{ submitButtonDisabled: false }', '@submit' => 'submitButtonDisabled = true']) }}
				<div class="form-floating mb-3">
					{{ Form::password('password', ['class' => 'form-control form-input-bg' . ($errors->has('password') ? ' is-invalid' : ''), 'placeholder' => '*****', 'required', 'autofocus']) }}
					{{ Form::label('password', __('Senha de Acesso'), ['class' => 'form-label']) }}
                    @error('password')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
				</div>

				<div class="d-flex align-items-stretch button-group mt-4">
					{{ Form::submit(__('Confirmar Senha'), ['class' => 'btn btn-info btn-lg px-4 w-100', 'id' => 'saveBtn', 'x-bind:disabled'=>'submitButtonDisabled']) }}
				</div>
                @if (Route::has('password.request'))
                    <div class="text-center mt-3">
                        <a href="{{ route('password.request') }}" class="text-info fw-bold">{{ __('Esqueceu a senha?') }}</a>
                    </div>
                @endif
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
