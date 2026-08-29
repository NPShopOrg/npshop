@extends('layouts.admin')
@section('title', __('Remover saves do jogo'))

@section('content')
    <div style="max-width: 640px; margin: 0 auto;">
        <a href="{{ route('save.index') }}" class="btn btn-sm btn-light border mb-3">
            <i class="bi bi-arrow-left me-1"></i>{{ __('Voltar aos saves') }}
        </a>

        <div class="card border-0 shadow-sm">
            <div class="card-header">
                <h5 class="mb-0">{{ __('Remover saves do jogo') }}</h5>
            </div>
            <div class="card-body">
                <p class="mb-2">{{ __('Tem certeza que deseja remover') }} <strong>{{ $name }}</strong> (<code>{{ $titleId }}</code>)?</p>
                <ul class="small text-muted mb-0">
                    <li>{{ __('Arquivos') }}: <span>{{ $files }}</span></li>
                    <li>{{ __('Tamanho total') }}: <span>{{ $size }}</span></li>
                </ul>
                <div class="alert alert-warning mt-3 mb-0">
                    {{ __('Esta ação é permanente: os arquivos serão apagados do servidor e não poderão ser recuperados.') }}
                    <br>{{ __('Não excluímos o que estiver no seu Google Drive; apenas removemos o acesso pela NPShop.') }}
                </div>
            </div>
            <div class="card-footer d-flex justify-content-end gap-2">
                <a href="{{ route('save.index') }}" class="btn btn-light">{{ __('Cancelar') }}</a>
                <form method="POST" action="{{ route('save.destroy', ['save' => $titleId]) }}" class="d-inline">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">{{ __('Remover definitivamente') }}</button>
                </form>
            </div>
        </div>
    </div>
@endsection
