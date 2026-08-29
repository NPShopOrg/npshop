@extends('layouts.admin')

@section('page-title')
    {{ __('Catálogo') }}
@endsection

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('Home') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('game.index') }}">{{ __('Jogos') }}</a></li>
    <li class="breadcrumb-item">{{ __('Catálogo') }}</li>
@endsection

@section('content')
    @include('shares.partials.library_catalog', [
        'pageRoute' => 'shares.community',
        'detailRoute' => 'shares.community.show',
        'pageTitle' => __('Catálogo'),
        'pageSubtitle' => __('Catálogo público de metadados da NPShop. Para importar seus próprios arquivos, use a tela Jogos com Google Drive ou OneDrive.'),
        'pageIcon' => 'fas fa-book',
        'heroBadgeIcon' => 'bi bi-collection-fill',
        'accentButtonClass' => 'btn-primary',
        'accentLockClass' => 'btn-secondary',
        'isPremiumDonor' => $isPremiumDonor ?? false,
        'premiumSupportSnapshot' => $premiumSupportSnapshot ?? null,
        'canUseSysmoduleQueue' => $canUseSysmoduleQueue ?? false,
    ])
@endsection
