@extends('layouts.admin')

@section('page-title', $game->title ?: $game->titleid)

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('Home') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route($backRoute ?? 'game.index') }}">{{ __('Jogos') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Detalhes do jogo') }}</li>
@endsection

@section('content')
<style>
    .game-detail-page .detail-modal-close { display: none !important; }
    .game-detail-page .modal-content { border-radius: 28px; min-height: auto; max-height: none; height: auto; }
    .game-detail-page .detail-modal-shell {
        height: auto;
        min-height: 100%;
        max-height: none;
        position: relative;
        border-radius: 28px;
        overflow: visible;
    }
    .game-detail-page .modal-body {
        overflow: visible !important;
        max-height: none !important;
        height: auto !important;
    }
    @media (max-width: 768px) {
        .game-detail-page {
            padding: 0 !important;
            padding-bottom: max(1rem, var(--nps-mobile-bottom-nav-space, calc(82px + env(safe-area-inset-bottom)))) !important;
        }
        .game-detail-page .modal-content,
        .game-detail-page .detail-modal-shell { border-radius: 0; }
        .game-detail-page .detail-modal-shell {
            max-height: none;
            padding-top: max(0px, env(safe-area-inset-top));
            padding-bottom: max(0.75rem, env(safe-area-inset-bottom)) !important;
            overflow: visible !important;
        }
        .game-detail-page .modal-body { overflow: visible !important; }
    }
</style>

<div class="container-fluid py-3 game-detail-page">
    @include('partials.modals.game_detail')
</div>
@endsection

