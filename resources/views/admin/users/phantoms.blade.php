@extends('layouts.admin')

@section('title', __('Usuários Fantasmas'))
@section('breadcrumb', __('Usuários'))

@section('content')
    <div class="row mb-3 g-3">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-body">
                    <h6 class="text-uppercase text-muted mb-2">{{ __('Período de inatividade') }}</h6>
                    <p class="h4 mb-1">{{ $inactiveDays }} {{ __('dias') }}</p>
                    <p class="text-muted mb-0 small">{{ __('O filtro lista contas sem login, sem games, consoles, saves e sem integrações sociais recentes. Posts não entram no critério.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-body">
                    <h6 class="text-uppercase text-muted mb-2">{{ __('Corte até') }}</h6>
                    <p class="h4 mb-1">{{ $threshold->format('d/m/Y') }}</p>
                    <p class="text-muted mb-0 small">{{ __('Baseado em último login; quando não houver login, usa a data de criação.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-body text-center">
                    <h6 class="text-uppercase text-muted mb-2">{{ __('Contagem atualmente listada') }}</h6>
                    <p class="h4 mb-1">{{ $users->total() }}</p>
                    <p class="text-muted mb-0 small">{{ __('Paginação com 25 itens por página.') }}</p>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-header border-0">
            <div class="d-flex align-items-center justify-content-between gap-2">
                <h5 class="mb-0">{{ __('Listagem de usuários fantasma') }}</h5>
                <a href="{{ route('donate.public') }}" class="btn btn-outline-primary btn-sm">
                    <i class="fas fa-heartbeat me-1"></i> {{ __('Convidar para apoiar') }}
                </a>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table mb-0 table-hover">
                    <thead class="table-light">
                        <tr>
                            <th>{{ __('ID') }}</th>
                            <th>{{ __('Nome / Email') }}</th>
                            <th>{{ __('Tipo') }}</th>
                            <th>{{ __('Criado em') }}</th>
                            <th>{{ __('Último login') }}</th>
                            <th>{{ __('Games / Console / Saves') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($users as $user)
                            <tr>
                                <td>{{ $user->id }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $user->name }}</div>
                                    <small class="text-muted">{{ $user->email }}</small>
                                </td>
                                <td>{{ $user->type_label }}</td>
                                <td>{{ $user->created_at->format('d/m/Y') }}</td>
                                <td>{{ optional($user->last_login_at)->format('d/m/Y H:i') ?? '-' }}</td>
                                <td>
                                    {{ $user->games_count }} / {{ $user->consoles_count }} / {{ $user->saves_count }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">
                                    {{ __('Nenhum usuário fantasma encontrado neste filtro.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer bg-white border-0 d-flex justify-content-between align-items-center">
            <small class="text-muted">{{ __('Contas filtradas por 6 meses de inatividade, zero integração social e zero ativos operacionais. Posts não são contabilizados.') }}</small>
            <div>
                {{ $users->withQueryString()->links() }}
            </div>
        </div>
    </div>
@endsection
