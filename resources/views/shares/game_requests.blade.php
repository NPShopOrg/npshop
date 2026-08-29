@extends('layouts.admin')

@section('page-title', __('Consulta de Catálogo'))

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('Home') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('shares.community') }}">{{ __('Catálogo') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Consulta de Catálogo') }}</li>
@endsection

@section('content')
    <div class="container-fluid py-3">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <h4 class="mb-1">{{ __('Consulta de catálogo e registro informativo') }}</h4>
                <p class="text-muted mb-3">{{ __('Pesquise o nome do jogo para consultar referências atuais. No momento, pedidos de catálogo, criação de jogos e registros relacionados são apenas informativos, sem garantia de inclusão ou atendimento.') }}</p>

                <div class="alert alert-warning mb-3">
                    <strong>{{ __('Aviso:') }}</strong>
                    {{ __('Não há suporte ativo para downloads no momento. Este fluxo serve apenas para consulta e registro interno de interesse/contexto.') }}
                </div>

                <form method="GET" action="{{ route('games.requests.index') }}" class="row g-2 align-items-end">
                    <div class="col-md-9">
                        <label class="form-label">{{ __('Nome do jogo') }}</label>
                        <input type="search" name="q" class="form-control" value="{{ $search }}" placeholder="{{ __('Ex.: Zelda, Mario Kart, Pokémon') }}" required>
                    </div>
                    <div class="col-md-3 d-grid">
                        <button class="btn btn-primary" type="submit">
                            <i class="bi bi-search me-1"></i>{{ __('Pesquisar') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        @if($search !== '')
            <div class="row g-3 mb-3">
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <strong>{{ __('eShop/libnx') }}</strong>
                            <span class="badge bg-light text-dark">{{ $eshopExternalMatches->count() }} {{ __('itens') }}</span>
                        </div>
                        <div class="card-body">
                            @if($eshopExternalMatches->isEmpty())
                                <p class="text-muted mb-0">{{ __('Sem retorno externo para essa busca agora. Você ainda pode registrar interesse de forma informativa.') }}</p>
                            @else
                                <div class="list-group list-group-flush">
                                    @foreach($eshopExternalMatches as $item)
                                        <div class="list-group-item px-0">
                                            <div class="d-flex gap-2 align-items-start">
                                                <img src="{{ !empty($item['image']) ? $item['image'] : asset('assets/nogameimage.jpg') }}" alt="{{ $item['title'] ?? 'game' }}" style="width:54px;height:54px;object-fit:cover;border-radius:8px;">
                                                <div class="flex-grow-1">
                                                    <div class="fw-semibold">{{ $item['title'] ?? '-' }}</div>
                                                    <div class="small text-muted">{{ $item['publisher'] ?? __('Publisher não disponível') }}</div>
                                                    <div class="small text-muted">
                                                        @if(!empty($item['nsuid'])) NSUID: {{ $item['nsuid'] }} @endif
                                                        @if(!empty($item['titleid'])) · TID: {{ $item['titleid'] }} @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <strong>{{ __('Referência no Catálogo') }}</strong>
                            <span class="badge bg-light text-dark">{{ $premiumMatches->count() }} {{ __('itens') }}</span>
                        </div>
                        <div class="card-body">
                            @if($premiumMatches->isEmpty())
                                <p class="text-muted mb-0">{{ __('Nenhuma referência interna encontrada com essa busca.') }}</p>
                            @else
                                <div class="list-group list-group-flush">
                                    @foreach($premiumMatches as $premium)
                                        <div class="list-group-item px-0">
                                            <div class="d-flex gap-2 align-items-start">
                                                <img src="{{ $premium->image ?: asset('assets/nogameimage.jpg') }}" alt="{{ $premium->title ?: $premium->titleid }}" style="width:54px;height:54px;object-fit:cover;border-radius:8px;">
                                                <div class="flex-grow-1">
                                                    <div class="fw-semibold">{{ $premium->title ?: $premium->titleid }}</div>
                                                    <div class="small text-muted">TID: {{ $premium->titleid }}</div>
                                                    <span class="badge bg-success-subtle text-success-emphasis border">{{ __('Referência encontrada na biblioteca') }}</span>
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white">
                    <strong>{{ __('Resultados informativos no catálogo atual') }}</strong>
                </div>
                <div class="card-body">
                    @if($existingGames->isEmpty())
                        <p class="text-muted mb-0">{{ __('Nenhum jogo encontrado no catálogo para esta busca.') }}</p>
                    @else
                        <div class="row g-3">
                            @foreach($existingGames as $game)
                                @php
                                    $cover = $game->image ?: ($game->gameData->cover_url ?? $game->retroMetadata->cover_url ?? null);
                                    $title = $game->title ?: ($game->gameData->name ?? $game->retroMetadata->normalized_name ?? $game->titleid);
                                    $publisher = $game->retroMetadata->publisher ?? $game->gameData->publisher ?? null;
                                    $year = $game->retroMetadata->release_year ?? null;
                                @endphp
                                <div class="col-lg-6">
                                    <div class="border rounded p-3 h-100">
                                        <div class="d-flex gap-3">
                                            <img src="{{ $cover ?: asset('assets/nogameimage.jpg') }}" alt="{{ $title }}" style="width:84px;height:84px;object-fit:cover;border-radius:10px;">
                                            <div class="flex-grow-1">
                                                <h6 class="mb-1">{{ $title }}</h6>
                                                <div class="small text-muted mb-2">
                                                    @if($publisher)<span>{{ $publisher }}</span>@endif
                                                    @if($year)<span class="ms-2">{{ $year }}</span>@endif
                                                </div>

                                                <form method="POST" action="{{ route('games.requests.report-download', $game) }}" enctype="multipart/form-data" class="row g-2">
                                                    @csrf
                                                    <div class="col-12">
                                                        <textarea name="details" class="form-control form-control-sm" rows="2" placeholder="{{ __('Descreva a observação (opcional)') }}"></textarea>
                                                    </div>
                                                    <div class="col-12">
                                                        <input type="file" name="photos[]" class="form-control form-control-sm" accept="image/*" multiple>
                                                        <div class="small text-muted mt-1">{{ __('Até 4 fotos (jpg/png/webp), 5MB cada.') }}</div>
                                                    </div>
                                                    <div class="col-12 d-grid">
                                                        <button class="btn btn-outline-warning btn-sm" type="submit">
                                                            <i class="bi bi-exclamation-triangle me-1"></i>{{ __('Registrar observação informativa') }}
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white">
                    <strong>{{ __('Sugestões por metadados') }}</strong>
                </div>
                <div class="card-body">
                    @if($metadataMatches->isEmpty())
                        <p class="text-muted mb-0">{{ __('Sem preview adicional de metadados para esta busca.') }}</p>
                    @else
                        <div class="row g-3">
                            @foreach($metadataMatches as $meta)
                                <div class="col-md-6 col-lg-4">
                                    <div class="border rounded p-3 h-100">
                                        <img src="{{ $meta->cover_url ?: asset('assets/nogameimage.jpg') }}" alt="{{ $meta->normalized_name ?: $meta->titleid }}" class="w-100 mb-2" style="height:160px;object-fit:cover;border-radius:10px;">
                                        <div class="fw-semibold">{{ $meta->normalized_name ?: $meta->titleid }}</div>
                                        <div class="small text-muted">{{ $meta->publisher ?: __('Publisher não disponível') }}</div>
                                        <div class="small text-muted">{{ $meta->release_year ?: '-' }}</div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-white">
                    <strong>{{ __('Não encontrou? Registre interesse') }}</strong>
                </div>
                <div class="card-body">
                    <p class="text-muted small">{{ __('Este envio não garante inclusão imediata no catálogo. Ele funciona apenas como referência de interesse no momento.') }}</p>
                    <form method="POST" action="{{ route('games.requests.store') }}" enctype="multipart/form-data" class="row g-3">
                        @csrf
                        <input type="hidden" name="search_query" value="{{ $search }}">
                        <div class="col-md-6">
                            <label class="form-label">{{ __('Nome do jogo solicitado') }}</label>
                            <input type="text" name="requested_title" class="form-control" value="{{ old('requested_title', $search) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">{{ __('Anexar fotos (opcional)') }}</label>
                            <input type="file" name="photos[]" class="form-control" accept="image/*" multiple>
                            <div class="small text-muted mt-1">{{ __('Até 4 fotos (jpg/png/webp), 5MB cada.') }}</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">{{ __('Observações') }}</label>
                            <textarea name="notes" class="form-control" rows="3" placeholder="{{ __('Ex.: região, edição, nome alternativo, se já viu em outra loja/biblioteca') }}">{{ old('notes') }}</textarea>
                        </div>
                        <div class="col-12 d-grid d-md-flex justify-content-md-end">
                            <button class="btn btn-primary" type="submit">
                                <i class="bi bi-send me-1"></i>{{ __('Registrar interesse') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white">
                <div class="d-flex justify-content-between align-items-center">
                    <strong>{{ __('Seus registros recentes') }}</strong>
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('games.requests.index', array_merge(request()->query(), ['show_completed' => $showCompleted ? 0 : 1])) }}">
                        {{ $showCompleted ? __('Ocultar concluídos') : __('Mostrar concluídos') }}
                    </a>
                </div>
            </div>
            <div class="card-body">
                @if($recentRequests->isEmpty())
                    <p class="text-muted mb-0">{{ __('Você ainda não enviou registros.') }}</p>
                @else
                    <div class="table-responsive d-none d-md-block">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>{{ __('Jogo') }}</th>
                                    <th>{{ __('Status') }}</th>
                                    <th>{{ __('Data') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($recentRequests as $item)
                                    <tr>
                                        <td>{{ $item->requested_title }}</td>
                                        <td>
                                            @if((string) $item->status === 'completed')
                                                <span class="badge bg-success">{{ strtoupper((string) $item->status) }}</span>
                                            @else
                                                <span class="badge bg-secondary">{{ strtoupper((string) $item->status) }}</span>
                                            @endif
                                        </td>
                                        <td>{{ optional($item->created_at)->format('d/m/Y H:i') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="d-md-none">
                        <div class="row g-2">
                            @foreach($recentRequests as $item)
                                <div class="col-12">
                                    <div class="border rounded p-3">
                                        <div class="d-flex justify-content-between align-items-start gap-2">
                                            <div class="fw-semibold">{{ $item->requested_title }}</div>
                                            @if((string) $item->status === 'completed')
                                                <span class="badge bg-success">{{ strtoupper((string) $item->status) }}</span>
                                            @else
                                                <span class="badge bg-secondary">{{ strtoupper((string) $item->status) }}</span>
                                            @endif
                                        </div>
                                        <div class="small text-muted mt-2">{{ optional($item->created_at)->format('d/m/Y H:i') }}</div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

        @if($canManageRequests)
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <strong>{{ __('Triagem interna de registros (Admin Catálogo)') }}</strong>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-dark">{{ $manageableRequests->count() }}</span>
                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('games.requests.index', array_merge(request()->query(), ['show_completed' => $showCompleted ? 0 : 1])) }}">
                            {{ $showCompleted ? __('Ocultar concluídos') : __('Mostrar concluídos') }}
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    @if($manageableRequests->isEmpty())
                        <p class="text-muted mb-0">{{ __('Sem registros para gerenciar.') }}</p>
                    @else
                        <div class="table-responsive d-none d-md-block">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>{{ __('Usuário') }}</th>
                                        <th>{{ __('Registro') }}</th>
                                        <th>{{ __('Status') }}</th>
                                        <th>{{ __('Criado em') }}</th>
                                        <th>{{ __('Ações') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($manageableRequests as $req)
                                        <tr>
                                            <td>#{{ $req->id }}</td>
                                            <td>
                                                <div>{{ $req->user?->name ?: '-' }}</div>
                                                <div class="small text-muted">{{ $req->user?->email ?: '-' }}</div>
                                            </td>
                                            <td>
                                                <div class="fw-semibold">{{ $req->requested_title }}</div>
                                                <div class="small text-muted">{{ \Illuminate\Support\Str::limit((string) ($req->notes ?? ''), 90) }}</div>
                                                @if($req->matchedGame && strtolower(trim((string) $req->matchedGame->storage_provider)) === 'b2')
                                                    <div class="small text-success mt-1">{{ __('Vinculado na biblioteca:') }} {{ $req->matchedGame->title ?: $req->matchedGame->titleid }}</div>
                                                @endif
                                            </td>
                                            <td>
                                                @if((string) $req->status === 'completed')
                                                    <span class="badge bg-success">{{ strtoupper((string) $req->status) }}</span>
                                                @else
                                                    <span class="badge bg-secondary">{{ strtoupper((string) $req->status) }}</span>
                                                @endif
                                            </td>
                                            <td>{{ optional($req->created_at)->format('d/m/Y H:i') }}</td>
                                            <td>
                                                @if((string) $req->status === 'completed')
                                                    <form method="POST" action="{{ route('games.requests.reopen', $req) }}" class="d-inline">
                                                        @csrf
                                                        <button class="btn btn-outline-secondary btn-sm" type="submit">{{ __('Reabrir') }}</button>
                                                    </form>
                                                @else
                                                    <form method="POST" action="{{ route('games.requests.complete', $req) }}" class="d-flex gap-1 align-items-center js-premium-link-form">
                                                        @csrf
                                                        <div class="js-premium-results-wrap position-relative" style="width: 300px; max-width: 300px;">
                                                            <input type="text" class="form-control form-control-sm js-premium-search" placeholder="{{ __('Jogo') }}" aria-label="{{ __('Jogo') }}">
                                                            <div class="js-premium-results list-group position-absolute shadow-sm w-100 bg-white" style="z-index: 1050; top: calc(100% + 2px); left:0; display:none; max-height: 220px; overflow:auto;"></div>
                                                        </div>
                                                        <input type="hidden" name="premium_game_id" class="js-premium-game-id">
                                                        <input type="hidden" name="premium_titleid" class="js-premium-titleid">
                                                        <input type="text" name="resolution_notes" class="form-control form-control-sm" value="Adicionado!" placeholder="{{ __('Obs') }}" aria-label="{{ __('Obs') }}" style="max-width: 170px;">
                                                        <button class="btn btn-success btn-sm" type="submit">{{ __('Concluir') }}</button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="d-md-none">
                            <div class="row g-2">
                                @foreach($manageableRequests as $req)
                                    <div class="col-12">
                                        <div class="border rounded p-3">
                                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                                <div>
                                                    <div class="fw-semibold">#{{ $req->id }} · {{ $req->requested_title }}</div>
                                                    <div class="small text-muted">{{ $req->user?->name ?: '-' }} · {{ $req->user?->email ?: '-' }}</div>
                                                </div>
                                                @if((string) $req->status === 'completed')
                                                    <span class="badge bg-success">{{ strtoupper((string) $req->status) }}</span>
                                                @else
                                                    <span class="badge bg-secondary">{{ strtoupper((string) $req->status) }}</span>
                                                @endif
                                            </div>

                                            <div class="small text-muted mb-2">{{ \Illuminate\Support\Str::limit((string) ($req->notes ?? ''), 120) }}</div>
                                            @if($req->matchedGame && strtolower(trim((string) $req->matchedGame->storage_provider)) === 'b2')
                                                <div class="small text-success mb-2">{{ __('Vinculado na biblioteca:') }} {{ $req->matchedGame->title ?: $req->matchedGame->titleid }}</div>
                                            @endif
                                            <div class="small text-muted mb-2">{{ optional($req->created_at)->format('d/m/Y H:i') }}</div>

                                            @if((string) $req->status === 'completed')
                                                <form method="POST" action="{{ route('games.requests.reopen', $req) }}">
                                                    @csrf
                                                    <button class="btn btn-outline-secondary btn-sm w-100" type="submit">{{ __('Reabrir') }}</button>
                                                </form>
                                            @else
                                                <form method="POST" action="{{ route('games.requests.complete', $req) }}" class="d-grid gap-2 js-premium-link-form">
                                                    @csrf
                                                    <div class="js-premium-results-wrap position-relative">
                                                        <input type="text" class="form-control form-control-sm js-premium-search" placeholder="{{ __('Jogo') }}" aria-label="{{ __('Jogo') }}">
                                                        <div class="js-premium-results list-group position-absolute shadow-sm w-100 bg-white" style="z-index: 1050; top: calc(100% + 2px); left:0; display:none; max-height: 220px; overflow:auto;"></div>
                                                    </div>
                                                    <input type="hidden" name="premium_game_id" class="js-premium-game-id">
                                                    <input type="hidden" name="premium_titleid" class="js-premium-titleid">
                                                    <input type="text" name="resolution_notes" class="form-control form-control-sm" value="Adicionado!" placeholder="{{ __('Obs') }}" aria-label="{{ __('Obs') }}">
                                                    <button class="btn btn-success btn-sm" type="submit">{{ __('Concluir') }}</button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>
@endsection

@push('script-page')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const endpoint = @json(route('games.requests.premium-search', [], false));

    document.querySelectorAll('.js-premium-link-form').forEach(function (form) {
        const searchInput = form.querySelector('.js-premium-search');
        const resultsContainer = form.querySelector('.js-premium-results');
        const gameIdInput = form.querySelector('.js-premium-game-id');
        const titleIdInput = form.querySelector('.js-premium-titleid');

        if (!searchInput || !resultsContainer || !gameIdInput || !titleIdInput) {
            return;
        }

        let debounceTimer = null;
        let currentItems = [];
        const resetSelection = function () {
            gameIdInput.value = '';
            titleIdInput.value = '';
        };
        const hideResults = function () {
            resultsContainer.style.display = 'none';
            resultsContainer.innerHTML = '';
        };
        const renderResults = function (items) {
            currentItems = Array.isArray(items) ? items : [];
            resultsContainer.innerHTML = '';
            if (currentItems.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'list-group-item small text-muted';
                empty.textContent = '{{ __('Nenhum resultado') }}';
                resultsContainer.appendChild(empty);
                resultsContainer.style.display = '';
                return;
            }
            currentItems.forEach(function (item, index) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'list-group-item list-group-item-action small';
                btn.dataset.index = String(index);
                const recentTag = item.recently_synced ? ' · Recém sincronizado' : '';
                const providerRaw = String(item.provider || '').toLowerCase().trim();
                const providerLabel = providerRaw === 'b2' ? 'Catálogo' : (providerRaw || '-');
                btn.textContent = (item.title || '-') + ' · ' + (item.titleid || '-') + ' · ' + providerLabel + recentTag;
                resultsContainer.appendChild(btn);
            });
            resultsContainer.style.display = '';
        };

        searchInput.addEventListener('input', function () {
            const term = (searchInput.value || '').trim();
            resetSelection();

            if (debounceTimer) {
                clearTimeout(debounceTimer);
            }

            if (term.length < 2) {
                hideResults();
                return;
            }

            debounceTimer = setTimeout(async function () {
                try {
                    resultsContainer.innerHTML = '<div class="list-group-item small text-muted">{{ __('Buscando...') }}</div>';
                    resultsContainer.style.display = '';
                    const res = await fetch(endpoint + '?q=' + encodeURIComponent(term), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin'
                    });
                    if (!res.ok) {
                        throw new Error('http_' + res.status);
                    }
                    const data = await res.json();
                    const items = Array.isArray(data.items) ? data.items : [];

                    renderResults(items);
                } catch (e) {
                    resultsContainer.innerHTML = '<div class="list-group-item small text-danger">{{ __('Erro ao buscar') }}</div>';
                    resultsContainer.style.display = '';
                }
            }, 250);
        });

        resultsContainer.addEventListener('click', function (event) {
            const target = event.target.closest('[data-index]');
            if (!target) return;
            const idx = Number(target.dataset.index || '-1');
            if (idx < 0 || !currentItems[idx]) return;
            const selected = currentItems[idx];
            gameIdInput.value = String(selected.id || '');
            titleIdInput.value = String(selected.titleid || '');
            searchInput.value = (selected.title || '-') + ' · ' + (selected.titleid || '');
            hideResults();
        });

        searchInput.addEventListener('blur', function () {
            setTimeout(hideResults, 120);
        });
    });
});
</script>
@endpush
