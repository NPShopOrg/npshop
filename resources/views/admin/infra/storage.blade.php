@extends('layouts.admin')

@section('title', 'Infraestrutura / Storage & Imports')
@section('breadcrumb', 'Admin / Infraestrutura / Storage & Imports')

@section('content')
    @php
        $fmtBytes = function (float|int $bytes): string {
            $bytes = (float) $bytes;
            if ($bytes <= 0) return '0 B';
            $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
            $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
            return number_format($bytes / (1024 ** $power), $power === 0 ? 0 : 2, ',', '.') . ' ' . $units[$power];
        };
    @endphp

    <style>
        .infra-storage-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1rem;
        }
        .infra-job-grid {
            display: grid;
            grid-template-columns: minmax(280px, 420px) 1fr;
            gap: 1rem;
        }
        .infra-job-actions {
            display: grid;
            gap: .85rem;
        }
        .infra-inline-card {
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            background: #fff;
            padding: .85rem;
        }
        .infra-job-btn {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            padding: 1rem 1.1rem;
            border-radius: 16px;
            border: 1px solid #e2e8f0;
            background: #fff;
            width: 100%;
            text-align: left;
            font-weight: 700;
        }
        .infra-job-btn small {
            display: block;
            color: #64748b;
            font-weight: 500;
        }
        .infra-job-panel {
            border-radius: 18px;
            background: #0f172a;
            color: #e2e8f0;
            padding: 1.2rem;
        }
        .infra-job-progress {
            height: 10px;
            background: rgba(255,255,255,.12);
            border-radius: 999px;
            overflow: hidden;
            margin: .9rem 0 1rem;
        }
        .infra-job-progress > span {
            display: block;
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, #22c55e 0%, #38bdf8 100%);
        }
        .infra-job-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: .75rem;
            margin-bottom: 1rem;
        }
        .infra-job-stat {
            background: rgba(255,255,255,.05);
            border-radius: 14px;
            padding: .75rem;
        }
        .infra-job-log {
            max-height: 280px;
            overflow: auto;
            display: grid;
            gap: .45rem;
        }
        .infra-job-log-item {
            background: rgba(255,255,255,.05);
            border-radius: 12px;
            padding: .65rem .75rem;
            font-size: .88rem;
        }
        .infra-queue-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: .75rem;
        }
        .infra-queue-card {
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #fff;
            padding: .75rem .85rem;
        }
        .infra-queue-progress {
            height: 9px;
            border-radius: 999px;
            background: #e2e8f0;
            overflow: hidden;
        }
        .infra-queue-progress > span {
            display: block;
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, #22c55e, #3b82f6);
            transition: width .25s ease;
        }
        .b2-picker-list {
            z-index: 1060;
            max-height: 260px;
            overflow-y: auto;
        }
        .b2-preview-icon {
            width: 84px;
            height: 84px;
            border-radius: 14px;
            object-fit: cover;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
        }
        .b2-preview-list {
            max-height: 220px;
            overflow: auto;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: .55rem;
            background: #f8fafc;
        }
        .b2-preview-item {
            padding: .45rem .5rem;
            border-radius: 8px;
            background: #fff;
            border: 1px solid #edf2f7;
            font-size: .85rem;
        }
        @media (max-width: 991.98px) {
            .infra-job-grid {
                grid-template-columns: 1fr;
            }
            .infra-job-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .infra-queue-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
    </style>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="row g-4 mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                        <div>
                            <h4 class="fw-bold mb-1">{{ __('Storage & Imports') }}</h4>
                            <p class="text-muted mb-0">{{ __('Área técnica de infraestrutura para scans, importações e acompanhamento operacional sem misturar com financeiro.') }}</p>
                        </div>
                        <a href="{{ route('admin.maintenance.index') }}" class="btn btn-outline-secondary">{{ __('Manutenção governada') }}</a>
                    </div>

                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <div class="card border rounded-4 shadow-none h-100 mb-0">
                                <div class="card-body">
                                    <small class="text-muted text-uppercase">{{ __('Catálogo B2') }}</small>
                                    <div class="fw-bold fs-4">{{ __('Somente backend') }}</div>
                                    <div class="text-muted small">{{ __('Importações dependem do backend; não existe mais um usuário fixo de destino.') }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="card border rounded-4 shadow-none h-100 mb-0">
                                <div class="card-body">
                                    <small class="text-muted text-uppercase">Status B2 Auto-Switch</small>
                                    <div class="fw-bold fs-5 {{ !empty($b2Stats['force_cdn']) ? 'text-danger' : 'text-success' }}">
                                        {{ !empty($b2Stats['force_cdn']) ? __('CDN forçada') : __('B2 direto liberado') }}
                                    </div>
                                    <div class="text-muted small">{{ __('Regra mensal: egress >= storage × 1,5.') }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="card border rounded-4 shadow-none h-100 mb-0">
                                <div class="card-body">
                                    <small class="text-muted text-uppercase">{{ __('Última Coleta') }}</small>
                                    <div class="fw-bold fs-6">
                                        {{ !empty($b2Stats['generated_at'] ?? null) ? \Carbon\Carbon::parse($b2Stats['generated_at'])->format('d/m/Y H:i') : '-' }}
                                    </div>
                                    <div class="text-muted small">{{ __('Snapshot técnico consolidado a cada 3h.') }}</div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-lg-12">
                            <div class="card border rounded-4 shadow-none h-100 mb-0">
                                <div class="card-body">
                                    <h6 class="fw-bold mb-3">Backblaze B2 Monitor</h6>
                                    <div class="d-flex justify-content-between small mb-2"><span class="text-muted">Storage total</span><strong>{{ $fmtBytes((int) ($b2Stats['storage_bytes'] ?? 0)) }}</strong></div>
                                    <div class="d-flex justify-content-between small mb-2"><span class="text-muted">{{ __('Arquivos atuais') }}</span><strong>{{ number_format((int) ($b2Stats['current_files'] ?? 0), 0, ',', '.') }}</strong></div>
                                    <div class="d-flex justify-content-between small mb-2"><span class="text-muted">{{ __('Egress no mês') }}</span><strong>{{ $fmtBytes((int) ($b2Stats['egress_bytes_month'] ?? 0)) }}</strong></div>
                                    <div class="d-flex justify-content-between small mb-2"><span class="text-muted">{{ __('Limite auto-switch') }}</span><strong>{{ $fmtBytes((int) ($b2Stats['egress_threshold_bytes'] ?? 0)) }}</strong></div>
                                    <div class="text-muted small mt-2">Bucket: <code>{{ $b2Stats['bucket_name'] ?? '-' }}</code> · ID: <code>{{ $b2Stats['bucket_id'] ?? '-' }}</code></div>
                                    <div class="text-muted small">Tipo: <code>{{ $b2Stats['bucket_type'] ?? '-' }}</code> · Endpoint: <code>{{ $b2Stats['bucket_endpoint'] ?? '-' }}</code></div>
                                    <div class="text-muted small">Fonte: <code>{{ $b2Stats['source'] ?? 'snapshot' }}</code></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="infra-job-grid">
                <div class="infra-job-actions">
                    <button type="button" class="infra-job-btn" data-storage-job-trigger data-url="{{ route('admin.import-b2-only-new') }}" data-title="Importar B2 Apenas Novos">
                        <span>{{ __('Importar B2 Apenas Novos') }}<small>{{ __('Compara titleids do bucket npshop com o banco e importa apenas os inéditos') }}</small></span>
                        <i data-feather="plus-square"></i>
                    </button>
                    <button type="button" class="infra-job-btn" data-storage-job-trigger data-url="{{ route('admin.import-b2') }}" data-title="Importar B2 Completo">
                        <span>{{ __('Importar B2 Completo') }}<small>{{ __('Importação real do Backblaze (B2), varrendo todo o conteúdo') }}</small></span>
                        <i data-feather="database"></i>
                    </button>
                </div>

                <div class="infra-job-panel">
                    <div class="d-flex justify-content-between align-items-start gap-3">
                        <div>
                            <div class="small text-white-50" id="infraJobStatus">{{ __('Sem job ativo') }}</div>
                            <div class="fw-bold fs-5" id="infraJobTitle">{{ __('Painel pronto') }}</div>
                        </div>
                        <div class="fw-bold fs-4" id="infraJobPercent">0%</div>
                    </div>

                    <div class="infra-job-progress">
                        <span id="infraJobBar"></span>
                    </div>

                    <div class="infra-job-stats">
                        <div class="infra-job-stat"><div class="small text-white-50">{{ __('Processados') }}</div><div class="fw-bold"><span id="infraProcessed">0</span> / <span id="infraTotal">0</span></div></div>
                        <div class="infra-job-stat"><div class="small text-white-50">{{ __('Sucesso') }}</div><div class="fw-bold" id="infraOk">0</div></div>
                        <div class="infra-job-stat"><div class="small text-white-50">{{ __('Erros') }}</div><div class="fw-bold" id="infraErr">0</div></div>
                        <div class="infra-job-stat"><div class="small text-white-50">{{ __('Atual') }}</div><div class="fw-bold" id="infraCurrent">-</div></div>
                    </div>

                    <div class="small text-white-50 mb-2">{{ __('Eventos recentes') }}</div>
                    <div class="infra-job-log" id="infraJobLog">
                        <div class="infra-job-log-item">{{ __('Nenhum log disponível.') }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mt-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <h5 class="fw-bold mb-1">{{ __('Importar B2 por TitleID') }}</h5>
                    <p class="text-muted mb-0">{{ __('Pesquise pelo nome no gamedata, confirme o TitleID pelo título do jogo e faça uma checagem direta no B2 por TitleID.') }}</p>
                </div>
            </div>

            <div class="row g-3 align-items-end">
                <div class="col-12 col-lg-8 position-relative">
                    <label class="form-label mb-1">{{ __('TitleID / Nome') }}</label>
                    <input type="hidden" id="b2TitleIdHidden">
                    <input type="text" id="b2TitlePickerInput" class="form-control" placeholder="{{ __('Digite ao menos 2 caracteres para sugerir...') }}" autocomplete="off">
                    <div id="b2TitlePickerList" class="list-group position-absolute w-100 shadow-sm d-none b2-picker-list"></div>
                </div>
                <div class="col-12 col-lg-4 d-grid">
                    <button type="button" class="btn btn-primary" id="b2FetchTitleDetailBtn">{{ __('Verificar no B2') }}</button>
                </div>
            </div>

            <div class="alert alert-info mt-3 mb-0 d-none" id="b2TitleStatusBox"></div>

            <div class="card border rounded-4 shadow-none mt-3 d-none" id="b2TitlePreviewCard">
                <div class="card-body">
                    <div class="d-flex gap-3">
                        <img id="b2PreviewIcon" class="b2-preview-icon" src="" alt="{{ __('Ícone do jogo') }}">
                        <div class="flex-grow-1">
                            <div class="fw-bold fs-5" id="b2PreviewTitle">-</div>
                            <div class="text-muted small">TitleID: <code id="b2PreviewTitleId">-</code></div>
                            <div class="text-muted small mt-1">{{ __('Link assinado B2:') }}</div>
                            <a href="#" id="b2PreviewSignedUrl" class="small" target="_blank" rel="noopener">-</a>
                        </div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-12 col-lg-6">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <strong>Updates</strong>
                                <span class="badge bg-light text-dark border" id="b2PreviewUpdatesCount">0</span>
                            </div>
                            <div class="b2-preview-list d-grid gap-2" id="b2PreviewUpdatesList">
                                <div class="text-muted small">{{ __('Nenhum update.') }}</div>
                            </div>
                        </div>
                        <div class="col-12 col-lg-6">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <strong>DLCs</strong>
                                <span class="badge bg-light text-dark border" id="b2PreviewDlcsCount">0</span>
                            </div>
                            <div class="b2-preview-list d-grid gap-2" id="b2PreviewDlcsList">
                                <div class="text-muted small">{{ __('Nenhum DLC.') }}</div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-3">
                        <button type="button" class="btn btn-success" id="b2ImportSingleBtn" disabled>{{ __('Importar este jogo no banco') }}</button>
                        <div class="small text-muted align-self-center" id="b2ImportSingleMsg"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mt-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <h5 class="fw-bold mb-1">{{ __('Upload Seguro B2 (até 30GB)') }}</h5>
                    <p class="text-muted mb-0">{{ __('Upload multipart direto para o B2 (sem passar pelo PHP) com persistência automática em games, updates e DLCs.') }}</p>
                </div>
            </div>
            <div class="row g-3 align-items-end">
                <div class="col-12 col-lg-4">
                    <label class="form-label mb-1">{{ __('Arquivo') }}</label>
                    <input type="file" id="b2UploaderFile" class="form-control" accept=".nsp,.nsz,.xci,.xcz,.zip">
                </div>
                <div class="col-12 col-lg-3">
                    <label class="form-label mb-1">{{ __('TitleID (opcional)') }}</label>
                    <input type="text" id="b2UploaderTitleId" class="form-control" placeholder="0100ABCD1234EF00" maxlength="16" autocomplete="off">
                </div>
                <div class="col-12 col-lg-2">
                    <label class="form-label mb-1">{{ __('Tipo') }}</label>
                    <select id="b2UploaderKind" class="form-select">
                        <option value="auto">Auto</option>
                        <option value="base">Base</option>
                        <option value="update">Update</option>
                        <option value="dlc">DLC</option>
                    </select>
                </div>
                <div class="col-12 col-lg-3 d-grid">
                    <button type="button" class="btn btn-success" id="b2UploaderStartBtn">{{ __('Enviar para B2') }}</button>
                </div>
            </div>
            <div class="mt-3">
                <div class="progress" style="height: 14px;">
                    <div id="b2UploaderProgressBar" class="progress-bar bg-success" role="progressbar" style="width: 0%">0%</div>
                </div>
                <div class="small text-muted mt-2" id="b2UploaderStatus">{{ __('Aguardando upload.') }}</div>
            </div>
            <hr class="my-4">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-lg-9">
                    <label class="form-label mb-1">{{ __('Reprocessar chave B2 existente (sem reupload)') }}</label>
                    <input type="text" id="b2ReprocessKey" class="form-control" placeholder="games/0500.../base/arquivo.nsp" autocomplete="off">
                </div>
                <div class="col-12 col-lg-3 d-grid">
                    <button type="button" class="btn btn-outline-success" id="b2ReprocessBtn">{{ __('Reprocessar no catálogo') }}</button>
                </div>
            </div>
            <div class="small text-muted mt-2" id="b2ReprocessStatus">{{ __('Cole a key de um arquivo já enviado para refazer a persistência.') }}</div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mt-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <h5 class="fw-bold mb-1">{{ __('Monitor de Filas') }}</h5>
                    <p class="text-muted mb-0">{{ __('Acompanhamento em tempo real do backlog e ritmo de drenagem das filas Redis.') }}</p>
                </div>
                <div class="small text-muted">{{ __('Atualizado em:') }} <span id="infraQueueUpdatedAt">-</span></div>
            </div>

            <div class="infra-queue-grid mb-3">
                <div class="infra-queue-card">
                    <div class="small text-muted text-uppercase">{{ __('Pendentes (total)') }}</div>
                    <div class="fw-bold fs-4" id="infraQueueTotalPending">0</div>
                </div>
                <div class="infra-queue-card">
                    <div class="small text-muted text-uppercase">{{ __('Reservados') }}</div>
                    <div class="fw-bold fs-4" id="infraQueueTotalReserved">0</div>
                </div>
                <div class="infra-queue-card">
                    <div class="small text-muted text-uppercase">{{ __('Drenagem líquida/min') }}</div>
                    <div class="fw-bold fs-4" id="infraQueueDrainRate">0</div>
                </div>
                <div class="infra-queue-card">
                    <div class="small text-muted text-uppercase">{{ __('Falhas (1h / 24h)') }}</div>
                    <div class="fw-bold fs-4"><span id="infraQueueFailed1h">0</span> / <span id="infraQueueFailed24h">0</span></div>
                </div>
            </div>

            <div class="alert alert-secondary py-2 px-3 mb-3 small" id="infraQueueAlertBox" role="alert">
                {{ __('Estado operacional:') }} <strong id="infraQueueAlertText">{{ __('carregando…') }}</strong>
            </div>

            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>{{ __('Fila') }}</th>
                            <th class="text-end">{{ __('Pendentes') }}</th>
                            <th class="text-end">{{ __('Reservados') }}</th>
                            <th class="text-end">{{ __('Atrasados') }}</th>
                            <th class="text-end">{{ __('Concl. 15m') }}</th>
                            <th class="text-end">{{ __('Concl. 1h') }}</th>
                            <th class="text-end">{{ __('Drenagem/min') }}</th>
                            <th class="text-end">Throughput/min</th>
                            <th class="text-end">ETA</th>
                            <th class="text-end">{{ __('ETA op.') }}</th>
                        </tr>
                    </thead>
                    <tbody id="infraQueueRows">
                        <tr>
                            <td colspan="10" class="text-muted text-center py-3">{{ __('Carregando métricas...') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mt-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <h5 class="fw-bold mb-1">Storages de Mirror</h5>
                    <p class="text-muted mb-0">{{ __('Defina quais storages premium podem ser usados como mirror pela UI do sistema.') }}</p>
                </div>
            </div>

            @php
                $providerLabels = [
                    'b2' => 'Backblaze B2',
                ];
                $premiumProvidersEnabled = collect($premiumProvidersEnabled ?? [])
                    ->map(fn($provider) => strtolower(trim((string) $provider)))
                    ->filter()
                    ->values()
                    ->all();
                $premiumProvidersAvailable = collect($premiumProvidersAvailable ?? [])
                    ->map(fn($provider) => strtolower(trim((string) $provider)))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                $providerRenderOrder = collect($premiumProvidersEnabled)
                    ->concat($premiumProvidersAvailable)
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                $priorityByProvider = collect($premiumProvidersEnabled)
                    ->values()
                    ->mapWithKeys(fn($provider, $index) => [$provider => $index + 1])
                    ->all();
            @endphp

            <form method="POST" action="{{ route('admin.infra.storage.mirror-providers.update') }}">
                @csrf
                <div class="infra-inline-card mb-3">
                    <label class="form-label mb-1"><strong>{{ __('Origem dos links assinados (Premium)') }}</strong></label>
                    <input type="hidden" name="premium_signed_link_source" value="b2">
                    <div class="form-control form-control-sm bg-light">{{ __('B2 direto') }}</div>
                    <div class="text-muted small mt-1">{{ __('Downloads premium usam link assinado direto da Backblaze B2, sem CDN Bunny.') }}</div>
                </div>
                <p class="text-muted small mb-3">{{ __('Prioridade de mirror:') }} <strong>{{ __('1 = maior prioridade') }}</strong>.</p>
                <p class="text-muted small mb-3">{{ __('Você também pode arrastar os cards para reordenar a prioridade.') }}</p>
                <div class="row g-3" data-premium-priority-list>
                    @foreach($providerRenderOrder as $provider)
                        @php
                            $provider = strtolower(trim((string) $provider));
                            $isEnabled = in_array($provider, $premiumProvidersEnabled, true);
                            $priorityValue = (int) ($priorityByProvider[$provider] ?? ($loop->index + 1));
                        @endphp
                        <div class="col-12 col-md-4" data-premium-provider-item data-provider="{{ $provider }}" draggable="true">
                            <div class="infra-inline-card mb-0">
                                <div class="d-flex justify-content-between align-items-center gap-3">
                                    <span>
                                        <strong>{{ $providerLabels[$provider] ?? strtoupper($provider) }}</strong>
                                        <span class="d-block text-muted small">provider: <code>{{ $provider }}</code></span>
                                    </span>
                                    <div class="d-flex align-items-center gap-2">
                                        <i data-feather="move" class="text-muted" title="{{ __('Arraste para ordenar') }}"></i>
                                        <input
                                            class="form-check-input"
                                            type="checkbox"
                                            name="premium_enabled_providers[]"
                                            value="{{ $provider }}"
                                            data-premium-provider-toggle="{{ $provider }}"
                                            @checked($isEnabled)
                                        >
                                    </div>
                                </div>

                                <div class="mt-2">
                                    <label class="form-label small text-muted mb-1">{{ __('Prioridade') }}</label>
                                    <input
                                        class="form-control form-control-sm"
                                        type="number"
                                        min="1"
                                        max="99"
                                        step="1"
                                        name="premium_provider_priority[{{ $provider }}]"
                                        data-premium-priority-for="{{ $provider }}"
                                        value="{{ $priorityValue }}"
                                        @disabled(!$isEnabled)
                                    >
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="d-flex justify-content-end mt-3">
                    <button type="submit" class="btn btn-primary">{{ __('Salvar storages de mirror') }}</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm mt-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <h5 class="fw-bold mb-1">{{ __('Reconciliador B2 (Bucket x Catálogo)') }}</h5>
                    <p class="text-muted mb-0">{{ __('Diagnóstico diário da diferença entre o que está no bucket e o que está persistido no catálogo local.') }}</p>
                </div>
            </div>

            @if($b2Reconciliation)
                @php
                    $deltaBytes = (int) ($b2Reconciliation['delta_bytes'] ?? 0);
                    $deltaAbsBytes = (int) ($b2Reconciliation['delta_abs_bytes'] ?? abs($deltaBytes));
                    $isPositiveDelta = $deltaBytes >= 0;
                    $scanOk = (($b2Reconciliation['scan_status'] ?? '') === 'ok');
                    $topPrefixes = is_array($b2Reconciliation['top_prefixes'] ?? null) ? $b2Reconciliation['top_prefixes'] : [];
                @endphp
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-3">
                        <div class="card border rounded-4 shadow-none h-100 mb-0">
                            <div class="card-body">
                                <small class="text-muted text-uppercase">Bucket total</small>
                                <div class="fw-bold fs-5">{{ $fmtBytes((int) ($b2Reconciliation['bucket_total_bytes'] ?? 0)) }}</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-3">
                        <div class="card border rounded-4 shadow-none h-100 mb-0">
                            <div class="card-body">
                                <small class="text-muted text-uppercase">{{ __('Catálogo local') }}</small>
                                <div class="fw-bold fs-5">{{ $fmtBytes((int) ($b2Reconciliation['catalog_bytes'] ?? 0)) }}</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-3">
                        <div class="card border rounded-4 shadow-none h-100 mb-0">
                            <div class="card-body">
                                <small class="text-muted text-uppercase">Delta</small>
                                <div class="fw-bold fs-5 {{ $deltaAbsBytes > 0 ? 'text-warning' : 'text-success' }}">
                                    {{ $isPositiveDelta ? '+' : '-' }}{{ $fmtBytes($deltaAbsBytes) }}
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-3">
                        <div class="card border rounded-4 shadow-none h-100 mb-0">
                            <div class="card-body">
                                <small class="text-muted text-uppercase">Scan</small>
                                <div class="fw-bold fs-6 {{ $scanOk ? 'text-success' : 'text-danger' }}">{{ $scanOk ? 'OK' : __('Falhou') }}</div>
                                <div class="text-muted small">{{ !empty($b2Reconciliation['generated_at'] ?? null) ? \Carbon\Carbon::parse($b2Reconciliation['generated_at'])->format('d/m/Y H:i') : '-' }}</div>
                                <div class="text-muted small">{{ __('Modo:') }} <strong>{{ strtoupper((string) ($b2Reconciliation['mode'] ?? 'full')) }}</strong>{{ !empty($b2Reconciliation['scan_partial']) ? ' (parcial)' : '' }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="text-muted small mb-2">
                    Bucket: <code>{{ $b2Reconciliation['bucket_name'] ?? '-' }}</code> · ID: <code>{{ $b2Reconciliation['bucket_id'] ?? '-' }}</code> · Endpoint: <code>{{ $b2Reconciliation['bucket_endpoint'] ?? '-' }}</code>
                </div>
                <div class="text-muted small mb-3">
                    {{ __('Bytes fora dos prefixes de catálogo (games/updates/dlcs):') }} <strong>{{ $fmtBytes((int) ($b2Reconciliation['bucket_non_catalog_bytes'] ?? 0)) }}</strong>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                        <tr>
                            <th>{{ __('Prefixo') }}</th>
                            <th class="text-end">{{ __('Volume') }}</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($topPrefixes as $row)
                            <tr>
                                <td><code>{{ $row['prefix'] ?? '-' }}</code></td>
                                <td class="text-end">{{ $fmtBytes((int) ($row['bytes'] ?? 0)) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="2" class="text-muted">{{ __('Sem dados de prefixos ainda.') }}</td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            @else
                <div class="alert alert-secondary mb-0">{{ __('Snapshot de reconciliação ainda não foi gerado.') }}</div>
            @endif
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const triggers = document.querySelectorAll('[data-storage-job-trigger]');
            let activeJobId = null;
            let pollTimer = null;
            const ACTIVE_JOB_KEY = 'infraStorageActiveJob';
            const b2SuggestUrl = @json(route('admin.infra.storage.b2.suggest'));
            const b2DetailUrlTpl = @json(route('admin.infra.storage.b2.detail', ['titleId' => '__TITLEID__']));
            const b2ImportSingleUrl = @json(route('admin.infra.storage.b2.import-single'));
            const b2UploaderStartUrl = @json(route('admin.infra.storage.b2.uploader.start'));
            const b2UploaderSignPartUrl = @json(route('admin.infra.storage.b2.uploader.sign-part'));
            const b2UploaderCompleteUrl = @json(route('admin.infra.storage.b2.uploader.complete'));
            const b2UploaderAbortUrl = @json(route('admin.infra.storage.b2.uploader.abort'));
            const b2UploaderReprocessUrl = @json(route('admin.infra.storage.b2.uploader.reprocess'));
            const queueMetricsUrl = @json(route('admin.infra.storage.queues.metrics'));
            const initialQueueStats = @json($queueStats ?? null);

            const els = {
                status: document.getElementById('infraJobStatus'),
                title: document.getElementById('infraJobTitle'),
                percent: document.getElementById('infraJobPercent'),
                bar: document.getElementById('infraJobBar'),
                processed: document.getElementById('infraProcessed'),
                total: document.getElementById('infraTotal'),
                ok: document.getElementById('infraOk'),
                err: document.getElementById('infraErr'),
                current: document.getElementById('infraCurrent'),
                log: document.getElementById('infraJobLog'),
            };
            const queueEls = {
                updatedAt: document.getElementById('infraQueueUpdatedAt'),
                totalPending: document.getElementById('infraQueueTotalPending'),
                totalReserved: document.getElementById('infraQueueTotalReserved'),
                drainRate: document.getElementById('infraQueueDrainRate'),
                failed1h: document.getElementById('infraQueueFailed1h'),
                failed24h: document.getElementById('infraQueueFailed24h'),
                alertBox: document.getElementById('infraQueueAlertBox'),
                alertText: document.getElementById('infraQueueAlertText'),
                rows: document.getElementById('infraQueueRows'),
            };
            const b2 = {
                input: document.getElementById('b2TitlePickerInput'),
                hidden: document.getElementById('b2TitleIdHidden'),
                list: document.getElementById('b2TitlePickerList'),
                fetchBtn: document.getElementById('b2FetchTitleDetailBtn'),
                status: document.getElementById('b2TitleStatusBox'),
                previewCard: document.getElementById('b2TitlePreviewCard'),
                icon: document.getElementById('b2PreviewIcon'),
                title: document.getElementById('b2PreviewTitle'),
                titleId: document.getElementById('b2PreviewTitleId'),
                signedUrl: document.getElementById('b2PreviewSignedUrl'),
                updatesCount: document.getElementById('b2PreviewUpdatesCount'),
                dlcsCount: document.getElementById('b2PreviewDlcsCount'),
                updatesList: document.getElementById('b2PreviewUpdatesList'),
                dlcsList: document.getElementById('b2PreviewDlcsList'),
                importBtn: document.getElementById('b2ImportSingleBtn'),
                importMsg: document.getElementById('b2ImportSingleMsg'),
            };
            const b2Uploader = {
                file: document.getElementById('b2UploaderFile'),
                titleId: document.getElementById('b2UploaderTitleId'),
                kind: document.getElementById('b2UploaderKind'),
                startBtn: document.getElementById('b2UploaderStartBtn'),
                status: document.getElementById('b2UploaderStatus'),
                progressBar: document.getElementById('b2UploaderProgressBar'),
                reprocessKey: document.getElementById('b2ReprocessKey'),
                reprocessBtn: document.getElementById('b2ReprocessBtn'),
                reprocessStatus: document.getElementById('b2ReprocessStatus'),
            };
            let b2SuggestTimer = null;
            let b2LoadedTitleId = '';
            let queuePollTimer = null;
            let b2PickerIndex = -1;

            const mirrorProviderList = document.querySelector('[data-premium-priority-list]');
            const mirrorProviderItems = function () {
                if (!mirrorProviderList) return [];
                return Array.from(mirrorProviderList.querySelectorAll('[data-premium-provider-item]'));
            };
            const mirrorProviderToggles = document.querySelectorAll('[data-premium-provider-toggle]');
            const recomputeMirrorProviderPriorities = function () {
                mirrorProviderItems().forEach(function (item, index) {
                    const provider = item.getAttribute('data-provider');
                    if (!provider) return;
                    const input = item.querySelector('[data-premium-priority-for="' + provider + '"]');
                    if (!input) return;
                    input.value = String(index + 1);
                });
            };
            const syncMirrorProviderPriorityInputs = function () {
                mirrorProviderToggles.forEach(function (checkbox) {
                    const provider = checkbox.getAttribute('data-premium-provider-toggle');
                    if (!provider) return;
                    const input = document.querySelector('[data-premium-priority-for="' + provider + '"]');
                    if (!input) return;
                    input.disabled = !checkbox.checked;
                });
            };
            mirrorProviderToggles.forEach(function (checkbox) {
                checkbox.addEventListener('change', function () {
                    syncMirrorProviderPriorityInputs();
                    recomputeMirrorProviderPriorities();
                });
            });
            let draggedProviderItem = null;
            mirrorProviderItems().forEach(function (item) {
                item.addEventListener('dragstart', function () {
                    draggedProviderItem = item;
                    item.classList.add('opacity-50');
                });
                item.addEventListener('dragend', function () {
                    item.classList.remove('opacity-50');
                    draggedProviderItem = null;
                    recomputeMirrorProviderPriorities();
                });
                item.addEventListener('dragover', function (event) {
                    if (!draggedProviderItem || draggedProviderItem === item) {
                        return;
                    }
                    event.preventDefault();
                    const rect = item.getBoundingClientRect();
                    const insertBefore = event.clientY < (rect.top + rect.height / 2);
                    if (insertBefore) {
                        mirrorProviderList.insertBefore(draggedProviderItem, item);
                    } else {
                        mirrorProviderList.insertBefore(draggedProviderItem, item.nextSibling);
                    }
                });
            });
            if (mirrorProviderList) {
                mirrorProviderList.addEventListener('drop', function (event) {
                    event.preventDefault();
                    recomputeMirrorProviderPriorities();
                });
            }
            syncMirrorProviderPriorityInputs();
            recomputeMirrorProviderPriorities();

            const render = function (payload, fallbackTitle) {
                const total = Number(payload.total || 0);
                const processed = Number(payload.processed || 0);
                const percent = total > 0 ? Math.min(100, Math.round((processed / total) * 100)) : Number(payload.percent || 0);
                els.status.textContent = payload.status || 'queued';
                els.title.textContent = payload.title || fallbackTitle || 'Job em andamento';
                els.percent.textContent = percent + '%';
                els.bar.style.width = percent + '%';
                els.processed.textContent = processed;
                els.total.textContent = total;
                els.ok.textContent = Number(payload.ok || 0);
                els.err.textContent = Number(payload.err || 0);
                els.current.textContent = payload.current || '-';

                const logs = Array.isArray(payload.logs) ? payload.logs : [];
                els.log.innerHTML = '';
                if (!logs.length) {
                    els.log.innerHTML = '<div class="infra-job-log-item">Nenhum log disponível.</div>';
                } else {
                    logs.slice().reverse().forEach(function (line) {
                        const item = document.createElement('div');
                        item.className = 'infra-job-log-item';
                        item.textContent = String(line);
                        els.log.appendChild(item);
                    });
                }
            };

            const stopPoll = function () {
                if (pollTimer) {
                    clearTimeout(pollTimer);
                    pollTimer = null;
                }
            };

            const saveActiveJob = function (jobId, title) {
                if (!jobId) return;
                localStorage.setItem(ACTIVE_JOB_KEY, JSON.stringify({
                    job_id: jobId,
                    title: title || 'Job em andamento',
                    ts: Date.now(),
                }));
            };

            const clearActiveJob = function () {
                localStorage.removeItem(ACTIVE_JOB_KEY);
            };

            const formatNumber = function (value) {
                const n = Number(value || 0);
                if (!Number.isFinite(n)) return '0';
                return n.toLocaleString('pt-BR');
            };

            const formatSignedRate = function (value) {
                const n = Number(value || 0);
                if (!Number.isFinite(n)) return '0,00';
                const sign = n > 0 ? '+' : '';
                return sign + n.toLocaleString('pt-BR', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2,
                });
            };

            const formatEtaMinutes = function (minutesRaw) {
                const minutes = Number(minutesRaw);
                if (!Number.isFinite(minutes) || minutes <= 0) {
                    return '-';
                }
                const totalSeconds = Math.round(minutes * 60);
                const days = Math.floor(totalSeconds / 86400);
                const hours = Math.floor(totalSeconds / 3600);
                const mins = Math.floor((totalSeconds % 3600) / 60);
                const secs = totalSeconds % 60;
                if (days > 0) {
                    const hoursRemainder = Math.floor((totalSeconds % 86400) / 3600);
                    return String(days) + 'd ' + String(hoursRemainder).padStart(2, '0') + 'h';
                }
                if (hours > 0) {
                    return String(hours) + 'h ' + String(mins).padStart(2, '0') + 'm';
                }
                return String(mins).padStart(2, '0') + 'm ' + String(secs).padStart(2, '0') + 's';
            };

            const setUploaderStatus = function (message) {
                if (b2Uploader.status) {
                    b2Uploader.status.textContent = String(message || '');
                }
            };

            const setUploaderProgress = function (percent) {
                const value = Math.max(0, Math.min(100, Number(percent || 0)));
                if (b2Uploader.progressBar) {
                    b2Uploader.progressBar.style.width = value.toFixed(1) + '%';
                    b2Uploader.progressBar.textContent = value.toFixed(1) + '%';
                }
            };

            const setReprocessStatus = function (message) {
                if (b2Uploader.reprocessStatus) {
                    b2Uploader.reprocessStatus.textContent = String(message || '');
                }
            };

            const inferTitleIdFromFilename = function (filename) {
                const raw = String(filename || '').toUpperCase();
                const match = raw.match(/(?:^|[^A-F0-9])([A-F0-9]{16})(?:[^A-F0-9]|$)/);
                return match && match[1] ? match[1] : '';
            };

            const uploadPartWithRetry = async function (signedUrl, blob, maxRetries) {
                let attempt = 0;
                while (attempt <= maxRetries) {
                    try {
                        await new Promise(function (resolve, reject) {
                            const xhr = new XMLHttpRequest();
                            xhr.open('PUT', signedUrl, true);
                            xhr.timeout = 10 * 60 * 1000;
                            xhr.onload = function () {
                                if (xhr.status >= 200 && xhr.status < 300) {
                                    resolve();
                                } else {
                                    reject(new Error('HTTP ' + xhr.status));
                                }
                            };
                            xhr.onerror = function () {
                                reject(new Error('Falha de rede/CORS no upload da parte. Verifique CORS do bucket B2 para a origem deste painel.'));
                            };
                            xhr.ontimeout = function () {
                                reject(new Error('Timeout no upload da parte.'));
                            };
                            xhr.onabort = function () {
                                reject(new Error('Upload da parte abortado.'));
                            };
                            xhr.send(blob);
                        });
                        return;
                    } catch (error) {
                        attempt++;
                        if (attempt > maxRetries) {
                            throw error;
                        }
                        await new Promise(function (resolve) { setTimeout(resolve, 800 * attempt); });
                    }
                }
            };

            const renderQueueRows = function (queues) {
                if (!queueEls.rows) return;
                const list = Array.isArray(queues) ? queues : [];
                if (!list.length) {
                    queueEls.rows.innerHTML = '<tr><td colspan="10" class="text-muted text-center py-3">Sem dados de fila.</td></tr>';
                    return;
                }

                queueEls.rows.innerHTML = list.map(function (item) {
                    const name = escapeHtml(item && item.name ? item.name : '-');
                    const pending = formatNumber(item && item.pending ? item.pending : 0);
                    const reserved = formatNumber(item && item.reserved ? item.reserved : 0);
                    const delayed = formatNumber(item && item.delayed ? item.delayed : 0);
                    const completed15m = formatNumber(item && item.completed_15m ? item.completed_15m : 0);
                    const completed1h = formatNumber(item && item.completed_1h ? item.completed_1h : 0);
                    const drainPerMin = formatSignedRate(item && item.drain_per_min ? item.drain_per_min : 0);
                    const throughputPerMin = formatSignedRate(item && item.throughput_per_min ? item.throughput_per_min : 0);
                    const eta = formatEtaMinutes(item ? item.eta_min : null);
                    const etaOperational = formatEtaMinutes(item ? item.operational_eta_min : null);
                    return '<tr>'
                        + '<td><code>' + name + '</code></td>'
                        + '<td class="text-end fw-semibold">' + pending + '</td>'
                        + '<td class="text-end">' + reserved + '</td>'
                        + '<td class="text-end">' + delayed + '</td>'
                        + '<td class="text-end">' + completed15m + '</td>'
                        + '<td class="text-end">' + completed1h + '</td>'
                        + '<td class="text-end">' + drainPerMin + '</td>'
                        + '<td class="text-end">' + throughputPerMin + '</td>'
                        + '<td class="text-end">' + eta + '</td>'
                        + '<td class="text-end">' + etaOperational + '</td>'
                        + '</tr>';
                }).join('');
            };

            const formatDurationSeconds = function (valueRaw) {
                const value = Number(valueRaw);
                if (!Number.isFinite(value) || value <= 0) {
                    return '-';
                }
                return value.toLocaleString('pt-BR', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2,
                }) + 's';
            };

            const renderQueueStats = function (payload) {
                if (!payload || typeof payload !== 'object') return;

                const totals = payload.totals || {};
                const failed = payload.failed || {};
                const queues = Array.isArray(payload.queues) ? payload.queues : [];
                const serverTime = payload.server_time ? new Date(payload.server_time) : null;

                if (queueEls.updatedAt) {
                    queueEls.updatedAt.textContent = serverTime && !Number.isNaN(serverTime.getTime())
                        ? serverTime.toLocaleTimeString('pt-BR')
                        : '-';
                }
                if (queueEls.totalPending) queueEls.totalPending.textContent = formatNumber(totals.pending || 0);
                if (queueEls.totalReserved) queueEls.totalReserved.textContent = formatNumber(totals.reserved || 0);
                if (queueEls.drainRate) queueEls.drainRate.textContent = formatSignedRate(payload.net_drain_per_min || 0);
                if (queueEls.failed1h) queueEls.failed1h.textContent = formatNumber(failed.last_1h || 0);
                if (queueEls.failed24h) queueEls.failed24h.textContent = formatNumber(failed.last_24h || 0);

                const alertLevel = payload && payload.alerts ? String(payload.alerts.level || 'ok') : 'ok';
                if (queueEls.alertBox && queueEls.alertText) {
                    queueEls.alertBox.classList.remove('alert-secondary', 'alert-warning', 'alert-danger');
                    if (alertLevel === 'critical') {
                        queueEls.alertBox.classList.add('alert-danger');
                        queueEls.alertText.textContent = 'Risco crítico: uma ou mais filas estão com ETA operacional acima de 72h.';
                    } else if (alertLevel === 'warning') {
                        queueEls.alertBox.classList.add('alert-warning');
                        queueEls.alertText.textContent = 'Atenção: uma ou mais filas estão com ETA operacional acima de 24h.';
                    } else if (alertLevel === 'stalled') {
                        queueEls.alertBox.classList.add('alert-warning');
                        queueEls.alertText.textContent = 'Fila sem conclusão recente e sem workers reservando.';
                    } else {
                        queueEls.alertBox.classList.add('alert-secondary');
                        queueEls.alertText.textContent = 'Operação estável.';
                    }
                }

                renderQueueRows(queues);
            };

            const stopQueuePolling = function () {
                if (queuePollTimer) {
                    clearTimeout(queuePollTimer);
                    queuePollTimer = null;
                }
            };

            const pollQueueStats = async function () {
                try {
                    const response = await fetch(queueMetricsUrl, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        cache: 'no-store',
                    });
                    if (!response.ok) {
                        throw new Error('Falha ao atualizar métricas de fila.');
                    }
                    const payload = await response.json();
                    renderQueueStats(payload);
                } catch (_) {
                    // Mantém última renderização em caso de erro transitório.
                }
                queuePollTimer = setTimeout(pollQueueStats, 5000);
            };

            const renderIdle = function () {
                render({
                    status: 'idle',
                    title: 'Painel pronto',
                    total: 0,
                    processed: 0,
                    ok: 0,
                    err: 0,
                    current: '-',
                    logs: ['Nenhum job ativo.'],
                }, 'Painel pronto');
            };

            const poll = async function (title) {
                if (!activeJobId) return;
                try {
                    const response = await fetch('{{ url('/jobs') }}/' + activeJobId, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!response.ok) {
                        if (response.status === 404 || response.status === 403) {
                            clearActiveJob();
                            activeJobId = null;
                            stopPoll();
                            renderIdle();
                            return;
                        }
                        throw new Error('Falha ao consultar status');
                    }
                    const payload = await response.json();
                    render(payload, title);

                    if (['done', 'failed', 'cancelled', 'canceled', 'completed'].includes(String(payload.status || '').toLowerCase())) {
                        clearActiveJob();
                        stopPoll();
                        return;
                    }
                } catch (error) {
                    els.status.textContent = 'erro';
                    els.current.textContent = error.message;
                    if (String(error.message || '').toLowerCase().includes('404')) {
                        clearActiveJob();
                    }
                }

                pollTimer = setTimeout(function () { poll(title); }, 1500);
            };

            triggers.forEach(function (button) {
                button.addEventListener('click', async function () {
                    stopPoll();
                    activeJobId = null;
                    render({ status: 'starting', title: button.dataset.title || 'Iniciando...', logs: ['Disparando job...'] }, button.dataset.title || '');

                    try {
                        const response = await fetch(button.dataset.url, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': document.querySelector('meta[name=\"csrf-token\"]').getAttribute('content'),
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json',
                            },
                        });

                        const payload = await response.json();
                        if (!response.ok) {
                            throw new Error(payload.message || 'Falha ao iniciar job');
                        }

                        activeJobId = payload.job_id || null;
                        saveActiveJob(activeJobId, button.dataset.title || '');
                        render({
                            status: 'queued',
                            title: button.dataset.title || 'Job iniciado',
                            logs: [payload.message || 'Job iniciado com sucesso.'],
                        }, button.dataset.title || '');
                        poll(button.dataset.title || '');
                    } catch (error) {
                        clearActiveJob();
                        render({
                            status: 'error',
                            title: button.dataset.title || 'Falha',
                            err: 1,
                            logs: [error.message],
                        }, button.dataset.title || '');
                    }
                });
            });

            const restore = function () {
                let cached = null;
                try {
                    cached = JSON.parse(localStorage.getItem(ACTIVE_JOB_KEY) || 'null');
                } catch (_) {
                    cached = null;
                }
                if (!cached || !cached.job_id) return;
                const ageMs = Date.now() - Number(cached.ts || 0);
                if (!Number.isFinite(ageMs) || ageMs > (30 * 60 * 1000)) {
                    clearActiveJob();
                    renderIdle();
                    return;
                }

                activeJobId = String(cached.job_id);
                render({
                    status: 'restoring',
                    title: cached.title || 'Restaurando job...',
                    logs: ['Restaurando monitoramento após refresh...'],
                }, cached.title || '');
                poll(cached.title || '');
            };

            const bootstrapFromServer = async function () {
                try {
                    const response = await fetch('{{ route('jobs.active') }}', {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!response.ok) return false;
                    const payload = await response.json();
                    if (!payload || !payload.job_id) return false;

                    activeJobId = String(payload.job_id);
                    const title = payload.title || payload.operation_label || 'Job em andamento';
                    saveActiveJob(activeJobId, title);
                    render(payload, title);
                    poll(title);
                    return true;
                } catch (_) {
                    return false;
                }
            };

            bootstrapFromServer().then(function (restored) {
                if (!restored) {
                    restore();
                    if (!activeJobId) {
                        renderIdle();
                    }
                }
            });

            const escapeHtml = function (value) {
                return String(value || '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            };

            const normalizeTitleId = function (raw) {
                const match = String(raw || '').toUpperCase().match(/[A-F0-9]{16}/);
                return match ? match[0] : '';
            };
            const setB2Status = function (message, tone) {
                if (!b2.status) return;
                b2.status.classList.remove('d-none', 'alert-info', 'alert-danger', 'alert-success', 'alert-warning');
                b2.status.classList.add(tone || 'alert-info');
                b2.status.textContent = message || '';
            };

            const closeB2Picker = function () {
                if (b2.list) {
                    b2.list.classList.add('d-none');
                }
                b2PickerIndex = -1;
            };

            const renderB2Picker = function (items) {
                if (!b2.list) return;
                b2.list.innerHTML = '';
                b2PickerIndex = -1;

                if (!items.length) {
                    const empty = document.createElement('div');
                    empty.className = 'list-group-item text-muted small';
                    empty.textContent = 'Nenhum resultado';
                    b2.list.appendChild(empty);
                    b2.list.classList.remove('d-none');
                    return;
                }

                items.forEach(function (item) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'list-group-item list-group-item-action';
                    const source = String(item.source || '').trim();
                    const sourceLabel = source ? ' · ' + source.toUpperCase() : '';
                    button.textContent = (item.name || 'Title') + ' (' + (item.game_id || '') + ')' + sourceLabel;
                    button.addEventListener('click', function () {
                        b2.hidden.value = String(item.game_id || '').toUpperCase();
                        b2.input.value = (item.name || 'Title') + ' (' + (item.game_id || '') + ')';
                        closeB2Picker();
                        fetchB2TitleDetail(b2.hidden.value);
                    });
                    b2.list.appendChild(button);
                });

                b2.list.classList.remove('d-none');
            };

            const getB2PickerButtons = function () {
                if (!b2.list) return [];
                return Array.from(b2.list.querySelectorAll('button.list-group-item-action'));
            };

            const highlightB2PickerIndex = function () {
                const buttons = getB2PickerButtons();
                buttons.forEach(function (button, idx) {
                    if (idx === b2PickerIndex) {
                        button.classList.add('active');
                        button.scrollIntoView({ block: 'nearest' });
                    } else {
                        button.classList.remove('active');
                    }
                });
            };

            const renderB2ContentList = function (target, items, emptyText, formatter) {
                if (!target) return;
                target.innerHTML = '';
                if (!items.length) {
                    target.innerHTML = '<div class="text-muted small">' + escapeHtml(emptyText) + '</div>';
                    return;
                }

                items.slice(0, 80).forEach(function (item) {
                    const div = document.createElement('div');
                    div.className = 'b2-preview-item';
                    div.innerHTML = formatter(item);
                    target.appendChild(div);
                });
            };

            const renderB2Preview = function (payload) {
                if (!b2.previewCard) return;
                const game = payload && payload.game ? payload.game : {};
                const updates = Array.isArray(payload && payload.updates ? payload.updates : []) ? payload.updates : [];
                const dlcs = Array.isArray(payload && payload.dlcs ? payload.dlcs : []) ? payload.dlcs : [];

                b2LoadedTitleId = String(game.titleid || '').toUpperCase();
                b2.importBtn.disabled = b2LoadedTitleId === '';
                b2.importBtn.dataset.titleid = b2LoadedTitleId;
                b2.importMsg.textContent = '';

                b2.icon.src = String(game.icon || '');
                b2.title.textContent = String(game.title || '-');
                b2.titleId.textContent = b2LoadedTitleId || '-';

                const signedUrl = String(game.signed_url || '');
                if (signedUrl) {
                    b2.signedUrl.href = signedUrl;
                    b2.signedUrl.textContent = signedUrl;
                } else {
                    b2.signedUrl.href = '#';
                    b2.signedUrl.textContent = '-';
                }

                b2.updatesCount.textContent = String(updates.length || 0);
                b2.dlcsCount.textContent = String(dlcs.length || 0);

                renderB2ContentList(b2.updatesList, updates, 'Nenhum update.', function (item) {
                    const pid = escapeHtml(item.program_id || '-');
                    const version = Number(item.version_int || 0);
                    const vLabel = version > 0 ? '[v' + version + ']' : '[v0]';
                    const name = escapeHtml(item.name || '');
                    return '<div class="fw-semibold">' + pid + ' <span class="text-muted">' + vLabel + '</span></div>'
                        + (name ? '<div class="text-muted">' + name + '</div>' : '');
                });
                renderB2ContentList(b2.dlcsList, dlcs, 'Nenhum DLC.', function (item) {
                    const pid = escapeHtml(item.program_id || '-');
                    const name = escapeHtml(item.name || '');
                    return '<div class="fw-semibold">' + pid + '</div>'
                        + (name ? '<div class="text-muted">' + name + '</div>' : '');
                });

                b2.previewCard.classList.remove('d-none');
            };

            const fetchB2Suggestions = async function (query) {
                try {
                    const response = await fetch(b2SuggestUrl + '?q=' + encodeURIComponent(query), {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        cache: 'no-store',
                    });

                    if (!response.ok) {
                        closeB2Picker();
                        return;
                    }

                    const payload = await response.json();
                    const items = Array.isArray(payload && payload.items ? payload.items : []) ? payload.items : [];
                    renderB2Picker(items);
                } catch (_) {
                    closeB2Picker();
                }
            };

            const resolveB2TitleIdFromQuery = async function (rawInput) {
                const normalized = normalizeTitleId(rawInput);
                if (normalized) {
                    return normalized;
                }

                const query = String(rawInput || '').trim();
                if (query.length < 2) {
                    return '';
                }

                try {
                    const response = await fetch(b2SuggestUrl + '?q=' + encodeURIComponent(query), {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        cache: 'no-store',
                    });

                    if (!response.ok) {
                        return '';
                    }

                    const payload = await response.json();
                    const items = Array.isArray(payload && payload.items ? payload.items : []) ? payload.items : [];
                    const first = items.length ? items[0] : null;
                    const firstId = first && first.game_id ? normalizeTitleId(first.game_id) : '';
                    return firstId || '';
                } catch (_) {
                    return '';
                }
            };

            const fetchB2TitleDetail = async function (titleId) {
                const normalized = normalizeTitleId(titleId);
                if (!normalized) {
                    setB2Status('Informe um TitleID válido.', 'alert-warning');
                    return;
                }

                setB2Status('Consultando B2...', 'alert-info');
                b2.fetchBtn.disabled = true;
                b2.importBtn.disabled = true;
                b2.importMsg.textContent = '';

                try {
                    const detailUrl = b2DetailUrlTpl.replace('__TITLEID__', encodeURIComponent(normalized));
                    const response = await fetch(detailUrl, {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        cache: 'no-store',
                    });

                    const payload = await response.json();
                    if (!response.ok) {
                        throw new Error(payload && payload.message ? payload.message : ('Falha HTTP ' + response.status));
                    }

                    b2.hidden.value = normalized;
                    renderB2Preview(payload);
                    setB2Status('Detalhes carregados. Você pode importar esse jogo.', 'alert-success');
                } catch (error) {
                    setB2Status(error && error.message ? error.message : 'Falha ao consultar detalhe.', 'alert-danger');
                } finally {
                    b2.fetchBtn.disabled = false;
                }
            };

            const importB2Single = async function (explicitTitleId) {
                const rawInput = explicitTitleId
                    || (b2.importBtn ? b2.importBtn.dataset.titleid : '')
                    || b2LoadedTitleId
                    || (b2.hidden ? b2.hidden.value : '')
                    || (b2.input ? b2.input.value : '');
                const titleId = await resolveB2TitleIdFromQuery(rawInput);
                if (!titleId) {
                    b2.importMsg.textContent = 'Informe um TitleID válido ou um nome de jogo para busca.';
                    return;
                }

                b2.importBtn.disabled = true;
                b2.importMsg.textContent = 'Importando...';

                try {
                    const response = await fetch(b2ImportSingleUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=\"csrf-token\"]').getAttribute('content'),
                        },
                        body: JSON.stringify({ titleid: titleId }),
                    });

                    const payload = await response.json();
                    if (!response.ok) {
                        throw new Error(payload && payload.message ? payload.message : ('Falha HTTP ' + response.status));
                    }

                    const stats = payload && payload.stats ? payload.stats : {};
                    b2.importMsg.textContent = 'OK - Base(c:' + Number(stats.base_created || 0)
                        + ' u:' + Number(stats.base_updated || 0)
                        + '), Updates(c:' + Number(stats.updates_created || 0)
                        + ' u:' + Number(stats.updates_updated || 0)
                        + '), DLCs(c:' + Number(stats.dlcs_created || 0)
                        + ' u:' + Number(stats.dlcs_updated || 0)
                        + '), Children(total:' + Number(stats.children_imported_total || 0) + ')';
                    setB2Status(payload.message || 'Importação concluída.', 'alert-success');
                } catch (error) {
                    const message = error && error.message ? error.message : 'Falha ao importar.';
                    b2.importMsg.textContent = message;
                    setB2Status(message, 'alert-danger');
                } finally {
                    b2.importBtn.disabled = false;
                }
            };

            if (b2.input && b2.fetchBtn && b2.importBtn) {
                b2.input.addEventListener('input', function () {
                    b2.hidden.value = '';
                    const query = String(b2.input.value || '').trim();
                    if (b2SuggestTimer) {
                        clearTimeout(b2SuggestTimer);
                    }

                    if (query.length < 2) {
                        closeB2Picker();
                        return;
                    }

                    b2SuggestTimer = setTimeout(function () {
                        fetchB2Suggestions(query);
                    }, 220);
                });

                b2.input.addEventListener('focus', function () {
                    const query = String(b2.input.value || '').trim();
                    if (query.length >= 2) {
                        fetchB2Suggestions(query);
                    }
                });

                b2.fetchBtn.addEventListener('click', function () {
                    const titleId = normalizeTitleId(b2.hidden.value || b2.input.value);
                    fetchB2TitleDetail(titleId);
                });

                b2.input.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') {
                        closeB2Picker();
                        return;
                    }

                    const isOpen = b2.list && !b2.list.classList.contains('d-none');
                    const buttons = getB2PickerButtons();

                    if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && isOpen && buttons.length) {
                        event.preventDefault();
                        if (event.key === 'ArrowDown') {
                            b2PickerIndex = Math.min(buttons.length - 1, b2PickerIndex + 1);
                        } else {
                            b2PickerIndex = Math.max(0, b2PickerIndex - 1);
                        }
                        highlightB2PickerIndex();
                        return;
                    }

                    if (event.key === 'Enter') {
                        if (isOpen && buttons.length && b2PickerIndex >= 0 && b2PickerIndex < buttons.length) {
                            event.preventDefault();
                            buttons[b2PickerIndex].click();
                            return;
                        }
                        event.preventDefault();
                        const titleId = normalizeTitleId(b2.hidden.value || b2.input.value);
                        fetchB2TitleDetail(titleId);
                    }
                });

                b2.importBtn.addEventListener('click', function () {
                    importB2Single();
                });

                document.addEventListener('click', function (event) {
                    if (b2.list && !b2.list.contains(event.target) && b2.input && event.target !== b2.input) {
                        closeB2Picker();
                    }
                });
            }

            if (b2Uploader.startBtn && b2Uploader.file) {
                b2Uploader.startBtn.addEventListener('click', async function () {
                    const file = b2Uploader.file.files && b2Uploader.file.files[0] ? b2Uploader.file.files[0] : null;
                    if (!file) {
                        setUploaderStatus('Selecione um arquivo para upload.');
                        return;
                    }

                    const maxBytes = 32212254720;
                    if (Number(file.size || 0) <= 0) {
                        setUploaderStatus('Arquivo inválido.');
                        return;
                    }
                    if (Number(file.size) > maxBytes) {
                        setUploaderStatus('Arquivo excede o limite de 30GB.');
                        return;
                    }

                    const titleIdRaw = String((b2Uploader.titleId && b2Uploader.titleId.value) || '').trim().toUpperCase();
                    const inferredTitleId = inferTitleIdFromFilename(file.name);
                    const effectiveTitleIdRaw = titleIdRaw !== '' ? titleIdRaw : inferredTitleId;
                    const titleId = /^[A-F0-9]{16}$/.test(effectiveTitleIdRaw) ? effectiveTitleIdRaw : '';
                    if (titleIdRaw !== '' && titleId === '') {
                        setUploaderStatus('TitleID inválido (use 16 caracteres hexadecimais).');
                        return;
                    }
                    if (titleIdRaw === '' && titleId !== '' && b2Uploader.titleId) {
                        b2Uploader.titleId.value = titleId;
                    }

                    const contentKind = String((b2Uploader.kind && b2Uploader.kind.value) || 'auto');
                    const csrf = document.querySelector('meta[name="csrf-token"]');
                    if (!csrf) {
                        setUploaderStatus('CSRF token ausente.');
                        return;
                    }

                    b2Uploader.startBtn.disabled = true;
                    setUploaderProgress(0);
                    setUploaderStatus('Iniciando sessão multipart...');

                    let session = null;
                    try {
                        const startRes = await fetch(b2UploaderStartUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrf.getAttribute('content'),
                            },
                            body: JSON.stringify({
                                filename: file.name,
                                size_bytes: Number(file.size),
                                content_type: file.type || 'application/octet-stream',
                                title_id: titleId,
                                content_kind: contentKind,
                                strict_header_check: true,
                            }),
                        });
                        const startPayload = await startRes.json();
                        if (!startRes.ok || !startPayload || !startPayload.ok) {
                            throw new Error(startPayload && startPayload.message ? startPayload.message : 'Falha ao iniciar upload.');
                        }
                        session = startPayload;

                        const partSize = Number(session.part_size || 0);
                        const totalParts = Number(session.total_parts || 0);
                        if (partSize <= 0 || totalParts <= 0) {
                            throw new Error('Sessão multipart inválida.');
                        }

                        for (let partNumber = 1; partNumber <= totalParts; partNumber++) {
                            setUploaderStatus('Enviando parte ' + partNumber + ' de ' + totalParts + '...');

                            const signRes = await fetch(b2UploaderSignPartUrl, {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': csrf.getAttribute('content'),
                                },
                                body: JSON.stringify({
                                    upload_id: session.upload_id,
                                    key: session.key,
                                    part_number: partNumber,
                                }),
                            });
                            const signPayload = await signRes.json();
                            if (!signRes.ok || !signPayload || !signPayload.ok || !signPayload.url) {
                                throw new Error(signPayload && signPayload.message ? signPayload.message : 'Falha ao assinar parte ' + partNumber + '.');
                            }

                            const start = (partNumber - 1) * partSize;
                            const end = Math.min(start + partSize, Number(file.size));
                            const chunk = file.slice(start, end);
                            await uploadPartWithRetry(String(signPayload.url), chunk, 2);

                            setUploaderProgress((partNumber / totalParts) * 100);
                        }

                        setUploaderStatus('Finalizando upload e persistindo catálogo...');
                        const completeRes = await fetch(b2UploaderCompleteUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrf.getAttribute('content'),
                            },
                            body: JSON.stringify({
                                upload_id: session.upload_id,
                                key: session.key,
                                filename: file.name,
                                size_bytes: Number(file.size),
                                content_type: file.type || 'application/octet-stream',
                                strict_header_check: true,
                                total_parts: totalParts,
                            }),
                        });
                        const completePayload = await completeRes.json();
                        if (!completeRes.ok || !completePayload || !completePayload.ok) {
                            throw new Error(completePayload && completePayload.message ? completePayload.message : 'Falha ao concluir upload.');
                        }

                        setUploaderProgress(100);
                        setUploaderStatus(String(completePayload.message || 'Upload concluído com sucesso.'));
                    } catch (error) {
                        const message = error && error.message ? error.message : 'Falha durante upload multipart.';
                        setUploaderStatus(message);

                        if (session && session.upload_id && session.key) {
                            try {
                                await fetch(b2UploaderAbortUrl, {
                                    method: 'POST',
                                    credentials: 'same-origin',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-Requested-With': 'XMLHttpRequest',
                                        'X-CSRF-TOKEN': csrf.getAttribute('content'),
                                    },
                                    body: JSON.stringify({
                                        upload_id: session.upload_id,
                                        key: session.key,
                                    }),
                                });
                            } catch (_) {}
                        }
                    } finally {
                        b2Uploader.startBtn.disabled = false;
                    }
                });
            }

            if (b2Uploader.reprocessBtn && b2Uploader.reprocessKey) {
                b2Uploader.reprocessBtn.addEventListener('click', async function () {
                    const key = String((b2Uploader.reprocessKey.value || '')).trim().replace(/^\/+/, '');
                    if (!key) {
                        setReprocessStatus('Informe uma key válida do B2.');
                        return;
                    }

                    const csrf = document.querySelector('meta[name="csrf-token"]');
                    if (!csrf) {
                        setReprocessStatus('CSRF token ausente.');
                        return;
                    }

                    b2Uploader.reprocessBtn.disabled = true;
                    setReprocessStatus('Reprocessando chave no catálogo...');
                    try {
                        const res = await fetch(b2UploaderReprocessUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrf.getAttribute('content'),
                            },
                            body: JSON.stringify({
                                key: key,
                                strict_header_check: true,
                            }),
                        });
                        const payload = await res.json();
                        if (!res.ok || !payload || !payload.ok) {
                            throw new Error(payload && payload.message ? payload.message : 'Falha ao reprocessar chave.');
                        }
                        setReprocessStatus(String(payload.message || 'Reprocessamento concluído.'));
                    } catch (error) {
                        setReprocessStatus(error && error.message ? error.message : 'Falha ao reprocessar chave.');
                    } finally {
                        b2Uploader.reprocessBtn.disabled = false;
                    }
                });
            }

            if (initialQueueStats) {
                renderQueueStats(initialQueueStats);
            }
            stopQueuePolling();
            pollQueueStats();
        });
    </script>
@endsection
