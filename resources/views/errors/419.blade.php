@extends('errors.layout')

@section('title', '419')
@section('code', __('Erro 419'))
@section('headline', __('Sessão expirada'))
@section('message', __('Sua sessão perdeu validade antes da confirmação desta ação.'))
@section('help', __('Atualize a página, faça login novamente se preciso e reenviar o formulário ou ação que estava executando.'))
