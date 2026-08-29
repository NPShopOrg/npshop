@extends('layouts.admin')
@section('title')
    {{ __('Autorizar Nintendo Switch') }}
@endsection
@section('content')
    <div class="container">
        <h1>{{ __('Autorizar dispositivo') }}</h1>
        @if ($errors->has('user_code'))
            <div class="alert alert-danger">{{ $errors->first('user_code') }}</div>
        @endif
        @if (session('ok'))
            <div class="alert alert-success">{{ session('ok') }}</div>
        @endif
        <form method="POST" action="/device">@csrf
            <label for="user_code">{{ __('Código exibido pelo Console:') }}</label>
            <input id="user_code" name="user_code" class="form-control" required>
            <button class="btn btn-primary mt-2">{{ __('Autorizar') }}</button>
        </form>
    </div>
@endsection
