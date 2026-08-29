@extends('layouts.admin')

@section('title', $isEdit ? __('Editar Forwarder') : __('Novo Forwarder'))
@section('breadcrumb', __('Catálogo / Forwarders'))

@section('content')
<div class="card border-0 shadow-sm rounded-4">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">{{ $isEdit ? __('Editar Forwarder') : __('Novo Forwarder') }}</h5>
            <a href="{{ route('admin.catalog.forwarders.index') }}" class="btn btn-outline-secondary">{{ __('Voltar') }}</a>
        </div>

        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" enctype="multipart/form-data" action="{{ $isEdit ? route('admin.catalog.forwarders.update', $forwarder->id) : route('admin.catalog.forwarders.store') }}" class="row g-3">
            @csrf
            @if($isEdit)
                @method('PUT')
            @endif

            <div class="col-12 col-md-4">
                <label class="form-label">TitleID</label>
                <input type="text" name="id" maxlength="16" class="form-control" value="{{ old('id', $forwarder->id) }}" placeholder="05XXXXXXXXXXXXXX" {{ $isEdit ? 'readonly' : '' }}>
                <div class="form-text">{{ __('16 caracteres hexadecimais.') }}</div>
            </div>

            <div class="col-12 col-md-8">
                <label class="form-label">{{ __('Nome') }}</label>
                <input type="text" name="name" class="form-control" value="{{ old('name', $forwarder->name) }}" required>
            </div>

            <div class="col-12 col-md-4">
                <label class="form-label">{{ __('Console') }}</label>
                <input type="text" name="console" class="form-control" value="{{ old('console', $forwarder->console) }}" placeholder="{{ __('ex: snes, gba, psx') }}">
            </div>

            <div class="col-12 col-md-4">
                <label class="form-label">{{ __('Região') }}</label>
                <input type="text" name="region" class="form-control" value="{{ old('region', $forwarder->region) }}">
            </div>

            <div class="col-12 col-md-4">
                <label class="form-label">{{ __('Tamanho (bytes)') }}</label>
                <input type="number" name="size_bytes" min="0" class="form-control" value="{{ old('size_bytes', $forwarder->size_bytes) }}">
            </div>

            <div class="col-12">
                <label class="form-label">{{ __('Descrição') }}</label>
                <textarea name="description" rows="3" class="form-control">{{ old('description', $forwarder->description) }}</textarea>
            </div>

            <div class="col-12 col-md-8">
                <label class="form-label">{{ __('Icon URL (manual)') }}</label>
                <input type="url" name="icon_url" class="form-control" value="{{ old('icon_url', $forwarder->icon_url) }}" placeholder="https://...">
            </div>

            <div class="col-12 col-md-4">
                <label class="form-label">{{ __('Upload de imagem') }}</label>
                <input type="file" name="icon_file" class="form-control" accept="image/*">
                <div class="form-text">{{ __('Ao salvar, envia para B2 e sincroniza com jogos do mesmo TitleID.') }}</div>
            </div>

            @if(!empty($forwarder->icon_url))
                <div class="col-12">
                    <div class="small text-muted mb-1">{{ __('Imagem atual') }}</div>
                    <img src="{{ $forwarder->icon_url }}" alt="icon" style="max-width:180px; border-radius:8px;">
                </div>
            @endif

            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary">{{ $isEdit ? __('Salvar alterações') : __('Criar forwarder') }}</button>
                <a href="{{ route('admin.catalog.forwarders.index') }}" class="btn btn-outline-secondary">{{ __('Cancelar') }}</a>
            </div>
        </form>
    </div>
</div>
@endsection
