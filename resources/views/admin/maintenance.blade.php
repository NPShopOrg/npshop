@extends('layouts.admin')

@section('title', 'Governança / Manutenção')
@section('breadcrumb', 'Admin / Governança / Manutenção')

@section('content')
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-4 mb-4">
        @foreach($actions as $action)
            <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                            <div>
                                <h5 class="fw-bold mb-1">{{ $action['title'] }}</h5>
                                <p class="text-muted mb-0">{{ $action['description'] }}</p>
                            </div>
                            <span class="badge bg-{{ $action['tone'] }}">{{ strtoupper($action['tone']) }}</span>
                        </div>
                        <form method="POST" action="{{ route('admin.maintenance.run') }}" onsubmit="return confirm('Confirma a execução desta ação de manutenção?');">
                            @csrf
                            <input type="hidden" name="action" value="{{ $action['key'] }}">
                            <button class="btn btn-primary w-100">{{ __('Executar ação') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold mb-1">{{ __('Log de auditoria') }}</h5>
                    <p class="text-muted mb-0">{{ __('Ações administrativas de manutenção executadas a partir do painel governado.') }}</p>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                    <tr>
                        <th>{{ __('Quando') }}</th>
                        <th>{{ __('Ação') }}</th>
                        <th>{{ __('Resumo') }}</th>
                        <th>{{ __('Usuário') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td>{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                            <td><code>{{ $log->action }}</code></td>
                            <td>{{ $log->summary ?: '-' }}</td>
                            <td>{{ $log->user?->email ?: ($log->user?->name ?: 'Sistema') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center text-muted py-5">{{ __('Nenhuma ação auditada até o momento.') }}</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
