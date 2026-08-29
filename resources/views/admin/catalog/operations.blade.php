@extends('layouts.admin')

@section('title', 'Catálogo / Operações')
@section('breadcrumb', 'Catálogo / Operações')

@section('content')
    @php
        $catalogOps = is_array($catalogOps ?? null) ? $catalogOps : [];
        $gaps = is_array($catalogOps['gaps'] ?? null) ? $catalogOps['gaps'] : [];
        $b2ImageCache = is_array($catalogOps['b2_image_cache'] ?? null) ? $catalogOps['b2_image_cache'] : [];
        $sources = is_array($catalogOps['sources'] ?? null) ? $catalogOps['sources'] : [];
        $totalSwitchTitles = (int) ($catalogOps['total_switch_titles'] ?? 0);
        $sampleLimit = (int) ($catalogOps['sample_limit'] ?? 12);
        $eshopPreset = trim((string) request()->query('preset', ''));
        $eshopPresetRegion = strtoupper(trim((string) request()->query('region', 'BR'))) ?: 'BR';
        $eshopPresetLimit = max(1, min(5000, (int) request()->query('limit', 120)));
        $eshopPresetQuery = trim((string) request()->query('q', ''));
        $fmtNumber = fn($value) => number_format((int) $value, 0, ',', '.');
        $fmtDate = function ($value) {
            if (empty($value)) {
                return '-';
            }

            try {
                return \Carbon\Carbon::parse($value)->format('d/m/Y H:i');
            } catch (\Throwable) {
                return '-';
            }
        };
        $badgeClass = [
            'success' => 'text-bg-success',
            'warning' => 'text-bg-warning',
            'danger' => 'text-bg-danger',
            'primary' => 'text-bg-primary',
            'info' => 'text-bg-info',
        ];
    @endphp

    <style>
        .catalog-ops {
            --ops-border: #d9e2ec;
            --ops-muted: #64748b;
            --ops-ink: #172033;
            --ops-soft: #f7f9fc;
            color: var(--ops-ink);
        }

        .catalog-ops .ops-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            margin-bottom: 18px;
        }

        .catalog-ops .ops-kicker {
            color: var(--ops-muted);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
        }

        .catalog-ops .ops-title {
            margin: 0;
            font-size: 24px;
            font-weight: 800;
        }

        .catalog-ops .ops-subtitle {
            margin: 4px 0 0;
            color: var(--ops-muted);
            max-width: 780px;
        }

        .catalog-ops .ops-section {
            background: #fff;
            border: 1px solid var(--ops-border);
            border-radius: 8px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, .05);
            margin-bottom: 18px;
        }

        .catalog-ops .ops-section-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 16px 18px;
            border-bottom: 1px solid var(--ops-border);
        }

        .catalog-ops .ops-section-title {
            margin: 0;
            font-size: 16px;
            font-weight: 800;
        }

        .catalog-ops .ops-section-body {
            padding: 18px;
        }

        .catalog-ops .ops-summary-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
        }

        .catalog-ops .ops-metric {
            border: 1px solid var(--ops-border);
            border-radius: 8px;
            padding: 14px;
            background: var(--ops-soft);
            min-height: 138px;
        }

        .catalog-ops .ops-metric-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
        }

        .catalog-ops .ops-metric-value {
            font-size: 28px;
            font-weight: 800;
            line-height: 1;
        }

        .catalog-ops .ops-progress {
            height: 8px;
            background: #e7edf5;
            border-radius: 999px;
            overflow: hidden;
            margin: 12px 0 8px;
        }

        .catalog-ops .ops-progress span {
            display: block;
            height: 100%;
            background: #2563eb;
        }

        .catalog-ops .ops-action-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .catalog-ops .ops-action {
            border: 1px solid var(--ops-border);
            border-radius: 8px;
            padding: 16px;
        }

        .catalog-ops .ops-action-title {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 800;
            margin-bottom: 12px;
        }

        .catalog-ops .ops-button-row {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 12px;
        }

        .catalog-ops .ops-tabs {
            border-bottom: 1px solid var(--ops-border);
            padding: 0 18px;
            gap: 6px;
        }

        .catalog-ops .ops-tabs .nav-link {
            border-radius: 8px 8px 0 0;
            color: #334155;
            font-weight: 700;
        }

        .catalog-ops .ops-tabs .nav-link.active {
            background: #172033;
            color: #fff;
        }

        .catalog-ops .ops-queue-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            padding: 14px 18px;
            border-bottom: 1px solid var(--ops-border);
            background: #fbfdff;
        }

        .catalog-ops .ops-queue-toolbar-actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: 8px;
        }

        .catalog-ops .ops-table {
            margin-bottom: 0;
        }

        .catalog-ops .ops-table th {
            color: var(--ops-muted);
            font-size: 12px;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .catalog-ops .ops-title-cell {
            min-width: 260px;
        }

        .catalog-ops .ops-title-main {
            font-weight: 800;
        }

        .catalog-ops .ops-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace;
            font-size: 12px;
        }

        .catalog-ops .ops-asset-state {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .catalog-ops .ops-progress-panel {
            background: #111827;
            color: #f8fafc;
            border-radius: 8px;
            padding: 18px;
        }

        .catalog-ops .ops-job-progress {
            height: 10px;
            background: rgba(255,255,255,.16);
            border-radius: 999px;
            overflow: hidden;
            margin: 14px 0;
        }

        .catalog-ops .ops-job-progress span {
            display: block;
            height: 100%;
            width: 0;
            background: #38bdf8;
        }

        .catalog-ops .ops-job-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 14px;
        }

        .catalog-ops .ops-job-stat {
            border: 1px solid rgba(255,255,255,.16);
            border-radius: 8px;
            padding: 10px;
        }

        .catalog-ops .ops-job-log {
            max-height: 190px;
            overflow: auto;
            border: 1px solid rgba(255,255,255,.16);
            border-radius: 8px;
            padding: 10px;
            background: rgba(15, 23, 42, .72);
        }

        @media (max-width: 1200px) {
            .catalog-ops .ops-summary-grid,
            .catalog-ops .ops-action-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 768px) {
            .catalog-ops .ops-header,
            .catalog-ops .ops-section-head,
            .catalog-ops .ops-queue-toolbar {
                flex-direction: column;
                align-items: stretch;
            }

            .catalog-ops .ops-queue-toolbar-actions {
                justify-content: stretch;
            }

            .catalog-ops .ops-queue-toolbar-actions .btn {
                width: 100%;
            }

            .catalog-ops .ops-summary-grid,
            .catalog-ops .ops-action-grid,
            .catalog-ops .ops-job-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <div class="catalog-ops">
        <div class="ops-header">
            <div>
                <div class="ops-kicker">{{ __('Catálogo Switch') }}</div>
                <h1 class="ops-title">{{ __('Operações de enriquecimento') }}</h1>
                <p class="ops-subtitle">{{ __('Cobertura de mídia, eShop, Tinfoil e IGDB para') }} {{ $fmtNumber($totalSwitchTitles) }} {{ __('TitleIDs ativos.') }}</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('admin.infra.storage') }}" class="btn btn-outline-secondary">
                    <i data-feather="hard-drive" class="me-1"></i>Storage
                </a>
                <a href="{{ route('admin.catalog.forwarders.index') }}" class="btn btn-outline-dark">
                    <i data-feather="list" class="me-1"></i>Forwarders
                </a>
            </div>
        </div>

        @if(str_starts_with($eshopPreset, 'eshop-'))
            <div class="alert alert-success border-0 mb-3">
                {{ __('Preset de eShop carregado.') }}
            </div>
        @endif

        @if(!empty($b2ImageCache['error']))
            <div class="alert alert-warning border-0 mb-3">
                {{ __('Índice de imagens B2 usando estado') }} {{ $b2ImageCache['source'] ?? 'indisponível' }}: {{ $b2ImageCache['error'] }}
            </div>
        @endif

        <section class="ops-section">
            <div class="ops-section-head">
                <div>
                    <h2 class="ops-section-title">{{ __('Cobertura atual') }}</h2>
                    <div class="text-muted small">{{ __('Amostras limitadas a') }} {{ $sampleLimit }} {{ __('itens por fila.') }}</div>
                </div>
                <div class="text-muted small">
                    {{ __('Gerado em') }} {{ $fmtDate($catalogOps['generated_at'] ?? null) }}
                </div>
            </div>
            <div class="ops-section-body">
                <div class="ops-summary-grid">
                    @foreach($gaps as $gap)
                        @php
                            $severity = (string) ($gap['severity'] ?? 'info');
                            $missing = (int) ($gap['missing'] ?? 0);
                            $coverage = (int) ($gap['coverage_pct'] ?? 0);
                        @endphp
                        <div class="ops-metric">
                            <div class="ops-metric-top">
                                <div class="fw-bold">{{ $gap['label'] ?? '-' }}</div>
                                <span class="badge {{ $badgeClass[$severity] ?? 'text-bg-secondary' }}">{{ $coverage }}%</span>
                            </div>
                            <div class="ops-metric-value">{{ $fmtNumber($missing) }}</div>
                            <div class="text-muted small">{{ __('pendentes') }}</div>
                            <div class="ops-progress" aria-hidden="true">
                                <span style="width: {{ max(0, min(100, $coverage)) }}%"></span>
                            </div>
                            @if(($gap['key'] ?? '') === 'assets')
                                <div class="small text-muted">{{ $fmtNumber((int) ($gap['b2_recoverable'] ?? 0)) }} {{ __('com asset localizado no B2') }}</div>
                            @else
                                <div class="small text-muted">{{ $fmtNumber((int) ($gap['covered'] ?? 0)) }} {{ __('cobertos') }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="ops-section">
            <div class="ops-section-head">
                <div>
                    <h2 class="ops-section-title">{{ __('Sincronização') }}</h2>
                    <div class="text-muted small">{{ __('Ações assíncronas com progresso inline.') }}</div>
                </div>
                <span class="badge text-bg-light border">Jobs Redis</span>
            </div>
            <div class="ops-section-body">
                <div class="ops-action-grid">
                    <div class="ops-action">
                        <div class="ops-action-title"><i data-feather="image"></i>{{ __('Imagens e banners') }}</div>
                        <div class="row g-2">
                            <div class="col-6">
                                <div class="small text-muted">{{ __('Índice B2') }}</div>
                                <div class="fw-bold">{{ $fmtNumber((int) ($b2ImageCache['title_count'] ?? 0)) }} TitleIDs</div>
                            </div>
                            <div class="col-6">
                                <div class="small text-muted">{{ __('Arquivos') }}</div>
                                <div class="fw-bold">{{ $fmtNumber((int) ($b2ImageCache['file_count'] ?? 0)) }}</div>
                            </div>
                            <div class="col-12 small text-muted">
                                {{ __('Última leitura:') }} {{ $fmtDate($b2ImageCache['generated_at'] ?? null) }} · {{ __('origem:') }} {{ $b2ImageCache['source'] ?? '-' }}
                            </div>
                        </div>
                        <div class="ops-button-row">
                            <button type="button" class="btn btn-primary" data-image-cache-job-trigger data-only-missing="1" data-force="0" data-url="{{ route('admin.catalog.cache-images') }}">
                                <i data-feather="download-cloud" class="me-1"></i>{{ __('Cachear faltantes') }}
                            </button>
                            <button type="button" class="btn btn-outline-danger" data-image-cache-job-trigger data-only-missing="0" data-force="1" data-url="{{ route('admin.catalog.cache-images') }}">
                                <i data-feather="refresh-cw" class="me-1"></i>{{ __('Recache forçado') }}
                            </button>
                            <a href="{{ route('admin.catalog.operations', array_merge(request()->except('refresh_assets'), ['refresh_assets' => 1])) }}" class="btn btn-outline-secondary">
                                <i data-feather="database" class="me-1"></i>{{ __('Atualizar índice B2') }}
                            </a>
                        </div>
                    </div>

                    <div class="ops-action">
                        <div class="ops-action-title"><i data-feather="shopping-bag"></i>Nintendo eShop</div>
                        <div class="row g-2">
                            <div class="col-12 col-lg-5">
                                <label for="eshopQueryInput" class="form-label small text-muted mb-1">{{ __('Filtro') }}</label>
                                <input id="eshopQueryInput" type="text" class="form-control" maxlength="255" placeholder="Mario, Zelda, TitleID..." value="{{ $eshopPresetQuery }}">
                            </div>
                            <div class="col-6 col-lg-3">
                                <label for="eshopRegionInput" class="form-label small text-muted mb-1">{{ __('Região') }}</label>
                                <input id="eshopRegionInput" type="text" class="form-control" maxlength="10" value="{{ $eshopPresetRegion }}">
                            </div>
                            <div class="col-6 col-lg-4">
                                <label for="eshopBatchLimit" class="form-label small text-muted mb-1">{{ __('Lote') }}</label>
                                <input id="eshopBatchLimit" type="number" class="form-control" min="1" max="5000" value="{{ $eshopPresetLimit }}">
                            </div>
                            <div class="col-12 small text-muted">{{ __('Último sync:') }} {{ $fmtDate(data_get($sources, 'eshop.last_synced_at')) }}</div>
                        </div>
                        <div class="ops-button-row">
                            <button type="button" class="btn btn-success" data-eshop-job-trigger data-mode="pending" data-url="{{ route('admin.catalog.sync-eshop') }}" data-title="Sincronizar títulos sem eShop" data-text="Iniciar sincronização dos títulos sem cobertura eShop BR?">
                                {{ __('Corrigir sem eShop') }}
                            </button>
                            <button type="button" class="btn btn-outline-primary" data-eshop-job-trigger data-mode="linked" data-url="{{ route('admin.catalog.sync-eshop') }}" data-title="Atualizar eShop vinculada" data-text="Atualizar dados oficiais dos títulos já vinculados?">
                                {{ __('Atualizar vinculados') }}
                            </button>
                            <button type="button" class="btn btn-outline-secondary" data-eshop-job-trigger data-mode="full" data-url="{{ route('admin.catalog.sync-eshop') }}" data-title="Sincronizar eShop completa" data-text="Iniciar sincronização completa da eShop?">
                                {{ __('Base completa') }}
                            </button>
                        </div>
                    </div>

                    <div class="ops-action">
                        <div class="ops-action-title"><i data-feather="shield"></i>Tinfoil</div>
                        <div class="row g-2">
                            <div class="col-12 col-lg-8">
                                <label for="tinfoilTitleIdInput" class="form-label small text-muted mb-1">TitleID</label>
                                <input id="tinfoilTitleIdInput" type="text" class="form-control" maxlength="16" placeholder="010028600EBDA000">
                            </div>
                            <div class="col-12 col-lg-4">
                                <label for="tinfoilBatchLimit" class="form-label small text-muted mb-1">{{ __('Lote') }}</label>
                                <input id="tinfoilBatchLimit" type="number" class="form-control" min="1" max="1000" value="200">
                            </div>
                            <div class="col-12 small text-muted">{{ __('Última análise:') }} {{ $fmtDate(data_get($sources, 'tinfoil.last_synced_at')) }}</div>
                        </div>
                        <div class="ops-button-row">
                            <button type="button" class="btn btn-outline-dark" data-tinfoil-job-trigger data-mode="single" data-url="{{ route('admin.catalog.analyze-tinfoil') }}" data-title="Analisar TitleID na Tinfoil" data-text="Consultar e persistir dados Tinfoil do TitleID informado?">
                                {{ __('Analisar TitleID') }}
                            </button>
                            <button type="button" class="btn btn-danger" data-tinfoil-job-trigger data-mode="missing" data-url="{{ route('admin.catalog.analyze-tinfoil') }}" data-title="Analisar faltantes na Tinfoil" data-text="Iniciar análise dos títulos ainda sem dados Tinfoil?">
                                {{ __('Corrigir faltantes') }}
                            </button>
                            <button type="button" class="btn btn-outline-secondary" data-tinfoil-job-trigger data-mode="full" data-url="{{ route('admin.catalog.analyze-tinfoil') }}" data-title="Analisar base completa na Tinfoil" data-text="Iniciar análise Tinfoil da base completa?">
                                {{ __('Base completa') }}
                            </button>
                        </div>
                    </div>

                    <div class="ops-action">
                        <div class="ops-action-title"><i data-feather="layers"></i>IGDB</div>
                        <div class="row g-2 align-items-end">
                            <div class="col-7">
                                <label for="igdbBatchLimit" class="form-label small text-muted mb-1">{{ __('Lote') }}</label>
                                <input id="igdbBatchLimit" type="number" class="form-control" min="1" max="2000" value="300">
                            </div>
                            <div class="col-5">
                                <div class="form-check mb-2">
                                    <input id="igdbOnlyMissing" class="form-check-input" type="checkbox" checked>
                                    <label for="igdbOnlyMissing" class="form-check-label small">{{ __('Só faltantes') }}</label>
                                </div>
                            </div>
                            <div class="col-12 small text-muted">{{ __('Último sync:') }} {{ $fmtDate(data_get($sources, 'igdb.last_synced_at')) }}</div>
                        </div>
                        <div class="ops-button-row">
                            <button type="button" class="btn btn-primary" data-igdb-job-trigger data-url="{{ route('admin.catalog.enrich-switch-igdb') }}" data-title="Enriquecer jogos Switch via IGDB" data-text="Iniciar enriquecimento IGDB para o lote configurado?">
                                {{ __('Enriquecer Switch') }}
                            </button>
                            <button type="button" class="btn btn-outline-secondary" data-admin-job-trigger data-url="{{ route('admin.catalog.enrich-forwarders') }}" data-title="Enriquecer forwarders via IGDB" data-text="Atualizar metadados retro dos forwarders usando o IGDB?">
                                Forwarders IGDB
                            </button>
                            <button type="button" class="btn btn-outline-warning" data-admin-job-trigger data-url="{{ route('admin.catalog.sync-forwarders') }}" data-title="Sincronizar forwarders" data-text="Importar JSON de forwarders e recalcular consoles?">
                                Sync Forwarders
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="ops-section">
            <div class="ops-section-head">
                <div>
                    <h2 class="ops-section-title">{{ __('Filas de pendência') }}</h2>
                    <div class="text-muted small">{{ __('Itens priorizados por falta de cobertura.') }}</div>
                </div>
            </div>

            <ul class="nav nav-pills ops-tabs" role="tablist">
                @foreach($gaps as $gap)
                    @php $gapKey = (string) ($gap['key'] ?? $loop->index); @endphp
                    <li class="nav-item" role="presentation">
                        <button
                            class="nav-link {{ $loop->first ? 'active' : '' }}"
                            id="ops-tab-{{ $gapKey }}"
                            data-bs-toggle="pill"
                            data-bs-target="#ops-pane-{{ $gapKey }}"
                            type="button"
                            role="tab"
                            aria-controls="ops-pane-{{ $gapKey }}"
                            aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                            {{ $gap['short_label'] ?? $gap['label'] ?? $gapKey }}
                            <span class="badge text-bg-light text-dark ms-1">{{ $fmtNumber((int) ($gap['missing'] ?? 0)) }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>

            <div class="tab-content">
                @foreach($gaps as $gap)
                    @php
                        $gapKey = (string) ($gap['key'] ?? $loop->index);
                        $rows = is_array($gap['rows'] ?? null) ? $gap['rows'] : [];
                        $missing = (int) ($gap['missing'] ?? 0);
                        $autoLimit = match ($gapKey) {
                            'eshop' => min(5000, max(1, $missing)),
                            'tinfoil' => min(1000, max(1, $missing)),
                            'igdb' => min(2000, max(1, $missing)),
                            default => max(1, $missing),
                        };
                        $manualDefaultSource = in_array($gapKey, ['eshop', 'tinfoil', 'igdb'], true) ? $gapKey : '';
                        $manualActionLabel = match ($gapKey) {
                            'assets' => 'Enviar assets',
                            'eshop' => 'Adicionar link eShop',
                            'tinfoil' => 'Adicionar link Tinfoil',
                            'igdb' => 'Adicionar IGDB',
                            default => 'Adicionar fonte',
                        };
                    @endphp
                    <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}" id="ops-pane-{{ $gapKey }}" role="tabpanel" aria-labelledby="ops-tab-{{ $gapKey }}" tabindex="0">
                        <div class="ops-queue-toolbar">
                            <div>
                                <div class="fw-bold">{{ __('Correção automática:') }} {{ $gap['label'] ?? '-' }}</div>
                                <div class="text-muted small">
                                    @if($gapKey === 'assets')
                                        {{ __('Aplica URLs já existentes no B2 e baixa imagens faltantes por Tinfoil, eShop e APIs de fallback.') }}
                                    @elseif($gapKey === 'eshop')
                                        {{ __('Busca produtos oficiais da Nintendo e vincula NSUID, preço, descrição e mídias.') }}
                                    @elseif($gapKey === 'tinfoil')
                                        {{ __('Consulta patches, build IDs e cheats por TitleID.') }}
                                    @elseif($gapKey === 'igdb')
                                        {{ __('Enriquece metadados Switch pela API IGDB.') }}
                                    @else
                                        {{ __('Executa a rotina indicada para a fila selecionada.') }}
                                    @endif
                                </div>
                            </div>
                            <div class="ops-queue-toolbar-actions">
                                @if($gapKey === 'assets')
                                    <button type="button" class="btn btn-primary" data-image-cache-job-trigger data-only-missing="1" data-force="0" data-url="{{ route('admin.catalog.cache-images') }}" data-title="Corrigir assets faltantes" data-text="Aplicar URLs do B2 já existentes e cachear imagens/banners ausentes?">
                                        {{ __('Corrigir assets') }}
                                    </button>
                                    <a href="{{ route('admin.catalog.operations', array_merge(request()->except('refresh_assets'), ['refresh_assets' => 1])) }}" class="btn btn-outline-secondary">{{ __('Reindexar B2') }}</a>
                                @elseif($gapKey === 'eshop')
                                    <button type="button" class="btn btn-success" data-eshop-job-trigger data-mode="pending" data-region="BR" data-limit="{{ $autoLimit }}" data-query="" data-url="{{ route('admin.catalog.sync-eshop') }}" data-title="Corrigir fila eShop" data-text="Sincronizar automaticamente até {{ $fmtNumber($autoLimit) }} títulos sem eShop BR?">
                                        {{ __('Corrigir via eShop') }}
                                    </button>
                                @elseif($gapKey === 'tinfoil')
                                    <button type="button" class="btn btn-danger" data-tinfoil-job-trigger data-mode="missing" data-limit="{{ $autoLimit }}" data-url="{{ route('admin.catalog.analyze-tinfoil') }}" data-title="Corrigir fila Tinfoil" data-text="Analisar automaticamente até {{ $fmtNumber($autoLimit) }} títulos sem Tinfoil?">
                                        {{ __('Corrigir via Tinfoil') }}
                                    </button>
                                @elseif($gapKey === 'igdb')
                                    <button type="button" class="btn btn-primary" data-igdb-job-trigger data-limit="{{ $autoLimit }}" data-only-missing="1" data-url="{{ route('admin.catalog.enrich-switch-igdb') }}" data-title="Corrigir fila IGDB" data-text="Enriquecer automaticamente até {{ $fmtNumber($autoLimit) }} títulos sem IGDB?">
                                        {{ __('Corrigir via IGDB') }}
                                    </button>
                                @endif
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table ops-table align-middle">
                                <thead>
                                <tr>
                                    <th class="ops-title-cell">{{ __('Título') }}</th>
                                    <th>{{ __('Catálogo') }}</th>
                                    <th>B2 images</th>
                                    <th class="text-end">{{ __('Variantes') }}</th>
                                    <th class="text-end">{{ __('Atualizado') }}</th>
                                    <th class="text-end">{{ __('Ação') }}</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($rows as $row)
                                    <tr>
                                        <td>
                                            <div class="ops-title-main">{{ $row['title'] ?? $row['titleid'] ?? '-' }}</div>
                                            <div class="ops-code text-muted">{{ $row['titleid'] ?? '-' }}</div>
                                        </td>
                                        <td>
                                            <div class="ops-asset-state">
                                                @if(($row['missing_image'] ?? null) === true)
                                                    <span class="badge text-bg-warning">{{ __('sem image') }}</span>
                                                @elseif(($row['missing_image'] ?? null) === false)
                                                    <span class="badge text-bg-success">image ok</span>
                                                @endif

                                                @if(($row['missing_banner'] ?? null) === true)
                                                    <span class="badge text-bg-warning">{{ __('sem banner') }}</span>
                                                @elseif(($row['missing_banner'] ?? null) === false)
                                                    <span class="badge text-bg-success">banner ok</span>
                                                @endif

                                                @if(($row['missing_image'] ?? null) === null && ($row['missing_banner'] ?? null) === null)
                                                    <span class="badge text-bg-secondary">{{ __('fonte ausente') }}</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            <div class="ops-asset-state">
                                                <span class="badge {{ !empty($row['has_b2_icon']) ? 'text-bg-success' : 'text-bg-light text-dark border' }}">icon B2</span>
                                                <span class="badge {{ !empty($row['has_b2_banner']) ? 'text-bg-success' : 'text-bg-light text-dark border' }}">banner B2</span>
                                            </div>
                                        </td>
                                        <td class="text-end">{{ $fmtNumber((int) ($row['variants'] ?? 0)) }}</td>
                                        <td class="text-end text-muted small">{{ $fmtDate($row['updated_at'] ?? null) }}</td>
                                        <td class="text-end">
                                            @if($gapKey === 'assets')
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-dark"
                                                    data-asset-upload-open
                                                    data-titleid="{{ $row['titleid'] ?? '' }}"
                                                    data-title="{{ $row['title'] ?? $row['titleid'] ?? '' }}">
                                                    {{ $manualActionLabel }}
                                                </button>
                                            @elseif($manualDefaultSource !== '')
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-dark"
                                                    data-manual-source-open
                                                    data-titleid="{{ $row['titleid'] ?? '' }}"
                                                    data-title="{{ $row['title'] ?? $row['titleid'] ?? '' }}"
                                                    data-source="{{ $manualDefaultSource }}">
                                                    {{ $manualActionLabel }}
                                                </button>
                                            @else
                                                <span class="text-muted small">-</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">{{ __('Sem pendências nesta fila.') }}</td>
                                    </tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="ops-section">
            <div class="ops-section-head">
                <div>
                    <h2 class="ops-section-title">{{ __('Progresso') }}</h2>
                    <div class="text-muted small">{{ __('Acompanhamento do job corrente detectado no servidor.') }}</div>
                </div>
                <span class="badge bg-light text-dark border" id="adminJobStatusLabel">{{ __('Sem job ativo') }}</span>
            </div>
            <div class="ops-section-body">
                <div class="ops-progress-panel">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <div class="text-white-50 small" id="adminJobOperation">{{ __('Aguardando ação') }}</div>
                            <div class="fw-bold fs-5" id="adminJobTitle">{{ __('Painel pronto para iniciar') }}</div>
                        </div>
                        <div class="fs-4 fw-bold" id="adminJobPercent">0%</div>
                    </div>
                    <div class="ops-job-progress"><span id="adminJobBar"></span></div>
                    <div class="ops-job-grid">
                        <div class="ops-job-stat"><div class="small text-white-50">{{ __('Processados') }}</div><div class="fw-bold"><span id="adminJobProcessed">0</span> / <span id="adminJobTotal">0</span></div></div>
                        <div class="ops-job-stat"><div class="small text-white-50">{{ __('Sucesso') }}</div><div class="fw-bold" id="adminJobOk">0</div></div>
                        <div class="ops-job-stat"><div class="small text-white-50">{{ __('Erros') }}</div><div class="fw-bold" id="adminJobErr">0</div></div>
                        <div class="ops-job-stat"><div class="small text-white-50">{{ __('Velocidade') }}</div><div class="fw-bold" id="adminJobSpeed">-- itens/s</div></div>
                    </div>
                    <div class="small text-white-50 mb-1">{{ __('Item atual') }}</div>
                    <div class="fw-semibold mb-3" id="adminJobCurrent">{{ __('Nenhum processamento em andamento.') }}</div>
                    <div class="small text-white-50 mb-1">{{ __('Eventos recentes') }}</div>
                    <div class="ops-job-log" id="adminJobLogList">
                        <div class="small text-white-50">{{ __('Nenhum log disponível.') }}</div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <div class="modal fade" id="catalogAssetUploadModal" tabindex="-1" aria-labelledby="catalogAssetUploadTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="catalogAssetUploadForm" enctype="multipart/form-data">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title" id="catalogAssetUploadTitle">{{ __('Enviar assets do dispositivo') }}</h5>
                            <div class="text-muted small" id="catalogAssetUploadGame">-</div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Fechar') }}"></button>
                    </div>
                    <div class="modal-body">
                        <input id="assetUploadTitleId" name="titleid" type="hidden">
                        <div class="mb-3">
                            <label for="assetUploadImage" class="form-label">{{ __('Ícone / image') }}</label>
                            <input id="assetUploadImage" name="image_file" type="file" accept="image/*" class="form-control">
                            <div class="form-text">{{ __('Será convertido para JPG quadrado 512x512 e salvo como') }} <span class="ops-code">site/images/{titleid}_icon.jpg</span>.</div>
                        </div>
                        <div class="mb-0">
                            <label for="assetUploadBanner" class="form-label">Banner</label>
                            <input id="assetUploadBanner" name="banner_file" type="file" accept="image/*" class="form-control">
                            <div class="form-text">{{ __('Será convertido para JPG e salvo como') }} <span class="ops-code">site/images/{titleid}.jpg</span>.</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancelar') }}</button>
                        <button type="submit" class="btn btn-primary" id="assetUploadSubmitBtn">{{ __('Enviar assets') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="catalogManualSourceModal" tabindex="-1" aria-labelledby="catalogManualSourceTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="catalogManualSourceForm">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title" id="catalogManualSourceTitle">{{ __('Adicionar fonte manual') }}</h5>
                            <div class="text-muted small" id="catalogManualSourceGame">-</div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Fechar') }}"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="manualSourceTitleId" class="form-label">TitleID</label>
                            <input id="manualSourceTitleId" name="titleid" type="text" class="form-control ops-code" maxlength="16" readonly>
                        </div>
                        <input id="manualSourceType" name="source" type="hidden" value="eshop">
                        <div class="mb-3">
                            <label for="manualSourceValue" class="form-label">{{ __('URL ou ID') }}</label>
                            <input id="manualSourceValue" name="value" type="text" class="form-control" maxlength="2048" placeholder="https://www.nintendo.com/... ou ID/URL da fonte">
                            <div class="form-text" id="manualSourceHelp">{{ __('Cole a URL oficial da eShop, uma URL/TitleID da Tinfoil ou URL/ID do IGDB.') }}</div>
                        </div>
                        <div class="mb-0" id="manualSourceRegionWrap">
                            <label for="manualSourceRegion" class="form-label">{{ __('Região eShop') }}</label>
                            <input id="manualSourceRegion" name="region" type="text" class="form-control" maxlength="10" value="BR">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancelar') }}</button>
                        <button type="submit" class="btn btn-primary" id="manualSourceSubmitBtn">{{ __('Salvar fonte') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        (function () {
            window.NPS = window.NPS || {};

            const csrf = @json(csrf_token());
            const manualSourceUrl = @json(route('admin.catalog.manual-source'));
            const assetUploadUrl = @json(route('admin.catalog.assets.upload'));
            const activeJobUrl = @json(route('jobs.active'));

            const setText = (id, text) => {
                const el = document.getElementById(id);
                if (el) el.textContent = text;
            };

            const setBar = (percent) => {
                const el = document.getElementById('adminJobBar');
                if (el) {
                    el.style.width = `${Math.max(0, Math.min(100, Number(percent) || 0))}%`;
                }
            };

            const notifyError = (message) => {
                if (window.toastr) toastr.error(message);
            };

            const notifySuccess = (message) => {
                if (window.toastr) toastr.success(message);
            };

            const confirmAction = async (title, text) => {
                if (window.Swal && typeof window.Swal.fire === 'function') {
                    const result = await window.Swal.fire({
                        title,
                        text,
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Iniciar',
                        cancelButtonText: 'Cancelar'
                    });
                    return result.isConfirmed;
                }

                return confirm(text);
            };

            const postJob = async (url, body = null) => {
                const options = {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json'
                    }
                };

                if (body instanceof URLSearchParams) {
                    options.headers['Content-Type'] = 'application/x-www-form-urlencoded;charset=UTF-8';
                    options.body = body.toString();
                }

                const response = await fetch(url, options);
                const data = await response.json().catch(() => ({}));

                if (!response.ok || !data.job_id) {
                    throw new Error(data.message || 'Falha ao iniciar operação.');
                }

                return data;
            };

            const startJob = (data, fallbackMessage) => {
                notifySuccess(data.message || fallbackMessage);
                if (window.NPS?.startOrResumePolling) {
                    window.NPS.startOrResumePolling(data.job_id);
                }
            };

            const resumeActiveJob = async () => {
                if (!window.NPS?.startOrResumePolling) return;

                try {
                    const response = await fetch(activeJobUrl, {
                        credentials: 'same-origin',
                        headers: {'Accept': 'application/json'}
                    });
                    if (!response.ok) return;

                    const data = await response.json().catch(() => ({}));
                    if (data?.job_id) {
                        window.NPS.startOrResumePolling(data.job_id);
                    }
                } catch (e) {
                    console.warn('[catalog-ops] active job lookup failed', e);
                }
            };

            const fmtSpeed = (status) => {
                const startedAt = status?.started_at ? new Date(status.started_at) : null;
                if (!startedAt) return '-- itens/s';
                const elapsedSec = Math.max(1, (Date.now() - startedAt.getTime()) / 1000);
                const processed = Number(status?.processed ?? 0);
                const speed = processed / elapsedSec;
                return speed > 0 ? `${speed.toFixed(2)} itens/s` : '-- itens/s';
            };

            const renderLogs = (status) => {
                const list = document.getElementById('adminJobLogList');
                if (!list) return;

                const merged = [
                    ...((status?.logs || []).map((item) => ({ text: String(item), error: false }))),
                    ...((status?.errors || []).map((item) => ({ text: String(item), error: true }))),
                ];

                if (merged.length === 0) {
                    list.innerHTML = '<div class="small text-white-50">Nenhum log disponível.</div>';
                    return;
                }

                list.innerHTML = merged.slice(-12).map((item) => {
                    const safe = item.text
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;');
                    const tone = item.error ? 'text-danger' : 'text-white-50';
                    return `<div class="small ${tone}">${safe}</div>`;
                }).join('');
            };

            window.NPS.clearProgressUI = function () {
                setText('adminJobStatusLabel', 'Sem job ativo');
                setText('adminJobTitle', 'Painel pronto para iniciar');
                setText('adminJobPercent', '0%');
                setText('adminJobProcessed', '0');
                setText('adminJobTotal', '0');
                setText('adminJobOk', '0');
                setText('adminJobErr', '0');
                setText('adminJobSpeed', '-- itens/s');
                setText('adminJobCurrent', 'Nenhum processamento em andamento.');
                setText('adminJobOperation', 'Aguardando ação');
                setBar(0);
                renderLogs({ logs: [], errors: [] });
            };

            window.NPS.onProgressUpdate = function (status) {
                const st = String(status?.status || 'running').toLowerCase();
                const total = Number(status?.total ?? 0);
                const processed = Number(status?.processed ?? 0);
                const ok = Number(status?.ok ?? 0);
                const err = Number(status?.err ?? 0);
                const percent = total > 0
                    ? Math.floor((processed / total) * 100)
                    : Math.max(0, Number(status?.percent ?? 0));

                const labels = {
                    queued: 'Na fila',
                    pending: 'Na fila',
                    running: 'Em execução',
                    syncing: 'Sincronizando',
                    done: 'Concluído',
                    failed: 'Falhou',
                    canceled: 'Cancelado',
                };

                setText('adminJobStatusLabel', labels[st] || 'Em execução');
                setText('adminJobTitle', status?.operation_label || 'Processamento administrativo');
                setText('adminJobPercent', `${percent}%`);
                setText('adminJobProcessed', String(processed));
                setText('adminJobTotal', total > 0 ? String(total) : '?');
                setText('adminJobOk', String(ok));
                setText('adminJobErr', String(err));
                setText('adminJobSpeed', fmtSpeed(status));
                setText('adminJobCurrent', status?.current || 'Processando...');
                setText('adminJobOperation', status?.operation || st);
                setBar(percent);
                renderLogs(status);
            };

            document.addEventListener('DOMContentLoaded', function () {
                window.NPS.clearProgressUI();
                resumeActiveJob();

                if (window.feather && typeof window.feather.replace === 'function') {
                    window.feather.replace();
                }

                document.querySelectorAll('[data-admin-job-trigger]').forEach((button) => {
                    button.addEventListener('click', async function () {
                        const title = button.getAttribute('data-title') || 'Executar job';
                        const text = button.getAttribute('data-text') || 'Deseja iniciar esta operação?';
                        const url = button.getAttribute('data-url');

                        if (!await confirmAction(title, text)) return;

                        try {
                            const data = await postJob(url);
                            startJob(data, 'Operação iniciada.');
                        } catch (e) {
                            notifyError(e.message || 'Erro de conexão ao iniciar operação.');
                        }
                    });
                });

                document.querySelectorAll('[data-image-cache-job-trigger]').forEach((button) => {
                    button.addEventListener('click', async function () {
                        const force = button.getAttribute('data-force') === '1';
                        const onlyMissing = button.getAttribute('data-only-missing') !== '0';
                        const title = button.getAttribute('data-title') || (force ? 'Recache forçado de imagens' : 'Cachear imagens faltantes');
                        const text = button.getAttribute('data-text') || (force
                            ? 'Rebaixar e sobrescrever imagens já cacheadas?'
                            : 'Cachear imagens ausentes e aplicar URLs já existentes no B2?');

                        if (!await confirmAction(title, text)) return;

                        try {
                            const body = new URLSearchParams();
                            body.set('force', force ? '1' : '0');
                            body.set('only_missing', onlyMissing ? '1' : '0');
                            const data = await postJob(button.getAttribute('data-url'), body);
                            startJob(data, 'Cache de imagens iniciado.');
                        } catch (e) {
                            notifyError(e.message || 'Erro ao iniciar cache de imagens.');
                        }
                    });
                });

                document.querySelectorAll('[data-tinfoil-job-trigger]').forEach((button) => {
                    button.addEventListener('click', async function () {
                        const mode = button.getAttribute('data-mode') || 'single';
                        const title = button.getAttribute('data-title') || 'Executar job';
                        const text = button.getAttribute('data-text') || 'Deseja iniciar esta operação?';
                        const url = button.getAttribute('data-url');
                        const titleId = (document.getElementById('tinfoilTitleIdInput')?.value || '').trim().toUpperCase();
                        const limit = (button.getAttribute('data-limit') || document.getElementById('tinfoilBatchLimit')?.value || '200').trim();

                        if (mode === 'single' && !/^[A-F0-9]{16}$/.test(titleId)) {
                            notifyError('Informe um TitleID Switch válido com 16 caracteres hexadecimais.');
                            return;
                        }

                        if (!await confirmAction(title, text)) return;

                        try {
                            const body = new URLSearchParams();
                            body.set('mode', mode);
                            if (mode === 'single') {
                                body.set('title_id', titleId);
                            } else {
                                body.set('limit', limit || '200');
                            }

                            const data = await postJob(url, body);
                            startJob(data, 'Análise Tinfoil iniciada.');
                        } catch (e) {
                            notifyError(e.message || 'Erro ao iniciar análise Tinfoil.');
                        }
                    });
                });

                document.querySelectorAll('[data-eshop-job-trigger]').forEach((button) => {
                    button.addEventListener('click', async function () {
                        const mode = button.getAttribute('data-mode') || 'pending';
                        const title = button.getAttribute('data-title') || 'Executar job';
                        const text = button.getAttribute('data-text') || 'Deseja iniciar esta operação?';
                        const url = button.getAttribute('data-url');
                        const query = (button.hasAttribute('data-query') ? button.getAttribute('data-query') : (document.getElementById('eshopQueryInput')?.value || '')).trim();
                        const region = (button.getAttribute('data-region') || document.getElementById('eshopRegionInput')?.value || 'BR').trim().toUpperCase();
                        const limit = (button.getAttribute('data-limit') || document.getElementById('eshopBatchLimit')?.value || '120').trim();

                        if (!/^[A-Z-]{2,10}$/.test(region)) {
                            notifyError('Informe uma região válida, como BR.');
                            return;
                        }

                        if (!await confirmAction(title, text)) return;

                        try {
                            const body = new URLSearchParams();
                            body.set('mode', mode);
                            body.set('region', region);
                            body.set('limit', limit || '120');
                            if (query !== '') {
                                body.set('query', query);
                            }

                            const data = await postJob(url, body);
                            startJob(data, 'Sincronização da eShop iniciada.');
                        } catch (e) {
                            notifyError(e.message || 'Erro ao iniciar sincronização da eShop.');
                        }
                    });
                });

                document.querySelectorAll('[data-igdb-job-trigger]').forEach((button) => {
                    button.addEventListener('click', async function () {
                        const title = button.getAttribute('data-title') || 'Executar job';
                        const text = button.getAttribute('data-text') || 'Deseja iniciar esta operação?';
                        const limit = (button.getAttribute('data-limit') || document.getElementById('igdbBatchLimit')?.value || '300').trim();
                        const onlyMissing = button.hasAttribute('data-only-missing')
                            ? button.getAttribute('data-only-missing')
                            : (document.getElementById('igdbOnlyMissing')?.checked ? '1' : '0');

                        if (!await confirmAction(title, text)) return;

                        try {
                            const body = new URLSearchParams();
                            body.set('limit', limit || '300');
                            body.set('only_missing', onlyMissing);

                            const data = await postJob(button.getAttribute('data-url'), body);
                            startJob(data, 'Enriquecimento IGDB iniciado.');
                        } catch (e) {
                            notifyError(e.message || 'Erro ao iniciar enriquecimento IGDB.');
                        }
                    });
                });

                const assetModalEl = document.getElementById('catalogAssetUploadModal');
                const assetForm = document.getElementById('catalogAssetUploadForm');
                const assetModal = assetModalEl && window.bootstrap?.Modal
                    ? window.bootstrap.Modal.getOrCreateInstance(assetModalEl)
                    : null;
                const assetFields = {
                    game: document.getElementById('catalogAssetUploadGame'),
                    titleid: document.getElementById('assetUploadTitleId'),
                    image: document.getElementById('assetUploadImage'),
                    banner: document.getElementById('assetUploadBanner'),
                    submit: document.getElementById('assetUploadSubmitBtn'),
                };

                document.querySelectorAll('[data-asset-upload-open]').forEach((button) => {
                    button.addEventListener('click', function () {
                        const titleId = (button.getAttribute('data-titleid') || '').trim().toUpperCase();
                        const title = button.getAttribute('data-title') || titleId;

                        if (assetFields.titleid) assetFields.titleid.value = titleId;
                        if (assetFields.game) assetFields.game.textContent = `${title} · ${titleId}`;
                        if (assetFields.image) assetFields.image.value = '';
                        if (assetFields.banner) assetFields.banner.value = '';

                        if (assetModal) {
                            assetModal.show();
                        }
                    });
                });

                assetForm?.addEventListener('submit', async function (event) {
                    event.preventDefault();

                    const titleId = (assetFields.titleid?.value || '').trim().toUpperCase();
                    const hasImage = assetFields.image?.files?.length > 0;
                    const hasBanner = assetFields.banner?.files?.length > 0;

                    if (!titleId || (!hasImage && !hasBanner)) {
                        notifyError('Envie pelo menos um ícone ou banner.');
                        return;
                    }

                    const body = new FormData(assetForm);

                    if (assetFields.submit) {
                        assetFields.submit.disabled = true;
                        assetFields.submit.textContent = 'Enviando...';
                    }

                    try {
                        const response = await fetch(assetUploadUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'X-CSRF-TOKEN': csrf,
                                'Accept': 'application/json'
                            },
                            body
                        });
                        const data = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            throw new Error(data.message || 'Falha ao enviar assets.');
                        }

                        notifySuccess(data.message || 'Assets enviados.');
                        if (assetModal) {
                            assetModal.hide();
                        }
                        window.setTimeout(() => window.location.reload(), 700);
                    } catch (e) {
                        notifyError(e.message || 'Erro ao enviar assets.');
                    } finally {
                        if (assetFields.submit) {
                            assetFields.submit.disabled = false;
                            assetFields.submit.textContent = 'Enviar assets';
                        }
                    }
                });

                const manualModalEl = document.getElementById('catalogManualSourceModal');
                const manualForm = document.getElementById('catalogManualSourceForm');
                const manualModal = manualModalEl && window.bootstrap?.Modal
                    ? window.bootstrap.Modal.getOrCreateInstance(manualModalEl)
                    : null;
                const manualFields = {
                    game: document.getElementById('catalogManualSourceGame'),
                    titleid: document.getElementById('manualSourceTitleId'),
                    source: document.getElementById('manualSourceType'),
                    value: document.getElementById('manualSourceValue'),
                    help: document.getElementById('manualSourceHelp'),
                    regionWrap: document.getElementById('manualSourceRegionWrap'),
                    region: document.getElementById('manualSourceRegion'),
                    submit: document.getElementById('manualSourceSubmitBtn'),
                };

                const sourceLabel = (source) => {
                    if (source === 'tinfoil') return 'Tinfoil';
                    if (source === 'igdb') return 'IGDB';
                    return 'Nintendo eShop';
                };

                const updateManualSourceHelp = (source) => {
                    source = source || manualFields.source?.value || 'eshop';
                    if (manualFields.regionWrap) {
                        manualFields.regionWrap.style.display = source === 'eshop' ? 'block' : 'none';
                    }
                    if (!manualFields.value || !manualFields.help) return;

                    if (source === 'eshop') {
                        document.getElementById('catalogManualSourceTitle').textContent = 'Adicionar link da eShop';
                        manualFields.value.placeholder = 'https://www.nintendo.com/pt-br/store/products/...';
                        manualFields.help.textContent = 'Cole a URL oficial do produto na Nintendo eShop.';
                    } else if (source === 'tinfoil') {
                        document.getElementById('catalogManualSourceTitle').textContent = 'Adicionar fonte Tinfoil';
                        manualFields.value.placeholder = '0100ABCD1234EF00 ou https://tinfoil.media/ti/...';
                        manualFields.help.textContent = 'Use o TitleID ou uma URL da Tinfoil; a análise será disparada em background.';
                    } else {
                        document.getElementById('catalogManualSourceTitle').textContent = 'Adicionar fonte IGDB';
                        manualFields.value.placeholder = 'https://www.igdb.com/games/... ou ID/slug';
                        manualFields.help.textContent = 'Use uma URL, ID ou slug do IGDB. O vínculo manual será salvo no metadata.';
                    }
                };

                document.querySelectorAll('[data-manual-source-open]').forEach((button) => {
                    button.addEventListener('click', function () {
                        const titleId = (button.getAttribute('data-titleid') || '').trim().toUpperCase();
                        const title = button.getAttribute('data-title') || titleId;
                        const source = button.getAttribute('data-source') || 'eshop';

                        if (manualFields.titleid) manualFields.titleid.value = titleId;
                        if (manualFields.game) manualFields.game.textContent = `${sourceLabel(source)} · ${title} · ${titleId}`;
                        if (manualFields.source) manualFields.source.value = source;
                        if (manualFields.region) manualFields.region.value = 'BR';
                        if (manualFields.value) {
                            manualFields.value.value = source === 'tinfoil' ? titleId : '';
                        }

                        updateManualSourceHelp(source);

                        if (manualModal) {
                            manualModal.show();
                        }
                    });
                });

                manualForm?.addEventListener('submit', async function (event) {
                    event.preventDefault();

                    const titleId = (manualFields.titleid?.value || '').trim().toUpperCase();
                    const source = manualFields.source?.value || 'eshop';
                    const value = (manualFields.value?.value || '').trim();
                    const region = (manualFields.region?.value || 'BR').trim().toUpperCase();

                    if (!titleId || !value) {
                        notifyError('Informe TitleID e URL/ID da fonte.');
                        return;
                    }

                    const body = new URLSearchParams();
                    body.set('titleid', titleId);
                    body.set('source', source);
                    body.set('value', value);
                    body.set('region', region || 'BR');

                    if (manualFields.submit) {
                        manualFields.submit.disabled = true;
                        manualFields.submit.textContent = 'Salvando...';
                    }

                    try {
                        const response = await fetch(manualSourceUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'X-CSRF-TOKEN': csrf,
                                'Accept': 'application/json',
                                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
                            },
                            body: body.toString()
                        });
                        const data = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            throw new Error(data.message || 'Falha ao salvar fonte manual.');
                        }

                        notifySuccess(data.message || 'Fonte manual salva.');
                        if (manualModal) {
                            manualModal.hide();
                        }
                        if (data.job_id && window.NPS?.startOrResumePolling) {
                            window.NPS.startOrResumePolling(data.job_id);
                        } else {
                            window.setTimeout(() => window.location.reload(), 700);
                        }
                    } catch (e) {
                        notifyError(e.message || 'Erro ao salvar fonte manual.');
                    } finally {
                        if (manualFields.submit) {
                            manualFields.submit.disabled = false;
                            manualFields.submit.textContent = 'Salvar fonte';
                        }
                    }
                });
            });
        })();
    </script>
@endsection
