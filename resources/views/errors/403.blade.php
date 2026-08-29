@extends('errors.layout')

@section('title', '403')
@section('code', __('Erro 403'))
@section('headline', __('Acesso negado'))
@section('message', __('Você não tem permissão para abrir esta área ou executar esta ação.'))
@section('help', __('Verifique se está na conta correta, faça login novamente se necessário e tente acessar apenas áreas compatíveis com seu perfil.'))
