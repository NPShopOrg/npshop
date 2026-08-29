@extends('errors.layout')

@section('title', '500')
@section('code', __('Erro 500'))
@section('headline', __('Erro interno do sistema'))
@section('message', __('O NPShop encontrou uma falha inesperada ao processar sua solicitação.'))
@section('help', __('Tente novamente em alguns minutos. Se continuar falhando, informe ao suporte o que você estava fazendo e o horário aproximado.'))

@section('extra-actions')
    @auth
        <a href="{{ route('support.tickets.index') }}" class="secondary">{{ __('Abrir ticket com diagnóstico') }}</a>
    @else
        <a href="{{ route('login') }}" class="secondary">{{ __('Entrar para abrir ticket') }}</a>
    @endauth
@endsection
