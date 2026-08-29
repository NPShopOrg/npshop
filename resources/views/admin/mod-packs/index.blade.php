@extends('layouts.admin')

@section('title', 'Mod Packs')
@section('breadcrumb', 'Mod Packs')

@section('content')
<div class="container-fluid">
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <h5 class="fw-bold mb-2">{{ __('Cadastrar mod pack (.zip)') }}</h5>
                    <p class="text-muted small mb-3">
                        {{ __('Sem validação interna do arquivo. O pacote já deve estar no layout final de instalação (ex.:') }}
                        <code>atmosphere/exefs_patches</code> {{ __('ou') }} <code>atmosphere/contents/&lt;titleid&gt;</code>).
                    </p>

                    <form method="POST" action="{{ route('admin.mod-packs.store') }}" enctype="multipart/form-data" class="row g-3">
                        @csrf
                        <div class="col-md-8">
                            <label class="form-label">{{ __('Nome') }}</label>
                            <input type="text" class="form-control" name="name" value="{{ old('name') }}" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">{{ __('Versão') }}</label>
                            <input type="text" class="form-control" name="version" value="{{ old('version', '1.0.0') }}" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">{{ __('TitleID (base)') }}</label>
                            <input type="text" class="form-control" name="base_title_id" maxlength="16" value="{{ old('base_title_id') }}" placeholder="0100XXXXXXXXXXXX" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">{{ __('BID(s) opcionais') }}</label>
                            <input type="text" class="form-control" name="target_build_ids" value="{{ old('target_build_ids') }}" placeholder="ABCDEF0123456789, 1122334455667788">
                            <div class="form-text">{{ __('Se vazio, aplica para qualquer BID (somente TitleID).') }}</div>
                        </div>

                        <div class="col-12">
                            <label class="form-label">{{ __('Descrição') }}</label>
                            <textarea class="form-control" name="description" rows="2">{{ old('description') }}</textarea>
                        </div>

                        <div class="col-md-7">
                            <label class="form-label">{{ __('Arquivo .zip') }}</label>
                            <input type="file" class="form-control" name="archive" accept=".zip,application/zip,application/x-zip-compressed" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">{{ __('Publicado em') }}</label>
                            <input type="datetime-local" class="form-control" name="published_at" value="{{ old('published_at', now()->format('Y-m-d\TH:i')) }}">
                        </div>

                        <div class="col-12 d-flex justify-content-between align-items-center">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="mod_is_active" @checked(old('is_active', '1'))>
                                <label class="form-check-label" for="mod_is_active">{{ __('Ativo') }}</label>
                            </div>

                            <button type="submit" class="btn btn-primary">{{ __('Salvar mod pack') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="d-flex align-items-center gap-3">
                            <h5 class="fw-bold mb-0">{{ __('Catálogo de mods') }}</h5>
                            <span class="text-muted small">{{ $packs->total() }} {{ __('item(ns)') }}</span>
                        </div>
                        <form method="POST" action="{{ route('admin.mod-packs.sync') }}" onsubmit="return confirm('Deseja escanear o B2 em busca de novos arquivos em site/mods?');">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-primary">
                                {{ __('Sincronizar B2') }}
                            </button>
                        </form>
                    </div>

                    <form method="GET" action="{{ route('admin.mod-packs.index') }}" class="row g-2 mb-3">
                        <div class="col-md-5">
                            <input type="text" class="form-control" name="titleid" value="{{ request('titleid') }}" placeholder="{{ __('Filtrar por TitleID') }}">
                        </div>
                        <div class="col-md-5">
                            <input type="text" class="form-control" name="bid" value="{{ request('bid') }}" placeholder="{{ __('Filtrar por BID') }}">
                        </div>
                        <div class="col-md-2 d-grid">
                            <button type="submit" class="btn btn-outline-secondary">{{ __('Filtrar') }}</button>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-striped align-middle">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>{{ __('Nome') }}</th>
                                    <th>{{ __('TitleID / BID') }}</th>
                                    <th>{{ __('Arquivo') }}</th>
                                    <th>{{ __('Status') }}</th>
                                    <th>{{ __('Ações') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($packs as $pack)
                                    @php
                                        $files = is_array($pack->files) ? $pack->files : [];
                                        $zip = is_array($files[0] ?? null) ? $files[0] : [];
                                        $zipUrl = trim((string) ($zip['url'] ?? ''));
                                        $bids = collect($pack->target_build_ids ?? [])->filter()->values();
                                    @endphp
                                    <tr>
                                        <td>{{ $pack->id }}</td>
                                        <td>
                                            <div class="fw-semibold">{{ $pack->name }}</div>
                                            <div class="small text-muted">v{{ $pack->version }} • slug: <code>{{ $pack->slug }}</code></div>
                                        </td>
                                        <td>
                                            <div><code>{{ $pack->base_title_id }}</code></div>
                                            @if($bids->isNotEmpty())
                                                <div class="small text-muted mt-1">{{ $bids->count() }} BID(s)</div>
                                                <div class="small"><code>{{ $bids->take(2)->implode(', ') }}{{ $bids->count() > 2 ? '...' : '' }}</code></div>
                                            @else
                                                <div class="small text-muted">{{ __('Sem BID (aplica por TitleID)') }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            @if($zipUrl !== '')
                                                <a href="{{ $zipUrl }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">{{ __('Abrir ZIP') }}</a>
                                                @if(!empty($zip['size_bytes']))
                                                    <div class="small text-muted mt-1">{{ number_format(((int) $zip['size_bytes']) / 1048576, 2) }} MB</div>
                                                @endif
                                            @else
                                                <span class="text-muted small">{{ __('Sem URL') }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge {{ $pack->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $pack->is_active ? __('Ativo') : __('Inativo') }}</span>
                                            <div class="small text-muted mt-1">{{ optional($pack->published_at)->format('d/m/Y H:i') ?: '-' }}</div>
                                        </td>
                                        <td>
                                            <div class="d-flex flex-column gap-2">
                                                <form method="POST" action="{{ route('admin.mod-packs.toggle', $pack) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn-sm btn-outline-warning w-100">{{ $pack->is_active ? __('Desativar') : __('Ativar') }}</button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.mod-packs.destroy', $pack) }}" onsubmit="return confirm('Excluir mod pack e remover o ZIP salvo?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger w-100">{{ __('Excluir') }}</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted">{{ __('Nenhum mod pack cadastrado.') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-3">
                        {{ $packs->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
