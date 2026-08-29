@extends('errors.layout')

@section('title', '429')
@section('code', __('Erro 429'))
@section('headline', __('Muitas tentativas'))
@section('message', __('Foram feitas requisições demais em pouco tempo e o sistema aplicou um limite temporário.'))
@section('help', __('Aguarde alguns instantes antes de tentar novamente. Se estiver usando automação, reduza a frequência das requisições.'))
