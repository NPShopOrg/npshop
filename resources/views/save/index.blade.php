@extends('layouts.admin')
@section('title', __('Meus Saves'))

@section('content')
    @include('partials.library_theme')
    <style>
        .save-shell {
            border-radius: 24px;
            overflow: hidden;
            border: 1px solid #e7ecf3;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.06);
            background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
        }
        .save-toolbar {
            padding: 0 0 .25rem;
        }
        .save-toolbar h1 {
            letter-spacing: -0.03em;
            color: #111827;
        }
        .save-toolbar .nintendo-subtitle {
            color: #64748b;
        }
        .save-toolbar .btn {
            border-radius: 14px;
            min-height: 42px;
            font-weight: 700;
        }
        .save-hero {
            border: 1px solid #e7ecf3;
            border-radius: 22px;
            background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
            color: #111827;
            padding: 1.2rem 1.25rem;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.06);
        }
        .save-hero .save-hero-kicker {
            font-size: .78rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .08em;
            color: #e60012;
        }
        .save-hero p {
            color: #64748b;
        }
        .save-stat-card {
            border-radius: 14px;
            background: #fff;
            border: 1px solid #e7ecf3;
            padding: .9rem 1rem;
        }
        .save-stat-card .label {
            display: block;
            font-size: .78rem;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #64748b;
        }
        .save-stat-card .value {
            display: block;
            font-weight: 800;
            font-size: 1.15rem;
            margin-top: .2rem;
            color: #111827;
        }
        .save-insight-strip {
            display: flex;
            flex-wrap: wrap;
            gap: .5rem;
        }
        .save-insight-chip {
            display: inline-flex;
            align-items: center;
            gap: .45rem;
            padding: .5rem .8rem;
            border-radius: 999px;
            background: #fff;
            border: 1px solid #dbe4f1;
            font-size: .85rem;
            color: #334155;
        }
        .save-filters {
            border: 1px solid #e7ecf3;
            border-radius: 22px;
            background: linear-gradient(180deg, #fff 0%, #fbfcff 100%);
            padding: 1rem;
            box-shadow: 0 14px 34px rgba(15, 23, 42, 0.05);
        }
        .save-filters .form-label {
            color: #64748b;
            font-weight: 700;
        }
        .save-filters .form-control,
        .save-filters .form-select {
            min-height: 48px;
            border-radius: 14px;
            border-color: #dbe4f1;
        }
        .save-filter-chips {
            display: flex;
            flex-wrap: wrap;
            gap: .55rem;
        }
        .save-filter-chip {
            display: inline-flex;
            align-items: center;
            gap: .45rem;
            padding: .55rem .85rem;
            border-radius: 999px;
            border: 1px solid #dbe4f1;
            background: #fff;
            color: #334155;
            font-weight: 700;
            font-size: .84rem;
            cursor: pointer;
        }
        .save-filter-chip.active {
            background: #0f172a;
            color: #fff;
            border-color: #0f172a;
        }
        .save-card-meta code {
            font-size: .78rem;
            background: #f8fafc;
            padding: .1rem .35rem;
            border-radius: 6px;
        }
        .save-card-rail {
            display: flex;
            flex-wrap: wrap;
            gap: .45rem;
            margin-top: .75rem;
        }
        .save-card-rail .badge {
            font-weight: 700;
        }
        .save-detail-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: .75rem;
            margin-top: .85rem;
        }
        .save-detail-card {
            border: 1px solid #e7ecf3;
            border-radius: 14px;
            padding: .8rem .9rem;
            background: #fff;
        }
        .save-detail-card .label {
            display: block;
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #64748b;
            margin-bottom: .25rem;
        }
        .save-detail-card .value {
            color: #0f172a;
            font-weight: 700;
            word-break: break-word;
        }
        .save-story-card {
            border: 1px solid #e7ecf3;
            border-radius: 14px;
            background: #ffffff;
            padding: .9rem 1rem;
        }
        .save-json-preview {
            background: #0f172a;
            color: #e2e8f0;
            border-radius: 12px;
            padding: .85rem;
            font-size: .78rem;
            max-height: 260px;
            overflow: auto;
        }
        .save-slot-timeline {
            border: 1px solid #e7ecf3;
            border-radius: 14px;
            background: #fff;
            padding: .9rem;
        }
        .save-slot-pills {
            display: flex;
            flex-wrap: wrap;
            gap: .55rem;
            margin-top: .7rem;
        }
        .save-slot-pill {
            min-width: 140px;
            border-radius: 12px;
            padding: .65rem .75rem;
            border: 1px solid #e5ecf5;
            background: #f8fafc;
        }
        .save-slot-pill.best {
            border-color: rgba(22, 163, 74, .25);
            background: #f0fdf4;
        }
        .save-modal-summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: .75rem;
        }
        .save-modal-summary-card {
            border: 1px solid #e7ecf3;
            border-radius: 14px;
            padding: .85rem .9rem;
            background: #fff;
        }
        .save-modal-summary-card .label {
            display: block;
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #64748b;
        }
        .save-modal-summary-card .value {
            display: block;
            margin-top: .2rem;
            font-weight: 800;
            color: #0f172a;
        }
        .save-need-card {
            border: 1px solid #dbe7f3;
            border-radius: 14px;
            background: linear-gradient(180deg, #fff 0%, #f8fbff 100%);
            padding: .9rem 1rem;
        }
        .save-slot-card {
            border: 1px solid #e7ecf3;
            border-radius: 16px;
            background: #fff;
            padding: 1rem;
        }
        .save-slot-head {
            display: flex;
            align-items: center;
            gap: .7rem;
            min-width: 0;
        }
        .save-slot-avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            object-fit: cover;
            flex-shrink: 0;
            border: 1px solid #dbe4f1;
            background: #eef2f7;
        }
        .save-slot-avatar-fallback {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            border: 1px solid #dbe4f1;
            background: #f8fafc;
            color: #64748b;
            font-size: .85rem;
            font-weight: 800;
            flex-shrink: 0;
        }
        .save-slot-meta {
            min-width: 0;
        }
        .save-slot-meta .fw-semibold {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .save-slot-meta code {
            font-size: .72rem;
            background: #f8fafc;
            padding: .08rem .35rem;
            border-radius: 6px;
        }
        .save-version-row {
            border: 1px solid #edf2f7;
            border-radius: 12px;
            padding: .8rem .9rem;
            background: #f8fafc;
        }
        .cardsGrid.list-mode .game-card-wrapper {
            width: 100%;
            flex: 0 0 100%;
            max-width: 100%;
        }
        .cardsGrid.list-mode .card {
            flex-direction: row;
        }
        .cardsGrid.list-mode .card-img-top {
            width: 220px;
            max-width: 220px;
            aspect-ratio: 1/1;
            border-top-right-radius: 0;
            border-bottom-left-radius: .75rem;
        }
        .verify-list {
            border: 1px solid #e7ecf3;
            border-radius: 22px;
            background: linear-gradient(180deg, #fff 0%, #fbfcff 100%);
            padding: 1rem;
            box-shadow: 0 14px 34px rgba(15, 23, 42, 0.05);
        }
        @media (max-width: 768px) {
            .save-filters { padding: .85rem; }
            .save-toolbar h1 { font-size: 1.05rem; }
            .save-hero { padding: 1rem; }
            .cardsGrid.list-mode .card {
                flex-direction: column;
            }
            .cardsGrid.list-mode .card-img-top {
                width: 100%;
                max-width: 100%;
                border-top-right-radius: .75rem;
                border-bottom-left-radius: 0;
            }
            .save-toolbar {
                gap: .75rem !important;
            }
            .save-toolbar .btn {
                width: 100%;
            }
            .nps-detail-modal .modal-dialog {
                margin: 0;
            }
        }

        .detail-modal-shell {
            max-height: calc(100vh - 2rem);
            position: relative;
        }

        .nps-detail-modal {
            transform: translateZ(0);
            backface-visibility: hidden;
        }

        .save-detail-modal-shell {
            display: flex;
            flex-direction: column;
            height: 100%;
            min-height: 0;
            overflow: hidden;
            transform: translateZ(0);
            backface-visibility: hidden;
        }

        .detail-modal-top {
            display: grid;
            grid-template-columns: minmax(320px, 42%) 1fr;
            min-height: 280px;
            border-bottom: 1px solid #e9eef5;
            background: #fff;
            flex-shrink: 0;
        }

        .save-detail-modal-body {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto !important;
            overflow-x: hidden;
            -webkit-overflow-scrolling: touch;
            overscroll-behavior: contain;
        }

        .detail-modal-banner {
            background: #0f172a;
            min-height: 280px;
        }

        .detail-modal-banner-media {
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: .82;
        }

        .detail-modal-summary {
            background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
        }

        .detail-modal-close {
            position: absolute;
            top: calc(.75rem + max(0px, env(safe-area-inset-top)));
            right: .75rem !important;
            left: auto !important;
            z-index: 6;
            width: 2.6rem;
            height: 2.6rem;
            border-radius: 999px;
            background: #e60012;
            border: 1px solid rgba(255, 255, 255, .5);
            box-shadow: 0 8px 24px rgba(0, 0, 0, .35);
            opacity: 1;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(4px);
        }

        .modal .detail-modal-close {
            right: .75rem !important;
            left: auto !important;
            inset-inline-end: .75rem !important;
            inset-inline-start: auto !important;
        }

        .detail-modal-close:hover {
            background: #b3000e;
            opacity: 1;
            color: #fff;
        }

        @media (max-width: 768px) {
            .detail-modal-shell {
                max-height: 100vh;
                border-radius: 0;
                padding-top: max(0px, env(safe-area-inset-top));
            }

            .detail-modal-top {
                grid-template-columns: 1fr;
                min-height: unset;
            }

            .detail-modal-banner {
                min-height: 200px;
            }
        }
    </style>
    <div class="card nintendo-card border-0 save-shell">
        <div class="card-body p-3 p-md-4">
            <div class="container-fluid px-0">

                {{-- Título + ações primárias --}}
                <div class="save-toolbar d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <h1 class="h5 mb-0 nintendo-title">{{ __('Seus saves') }}</h1>
                        <small class="nintendo-subtitle">{{ __('Backup organizado por jogo, slot e progresso.') }}</small>
                    </div>

                    {{-- Upload Inteligente (JKSV/Checkpoint/EdiZon/puro) --}}
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <a href="{{ route('save.profile') }}" class="btn btn-sm btn-nintendo-soft"
                           title="{{ __('Veja seu progresso e conquistas') }}">
                            <i class="bi bi-person-badge"></i> {{ __('Perfil do Jogador') }}
                        </a>
                        <form id="saveUploadFormTop" class="d-flex align-items-center gap-2" method="POST"
                              action="{{ url('/save-upload/smart') }}" enctype="multipart/form-data">
                            @csrf
                            <input id="saveFileTop" type="file" class="d-none" name="file" accept=".zip" />
                            <button id="btnPickZipTop" class="btn btn-sm btn-nintendo" type="button"
                                    title="{{ __('Enviar ZIP para detecção automática') }}">
                                <i class="bi bi-upload"></i> {{ __('Enviar ZIP do Save') }}
                            </button>
                        </form>
                        <form id="verifyCloudAllForm" method="POST" action="{{ route('save.verify-cloud.all') }}">
                            @csrf
                            <input type="hidden" name="per_page" value="150">
                            <button class="btn btn-sm btn-danger text-white" type="submit"
                                    title="{{ __('Executar verificação completa em background com paginação') }}">
                                <i class="bi bi-cloud-check"></i> {{ __('Verificar Saves na Nuvem') }}
                            </button>
                        </form>
                    </div>
                </div>

                @php
                    $providerLabels = [
                        'google' => 'Google Drive',
                        'onedrive' => 'OneDrive',
                        'local' => __('Local'),
                        // cloud save NATIVO do console (NSO): blob cifrado no NOSSO storage (B2).
                        // Sem isto o card mostrava o fallback strtoupper() = "B2".
                        'b2' => __('Nuvem NPShop'),
                    ];
                    $formatLabels = [
                        'npshop_switch' => 'NPShop Switch',
                        'edizon' => 'EdiZon',
                        'jksv' => 'JKSV',
                        'checkpoint' => 'Checkpoint',
                        'raw' => __('Raw'),
                        'unknown' => __('Desconhecido'),
                    ];
                    $classLabels = [
                        'primary' => __('Principal'),
                        'latest_trusted' => __('Mais confiável'),
                        'backup' => __('Backup'),
                        'experimental' => __('Teste'),
                    ];
                    $slotNameMap = [];
                    $slotProfilesByDevice = is_array($slotProfilesByDevice ?? null) ? $slotProfilesByDevice : [];
                    $slotProfilesGlobal = is_array($slotProfilesGlobal ?? null) ? $slotProfilesGlobal : [];
                    $normalizeUid = static function (?string $value): string {
                        return strtoupper(preg_replace('/[^A-F0-9]/', '', (string) $value));
                    };
                    $resolveSlotProfile = function (?string $rawSlot, ?string $deviceId = null) use (&$slotNameMap, $slotProfilesByDevice, $slotProfilesGlobal, $normalizeUid) {
                        $rawSlot = trim((string) $rawSlot);
                        if ($rawSlot === '' || $rawSlot === 'unknown') {
                            return [
                                'label' => __('Slot desconhecido'),
                                'uid' => null,
                                'avatar' => null,
                                'is_profile' => false,
                            ];
                        }
                        if (preg_match('/^[A-F0-9]{16,32}$/i', $rawSlot)) {
                            $uid = $normalizeUid($rawSlot);
                            if ($uid === '' || preg_match('/^0+$/', $uid)) {
                                return [
                                    'label' => __('Slot principal'),
                                    'uid' => null,
                                    'avatar' => null,
                                    'is_profile' => false,
                                ];
                            }
                            $deviceKey = strtoupper(trim((string) $deviceId));
                            $profile = null;
                            if ($deviceKey !== '') {
                                $profile = $slotProfilesByDevice[$deviceKey][$uid] ?? null;
                            }
                            if (!$profile) {
                                $profile = $slotProfilesGlobal[$uid] ?? null;
                            }

                            if (is_array($profile)) {
                                return [
                                    'label' => trim((string) ($profile['name'] ?? '')) !== '' ? (string) $profile['name'] : __('Perfil'),
                                    'uid' => $uid,
                                    'avatar' => (string) ($profile['avatar'] ?? '') ?: null,
                                    'is_profile' => true,
                                ];
                            }

                            if (!isset($slotNameMap[$uid])) {
                                $slotNameMap[$uid] = __('Perfil :n', ['n' => count($slotNameMap) + 1]);
                            }

                            return [
                                'label' => $slotNameMap[$uid],
                                'uid' => $uid,
                                'avatar' => null,
                                'is_profile' => true,
                            ];
                        }
                        return [
                            'label' => $rawSlot,
                            'uid' => null,
                            'avatar' => null,
                            'is_profile' => false,
                        ];
                    };
                @endphp

                <div class="save-hero mb-3">
                    <div class="row g-3 align-items-end">
                        <div class="col-lg-7">
                            <div class="mb-3">
                                <div class="save-hero-kicker">{{ __('Central de Saves') }}</div>
                                <h2 class="h4 fw-bold mb-2">{{ __('Seus backups organizados de forma simples') }}</h2>
                                <p class="mb-0">{{ __('Veja rapidamente qual save está mais completo, qual está seguro na nuvem e qual vale manter como principal.') }}</p>
                            </div>
                            <div class="save-insight-strip">
                                @foreach(array_slice($overview['provider_breakdown'] ?? [], 0, 3, true) as $provider => $count)
                                    <span class="save-insight-chip">
                                        <i class="bi bi-cloud-check"></i> {{ $providerLabels[$provider] ?? strtoupper($provider) }}: {{ $count }}
                                    </span>
                                @endforeach
                                <span class="save-insight-chip">
                                    <i class="bi bi-shield-check"></i> {{ __('Com leitura de progresso') }}: {{ number_format((int)($overview['tracked_titles_count'] ?? 0), 0, ',', '.') }}
                                </span>
                            </div>
                        </div>
                        <div class="col-lg-5">
                            <div class="row g-2">
                                <div class="col-6">
                                    <div class="save-stat-card">
                                        <span class="label">{{ __('Jogos com save') }}</span>
                                        <span class="value">{{ number_format((int)($overview['titles_count'] ?? 0), 0, ',', '.') }}</span>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="save-stat-card">
                                        <span class="label">{{ __('Arquivos rastreados') }}</span>
                                        <span class="value">{{ number_format((int)($overview['files_count'] ?? 0), 0, ',', '.') }}</span>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="save-stat-card">
                                        <span class="label">{{ __('Protegidos na nuvem') }}</span>
                                        <span class="value">{{ (int)($overview['cloud_titles_count'] ?? 0) }}/{{ number_format((int)($overview['titles_count'] ?? 0), 0, ',', '.') }}</span>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="save-stat-card">
                                        <span class="label">{{ __('Com progresso visível') }}</span>
                                        <span class="value">{{ number_format((int)($overview['tracked_titles_count'] ?? 0), 0, ',', '.') }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                @if(($verificationItems ?? collect())->count() > 0)
                    <div class="verify-list mb-3">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                            <div>
                                <div class="fw-semibold">{{ __('Rastreio Manual de Saves') }}</div>
                                <div class="small text-muted">{{ __('Lista persistente dos últimos resultados de verificação em Google Drive/OneDrive.') }}</div>
                            </div>
                            <form method="POST" action="{{ route('save.verify-cloud.clear') }}">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-secondary" type="submit">
                                    <i class="bi bi-x-circle"></i> {{ __('Limpar Lista') }}
                                </button>
                            </form>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                <tr>
                                    <th>{{ __('Status') }}</th>
                                    <th>{{ __('Save') }}</th>
                                    <th>{{ __('Provedor') }}</th>
                                    <th>{{ __('Mensagem') }}</th>
                                    <th>{{ __('Verificado em') }}</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach($verificationItems as $vr)
                                    @php
                                        $status = (string)($vr->status ?? 'error');
                                        $badge = in_array($status, ['relinked','discovered'], true)
                                            ? 'bg-success'
                                            : ($status === 'missing' ? 'bg-warning text-dark' : 'bg-danger');
                                        $statusLabel = $status === 'relinked'
                                            ? __('Relinkado')
                                            : ($status === 'discovered' ? __('Descoberto') : ($status === 'missing' ? __('Nao Encontrado') : __('Erro')));
                                    @endphp
                                    <tr>
                                        <td><span class="badge {{ $badge }}">{{ $statusLabel }}</span></td>
                                        <td>
                                            <div class="small">
                                                <div><code>{{ $vr->save_id }}</code></div>
                                                @if(!empty($vr->expected_path))
                                                    <div class="text-muted">{{ $vr->expected_path }}</div>
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            <div class="small">
                                                <div>{{ strtoupper((string)($vr->found_provider ?? '—')) }}</div>
                                                @if(!empty($vr->found_file_id))
                                                    <div class="text-muted"><code>{{ $vr->found_file_id }}</code></div>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="small">{{ $vr->message }}</td>
                                        <td class="small text-muted">{{ optional($vr->checked_at)->format('d/m/Y H:i:s') }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                {{-- Filtros rápidos --}}
                <div class="save-filters row g-2 align-items-end mb-3">
                    <div class="col-md-6">
                        <label class="form-label small mb-1">{{ __('Buscar') }}</label>
                        <input id="filterInput" type="text" class="form-control" placeholder="{{ __('Nome, TitleID ou arquivo...') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">{{ __('Ordenar por') }}</label>
                        <select id="orderSelect" class="form-select">
                            <option value="name">{{ __('Nome (A→Z)') }}</option>
                            <option value="-name">{{ __('Nome (Z→A)') }}</option>
                            <option value="-update">{{ __('Mais recentes') }}</option>
                            <option value="update">{{ __('Mais antigos') }}</option>
                            <option value="-size">{{ __('Maiores') }}</option>
                            <option value="size">{{ __('Menores') }}</option>
                        </select>
                    </div>
                    <div class="col-md-3 text-md-end">
                        <label class="form-label small mb-1 d-block">&nbsp;</label>
                        <div class="btn-group" role="group" aria-label="{{ __('Exibição') }}">
                            <button id="btnDense" class="btn btn-sm btn-nintendo-soft" type="button"
                                    title="{{ __('Modo compacto') }}">
                                <i class="bi bi-grid-3x3-gap"></i>
                            </button>
                            <button id="btnComfort" class="btn btn-sm btn-nintendo-soft active" type="button"
                                    title="{{ __('Modo confortável') }}">
                                <i class="bi bi-grid"></i>
                            </button>
                            <button id="btnList" class="btn btn-sm btn-nintendo-soft" type="button"
                                    title="{{ __('Modo lista') }}">
                                <i class="bi bi-list-task"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small mb-1">{{ __('Filtros rápidos') }}</label>
                        <div class="save-filter-chips" id="saveQuickFilters">
                            <button type="button" class="save-filter-chip active" data-filter="all">
                                <i class="bi bi-grid-3x3-gap"></i> {{ __('Todos') }}
                            </button>
                            <button type="button" class="save-filter-chip" data-filter="tracked">
                                <i class="bi bi-bar-chart"></i> {{ __('Com progresso') }}
                            </button>
                            <button type="button" class="save-filter-chip" data-filter="edizon">
                                <i class="bi bi-cpu"></i> {{ __('Leitura avançada') }}
                            </button>
                            <button type="button" class="save-filter-chip" data-filter="cloud">
                                <i class="bi bi-cloud-check"></i> {{ __('Na nuvem') }}
                            </button>
                            <button type="button" class="save-filter-chip" data-filter="local">
                                <i class="bi bi-hdd"></i> {{ __('Somente local') }}
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Grid de cartões --}}
                <div class="row g-3 cardsGrid" id="cardsGrid">
                    @forelse ($items as $it)
                        @php
                            $titleId       = strtoupper($it->title_id);
                            $name          = \App\Models\Game::resolveTitleByTitleId($titleId, $it->game_name ?: $titleId);
                            $filesCount    = (int) $it->files_count;
                            $totalSize     = (int) $it->total_size;
                            $lastAt        = \Illuminate\Support\Carbon::parse($it->last_at ?? now());
                            $minutesAgo    = now()->diffInMinutes($lastAt);

                            if ($minutesAgo <= 60) {
                                $latestBadgeClass = 'badge bg-success';
                                $latestTooltip    = __('Atualizado na última hora');
                            } elseif ($minutesAgo <= 60*24) {
                                $latestBadgeClass = 'badge bg-primary';
                                $latestTooltip    = __('Atualizado nas últimas 24h');
                            } elseif ($minutesAgo <= 60*24*7) {
                                $latestBadgeClass = 'badge bg-warning text-dark';
                                $latestTooltip    = __('Atualizado na última semana');
                            } else {
                                $latestBadgeClass = 'badge bg-secondary';
                                $latestTooltip    = __('Atualizado há mais de 7 dias');
                            }
                            $consoleName = trim((string)($it->console_name ?? 'Switch')) ?: 'Switch';
                            $assets = nps_resolve_game_assets(
                                titleId: (string)$titleId,
                                console: $consoleName,
                                image: (string)($it->icon_url ?? ''),
                                banner: (string)($it->banner_url ?? '')
                            );
                            $img = $assets['image'];
                            $banner = $assets['banner'];

                            $statusTags   = [];
                            $orderName    = \Illuminate\Support\Str::lower($name);
                            $orderUpdate  = $lastAt->timestamp;
                            $orderSize    = $totalSize;
                            $trackedCount = (int)($it->progress_tracked_count ?? 0);
                            $avgProgress  = $it->progress_avg_percent !== null ? (float)$it->progress_avg_percent : null;
                            $bestProgress = $it->progress_best_percent !== null ? (int)$it->progress_best_percent : null;
                            $titleProgressProfiles = [
                                'default' => [
                                    'tiers' => [
                                        'bronze' => 25,
                                        'silver' => 50,
                                        'gold' => 75,
                                        'platinum' => 100,
                                    ],
                                    'labels' => [
                                        'bronze' => 'Bronze',
                                        'silver' => 'Silver',
                                        'gold' => 'Gold',
                                        'platinum' => 'Platinum',
                                        'unranked' => 'Unranked',
                                    ],
                                    'progress_bar' => [
                                        'success' => 75,
                                        'primary' => 40,
                                    ],
                                ],
                                // Mario Kart 8 Deluxe: parser usa métrica derivada por medalhas.
                                '0100152000022000' => [
                                    'tiers' => [
                                        'bronze' => 1,
                                        'silver' => 25,
                                        'gold' => 60,
                                        'platinum' => 100,
                                    ],
                                    'labels' => [
                                        'bronze' => 'Bronze',
                                        'silver' => 'Silver',
                                        'gold' => 'Gold',
                                        'platinum' => 'Platinum',
                                        'unranked' => 'Unranked',
                                    ],
                                    'progress_bar' => [
                                        'success' => 60,
                                        'primary' => 20,
                                    ],
                                    'prefer_edizon_derived' => true,
                                    'show_edizon_medals' => true,
                                ],
                            ];
                            $progressProfile = $titleProgressProfiles[$titleId] ?? $titleProgressProfiles['default'];
                            $tierCfg = $progressProfile['tiers'] ?? $titleProgressProfiles['default']['tiers'];
                            $labelCfg = $progressProfile['labels'] ?? $titleProgressProfiles['default']['labels'];
                            $barCfg = $progressProfile['progress_bar'] ?? $titleProgressProfiles['default']['progress_bar'];
                            $insights = $titleInsights[$titleId] ?? [
                                'providers' => [],
                                'formats' => [],
                                'tools' => [],
                                'profiles' => [],
                                'slots_count' => 0,
                                'cloud_files_count' => 0,
                                'tracked_files_count' => 0,
                                'edizon_matches_count' => 0,
                                'latest_slot_name' => null,
                            ];
                            $npshopInfo = isset($insights['npshop']) && is_array($insights['npshop']) ? $insights['npshop'] : [];
                            $classification = isset($npshopInfo['classification']) && is_array($npshopInfo['classification']) ? $npshopInfo['classification'] : null;
                            $classKey = strtolower((string)($classification['key'] ?? ''));
                            $classLabel = $classLabels[$classKey] ?? null;
                            $insightSummary = trim((string)($insights['summary_text'] ?? ''));
                            $insightHighlights = is_array($insights['highlights'] ?? null) ? array_values($insights['highlights']) : [];
                            $progressSummary = $bestProgress === null
                                ? __('Sem leitura automática ainda')
                                : ($bestProgress >= 90
                                    ? __('Quase completo')
                                    : ($bestProgress >= 60
                                        ? __('Boa evolução')
                                        : ($bestProgress >= 25 ? __('No meio do caminho') : __('Começo de jogo'))));
                            // cloud_files_count olha gdrive_file_id; o save do NSO vive no NOSSO B2 e não tem
                            // esse campo -> sem o olsc_files_count dizia "apenas localmente" pra um save que
                            // ESTÁ na nuvem (texto errado e alarmante).
                            $storageSummary = ($insights['olsc_files_count'] ?? 0) > 0
                                ? __('Backup do console na nuvem NPShop')
                                : ((($insights['cloud_files_count'] ?? 0) > 0)
                                    ? __('Backup também salvo na nuvem')
                                    : __('Guardado apenas localmente'));
                            $userStory = $bestProgress === null
                                ? __('Ainda não conseguimos ler o progresso deste save, mas ele já está guardado.')
                                : (($insights['cloud_files_count'] ?? 0) > 0
                                    ? __('Seu melhor save está protegido e pode ser recuperado com mais segurança.')
                                    : __('Seu progresso está salvo, mas ainda vale enviar uma versão para a nuvem.'));

                            /** @var array<string,\Illuminate\Support\Collection|\Illuminate\Support\Enumerable>|null $filesByTitleId */
                            $files = $filesByTitleId[$titleId] ?? null;

                            // Monta lista única de slots/contas a partir dos saves
                            $slotOptions = [];
                            if ($files) {
                                foreach ($files as $sf) {
                                    $slot = trim((string)($sf->slot_name ?? ''));
                                    if ($slot === '') $slot = 'unknown';
                                    $slotOptions[$slot] = true;
                                }
                                $slotOptions = array_keys($slotOptions);
                            }

                            $toArray = function ($value): array {
                                if (is_array($value)) {
                                    return $value;
                                }
                                if (is_string($value) && $value !== '') {
                                    $decoded = json_decode($value, true);
                                    return is_array($decoded) ? $decoded : [];
                                }
                                if ($value instanceof \stdClass) {
                                    return (array)$value;
                                }
                                return [];
                            };

                            $resolveRank = function (?int $slotProgress, array $stats) use ($tierCfg, $labelCfg, $progressProfile): array {
                                $label = (string)($labelCfg['unranked'] ?? 'Unranked');
                                $class = 'text-muted';
                                $icon = 'bi-award';
                                $tier = 'unranked';
                                $medalHint = null;

                                if (!empty($progressProfile['prefer_edizon_derived'])) {
                                    $edizon = isset($stats['edizon']) && is_array($stats['edizon']) ? $stats['edizon'] : [];
                                    $derived = isset($edizon['derived']) && is_array($edizon['derived']) ? $edizon['derived'] : [];
                                    $modes = isset($derived['modes']) && is_array($derived['modes']) ? $derived['modes'] : [];
                                    if (!empty($modes)) {
                                        $bronze = 0;
                                        $silver = 0;
                                        $gold = 0;
                                        foreach ($modes as $modeData) {
                                            if (!is_array($modeData)) {
                                                continue;
                                            }
                                            $bronze += max(0, (int)($modeData['bronze'] ?? 0));
                                            $silver += max(0, (int)($modeData['silver'] ?? 0));
                                            $gold += max(0, (int)($modeData['gold'] ?? 0));
                                        }
                                        $medalHint = ['bronze' => $bronze, 'silver' => $silver, 'gold' => $gold];

                                        if ($slotProgress !== null && $slotProgress >= (int)($tierCfg['platinum'] ?? 100)) {
                                            $tier = 'platinum';
                                        } elseif ($gold > 0) {
                                            $tier = 'gold';
                                        } elseif ($silver > 0) {
                                            $tier = 'silver';
                                        } elseif ($bronze > 0) {
                                            $tier = 'bronze';
                                        }
                                    }
                                }

                                if ($tier === 'unranked' && $slotProgress !== null) {
                                    if ($slotProgress >= (int)($tierCfg['platinum'] ?? 100)) {
                                        $tier = 'platinum';
                                    } elseif ($slotProgress >= (int)($tierCfg['gold'] ?? 75)) {
                                        $tier = 'gold';
                                    } elseif ($slotProgress >= (int)($tierCfg['silver'] ?? 50)) {
                                        $tier = 'silver';
                                    } elseif ($slotProgress >= (int)($tierCfg['bronze'] ?? 25)) {
                                        $tier = 'bronze';
                                    }
                                }

                                if ($tier === 'platinum') {
                                    $label = (string)($labelCfg['platinum'] ?? 'Platinum');
                                    $class = 'text-info';
                                    $icon = 'bi-trophy-fill';
                                } elseif ($tier === 'gold') {
                                    $label = (string)($labelCfg['gold'] ?? 'Gold');
                                    $class = 'text-warning';
                                    $icon = 'bi-trophy';
                                } elseif ($tier === 'silver') {
                                    $label = (string)($labelCfg['silver'] ?? 'Silver');
                                    $class = 'text-secondary';
                                    $icon = 'bi-trophy';
                                } elseif ($tier === 'bronze') {
                                    $label = (string)($labelCfg['bronze'] ?? 'Bronze');
                                    $class = 'text-danger';
                                    $icon = 'bi-trophy';
                                }

                                return [
                                    'tier' => $tier,
                                    'label' => $label,
                                    'class' => $class,
                                    'icon' => $icon,
                                    'medal_hint' => $medalHint,
                                ];
                            };

                            $slotHasRankingData = [];
                            $slotSummary = [];
                            if ($files) {
                                foreach ($files as $sf) {
                                    $slot = trim((string)($sf->slot_name ?? ''));
                                    if ($slot === '') $slot = 'unknown';
                                    $format = trim((string)($sf->parsed_format ?? ''));
                                    $p = isset($sf->progress_percent) ? (int)$sf->progress_percent : null;
                                    $stats = $toArray($sf->parsed_stats ?? null);
                                    $hasRankingData = $format !== '' && (!empty($stats) || $p !== null);
                                    if (!isset($slotHasRankingData[$slot])) {
                                        $slotHasRankingData[$slot] = false;
                                    }
                                    if ($hasRankingData) {
                                        $slotHasRankingData[$slot] = true;
                                    }
                                    if (!$hasRankingData) {
                                        continue;
                                    }

                                    $rank = $resolveRank($p, $stats);
                                    if (!isset($slotSummary[$slot])) {
                                        $slotSummary[$slot] = [
                                            'progress' => $p,
                                            'tier_weight' => -1,
                                            'tier' => 'unranked',
                                        ];
                                    }

                                    if ($p !== null && ($slotSummary[$slot]['progress'] === null || $p > $slotSummary[$slot]['progress'])) {
                                        $slotSummary[$slot]['progress'] = $p;
                                    }

                                    $tierWeight = match ($rank['tier']) {
                                        'platinum' => 4,
                                        'gold' => 3,
                                        'silver' => 2,
                                        'bronze' => 1,
                                        default => 0,
                                    };

                                    if ($tierWeight > (int)$slotSummary[$slot]['tier_weight']) {
                                        $slotSummary[$slot]['tier_weight'] = $tierWeight;
                                        $slotSummary[$slot]['tier'] = $rank['tier'];
                                    }
                                }
                            }
                            $titleHasRankingData = in_array(true, $slotHasRankingData, true);
                            $trophyBronze = 0;
                            $trophySilver = 0;
                            $trophyGold = 0;
                            $trophyPlatinum = 0;
                            foreach ($slotSummary as $sum) {
                                if (($sum['tier'] ?? '') === 'platinum') {
                                    $trophyPlatinum++;
                                } elseif (($sum['tier'] ?? '') === 'gold') {
                                    $trophyGold++;
                                } elseif (($sum['tier'] ?? '') === 'silver') {
                                    $trophySilver++;
                                } elseif (($sum['tier'] ?? '') === 'bronze') {
                                    $trophyBronze++;
                                }
                            }
                        @endphp

                        <div class="col-sm-6 col-md-4 col-lg-3 game-card-wrapper"
                             data-tags="{{ \Illuminate\Support\Str::lower($name.' '.$titleId) }}"
                             data-status="{{ implode(' ', $statusTags) }}"
                             data-tracked="{{ (int) (($insights['tracked_files_count'] ?? 0) > 0) }}"
                             data-edizon="{{ (int) ((($insights['edizon_matches_count'] ?? 0) > 0) || in_array('edizon', $insights['tools'] ?? [], true)) }}"
                             data-cloud="{{ (int) (($insights['cloud_files_count'] ?? 0) > 0) }}"
                             data-local="{{ (int) (($insights['cloud_files_count'] ?? 0) === 0) }}"
                             data-order-name="{{ $orderName }}"
                             data-order-update="{{ $orderUpdate }}"
                             data-order-size="{{ $orderSize }}">

                            <div class="card nintendo-card h-100 shadow-sm">
                                <div class="position-relative">
                                    <img src="{{ $img }}"
                                         class="card-img-top"
                                         alt="{{ $name }}"
                                         loading="lazy"
                                         onerror="this.onerror=null;this.src='{{ asset('assets/nogameimage.jpg') }}';"
                                         style="aspect-ratio:1/1;object-fit:cover;">

                                    {{-- badges à esquerda --}}
                                    <div class="position-absolute top-0 start-0 m-2 d-flex gap-1">
                                        <span class="badge bg-dark bg-opacity-75">{{ __('Saves') }}</span>
                                        <span class="badge bg-secondary bg-opacity-75" title="{{ __('Arquivos de save') }}">
                                            {{ $filesCount }}
                                        </span>
                                    </div>

                                    {{-- status à direita (recência) --}}
                                    <div class="position-absolute top-0 end-0 m-2 d-flex gap-1">
                                        <span class="{{ $latestBadgeClass }}"
                                              data-bs-toggle="tooltip"
                                              title="{{ $latestTooltip }}">
                                            {{ $lastAt->diffForHumans() }}
                                        </span>
                                    </div>
                                </div>

                                <div class="card-body d-flex flex-column">
                                    <h6 class="card-title mb-1 text-truncate" title="{{ $name }}">
                                        {{ $name }}
                                    </h6>

                                    <div class="save-card-meta small text-muted">
                                        <div>{{ __('Situação') }}:
                                            <strong>{{ $insightSummary !== '' ? $insightSummary : $progressSummary }}</strong></div>
                                        <div>{{ __('Tamanho total') }}:
                                            <strong>{{ \App\Models\Utility::human_bytes($totalSize) }}</strong></div>
                                        <div>{{ __('Última atualização') }}: <strong>{{ $lastAt->format('d/m/Y H:i') }}</strong></div>
                                        <div>{{ __('Melhor progresso') }}:
                                            <strong>{{ $bestProgress === null ? '—' : $bestProgress.'%' }}</strong></div>
                                        <div>{{ __('Armazenamento') }}: <strong>{{ $storageSummary }}</strong></div>
                                    </div>

                                    @if(!empty($insightHighlights))
                                        <div class="small mt-2">
                                            @foreach(array_slice($insightHighlights, 0, 3) as $highlight)
                                                <span class="badge bg-light text-dark border me-1 mb-1">
                                                    {{ $highlight['label'] ?? '' }}: {{ $highlight['value'] ?? '' }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div class="save-card-rail">
                                        {{-- Selo NSO: backup feito pelo CLOUD SAVE NATIVO do console (o próprio
                                             Switch subiu ao fechar o jogo; blob cifrado no nosso storage).
                                             Vem primeiro por ser a origem mais distintiva do save. --}}
                                        @if(($insights['olsc_files_count'] ?? 0) > 0)
                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle"
                                                  title="{{ __('Backup automático do console (cloud save do NSO), guardado na nuvem do NPShop') }}">
                                                <i class="bi bi-nintendo-switch me-1"></i>{{ __('NSO') }}
                                            </span>
                                        @endif
                                        @if($classLabel)
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">{{ $classLabel }}</span>
                                        @endif
                                        @foreach(array_slice($insights['providers'] ?? [], 0, 2) as $provider)
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle">{{ $providerLabels[$provider] ?? strtoupper($provider) }}</span>
                                        @endforeach
                                        @if(($insights['tracked_files_count'] ?? 0) > 0)
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">{{ __('Progresso visível') }}</span>
                                        @endif
                                        @if((($insights['edizon_matches_count'] ?? 0) > 0) || in_array('edizon', $insights['tools'] ?? [], true))
                                            <span class="badge bg-warning-subtle text-dark border border-warning-subtle">{{ __('Leitura avançada') }}</span>
                                        @endif
                                    </div>

                                    {{-- Ações do card --}}
                                    <div class="mt-auto pt-2 border-top">
                                        <div class="d-grid gap-2">
                                            <a class="btn btn-sm btn-nintendo-soft"
                                               href="{{ route('save.show', ['save' => $titleId]) }}">
                                                <i class="bi bi-info-circle me-1"></i> {{ __('Analisar & Baixar') }}
                                            </a>

                                            <div class="d-flex gap-2">
                                                 <button class="btn btn-sm btn-nintendo flex-grow-1"
                                                        type="button"
                                                        onclick="document.getElementById('saveFile-{{ $titleId }}').click()"
                                                        title="{{ __('Enviar novo save para este jogo') }}">
                                                    <i class="bi bi-upload me-1"></i> {{ __('Upload') }}
                                                </button>
                                                <form action="{{ url('/save-upload/smart') }}" method="POST" enctype="multipart/form-data" class="d-none">
                                                    @csrf
                                                    <input type="hidden" name="program_id" value="{{ $it->title_id }}">
                                                    <input type="file" id="saveFile-{{ $titleId }}" name="file" onchange="this.form.submit()">
                                                </form>

                                                <a class="btn btn-sm btn-outline-danger"
                                                   href="{{ route('save.confirm-destroy', ['save' => $titleId, 'name' => $name, 'size' => \App\Models\Utility::human_bytes($totalSize)]) }}">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </div>



                                </div> {{-- card-body --}}
                            </div> {{-- card --}}
                        </div>
                    @empty
                        <div class="col-12">
                            <div class="alert alert-light border d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <div>
                                    <div class="fw-semibold">{{ __('Nenhum save encontrado.') }}</div>
                                    <div class="small text-muted">{{ __('Envie um ZIP de save (JKSV / Checkpoint / EdiZon ou pasta “pura”) para começar.') }}
                                    </div>
                                </div>
                                <form id="saveUploadFormEmpty" method="POST" action="{{ url('/save-upload/smart') }}"
                                      enctype="multipart/form-data" class="d-flex align-items-center gap-2">
                                    @csrf
                                    <input id="saveFileEmpty" type="file" class="d-none" name="file" accept=".zip" />
                                    <button id="btnPickZipEmpty" class="btn btn-sm btn-nintendo" type="button">
                                        <i class="bi bi-upload"></i> {{ __('Enviar ZIP') }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforelse
                </div> {{-- row --}}
            </div>
        </div>
    </div>


    @include('partials.progress_modal')

    <style>
        .font-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace; }
        .game-card-wrapper.dense .card-body { padding: .5rem .75rem; }
        .game-card-wrapper.dense .card-title { margin-bottom: .25rem; }

        body[data-theme="dark"] .save-shell,
        body[data-theme="dark"] .save-hero,
        body[data-theme="dark"] .save-filters,
        body[data-theme="dark"] .save-stat-card,
        body[data-theme="dark"] .save-detail-card,
        body[data-theme="dark"] .save-story-card,
        body[data-theme="dark"] .save-slot-timeline,
        body[data-theme="dark"] .save-modal-summary-card,
        body[data-theme="dark"] .save-need-card,
        body[data-theme="dark"] .save-slot-card {
            border-color: var(--nps-theme-border) !important;
            background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-soft) 100%) !important;
        }

        body[data-theme="dark"] .save-toolbar h1,
        body[data-theme="dark"] .save-hero,
        body[data-theme="dark"] .save-stat-card .value,
        body[data-theme="dark"] .save-detail-card .value,
        body[data-theme="dark"] .save-modal-summary-card .value {
            color: var(--nps-theme-text) !important;
        }

        body[data-theme="dark"] .save-toolbar .nintendo-subtitle,
        body[data-theme="dark"] .save-hero p,
        body[data-theme="dark"] .save-stat-card .label,
        body[data-theme="dark"] .save-detail-card .label,
        body[data-theme="dark"] .save-modal-summary-card .label,
        body[data-theme="dark"] .save-card-meta,
        body[data-theme="dark"] .save-slot-pill {
            color: var(--nps-theme-text-soft) !important;
        }

        body[data-theme="dark"] .save-insight-chip,
        body[data-theme="dark"] .save-filter-chip,
        body[data-theme="dark"] .save-card-meta code {
            border-color: var(--nps-theme-border) !important;
            background: var(--nps-theme-surface-soft) !important;
            color: var(--nps-theme-text) !important;
        }

        body[data-theme="dark"] .save-filter-chip.active {
            background: linear-gradient(135deg, #0d3d88 0%, #1456c2 55%, #2f7de1 100%) !important;
            border-color: #2f7de1 !important;
            color: #eef5ff !important;
        }

        body[data-theme="dark"] .verify-list,
        body[data-theme="dark"] .verify-list .table,
        body[data-theme="dark"] .verify-list .table th,
        body[data-theme="dark"] .verify-list .table td {
            border-color: var(--nps-theme-border) !important;
            background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-soft) 100%) !important;
            color: var(--nps-theme-text) !important;
        }

        body[data-theme="dark"] .verify-list .text-muted,
        body[data-theme="dark"] .verify-list .small.text-muted {
            color: var(--nps-theme-text-soft) !important;
        }

        body[data-theme="dark"] .verify-list code {
            background: var(--nps-theme-surface-strong) !important;
            color: var(--nps-theme-text) !important;
            border: 1px solid var(--nps-theme-border);
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-shell {
            background: linear-gradient(180deg, #111a28 0%, #162235 100%) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-top {
            border-bottom-color: var(--nps-theme-border) !important;
            background: transparent !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .detail-modal-summary {
            background: linear-gradient(135deg, rgba(10, 19, 33, .96) 0%, rgba(20, 32, 52, .95) 48%, rgba(24, 74, 150, .92) 100%) !important;
            color: var(--nps-theme-text) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-detail-modal .modal-title {
            color: var(--nps-theme-text) !important;
        }

        body[data-theme="light"] .verify-list,
        body:not([data-theme="dark"]) .verify-list {
            border-color: #e7ecf3 !important;
            background: linear-gradient(180deg, #fff 0%, #fbfcff 100%) !important;
            color: #111827 !important;
        }

        body[data-theme="light"] .verify-list .table,
        body[data-theme="light"] .verify-list .table th,
        body[data-theme="light"] .verify-list .table td,
        body:not([data-theme="dark"]) .verify-list .table,
        body:not([data-theme="dark"]) .verify-list .table th,
        body:not([data-theme="dark"]) .verify-list .table td {
            background: transparent !important;
            color: #1f2937 !important;
            border-color: #e7ecf3 !important;
        }
    </style>

    <script>
        (function () {
            // Base do endpoint de downloadLatest (ajuste se tiver rota nomeada web)
            const DOWNLOAD_BASE = @json(route('save.downloadWeb'));

            // Abre seletor de arquivo .zip e envia auto
            function wirePickers(formId, inputId, buttonId) {
                const form  = document.getElementById(formId);
                const file  = document.getElementById(inputId);
                const btn   = document.getElementById(buttonId);
                if (!form || !file || !btn) return;
                file.setAttribute('accept', '.zip');
                btn.addEventListener('click', () => file.click());
                file.addEventListener('change', () => {
                    if (!file.files || file.files.length === 0) return;
                    const f = file.files[0];
                    if (!/\.zip$/i.test(f.name)) {
                        toastr.error('{{ __('Por favor, selecione um arquivo .zip') }}');
                        file.value = '';
                        return;
                    }
                    form.submit();
                });
            }

            // Tooltips
            const enableTooltips = () => {
                const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
                tooltipTriggerList.forEach(function (tooltipTriggerEl) {
                    new bootstrap.Tooltip(tooltipTriggerEl);
                });
            };

            // Busca e ordenação
            function initFilterSort() {
                const grid = document.getElementById('cardsGrid');
                if (!grid) return;
                const qInput = document.getElementById('filterInput');
                const orderSel = document.getElementById('orderSelect');
                const chipWrap = document.getElementById('saveQuickFilters');
                const getCards = () => Array.from(grid.querySelectorAll('.game-card-wrapper'));
                let activeQuickFilter = 'all';

                function applyFilter() {
                    const q = (qInput?.value || '').trim().toLowerCase();
                    getCards().forEach(card => {
                        const tags = (card.getAttribute('data-tags') || '').toLowerCase();
                        const matchesSearch = tags.indexOf(q) !== -1;
                        const matchesQuick = activeQuickFilter === 'all'
                            || (activeQuickFilter === 'tracked' && card.getAttribute('data-tracked') === '1')
                            || (activeQuickFilter === 'edizon' && card.getAttribute('data-edizon') === '1')
                            || (activeQuickFilter === 'cloud' && card.getAttribute('data-cloud') === '1')
                            || (activeQuickFilter === 'local' && card.getAttribute('data-local') === '1');
                        const show = matchesSearch && matchesQuick;
                        card.style.display = show ? '' : 'none';
                    });
                }

                function applyOrder() {
                    const val = orderSel?.value || 'name';
                    const cards = getCards().filter(c => c.style.display !== 'none');

                    const key = (el, what) => {
                        switch (what) {
                            case 'name':   return el.getAttribute('data-order-name') || '';
                            case 'update': return Number(el.getAttribute('data-order-update') || '0');
                            case 'size':   return Number(el.getAttribute('data-order-size') || '0');
                            default:       return '';
                        }
                    };

                    const [desc, field] = val.startsWith('-') ? [true, val.slice(1)] : [false, val];

                    cards.sort((a, b) => {
                        let ka = key(a, field), kb = key(b, field);
                        if (field === 'name') {
                            return desc ? kb.localeCompare(ka) : ka.localeCompare(kb);
                        } else {
                            return desc ? (kb - ka) : (ka - kb);
                        }
                    });

                    const frag = document.createDocumentFragment();
                    cards.forEach(c => frag.appendChild(c));
                    grid.appendChild(frag);
                }

                qInput?.addEventListener('input', () => { applyFilter(); applyOrder(); });
                orderSel?.addEventListener('change', applyOrder);
                chipWrap?.addEventListener('click', (event) => {
                    const chip = event.target.closest('[data-filter]');
                    if (!chip) return;
                    activeQuickFilter = chip.getAttribute('data-filter') || 'all';
                    chipWrap.querySelectorAll('[data-filter]').forEach(el => el.classList.remove('active'));
                    chip.classList.add('active');
                    applyFilter();
                    applyOrder();
                });
                applyFilter();
                applyOrder();
            }

            // Denso x confortável
            function initDensity() {
                const grid = document.getElementById('cardsGrid');
                if (!grid) return;
                const btnDense = document.getElementById('btnDense');
                const btnComfort = document.getElementById('btnComfort');
                const btnList = document.getElementById('btnList');
                const setMode = (mode) => {
                    const dense = mode === 'dense';
                    const list = mode === 'list';
                    grid.querySelectorAll('.game-card-wrapper').forEach(el => {
                        el.classList.toggle('dense', dense);
                    });
                    grid.classList.toggle('list-mode', list);
                    btnDense?.classList.toggle('active', dense);
                    btnComfort?.classList.toggle('active', mode === 'comfort');
                    btnList?.classList.toggle('active', list);
                };
                btnDense?.addEventListener('click', () => setMode('dense'));
                btnComfort?.addEventListener('click', () => setMode('comfort'));
                btnList?.addEventListener('click', () => setMode('list'));
                setMode('comfort');
            }

            function setupProgressBindings() {
                window.NPS = window.NPS || {};

                const setText = (id, text) => {
                    const el = document.getElementById(id);
                    if (el) el.textContent = text;
                };
                window.setText = setText;
                const setBar = (percent) => {
                    const el = document.getElementById('progressBar');
                    if (el) el.style.width = `${Math.max(0, Math.min(100, percent))}%`;
                };
                const safeNum = (v) => Number.isFinite(Number(v)) ? Number(v) : 0;
                const fmtEta = (seconds) => {
                    if (!Number.isFinite(seconds) || seconds < 0) return '--:--';
                    const m = Math.floor(seconds / 60);
                    const s = Math.floor(seconds % 60);
                    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
                };

                window.NPS.clearProgressUI = function () {
                    setText('progressStatusLabel', 'Pronto para iniciar');
                    setText('progressCurrentName', '—');
                    setText('progressPercent', '0%');
                    setText('progressCount', '0');
                    setText('progressTotal', '0');
                    setText('progressOk', '0');
                    setText('progressErr', '0');
                    setText('progressETA', 'ETA: --:--');
                    setText('progressSpeed', '-- itens/s');
                    setBar(0);
                };

                window.NPS.onProgressUpdate = function (status) {
                    const st = String(status?.status || 'running').toLowerCase();
                    const total = Math.max(0, safeNum(status?.total));
                    const processed = Math.max(0, safeNum(status?.processed));
                    const ok = Math.max(0, safeNum(status?.ok));
                    const err = Math.max(0, safeNum(status?.err));
                    const percent = total > 0 ? Math.floor((processed / total) * 100) : Math.max(0, safeNum(status?.percent));

                    setText('progressCount', String(processed));
                    setText('progressTotal', String(total));
                    setText('progressOk', String(ok));
                    setText('progressErr', String(err));
                    setText('progressPercent', `${percent}%`);
                    setBar(percent);

                    const current = status?.current
                        ? (typeof status.current === 'string' ? status.current : (status.current?.name || 'Processando...'))
                        : 'Processando...';
                    setText('progressCurrentName', current);

                    let statusLabel = 'Em execução';
                    if (st === 'done') statusLabel = 'Concluído';
                    if (st === 'failed') statusLabel = 'Falhou';
                    if (st === 'canceled') statusLabel = 'Cancelado';
                    setText('progressStatusLabel', statusLabel);

                    const startedAt = status?.started_at ? new Date(status.started_at) : null;
                    const elapsedSec = startedAt ? Math.max(1, (Date.now() - startedAt.getTime()) / 1000) : 0;
                    const speed = elapsedSec > 0 ? (processed / elapsedSec) : 0;
                    const etaSec = speed > 0 && total > processed ? ((total - processed) / speed) : NaN;
                    setText('progressSpeed', speed > 0 ? `${speed.toFixed(2)} itens/s` : '-- itens/s');
                    setText('progressETA', `ETA: ${fmtEta(etaSec)}`);

                    if (['running', 'queued', 'pending', 'syncing'].includes(st) && !window._npsProgressClosedByUser) {
                        if (typeof openProgress === 'function') openProgress();
                    }

                    if (st === 'done') {
                        setTimeout(() => window.location.reload(), 1400);
                    }
                };
            }

            function initCloudVerifyActions() {
                const allForm = document.getElementById('verifyCloudAllForm');

                allForm?.addEventListener('submit', async function (e) {
                    e.preventDefault();
                    const form = this;

                    const result = await Swal.fire({
                        title: '{{ __('Iniciar verificação completa?') }}',
                        text: '{{ __('A verificação será executada em background com paginação e você poderá acompanhar o progresso.') }}',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: '{{ __('Sim, iniciar') }}',
                        cancelButtonText: '{{ __('Cancelar') }}',
                    });

                    if (!result.isConfirmed) return;

                    try {
                        const body = new URLSearchParams(new FormData(form));
                        const res = await fetch(form.action, {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                                'Accept': 'application/json',
                                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                            },
                            body,
                            credentials: 'same-origin',
                        });

                        if (!res.ok) throw new Error('request_failed');
                        const data = await res.json();

                        if (!data?.job_id) throw new Error('missing_job_id');

                        if (window.NPS?.clearProgressUI) window.NPS.clearProgressUI();
                        if (typeof openProgress === 'function') openProgress();
                        if (window.NPS?.startOrResumePolling) window.NPS.startOrResumePolling(data.job_id);

                        toastr.success(data.message || '{{ __('Verificação iniciada em background.') }}');
                    } catch (err) {
                        console.error(err);
                        toastr.warning('{{ __('Não foi possível iniciar via AJAX. Enviando formulário padrão...') }}');
                        form.submit();
                    }
                });
            }

            function init() {
                wirePickers('saveUploadFormTop', 'saveFileTop', 'btnPickZipTop');
                wirePickers('saveUploadFormEmpty', 'saveFileEmpty', 'btnPickZipEmpty');
                enableTooltips();
                initFilterSort();
                initDensity();
                setupProgressBindings();
                initCloudVerifyActions();
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', init, { once: true });
            } else {
                init();
            }
        })();
    </script>
@endsection
