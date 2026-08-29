@extends('layouts.admin')

@section('title', 'Integridade — ' . ($game->title ?: $game->filename ?: 'Jogo'))

@section('content')
    <a href="{{ url()->previous() }}" class="btn btn-sm btn-light border mb-3"><i class="fas fa-arrow-left me-1"></i> {{ __('Voltar') }}</a>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-transparent border-0">
            <h5 class="mb-0">{{ $game->title ?: $game->filename ?: 'Sem nome' }}</h5>
            <div class="small text-muted"><code>{{ $game->titleid ?: 'N/A' }}</code></div>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="border rounded-3 p-3">
                        <div class="small text-muted">{{ __('Arquivo') }}</div>
                        <div class="fw-semibold">{{ $game->filename ?: 'N/A' }}</div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="border rounded-3 p-3">
                        <div class="small text-muted">Provider</div>
                        <div class="fw-semibold">{{ strtoupper((string) ($game->storage_provider ?: '-')) }}</div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="border rounded-3 p-3">
                        <div class="small text-muted">{{ __('Usuário') }}</div>
                        <div class="fw-semibold">{{ $game->user->name ?? __('Sistema') }}</div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="border rounded-3 p-3">
                        <div class="small text-muted">Game ID</div>
                        <div class="fw-semibold">#{{ $game->id }}</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-footer bg-transparent border-0 d-block">
            <form method="POST" action="{{ route('admin.integrity.games.assets.update', ['gameId' => $game->id]) }}"
                  enctype="multipart/form-data" class="mb-3">
                @csrf
                <div class="row g-2 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label mb-1">{{ __('Ícone / image (obrigatório, será 512x512)') }}</label>
                        <input type="file" name="image_file" accept="image/*" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label mb-1">{{ __('Banner (opcional)') }}</label>
                        <input type="file" name="banner_file" accept="image/*" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary btn-sm w-100">{{ __('Salvar') }}</button>
                    </div>
                </div>
            </form>
            <div class="d-flex align-items-center gap-2 mb-2">
                <button type="button"
                        class="btn btn-outline-dark btn-sm"
                        data-source-check-url="{{ route('admin.integrity.games.source-check', ['gameId' => $game->id]) }}"
                        data-source-check-target="source-check-result-{{ $game->id }}">
                    {{ __('Validar libs/eshop/mm/tinfoil') }}
                </button>
                <a href="{{ url()->previous() }}" class="btn btn-light border btn-sm">{{ __('Cancelar') }}</a>
            </div>
            <div id="source-check-result-{{ $game->id }}"></div>
        </div>
    </div>

    <script>
        (function () {
            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('[data-source-check-url]').forEach(function (button) {
                    button.addEventListener('click', async function () {
                        const url = button.getAttribute('data-source-check-url');
                        const targetId = button.getAttribute('data-source-check-target');
                        const target = document.getElementById(targetId);
                        if (!url || !target) return;
                        target.innerHTML = '<span class="text-muted">Validando…</span>';
                        button.disabled = true;
                        try {
                            const resp = await fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                            const data = await resp.json().catch(() => ({}));
                            if (!resp.ok || !data.sources) {
                                target.innerHTML = '<span class="text-danger">Falha ao validar.</span>';
                                return;
                            }
                            const labels = { libs: 'libs', eshop: 'eshop', mm: 'mm', tinfoil: 'tinfoil', romfs_icon_80: 'romfs 80x80' };
                            target.innerHTML = Object.keys(labels).map(function (key) {
                                const s = data.sources[key] || {};
                                const tone = s.found ? 'success' : 'secondary';
                                const detail = s.detail ? ' — ' + String(s.detail) : '';
                                return '<div class="small mb-1"><span class="badge bg-' + tone + ' me-1">' + labels[key] + '</span>' + (s.found ? 'Encontrado' : 'Sem resultado') + detail + '</div>';
                            }).join('');
                        } catch (e) {
                            target.innerHTML = '<span class="text-danger">Erro de conexão.</span>';
                        } finally {
                            button.disabled = false;
                        }
                    });
                });
            });
        })();
    </script>
@endsection
