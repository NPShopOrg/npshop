@extends('layouts.admin')

@section('title')
    {{ __('Jogos Locais') }}
@endsection

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}">Dashboard</a> / {{ __('Jogos Locais') }}
@endsection

@section('content')
<div class="card border-0 shadow-sm mb-4" style="border-radius: 14px;">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h4 class="mb-1">{{ __('Pesquisa em storage/app/public/games') }}</h4>
                <p class="text-muted mb-0">{{ __('Visualize arquivos NSPs locais presentes no servidor.') }}</p>
            </div>
            <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">{{ __('Voltar') }}</a>
        </div>

        <form method="GET" action="{{ route('admin.games.local') }}" class="row g-2">
            <div class="col-md-10">
                <input type="text" name="q" value="{{ $search ?? '' }}" class="form-control" placeholder="{{ __('Pesquisar por nome de arquivo...') }}">
            </div>
            <div class="col-md-2 d-grid">
                <button class="btn btn-primary">{{ __('Pesquisar') }}</button>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm" style="border-radius: 14px;">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                <tr>
                    <th>{{ __('Arquivo') }}</th>
                    <th>{{ __('Tamanho') }}</th>
                    <th>{{ __('Status no DB') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse($files as $file)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $file['name'] }}</div>
                        </td>
                        <td>{{ number_format($file['size'] / (1024 * 1024), 2) }} MB</td>
                        <td>
                            @if($file['exists_in_db'])
                                <span class="badge bg-success">{{ __('Já importado') }}</span>
                            @else
                                <span class="badge bg-warning">{{ __('Não importado') }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="text-center py-4 text-muted">{{ __('Nenhum NSP encontrado na pasta local.') }}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
