@extends('layouts.admin')

@section('title', 'Admin / Forwarders')
@section('breadcrumb', 'Catálogo / Forwarders')

@section('content')
<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h5 class="mb-0">Forwarders</h5>
            <a href="{{ route('admin.catalog.forwarders.create') }}" class="btn btn-primary">{{ __('Novo forwarder') }}</a>
        </div>

        <form method="GET" action="{{ route('admin.catalog.forwarders.index') }}" class="row g-2 mb-3">
            <div class="col-12 col-md-8">
                <input type="text" name="q" class="form-control" value="{{ $q }}" placeholder="{{ __('Buscar por TitleID, nome, console ou região') }}">
            </div>
            <input type="hidden" name="filter" value="{{ $filter ?? '' }}">
            <div class="col-12 col-md-4 d-grid">
                <button class="btn btn-outline-secondary" type="submit">{{ __('Buscar') }}</button>
            </div>
        </form>

        <div class="d-flex flex-wrap gap-2 mb-3">
            <a href="{{ route('admin.catalog.forwarders.index', array_filter(['q' => $q ?: null])) }}"
               class="btn btn-sm {{ empty($filter) ? 'btn-dark' : 'btn-outline-dark' }}">
                {{ __('Todos') }}
            </a>
            <a href="{{ route('admin.catalog.forwarders.index', array_filter(['q' => $q ?: null, 'filter' => 'incomplete'])) }}"
               class="btn btn-sm {{ ($filter ?? '') === 'incomplete' ? 'btn-warning text-dark' : 'btn-outline-warning' }}">
                {{ __('Só incompletos') }}
            </a>
            <a href="{{ route('admin.catalog.forwarders.index', array_filter(['q' => $q ?: null, 'filter' => 'complete'])) }}"
               class="btn btn-sm {{ ($filter ?? '') === 'complete' ? 'btn-success' : 'btn-outline-success' }}">
                {{ __('Só completos') }}
            </a>
            <a href="{{ route('admin.catalog.forwarders.index', array_filter(['q' => $q ?: null, 'filter' => 'no_image'])) }}"
               class="btn btn-sm {{ ($filter ?? '') === 'no_image' ? 'btn-danger' : 'btn-outline-danger' }}">
                {{ __('Sem imagem') }}
            </a>
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        <div class="d-grid gap-3">
            @forelse($forwarders as $forwarder)
                @php
                    $titleId = strtoupper(trim((string)$forwarder->id));
                    $gamesCount = (int)($gamesCountByTitleId[$titleId] ?? 0);
                    $missingMeta = (int)($forwarder->missing_meta_score ?? 0);
                @endphp
                <div class="border rounded-4 p-3">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <div class="fw-semibold">{{ $forwarder->name ?: __('Sem nome') }}</div>
                            <div><code>{{ $forwarder->id }}</code></div>
                        </div>
                        @if($missingMeta > 0)
                            <span class="badge bg-warning text-dark">{{ $missingMeta }} {{ __('meta faltando') }}</span>
                        @else
                            <span class="badge bg-success">{{ __('Completo') }}</span>
                        @endif
                    </div>

                    <div class="small text-muted mb-2">
                        {{ __('Console:') }} <strong>{{ $forwarder->console ?: '-' }}</strong> ·
                        {{ __('Região:') }} <strong>{{ $forwarder->region ?: '-' }}</strong> ·
                        {{ __('Jogos:') }} <strong>{{ $gamesCount }}</strong>
                    </div>
                    <div class="small text-muted mb-3">
                        {{ __('Atualizado em') }} {{ optional($forwarder->updated_at)->format('d/m/Y H:i') }}
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('admin.catalog.forwarders.edit', $forwarder->id) }}" class="btn btn-sm btn-outline-primary">{{ __('Editar') }}</a>
                        <form method="POST" action="{{ route('admin.catalog.forwarders.reapply', $forwarder->id) }}" onsubmit="return confirm('Reaplicar metadados do forwarder {{ $forwarder->id }} nos jogos vinculados?');">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('Reaplicar') }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.catalog.forwarders.destroy', $forwarder->id) }}" onsubmit="return confirm('Remover forwarder {{ $forwarder->id }}?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('Excluir') }}</button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="text-muted">{{ __('Nenhum forwarder encontrado.') }}</div>
            @endforelse
        </div>

        <div class="mt-3">
            {{ $forwarders->links() }}
        </div>
    </div>
</div>
@endsection
