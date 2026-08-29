@extends('layouts.admin')

@section('title', 'Catálogo Titledb')
@section('breadcrumb', 'Titledb / Catálogo')

@section('content')
<div class="container-fluid">

    {{-- Alerts --}}
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- Header --}}
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
        <div>
            <h4 class="fw-bold mb-1">{{ __('Catálogo Titledb') }}</h4>
            @if($lastSynced)
                <small class="text-muted">{{ __('Última sincronização:') }} {{ \Carbon\Carbon::parse($lastSynced)->diffForHumans() }}</small>
            @else
                <small class="text-warning">{{ __('Ainda não sincronizado. Execute a sincronização abaixo.') }}</small>
            @endif
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <form action="{{ route('admin.titledb.sync') }}" method="POST">
                @csrf
                <button class="btn btn-sm btn-outline-primary" type="submit">{{ __('Sincronizar versions.txt') }}</button>
            </form>
            <form action="{{ route('admin.titledb.sync-enrich') }}" method="POST">
                @csrf
                <button class="btn btn-sm btn-outline-secondary" type="submit"
                        onclick="return confirm('Isso baixa o US.en.json (~50 MB) e pode demorar alguns minutos. Continuar?')">
                    {{ __('Sincronizar + Metadados') }}
                </button>
            </form>
        </div>
    </div>

    {{-- Stats cards --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-lg-2">
            <div class="card border-0 shadow-sm h-100 text-center">
                <div class="card-body py-3">
                    <div class="fs-4 fw-bold text-primary">{{ number_format($stats['totalInTitledb']) }}</div>
                    <div class="small text-muted">{{ __('Títulos no Titledb') }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="card border-0 shadow-sm h-100 text-center">
                <div class="card-body py-3">
                    <div class="fs-4 fw-bold text-success">{{ number_format($stats['totalInB2']) }}</div>
                    <div class="small text-muted">{{ __('Títulos em B2') }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="card border-0 shadow-sm h-100 text-center">
                <div class="card-body py-3">
                    <div class="fs-4 fw-bold text-danger">{{ number_format($stats['missingCount']) }}</div>
                    <div class="small text-muted">{{ __('Títulos ausentes') }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="card border-0 shadow-sm h-100 text-center">
                <div class="card-body py-3">
                    <div class="fs-4 fw-bold text-warning">{{ number_format($stats['needsUpdate']) }}</div>
                    <div class="small text-muted">{{ __('Updates disponíveis') }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="card border-0 shadow-sm h-100 text-center">
                <div class="card-body py-3">
                    <div class="fs-4 fw-bold text-info">{{ number_format($stats['withMetadata']) }}</div>
                    <div class="small text-muted">{{ __('Com metadados') }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="card border-0 shadow-sm h-100 text-center">
                <div class="card-body py-3">
                    @php
                        $coverage = $stats['totalInTitledb'] > 0
                            ? round($stats['totalInB2'] / $stats['totalInTitledb'] * 100, 1)
                            : 0;
                    @endphp
                    <div class="fs-4 fw-bold">{{ $coverage }}%</div>
                    <div class="small text-muted">{{ __('Cobertura B2') }}</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Tabs --}}
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-transparent border-bottom">
            <ul class="nav nav-tabs card-header-tabs">
                <li class="nav-item">
                    <a class="nav-link {{ $tab === 'updates' ? 'active fw-semibold' : '' }}"
                       href="{{ route('admin.titledb.catalog', ['tab' => 'updates', 'q' => $search]) }}">
                        {{ __('Updates pendentes') }}
                        @if($stats['needsUpdate'] > 0)
                            <span class="badge bg-warning text-dark ms-1">{{ number_format($stats['needsUpdate']) }}</span>
                        @endif
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ $tab === 'missing' ? 'active fw-semibold' : '' }}"
                       href="{{ route('admin.titledb.catalog', ['tab' => 'missing', 'q' => $search]) }}">
                        {{ __('Títulos ausentes') }}
                        @if($stats['missingCount'] > 0)
                            <span class="badge bg-danger ms-1">{{ number_format($stats['missingCount']) }}</span>
                        @endif
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link {{ $tab === 'dlc' ? 'active fw-semibold' : '' }}"
                       href="{{ route('admin.titledb.catalog', ['tab' => 'dlc', 'q' => $search]) }}">
                        {{ __('DLC ausente') }}
                        @if(!empty($stats['missingDlcCount']))
                            <span class="badge bg-danger ms-1">{{ number_format($stats['missingDlcCount']) }}</span>
                        @endif
                    </a>
                </li>
            </ul>
        </div>

        <div class="card-body">
            {{-- Search --}}
            <form method="GET" action="{{ route('admin.titledb.catalog') }}" class="mb-3">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <div class="input-group" style="max-width:400px">
                    <input type="text" name="q" class="form-control form-control-sm"
                           placeholder="{{ __('Buscar por título ou TitleID…') }}" value="{{ $search }}">
                    <button class="btn btn-sm btn-outline-secondary" type="submit">{{ __('Buscar') }}</button>
                    @if($search)
                        <a href="{{ route('admin.titledb.catalog', ['tab' => $tab]) }}" class="btn btn-sm btn-outline-danger">✕</a>
                    @endif
                </div>
            </form>

            {{-- Updates pendentes --}}
            @if($tab === 'updates' && $missingUpdates !== null)
                @if($missingUpdates->isEmpty())
                    <p class="text-muted">{{ __('Nenhum update pendente encontrado') }}{{ $search ? __(' para esta busca') : '' }}.</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-2">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:40px"></th>
                                    <th>{{ __('Título') }}</th>
                                    <th>TitleID</th>
                                    <th class="text-end">{{ __('Versão atual') }}</th>
                                    <th class="text-end">{{ __('Versão titledb') }}</th>
                                    <th class="text-end">Gap</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($missingUpdates as $row)
                                    <tr>
                                        <td>
                                            @if(!empty($row->icon_url))
                                                <img src="{{ $row->icon_url }}" alt="" width="32" height="32"
                                                     class="rounded" style="object-fit:cover" loading="lazy">
                                            @else
                                                <div class="bg-secondary rounded d-flex align-items-center justify-content-center"
                                                     style="width:32px;height:32px;font-size:10px;color:#fff">?</div>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="fw-semibold">
                                                {{ $row->titledb_title ?: ($row->game_title ?: '—') }}
                                            </div>
                                        </td>
                                        <td>
                                            <code class="small">{{ strtoupper($row->base_titleid) }}</code>
                                        </td>
                                        <td class="text-end">
                                            @if($row->our_latest > 0)
                                                <span class="badge bg-secondary">v{{ number_format($row->our_latest) }}</span>
                                            @else
                                                <span class="text-muted small">{{ __('sem update') }}</span>
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            <span class="badge bg-success">v{{ number_format($row->titledb_latest) }}</span>
                                        </td>
                                        <td class="text-end">
                                            <span class="text-muted small">+{{ number_format($row->gap) }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted">{{ $missingUpdates->total() }} {{ __('resultado(s)') }}</small>
                        {{ $missingUpdates->links() }}
                    </div>
                @endif
            @endif

            {{-- Títulos ausentes --}}
            @if($tab === 'missing' && $missingTitles !== null)
                @if($missingTitles->isEmpty())
                    <p class="text-muted">{{ __('Nenhum título ausente encontrado') }}{{ $search ? __(' para esta busca') : '' }}.</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-2">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:40px"></th>
                                    <th>{{ __('Título') }}</th>
                                    <th>Publisher</th>
                                    <th>TitleID</th>
                                    <th class="text-end">{{ __('Lançamento') }}</th>
                                    <th class="text-end">Rating</th>
                                    <th class="text-end">{{ __('Update dispon.') }}</th>
                                    <th class="text-end">{{ __('Ação') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($missingTitles as $row)
                                    <tr>
                                        <td>
                                            @if(!empty($row->icon_url))
                                                <img src="{{ $row->icon_url }}" alt="" width="32" height="32"
                                                     class="rounded" style="object-fit:cover" loading="lazy">
                                            @else
                                                <div class="bg-light border rounded d-flex align-items-center justify-content-center"
                                                     style="width:32px;height:32px;font-size:10px;color:#999">?</div>
                                            @endif
                                        </td>
                                        <td>
                                            @if(!empty($row->titledb_title))
                                                <span class="fw-semibold">{{ $row->titledb_title }}</span>
                                            @else
                                                <span class="text-muted fst-italic small">{{ __('Sem metadados') }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            <small class="text-muted">{{ $row->publisher ?? '—' }}</small>
                                        </td>
                                        <td>
                                            <code class="small">{{ strtoupper($row->titleid) }}</code>
                                        </td>
                                        <td class="text-end">
                                            <small class="text-muted">
                                                {{ $row->release_date ? \Illuminate\Support\Str::limit((string)$row->release_date, 8, '') : '—' }}
                                            </small>
                                        </td>
                                        <td class="text-end">
                                            @if($row->rating)
                                                <span class="badge bg-info text-dark">{{ $row->rating }}</span>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            @if($row->latest_update_version > 0)
                                                <span class="badge bg-secondary">v{{ number_format($row->latest_update_version) }}</span>
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            <form action="{{ route('admin.titledb.import') }}" method="POST" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="titleid" value="{{ strtoupper($row->titleid) }}">
                                                <button class="btn btn-sm btn-outline-primary" type="submit"
                                                        onclick="return confirm('Importar metadados do eShop deste titulo para o catalogo?')">{{ __('Importar') }}</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted">{{ $missingTitles->total() }} {{ __('resultado(s)') }}</small>
                        {{ $missingTitles->links() }}
                    </div>
                @endif
            @endif

            {{-- DLC ausente (base nossa, DLC nao provisionado) --}}
            @if($tab === 'dlc' && $missingDlc !== null)
                @if($missingDlc->isEmpty())
                    <p class="text-muted">{{ __('Nenhum DLC ausente encontrado') }}{{ $search ? __(' para esta busca') : '' }}.</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-2">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:40px"></th>
                                    <th>DLC</th>
                                    <th>Publisher</th>
                                    <th>DLC TitleID</th>
                                    <th>{{ __('Base (temos)') }}</th>
                                    <th class="text-end">{{ __('Ação') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($missingDlc as $row)
                                    <tr>
                                        <td>
                                            @if(!empty($row->icon_url))
                                                <img src="{{ $row->icon_url }}" alt="" width="32" height="32"
                                                     class="rounded" style="object-fit:cover" loading="lazy">
                                            @else
                                                <div class="bg-light border rounded d-flex align-items-center justify-content-center"
                                                     style="width:32px;height:32px;font-size:10px;color:#999">?</div>
                                            @endif
                                        </td>
                                        <td>
                                            @if(!empty($row->titledb_title))
                                                <span class="fw-semibold">{{ $row->titledb_title }}</span>
                                            @else
                                                <span class="text-muted fst-italic small">{{ __('Sem metadados') }}</span>
                                            @endif
                                        </td>
                                        <td><small class="text-muted">{{ $row->publisher ?? '—' }}</small></td>
                                        <td><code class="small">{{ strtoupper($row->titleid) }}</code></td>
                                        <td><code class="small text-muted">{{ strtoupper($row->base_titleid) }}</code></td>
                                        <td class="text-end">
                                            <form action="{{ route('admin.titledb.import') }}" method="POST" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="titleid" value="{{ strtoupper($row->titleid) }}">
                                                <button class="btn btn-sm btn-outline-primary" type="submit"
                                                        onclick="return confirm('Importar metadados do eShop deste DLC para o catalogo?')">{{ __('Importar') }}</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted">{{ $missingDlc->total() }} {{ __('resultado(s)') }}</small>
                        {{ $missingDlc->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</div>
@endsection
