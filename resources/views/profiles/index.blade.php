@extends('layouts.admin')
@section('title', __('Meus perfis'))

@section('content')
<div class="container py-4" style="max-width: 960px;">
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
        <div>
            <h1 class="h3 mb-1">{{ __('Meus perfis') }}</h1>
            <p class="text-muted mb-0">
                {{ __('Perfis do Switch vinculados à sua conta NPShop. Cada perfil é uma conta Nintendo própria.') }}
            </p>
        </div>
        <a href="{{ route('profiles.link.form') }}" class="btn btn-primary mt-2 mt-md-0">
            <i class="fas fa-link me-1"></i>{{ __('Vincular perfil') }}
        </a>
    </div>

    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    @php $linked = $profiles->where('status', 'linked'); @endphp

    @if ($linked->isEmpty())
        <div class="card shadow-sm">
            <div class="card-body text-center py-5">
                <div class="mb-2" style="font-size:2.2rem;">🎮</div>
                <h2 class="h5">{{ __('Nenhum perfil vinculado ainda') }}</h2>
                <p class="text-muted">
                    {{ __('No console, gere o código de vínculo do perfil e confirme aqui.') }}
                </p>
                <a href="{{ route('profiles.link.form') }}" class="btn btn-primary">
                    {{ __('Vincular meu primeiro perfil') }}
                </a>
            </div>
        </div>
    @else
        {{-- ============ conta -> console -> perfil ============ --}}
        <h2 class="h5 mt-2 mb-3 text-muted text-uppercase" style="letter-spacing:.05em;">
            {{ __('Por console') }}
        </h2>
        @foreach ($byConsole as $group)
            @php $groupLinked = $group['profiles']->where('status', 'linked'); @endphp
            @continue($groupLinked->isEmpty())
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white d-flex align-items-center">
                    <i class="fas fa-gamepad text-secondary me-2"></i>
                    <strong>{{ $group['console_name'] ?: __('Console') }}</strong>
                    <code class="ms-2 small text-muted">{{ Str::limit($group['device_id'], 16, '…') }}</code>
                </div>
                <ul class="list-group list-group-flush">
                    @foreach ($groupLinked as $p)
                        <li class="list-group-item d-flex align-items-center justify-content-between">
                            <div class="d-flex align-items-center">
                                <span class="badge rounded-pill bg-light text-dark border me-2">👤</span>
                                <div>
                                    <div class="fw-semibold">{{ $p->nickname ?: __('Perfil') }}</div>
                                    <div class="small text-muted">
                                        {{ __('conta Nintendo') }}:
                                        <code>{{ optional($p->nintendoAccount)->naid ?? '—' }}</code>
                                    </div>
                                </div>
                            </div>
                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                {{ __('ativo') }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach

        {{-- ============ conta -> perfil -> console ============ --}}
        <h2 class="h5 mt-4 mb-3 text-muted text-uppercase" style="letter-spacing:.05em;">
            {{ __('Todos os perfis') }}
        </h2>
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>{{ __('Perfil') }}</th>
                            <th>{{ __('Conta Nintendo') }}</th>
                            <th>{{ __('Console atual') }}</th>
                            <th class="text-end">{{ __('Ações') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($linked as $p)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $p->nickname ?: __('Perfil') }}</div>
                                    <code class="small text-muted">{{ Str::limit($p->account_uid, 12, '…') }}</code>
                                </td>
                                <td>
                                    <code>{{ optional($p->nintendoAccount)->naid ?? '—' }}</code>
                                    @if (optional($p->nintendoAccount)->is_primary)
                                        <span class="badge bg-primary-subtle text-primary ms-1">{{ __('primária') }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($p->device_id)
                                        <span class="text-body">
                                            {{ optional($p->console)->console_name ?: __('Console') }}
                                        </span>
                                        <code class="small text-muted d-block">{{ Str::limit($p->device_id, 16, '…') }}</code>
                                    @else
                                        <span class="text-muted">{{ __('nenhum') }}</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('profiles.unlink', $p) }}"
                                          onsubmit="return confirm('{{ __('Desvincular este perfil da sua conta NPShop?') }}');"
                                          class="d-inline">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger">{{ __('Desvincular') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ============ contas Nintendo do user ============ --}}
        <h2 class="h5 mt-4 mb-3 text-muted text-uppercase" style="letter-spacing:.05em;">
            {{ __('Contas Nintendo') }} ({{ $nintendoAccounts->count() }})
        </h2>
        <div class="card shadow-sm">
            <ul class="list-group list-group-flush">
                @foreach ($nintendoAccounts as $acc)
                    <li class="list-group-item d-flex align-items-center justify-content-between">
                        <div>
                            <span class="fw-semibold">{{ $acc->label ?: __('Sem apelido') }}</span>
                            <div class="small text-muted">
                                naid <code>{{ $acc->naid }}</code> · nsa <code>{{ $acc->nsa }}</code>
                            </div>
                        </div>
                        @if ($acc->is_primary)
                            <span class="badge bg-primary">{{ __('primária') }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
@endsection
