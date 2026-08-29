@extends('layouts.app')

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="{{ asset('css/account.css') }}">
@endpush

@section('content')
    <div class="account-shell">
        <div class="account-wrapper container py-4 py-md-5">
            <x-account.header :user="auth()->user()" />

            <div class="account-sections mt-4">
                @yield('account-content')
            </div>
        </div>
    </div>
@endsection
