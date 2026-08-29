@extends('layouts.admin')
@section('title', __('Editar pasta monitorada'))

@section('content')
<div style="max-width: 720px; margin: 0 auto;">
    <a href="{{ url()->previous() }}" class="btn btn-sm btn-light border mb-3">
        <i class="fas fa-arrow-left me-1"></i> {{ __('Voltar') }}
    </a>

    <div class="card border-0 shadow-sm">
        <div class="card-header"><h5 class="mb-0">{{ __('Editar pasta monitorada') }}</h5></div>
        <div class="card-body">
            {{ Form::model($gamefolder, ['route' => ['gamefolder.update', $gamefolder->id], 'method' => 'put', 'files' => true, 'enctype' => 'multipart/form-data', 'id' => 'frm']) }}
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group mb-3">
                        {{ Form::label('name', __('Nome da Pasta (Escolha o que quiser)'), ['class' => 'form-label']) }}
                        {{ Form::text('name', null, ['class' => 'form-control frm-control-line', 'required' => 'required']) }}
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group mb-3">
                        {{ Form::label('description', __('Descrição (Ex: NSP)'), ['class' => 'form-label']) }}
                        {{ Form::text('description', null, ['class' => 'form-control frm-control-line', 'required' => 'required']) }}
                    </div>
                </div>
                <div class="col-12">
                    <div class="form-group mb-3">
                        {{ Form::label('folderid', __('ID da Pasta (Copie do Link da Pasta)'), ['class' => 'form-label']) }}
                        {{ Form::text('folderid', null, ['class' => 'form-control frm-control-line', 'required' => 'required']) }}
                    </div>
                </div>
            </div>
            <div class="d-flex justify-content-end gap-2 mt-2">
                <a href="{{ url()->previous() }}" class="btn btn-light text-danger">{{ __('Cancelar') }}</a>
                <button type="submit" class="btn btn-info text-white">{{ __('Salvar') }}</button>
            </div>
            {{ Form::close() }}
        </div>
    </div>
</div>
@endsection
