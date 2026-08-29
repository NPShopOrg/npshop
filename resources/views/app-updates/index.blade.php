@extends('layouts.admin')

@section('page-title', __('Atualizações do App para Switch'))
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('Home') }}</a></li>
    <li class="breadcrumb-item">{{ __('Atualizações do App') }}</li>
@endsection

@push('styles')
<style>
    :root {
        --release-stable-bg: #e8f1ff;
        --release-stable-fg: #0f4fa8;
        --release-beta-bg: #fff4da;
        --release-beta-fg: #8a4b00;
    }

    .updates-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 1rem;
    }

    .updates-card {
        border: 1px solid rgba(15, 23, 42, 0.08);
        border-radius: 1rem;
        background: #fff;
        box-shadow: 0 6px 20px rgba(15, 23, 42, 0.06);
    }

    .channel-pill {
        border-radius: 999px;
        padding: .3rem .55rem;
        font-size: .72rem;
        letter-spacing: .04em;
        font-weight: 700;
    }

    .channel-pill--stable {
        background: var(--release-stable-bg);
        color: var(--release-stable-fg);
        border: 1px solid #c8dcff;
    }

    .channel-pill--beta {
        background: var(--release-beta-bg);
        color: var(--release-beta-fg);
        border: 1px solid #f3d59b;
    }

    .changelog-box {
        white-space: pre-wrap;
        word-break: break-word;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: .75rem;
        padding: .75rem;
        font-size: .9rem;
        color: #1e293b;
    }
</style>
@endpush

@section('content')
<div class="container-fluid">
    <div class="alert alert-info border-0 shadow-sm">
        <strong>{{ __('Canal stable:') }}</strong> {{ __('disponível para todos os usuários autenticados.') }}
        @if($betaEligible)
            <br><strong>{{ __('Canal beta:') }}</strong> {{ __('seu usuário possui acesso ativo.') }}
        @else
            <br><strong>{{ __('Canal beta:') }}</strong> {{ __('seu usuário não possui acesso beta ativo.') }}
        @endif
    </div>

    <div class="updates-grid mb-3">
        <div class="card updates-card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0">{{ __('Última Stable') }}</h5>
                    <span class="channel-pill channel-pill--stable">STABLE</span>
                </div>
                @if($latestStable)
                    <p class="mb-1"><strong>{{ __('Versão:') }}</strong> {{ $latestStable->version }}</p>
                    <p class="mb-1"><strong>{{ __('Publicada:') }}</strong> {{ optional($latestStable->published_at)->format('d/m/Y H:i') ?: '-' }}</p>
                    <a class="btn btn-primary btn-sm mt-2" href="{{ $latestStable->download_url }}" target="_blank" rel="noopener">{{ __('Baixar Stable') }}</a>
                @else
                    <p class="text-muted mb-0">{{ __('Nenhuma release stable ativa.') }}</p>
                @endif
            </div>
        </div>

        <div class="card updates-card">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0">{{ __('Última Beta') }}</h5>
                    <span class="channel-pill channel-pill--beta">BETA</span>
                </div>
                @if($latestBeta)
                    <p class="mb-1"><strong>{{ __('Versão:') }}</strong> {{ $latestBeta->version }}</p>
                    <p class="mb-1"><strong>{{ __('Publicada:') }}</strong> {{ optional($latestBeta->published_at)->format('d/m/Y H:i') ?: '-' }}</p>
                    @if($betaEligible)
                        <a class="btn btn-warning btn-sm mt-2" href="{{ $latestBeta->download_url }}" target="_blank" rel="noopener">{{ __('Baixar Beta') }}</a>
                    @else
                        <span class="badge bg-secondary mt-2">{{ __('Acesso beta necessário') }}</span>
                    @endif
                @elseif($betaEligible)
                    <p class="text-muted mb-0">{{ __('Nenhuma release beta ativa/publicada.') }}</p>
                @else
                    <p class="text-muted mb-0">{{ __('Nenhuma release beta ativa/publicada.') }}</p>
                @endif
            </div>
        </div>
    </div>

    <div class="card updates-card">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h5 class="mb-0">{{ __('Changelog') }}</h5>
                @if($showAllReleases)
                    <a class="btn btn-outline-secondary btn-sm" href="{{ route('app-updates.index') }}">{{ __('Ver apenas atuais') }}</a>
                @else
                    <a class="btn btn-outline-primary btn-sm" href="{{ route('app-updates.index', ['show_all' => 1]) }}">{{ __('Ver histórico') }}</a>
                @endif
            </div>

            @forelse($releases as $release)
                <div class="border rounded p-3 mb-3">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <strong>{{ $release->version }}</strong>
                        <span class="channel-pill channel-pill--{{ $release->channel === 'beta' ? 'beta' : 'stable' }}">{{ strtoupper($release->channel) }}</span>
                        <span class="text-muted small">{{ optional($release->published_at)->format('d/m/Y H:i') ?: '-' }}</span>
                    </div>

                    @if($release->channel !== 'beta' || $betaEligible)
                        <div class="mb-2">
                            <a href="{{ $release->download_url }}" target="_blank" rel="noopener">{{ $release->download_url }}</a>
                        </div>
                    @else
                        <div class="mb-2 text-muted small">{{ __('Download beta restrito a usuários com acesso ativo.') }}</div>
                    @endif

                    <div class="changelog-box">{{ trim((string) $release->changelog) !== '' ? $release->changelog : __('Sem changelog informado.') }}</div>
                </div>
            @empty
                <p class="text-muted mb-0">{{ __('Nenhuma release disponível para este canal.') }}</p>
            @endforelse

            @if($showAllReleases)
                <div>{{ $releases->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
