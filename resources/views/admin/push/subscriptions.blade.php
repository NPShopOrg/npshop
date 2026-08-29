@extends('layouts.admin')

@section('title')
    {{ __('Dispositivos Push') }}
@endsection

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}">Dashboard</a> / {{ __('Dispositivos Push') }}
@endsection

@section('content')
<div class="card border-0 shadow-sm mb-3" style="border-radius: 14px;">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <div>
                <h4 class="mb-1">{{ __('Dispositivos com Push Ativo') }}</h4>
                <p class="text-muted mb-0">{{ __('Gerencie inscrições de notificações push por usuário.') }}</p>
            </div>
            <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">{{ __('Voltar') }}</a>
        </div>

        <form method="GET" action="{{ route('admin.push.subscriptions.index') }}" class="row g-2">
            <div class="col-md-10">
                <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="{{ __('Buscar por usuário, e-mail ou endpoint') }}">
            </div>
            <div class="col-md-2 d-grid">
                <button class="btn btn-primary">{{ __('Filtrar') }}</button>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm" style="border-radius: 14px;">
    <div class="card-body p-0">
        <div class="table-responsive d-none d-md-block">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>{{ __('Usuário') }}</th>
                    <th>Endpoint</th>
                    <th>Encoding</th>
                    <th>{{ __('Último uso') }}</th>
                    <th class="text-end">{{ __('Ações') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse($subscriptions as $sub)
                    <tr>
                        <td>#{{ $sub->id }}</td>
                        <td>
                            <div class="fw-semibold">{{ $sub->user_name }}</div>
                            <div class="small text-muted">{{ $sub->user_email }}</div>
                        </td>
                        <td>
                            <code style="font-size:.72rem; word-break: break-all;">{{ $sub->endpoint }}</code>
                            @if(!empty($sub->user_agent))
                                <div class="small text-muted mt-1">{{ $sub->user_agent }}</div>
                            @endif
                        </td>
                        <td>{{ $sub->content_encoding ?: '-' }}</td>
                        <td>{{ optional($sub->last_seen_at)->format('d/m/Y H:i') ?: optional($sub->created_at)->format('d/m/Y H:i') }}</td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('admin.push.subscriptions.remove', $sub->id) }}" class="d-inline">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Remover este dispositivo push?')">{{ __('Remover') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">{{ __('Nenhum dispositivo inscrito.') }}</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="d-md-none p-3">
            @forelse($subscriptions as $sub)
                <div class="border rounded-3 p-3 mb-3 bg-white">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <div class="fw-bold">{{ $sub->user_name }}</div>
                            <div class="small text-muted">{{ $sub->user_email }}</div>
                        </div>
                        <span class="badge bg-light text-dark border">#{{ $sub->id }}</span>
                    </div>

                    <div class="small mb-2">
                        <span class="text-muted d-block">Endpoint</span>
                        <code style="font-size:.7rem; word-break: break-all;">{{ $sub->endpoint }}</code>
                    </div>

                    <div class="row g-2 small mb-3">
                        <div class="col-6">
                            <span class="text-muted d-block">Encoding</span>
                            <strong>{{ $sub->content_encoding ?: '-' }}</strong>
                        </div>
                        <div class="col-6">
                            <span class="text-muted d-block">{{ __('Último uso') }}</span>
                            <strong>{{ optional($sub->last_seen_at)->format('d/m/Y H:i') ?: optional($sub->created_at)->format('d/m/Y H:i') }}</strong>
                        </div>
                    </div>

                    @if(!empty($sub->user_agent))
                        <div class="small text-muted mb-3" style="word-break: break-word;">
                            {{ $sub->user_agent }}
                        </div>
                    @endif

                    <form method="POST" action="{{ route('admin.push.subscriptions.remove', $sub->id) }}">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger w-100" onclick="return confirm('Remover este dispositivo push?')">
                            {{ __('Remover dispositivo') }}
                        </button>
                    </form>
                </div>
            @empty
                <div class="text-center py-4 text-muted">{{ __('Nenhum dispositivo inscrito.') }}</div>
            @endforelse
        </div>
    </div>
</div>

<div class="mt-3">
    {{ $subscriptions->links() }}
</div>
@endsection
