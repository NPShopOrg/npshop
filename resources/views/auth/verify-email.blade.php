@extends('layouts.auth')
@section('content')
	<div class="card" id="loginform">
		<div class="card-body">
            <div class="logo">
                <h3>{{ __('Verifique seu E-mail') }}</h3>
                <p class="text-muted fs-4">
                    {{ __('Falta pouco! Confirme seu cadastro para liberar todos os recursos da NPShop.') }}
                </p>
            </div>

            @if (session('status') == 'verification-link-sent')
                <div class="alert alert-success mt-4">
                    {{ __('Um novo link de confirmação foi enviado ao email que você usou no cadastro.') }}
                </div>
            @endif

            <div class="mb-4 mt-4 text-center">
                <i class="ri-mail-send-line display-1 text-info"></i>
                <p class="mt-3">
                    {{ __('Enviamos um link de confirmação para o seu e-mail. Por favor, clique nele para validar sua conta.') }}
                </p>
                <small class="text-muted">{{ __('Não recebeu? Verifique sua caixa de spam ou solicite o reenvio abaixo.') }}</small>
            </div>

            <div class="d-flex flex-column gap-2 mt-4">
                <form method="POST" action="{{ route('verification.send') }}" x-data="{ submitButtonDisabled: false }" @submit="submitButtonDisabled = true">
                    @csrf
                    <button type="submit" class="btn btn-info btn-lg px-4 w-100" x-bind:disabled="submitButtonDisabled">
                        {{ __('Reenviar E-mail de Verificação') }}
                    </button>
                </form>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-light-danger text-danger btn-lg px-4 w-100">
                        {{ __('Sair da Conta') }}
                    </button>
                </form>
            </div>
		</div>
	</div>

    @section('script')
    <script>
        $(document).ready(function() {
            @if (session('status') == 'verification-link-sent')
                toastr.success("Link enviado com sucesso!", "Verifique seu e-mail");
            @endif
        });
    </script>
    @endsection
@endsection
