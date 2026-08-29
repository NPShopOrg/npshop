@extends('layouts.admin')
@section('title', __('Excluir minha conta'))

@section('content')
    <div class="page-narrow" style="max-width: 640px; margin: 0 auto;">
        <a href="{{ route('profile') }}" class="btn btn-sm btn-light border mb-3">
            <i class="fas fa-arrow-left me-1"></i>{{ __('Voltar ao perfil') }}
        </a>

        <div class="card border-0 shadow-sm">
            @if(\Illuminate\Support\Facades\Route::has('account.delete'))
                {{ Form::open(['route' => ['account.delete'], 'method' => 'POST', 'id' => 'formDeleteAccount']) }}
                @csrf
                @method('DELETE')
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>{{ __('Excluir minha conta') }}</h5>
                </div>
                <div class="card-body">
                    <p>{!! __('Esta ação irá <strong>excluir permanentemente sua conta e dados relacionados</strong> na NPShop.') !!}</p>
                    <ul class="mb-3">
                        <li>{{ __('Consoles, biblioteca, saves, shares, posts, badges e sessões serão removidos') }}</li>
                        <li>{{ __('Tokens de serviços conectados serão excluídos') }}</li>
                        <li>{{ __('Arquivos externos em Google Drive/OneDrive não serão apagados') }}</li>
                        <li>{!! __('Esta ação é <strong>irreversível</strong>') !!}</li>
                    </ul>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="confirm_account_deletion" value="1" id="confirmDeleteAccount" required>
                        <label class="form-check-label" for="confirmDeleteAccount">
                            {{ __('Confirmo que desejo excluir permanentemente minha conta.') }}
                        </label>
                    </div>
                    <div class="mt-3">
                        <label for="deleteAccountCurrentPassword" class="form-label">{{ __('Senha atual') }}</label>
                        <input
                            id="deleteAccountCurrentPassword"
                            name="current_password"
                            type="password"
                            class="form-control"
                            required
                            autocomplete="current-password"
                        >
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-end gap-2">
                    <a href="{{ route('profile') }}" class="btn btn-secondary">{{ __('Cancelar') }}</a>
                    <button type="submit" class="btn btn-danger" data-loading-text="{{ __('Excluindo...') }}">
                        <span class="btn-text">{{ __('Excluir minha conta') }}</span>
                        <span class="spinner-border spinner-border-sm ms-2 d-none" role="status"></span>
                    </button>
                </div>
                {{ Form::close() }}
            @else
                <div class="card-header bg-warning text-dark">
                    <h5 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>{{ __('Indisponível no momento') }}</h5>
                </div>
                <div class="card-body">
                    <p class="mb-0">{{ __('A exclusão de conta está temporariamente indisponível. Tente novamente mais tarde.') }}</p>
                </div>
                <div class="card-footer d-flex justify-content-end">
                    <a href="{{ route('profile') }}" class="btn btn-secondary">{{ __('Fechar') }}</a>
                </div>
            @endif
        </div>
    </div>
@endsection
