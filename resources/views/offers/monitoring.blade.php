@extends('layouts.admin')

@section('page-title')
    {{ __('Monitoramento de Ofertas') }}
@endsection

@section('content')
    @include('partials.library_theme')

    <div class="container-fluid px-0 nps-library-page">
        <div class="card border-0 shadow-sm library-shell">
            <div class="card-body">
                <div class="library-hero rounded-3 mb-4 d-flex justify-content-between align-items-center flex-wrap gap-3">
                    <div>
                        <h1 class="h4 fw-bold mb-1 text-white">{{ __('Monitoramento de Ofertas') }}</h1>
                        <p class="nps-page-subtitle">{{ __('Cadastre os termos que alimentam a sincronizacao automatica de Amazon e Mercado Livre.') }}</p>
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="{{ route('offers.index') }}" class="btn btn-sm btn-light fw-semibold">{{ __('Voltar para ofertas') }}</a>
                        <a href="{{ route('admin.dashboard') }}" class="btn btn-sm btn-outline-light fw-semibold">{{ __('Painel Admin') }}</a>
                        <form method="POST" action="{{ route('offers.monitoring.import-defaults') }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-light">{{ __('Importar padrao') }}</button>
                        </form>
                    </div>
                </div>

                <div class="row g-4">
                    <div class="col-xl-4">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body">
                                <h2 class="h6 fw-bold mb-3">{{ __('Nova busca monitorada') }}</h2>
                                <form method="POST" action="{{ route('offers.monitoring.store') }}" class="d-flex flex-column gap-3">
                                    @csrf
                                    <div>
                                        <label class="form-label small fw-semibold">{{ __('Titulo') }}</label>
                                        <input type="text" name="title" class="form-control" required>
                                    </div>
                                    <div>
                                        <label class="form-label small fw-semibold">{{ __('Consulta') }}</label>
                                        <input type="text" name="query" class="form-control" required>
                                    </div>
                                    <div>
                                        <label class="form-label small fw-semibold">{{ __('Categoria') }}</label>
                                        <input type="text" name="category" class="form-control" placeholder="{{ __('Consoles') }}">
                                    </div>
                                    <div>
                                        <label class="form-label small fw-semibold">{{ __('Marketplace fixo') }}</label>
                                        <select name="provider" class="form-select">
                                            <option value="">{{ __('Todos') }}</option>
                                            <option value="mercadolivre">Mercado Livre</option>
                                            <option value="amazon">Amazon</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="form-label small fw-semibold">{{ __('Ordem') }}</label>
                                        <input type="number" name="sort_order" class="form-control" value="100" min="0">
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" value="1" name="is_active" id="watch-active" checked>
                                        <label class="form-check-label" for="watch-active">{{ __('Ativa') }}</label>
                                    </div>
                                    <button class="btn btn-primary">{{ __('Salvar busca') }}</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-8">
                        <div class="card border-0 shadow-sm">
                            <div class="card-body">
                                <h2 class="h6 fw-bold mb-3">{{ __('Buscas cadastradas') }}</h2>
                                <div class="d-flex flex-column gap-3">
                                    @forelse($watches as $watch)
                                        <form method="POST" action="{{ route('offers.monitoring.update', $watch) }}" class="border rounded-3 p-3">
                                            @csrf
                                            @method('PUT')
                                            <div class="row g-3 align-items-end">
                                                <div class="col-md-3">
                                                    <label class="form-label small fw-semibold">{{ __('Titulo') }}</label>
                                                    <input type="text" name="title" class="form-control" value="{{ $watch->title }}" required>
                                                </div>
                                                <div class="col-md-4">
                                                    <label class="form-label small fw-semibold">{{ __('Consulta') }}</label>
                                                    <input type="text" name="query" class="form-control" value="{{ $watch->query }}" required>
                                                </div>
                                                <div class="col-md-2">
                                                    <label class="form-label small fw-semibold">{{ __('Categoria') }}</label>
                                                    <input type="text" name="category" class="form-control" value="{{ $watch->category }}">
                                                </div>
                                                <div class="col-md-1">
                                                    <label class="form-label small fw-semibold">{{ __('Loja') }}</label>
                                                    <select name="provider" class="form-select">
                                                        <option value="" @selected(!$watch->provider)>{{ __('Todas') }}</option>
                                                        <option value="mercadolivre" @selected($watch->provider === 'mercadolivre')>ML</option>
                                                        <option value="amazon" @selected($watch->provider === 'amazon')>AZ</option>
                                                    </select>
                                                </div>
                                                <div class="col-md-1">
                                                    <label class="form-label small fw-semibold">{{ __('Ordem') }}</label>
                                                    <input type="number" name="sort_order" class="form-control" value="{{ $watch->sort_order }}" min="0">
                                                </div>
                                                <div class="col-md-1">
                                                    <div class="form-check mt-4">
                                                        <input class="form-check-input" type="checkbox" value="1" name="is_active" @checked($watch->is_active)>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="d-flex gap-2 mt-3">
                                                <button class="btn btn-sm btn-primary">{{ __('Atualizar') }}</button>
                                        </form>
                                                <form method="POST" action="{{ route('offers.monitoring.destroy', $watch) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="btn btn-sm btn-outline-danger">{{ __('Excluir') }}</button>
                                                </form>
                                            </div>
                                    @empty
                                        <div class="alert alert-light border mb-0">{{ __('Nenhuma busca cadastrada ainda. Use "Importar padrao" para iniciar com a base Nintendo.') }}</div>
                                    @endforelse
                                </div>
                            </div>
                        </div>

                        <div class="card border-0 shadow-sm mt-4">
                            <div class="card-body">
                                <h2 class="h6 fw-bold mb-3">{{ __('Base padrao') }}</h2>
                                <div class="row g-3">
                                    @foreach($defaultSections as $section)
                                        <div class="col-md-4">
                                            <div class="border rounded-3 p-3 h-100">
                                                <div class="fw-bold mb-2">{{ $section['title'] }}</div>
                                                <div class="small text-muted d-flex flex-column gap-2">
                                                    @foreach($section['items'] as $item)
                                                        <span>{{ $item['label'] }}: {{ $item['query'] }}</span>
                                                    @endforeach
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
