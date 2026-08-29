@extends('errors.layout')

@section('title', '503')
@section('code', __('Erro 503'))
@section('headline', __('Serviço temporariamente indisponível'))
@section('message', __('O sistema está em manutenção ou sobrecarga temporária.'))
@section('help', __('Espere um pouco e tente de novo. Em geral esse erro some sozinho quando a manutenção termina ou a carga reduz.'))
