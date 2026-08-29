@extends('layouts.admin')

@section('title', 'Financeiro / Custos e Transparência')
@section('breadcrumb', 'Financeiro')

@section('content')
    @php
        $costs = (array) (($costBreakdown['components'] ?? []));
        $costTotal = (float) (($costBreakdown['total'] ?? 0));
        $snapshot = (array) ($donationSnapshot ?? []);
        $historySummary = (array) (($annualHistory['summary'] ?? []));
        $recentCostSnapshots = $recentCostSnapshots ?? collect();
        $lockMonthOptions = collect([$snapshot['month_key'] ?? now()->format('Y-m')])
            ->merge($recentCostSnapshots->pluck('month_key'))
            ->merge([now()->subMonth()->format('Y-m')])
            ->filter()
            ->unique()
            ->sortDesc()
            ->values();
        $fmtSignedMoney = static function (float $value): string {
            $abs = number_format(abs($value), 2, ',', '.');
            if ($value < 0) return '-R$ ' . $abs;
            if ($value > 0) return '+R$ ' . $abs;
            return 'R$ ' . $abs;
        };
        $carryoverDisplay = -1 * (float) ($snapshot['carryover_in'] ?? 0);
        $carryoverClass = $carryoverDisplay < 0 ? 'text-danger' : ($carryoverDisplay > 0 ? 'text-success' : '');
        $carryoverLabel = $carryoverDisplay < 0 ? 'Déficit transportado' : ($carryoverDisplay > 0 ? 'Superávit transportado' : 'Saldo transportado');

        $costLabels = [
            'storage' => 'Storage',
            'egress' => 'Egress/Banda',
            'vps' => 'VPS/Infra',
            'maintenance' => 'Manutenção',
            'support' => 'Suporte',
        ];
        $premiumProviderLabels = [
            'b2' => 'Backblaze B2 (b2)',
        ];
        $selectedPremiumProviders = collect(old('premium_enabled_providers', $premiumProvidersEnabled ?? ['b2']))
            ->map(fn($provider) => strtolower(trim((string) $provider)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    @endphp

    <style>
        .admin-settings-actions {
            display: grid;
            gap: .5rem;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .admin-settings-actions .btn {
            min-height: 40px;
        }
        @media (max-width: 991.98px) {
            .admin-settings-actions {
                grid-template-columns: 1fr;
            }
        }
    </style>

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

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Meta atual (mês)') }}</small>
                    <h4 class="fw-bold mb-1">R$ {{ number_format((float) ($snapshot['target_display'] ?? 0), 2, ',', '.') }}</h4>
                    <p class="mb-0 text-muted">{{ __('Arrecadado:') }} R$ {{ number_format((float) ($snapshot['raised'] ?? 0), 2, ',', '.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Apoiadores no mês') }}</small>
                    <h4 class="fw-bold mb-1">{{ number_format((int) ($snapshot['supporters'] ?? 0), 0, ',', '.') }}</h4>
                    <p class="mb-0 text-muted">{{ __('Progresso:') }} {{ number_format((float) ($snapshot['progress_percent'] ?? 0), 2, ',', '.') }}%</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Arrecadado no ano') }}</small>
                    <h4 class="fw-bold mb-1">R$ {{ number_format((float) ($historySummary['raised_total'] ?? 0), 2, ',', '.') }}</h4>
                    <p class="mb-0 text-muted">{{ __('Meta+carryover:') }} R$ {{ number_format((float) ($historySummary['goal_with_carryover_total'] ?? 0), 2, ',', '.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ $carryoverLabel }}</small>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        @if($carryoverDisplay < 0)
                            <span class="badge bg-danger">{{ __('Déficit') }}</span>
                        @elseif($carryoverDisplay > 0)
                            <span class="badge bg-success">{{ __('Superávit') }}</span>
                        @else
                            <span class="badge bg-secondary">{{ __('Neutro') }}</span>
                        @endif
                        <h4 class="fw-bold mb-0 {{ $carryoverClass }}">{{ $fmtSignedMoney((float) $carryoverDisplay) }}</h4>
                    </div>
                    <p class="mb-0 text-muted">{{ $snapshot['carryover_note'] ?? 'Sem saldo transportado no mês.' }}</p>
                </div>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.update') }}" class="row g-3">
        @csrf

        <div class="col-12 col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white border-0">
                    <h5 class="mb-0">{{ __('Custos mensais e meta transparente') }}</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted small mb-1">{{ __('A meta mensal exibida no site é a soma dos custos abaixo.') }}</p>
                    <p class="text-muted small">{{ __('Somente o mês atual é editável. Meses anteriores são fechados e ficam fixos no histórico.') }}</p>
                    <div class="row g-3">
                        @foreach($costLabels as $key => $label)
                            <div class="col-12 col-md-6">
                                <label class="form-label" for="donation_cost_{{ $key }}">{{ $label }} (R$)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    class="form-control"
                                    id="donation_cost_{{ $key }}"
                                    name="donation_cost_{{ $key }}"
                                    value="{{ old('donation_cost_' . $key, $settings['donation_cost_' . $key] ?? $costs[$key] ?? 0) }}"
                                >
                            </div>
                        @endforeach
                    </div>

                    <hr>

                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="donation_initial_carryover">{{ __('Saldo inicial transportado (R$)') }}</label>
                            <input
                                type="number"
                                step="0.01"
                                class="form-control"
                                id="donation_initial_carryover"
                                name="donation_initial_carryover"
                                value="{{ old('donation_initial_carryover', $settings['donation_initial_carryover'] ?? 0) }}"
                            >
                            <small class="text-muted">{{ __('Use negativo para superávit inicial e positivo para déficit inicial.') }}</small>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="donation_carryover_start_ym">{{ __('Início do carryover (YYYY-MM)') }}</label>
                            <input
                                type="text"
                                class="form-control"
                                id="donation_carryover_start_ym"
                                name="donation_carryover_start_ym"
                                placeholder="{{ now()->format('Y-m') }}"
                                value="{{ old('donation_carryover_start_ym', $settings['donation_carryover_start_ym'] ?? now()->startOfYear()->format('Y-m')) }}"
                            >
                        </div>
                    </div>

                    <div class="mt-3 p-3 border rounded-3 bg-light">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-muted">{{ __('Meta base calculada') }}</span>
                            <strong>R$ {{ number_format($costTotal, 2, ',', '.') }}</strong>
                        </div>
                    </div>

                    <hr>

                    <h6 class="fw-bold mb-2">{{ __('Fallback comunitário para B2 (regra interna)') }}</h6>
                    <p class="text-muted small mb-3">
                        {{ __('Quando a fonte comunitária estiver indisponível, o sistema pode tentar fallback automático em B2 para títulos populares.') }}
                    </p>

                    <div class="row g-3">
                        <div class="col-12">
                            <input type="hidden" name="community_b2_fallback_enabled" value="0">
                            <div class="form-check form-switch">
                                <input class="form-check-input"
                                       type="checkbox"
                                       id="community_b2_fallback_enabled"
                                       name="community_b2_fallback_enabled"
                                       value="1"
                                       @checked(old('community_b2_fallback_enabled', (string) ($settings['community_b2_fallback_enabled'] ?? '1')) === '1')>
                                <label class="form-check-label" for="community_b2_fallback_enabled">
                                    {{ __('Habilitar fallback comunitário -> B2') }}
                                </label>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="community_b2_fallback_min_downloads">{{ __('Mínimo de downloads') }}</label>
                            <input type="number"
                                   min="0"
                                   step="1"
                                   class="form-control"
                                   id="community_b2_fallback_min_downloads"
                                   name="community_b2_fallback_min_downloads"
                                   value="{{ old('community_b2_fallback_min_downloads', $settings['community_b2_fallback_min_downloads'] ?? 180) }}">
                            <small class="text-muted">{{ __('Fallback por popularidade quando o título atingir este número de downloads.') }}</small>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="community_b2_fallback_keywords">{{ __('Palavras-chave populares (uma por linha)') }}</label>
                            <textarea class="form-control"
                                      id="community_b2_fallback_keywords"
                                      name="community_b2_fallback_keywords"
                                      rows="6"
                                      placeholder="mario&#10;zelda&#10;pokemon">{{ old('community_b2_fallback_keywords', $settings['community_b2_fallback_keywords'] ?? '') }}</textarea>
                            <small class="text-muted">{{ __('Se o título contiver uma dessas palavras, já é elegível ao fallback quando a fonte comunitária estiver indisponível.') }}</small>
                        </div>
                    </div>

                    <hr>

                    <h6 class="fw-bold mb-2">{{ __('Providers premium ativos') }}</h6>
                    <p class="text-muted small mb-3">
                        {{ __('Marque quais providers premium o sistema pode usar em runtime para fallback e mirrors premium.') }}
                    </p>
                    <div class="row g-2">
                        @foreach(($premiumProvidersAvailable ?? []) as $provider)
                            @php $provider = strtolower((string) $provider); @endphp
                            <div class="col-12 col-md-6">
                                <label class="form-check border rounded-3 px-3 py-2 d-flex align-items-center gap-2">
                                    <input
                                        class="form-check-input mt-0"
                                        type="checkbox"
                                        name="premium_enabled_providers[]"
                                        value="{{ $provider }}"
                                        @checked(in_array($provider, $selectedPremiumProviders, true))
                                    >
                                    <span>{{ $premiumProviderLabels[$provider] ?? strtoupper($provider) }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <small class="text-muted d-block mt-2">{{ __('Se nenhum for marcado, o sistema mantém automaticamente o B2.') }}</small>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5 d-flex flex-column gap-3">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body">
                    <h6 class="fw-bold mb-2">{{ __('Escopo desta área') }}</h6>
                    <p class="small text-muted mb-3">{{ __('Esta página trata apenas de custos, metas e fixação histórica financeira.') }}</p>
                    <a href="{{ route('admin.infra.storage') }}" class="btn btn-outline-secondary w-100">
                        {{ __('Abrir Storage & Imports') }}
                    </a>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body">
                    <h6 class="fw-bold mb-2">{{ __('Ações rápidas') }}</h6>
                    <div class="admin-settings-actions" style="grid-template-columns: 1fr;">
                        <button type="submit" class="btn btn-primary btn-lg w-100">{{ __('Salvar configurações') }}</button>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body">
                    <h6 class="fw-bold mb-2">{{ __('Fechar mês manualmente') }}</h6>
                    <p class="small text-muted mb-2">{{ __('Use apenas em exceções. Após fechar, o mês fica fixo no histórico.') }}</p>
                    <form method="POST" action="{{ route('admin.settings.lock-month') }}" onsubmit="return confirm('Confirma o fechamento manual do mês selecionado?');">
                        @csrf
                        <div class="input-group">
                            <select class="form-select" name="month_key" required>
                                @foreach($lockMonthOptions as $monthKey)
                                    <option value="{{ $monthKey }}">{{ $monthKey }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-outline-danger">{{ __('Fechar') }}</button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </form>

    <div class="card border-0 shadow-sm rounded-4 mt-4">
        <div class="card-header bg-white border-0">
            <h5 class="mb-0">{{ __('Snapshots de custos por mês (fixação histórica)') }}</h5>
        </div>
        <div class="card-body">
            <div class="d-none d-lg-block table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>{{ __('Mês') }}</th>
                            <th class="text-end">{{ __('Storage') }}</th>
                            <th class="text-end">{{ __('Egress') }}</th>
                            <th class="text-end">{{ __('VPS') }}</th>
                            <th class="text-end">{{ __('Manutenção') }}</th>
                            <th class="text-end">{{ __('Suporte') }}</th>
                            <th class="text-end">{{ __('Meta base') }}</th>
                            <th>{{ __('Status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentCostSnapshots as $row)
                            <tr>
                                <td>{{ $row->month_key }}</td>
                                <td class="text-end">R$ {{ number_format((float) $row->storage, 2, ',', '.') }}</td>
                                <td class="text-end">R$ {{ number_format((float) $row->egress, 2, ',', '.') }}</td>
                                <td class="text-end">R$ {{ number_format((float) $row->vps, 2, ',', '.') }}</td>
                                <td class="text-end">R$ {{ number_format((float) $row->maintenance, 2, ',', '.') }}</td>
                                <td class="text-end">R$ {{ number_format((float) $row->support, 2, ',', '.') }}</td>
                                <td class="text-end"><strong>R$ {{ number_format((float) $row->base_goal, 2, ',', '.') }}</strong></td>
                                <td>
                                    @if($row->is_locked)
                                        <span class="badge bg-secondary">{{ __('Fechado/Fixo') }}</span>
                                    @else
                                        <span class="badge bg-success">{{ __('Mês atual (editável)') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-3">{{ __('Sem snapshots ainda.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-lg-none">
                @forelse($recentCostSnapshots as $row)
                    <div class="border rounded-3 p-3 mb-2">
                        <div class="d-flex justify-content-between mb-1">
                            <strong>{{ $row->month_key }}</strong>
                            @if($row->is_locked)
                                <span class="badge bg-secondary">{{ __('Fixo') }}</span>
                            @else
                                <span class="badge bg-success">{{ __('Atual') }}</span>
                            @endif
                        </div>
                        <small class="text-muted d-block">{{ __('Meta base:') }} R$ {{ number_format((float) $row->base_goal, 2, ',', '.') }}</small>
                        <small class="text-muted d-block">Storage R$ {{ number_format((float) $row->storage, 2, ',', '.') }} | Egress R$ {{ number_format((float) $row->egress, 2, ',', '.') }}</small>
                        <small class="text-muted d-block">VPS R$ {{ number_format((float) $row->vps, 2, ',', '.') }} | Manut. R$ {{ number_format((float) $row->maintenance, 2, ',', '.') }} | Suporte R$ {{ number_format((float) $row->support, 2, ',', '.') }}</small>
                    </div>
                @empty
                    <div class="text-muted small">{{ __('Sem snapshots ainda.') }}</div>
                @endforelse
            </div>
        </div>
    </div>

@endsection
