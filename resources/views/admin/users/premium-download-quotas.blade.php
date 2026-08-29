@extends('layouts.admin')

@section('title', 'Cotas de Download Premium')
@section('breadcrumb', 'Admin / Cotas Premium')

@section('content')
    @php
        $fairUseEnabled = (bool) config('bandwidth.fair_use.enabled', true);
        $fairUseNumerator = max(0, (int) config('bandwidth.fair_use.quota_numerator', 1));
        $fairUseDenominator = max(1, (int) config('bandwidth.fair_use.quota_denominator', 10));
        $fairUseLabel = $fairUseEnabled ? "{$fairUseNumerator}/{$fairUseDenominator}" : '1/1';
        $formatBytes = static function ($bytes) {
            $bytes = (float) $bytes;
            $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
            $power = $bytes > 0 ? min((int) floor(log($bytes, 1024)), count($units) - 1) : 0;
            $value = $bytes > 0 ? ($bytes / (1024 ** $power)) : 0;
            return number_format($value, $power === 0 ? 0 : 2, ',', '.') . ' ' . $units[$power];
        };

        $sortUrl = static function (string $column) use ($sort, $direction) {
            $next = $sort === $column && $direction === 'asc' ? 'desc' : 'asc';
            return request()->fullUrlWithQuery(['sort' => $column, 'direction' => $next]);
        };

        $fmtDate = static function ($value, string $format = 'd/m/Y H:i') {
            if (empty($value)) {
                return '—';
            }

            try {
                return \Illuminate\Support\Carbon::parse($value)->format($format);
            } catch (\Throwable) {
                return '—';
            }
        };

        $usagePctTotal = ((int) ($summary->total_quota_limit ?? 0) > 0)
            ? round(((int) ($summary->total_quota_used ?? 0) / (int) $summary->total_quota_limit) * 100, 2)
            : 0;
        $totalPotentialMonthlyTb = ((int) ($totalPotentialMonthlyBytes ?? 0)) / (1024 ** 4);
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 mb-3">
        <div>
            <h3 class="mb-1">{{ __('Relatório de Cotas de Download Mensais (Premium)') }}</h3>
            <p class="text-muted mb-0">
                {{ __('Janela analisada:') }} <strong>{{ $windowKey }}</strong>
                ({{ $monthStart->format('d/m/Y') }} a {{ $monthEnd->format('d/m/Y') }})
            </p>
        </div>
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label mb-1" for="window">{{ __('Mês') }}</label>
                <select class="form-select" id="window" name="window">
                    @foreach($windowOptions as $key => $label)
                        <option value="{{ $key }}" @selected($windowKey === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-5">
                <label class="form-label mb-1" for="search">{{ __('Buscar usuário') }}</label>
                <input type="text" class="form-control" id="search" name="search" value="{{ $search }}" placeholder="{{ __('Nome, e-mail, username ou ID') }}">
            </div>
            <div class="col-md-2 d-grid">
                <button type="submit" class="btn btn-primary">{{ __('Filtrar') }}</button>
            </div>
        </form>
    </div>

    <div class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-body">
            <h6 class="mb-2">{{ __('Rebalancear Cotas por Egress Disponível') }}</h6>
            <p class="text-muted mb-3">
                {{ __('Usa egress do mês (todos os') }} <code>download_grants</code> {{ __(') e redistribui por peso de suporte (12m). Você pode definir egress alvo total, somar egress extra, ou informar manualmente o ciclo do B2 (ex: franquia renova dia 7).') }}
            </p>
            <form method="get" class="row g-2 align-items-end mb-3">
                <input type="hidden" name="window" value="{{ $windowKey }}">
                <input type="hidden" name="search" value="{{ $search }}">
                <input type="hidden" name="sort" value="{{ $sort }}">
                <input type="hidden" name="direction" value="{{ $direction }}">
                <div class="col-md-3">
                    <label class="form-label mb-1" for="preview_target_egress_gb">{{ __('Preview: egress alvo (GB)') }}</label>
                    <input type="number" step="0.01" min="0" class="form-control" id="preview_target_egress_gb" name="preview_target_egress_gb" value="{{ old('preview_target_egress_gb', $rebalancePreview['target_egress_gb']) }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1" for="preview_extra_egress_gb">{{ __('Preview: egress extra (GB)') }}</label>
                    <input type="number" step="0.01" min="0" class="form-control" id="preview_extra_egress_gb" name="preview_extra_egress_gb" value="{{ old('preview_extra_egress_gb', $rebalancePreview['extra_egress_gb']) }}">
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-outline-primary">{{ __('Atualizar Simulação') }}</button>
                </div>
            </form>
            <div class="row g-2 mb-3">
                <div class="col-md-3"><small class="text-muted d-block">{{ __('Egress observado (mês)') }}</small><strong>{{ $formatBytes((int) ($rebalancePreview['observed_month_egress_bytes'] ?? 0)) }}</strong></div>
                <div class="col-md-3"><small class="text-muted d-block">{{ __('Pool alvo efetivo') }}</small><strong>{{ $formatBytes((int) ($rebalancePreview['effective_target_bytes'] ?? 0)) }}</strong></div>
                <div class="col-md-2"><small class="text-muted d-block">{{ __('Elegíveis') }}</small><strong>{{ number_format((int) ($rebalancePreview['eligible_users'] ?? 0), 0, ',', '.') }}</strong></div>
                <div class="col-md-2"><small class="text-muted d-block">{{ __('Piso (uso atual)') }}</small><strong>{{ $formatBytes((int) ($rebalancePreview['floor_bytes_total'] ?? 0)) }}</strong></div>
                <div class="col-md-2"><small class="text-muted d-block">{{ __('Média prevista/user') }}</small><strong>{{ $formatBytes((int) ($rebalancePreview['projected_avg_bytes_per_user'] ?? 0)) }}</strong></div>
            </div>
            <form method="post" action="{{ route('admin.premium-download-quotas.rebalance') }}" class="row g-2 align-items-end">
                @csrf
                <input type="hidden" name="window" value="{{ $windowKey }}">
                <div class="col-md-3">
                    <label class="form-label mb-1" for="b2_monthly_budget_tb">{{ __('B2 franquia mensal (TB)') }}</label>
                    <input type="number" step="0.01" min="0" class="form-control" id="b2_monthly_budget_tb" name="b2_monthly_budget_tb" value="{{ old('b2_monthly_budget_tb') }}" placeholder="{{ __('Ex: 60') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1" for="b2_current_egress_tb">{{ __('B2 egress atual usado (TB)') }}</label>
                    <input type="number" step="0.01" min="0" class="form-control" id="b2_current_egress_tb" name="b2_current_egress_tb" value="{{ old('b2_current_egress_tb') }}" placeholder="{{ __('Ex: 20') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1" for="target_egress_gb">{{ __('Egress alvo total (GB)') }}</label>
                    <input type="number" step="0.01" min="0" class="form-control" id="target_egress_gb" name="target_egress_gb" value="{{ old('target_egress_gb', $rebalancePreview['target_egress_gb']) }}" placeholder="{{ __('Ex: 800') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1" for="extra_egress_gb">{{ __('Egress extra (GB)') }}</label>
                    <input type="number" step="0.01" min="0" class="form-control" id="extra_egress_gb" name="extra_egress_gb" value="{{ old('extra_egress_gb', $rebalancePreview['extra_egress_gb']) }}">
                </div>
                <div class="col-md-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="reset_usage" id="reset_usage" value="1" checked>
                        <label class="form-check-label" for="reset_usage">{{ __('Resetar uso') }}</label>
                    </div>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" name="dry_run" id="dry_run" value="1">
                        <label class="form-check-label" for="dry_run">{{ __('Dry-run') }}</label>
                    </div>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" name="notify_push" id="notify_push" value="1" checked>
                        <label class="form-check-label" for="notify_push">{{ __('Enviar push no site') }}</label>
                    </div>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" name="announce_mural" id="announce_mural" value="1" checked>
                        <label class="form-check-label" for="announce_mural">{{ __('Publicar anúncio no mural') }}</label>
                    </div>
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-warning">{{ __('Executar Rebalanceamento') }}</button>
                </div>
            </form>
            <small class="text-muted d-block mt-2">
                {{ __('Se você preencher os dois campos de B2 (franquia e usado), eles terão prioridade e o sistema calcula automaticamente a sobra do ciclo.') }}
            </small>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Premium ativos') }}</small>
                    <h3 class="fw-bold mb-1">{{ number_format((int) ($summary->premium_users ?? 0), 0, ',', '.') }}</h3>
                    <p class="mb-0 text-muted">{{ __('Base elegível por doação nos últimos 12 meses.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Com janela de cota') }}</small>
                    <h3 class="fw-bold mb-1">{{ number_format((int) ($summary->users_with_quota_window ?? 0), 0, ',', '.') }}</h3>
                    <p class="mb-0 text-muted">{{ __('Usuários com registro em') }} <code>usage_windows</code> {{ __('no mês.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Uso total da cota') }}</small>
                    <h3 class="fw-bold mb-1">{{ $formatBytes((int) ($summary->total_quota_used ?? 0)) }}</h3>
                    <p class="mb-0 text-muted">{{ $usagePctTotal }}% de {{ $formatBytes((int) ($summary->total_quota_limit ?? 0)) }} {{ __('(uso real 1:1).') }}</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Downloads no mês') }}</small>
                    <h3 class="fw-bold mb-1">{{ number_format((int) ($summary->total_downloads_month ?? 0), 0, ',', '.') }}</h3>
                    <p class="mb-0 text-muted">{{ $formatBytes((int) ($summary->total_bytes_accounted_month ?? 0)) }} {{ __('baixados (real).') }}</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Potencial mensal total') }}</small>
                    <h3 class="fw-bold mb-1">{{ number_format($totalPotentialMonthlyTb, 2, ',', '.') }} TB</h3>
                    <p class="mb-0 text-muted">{{ __('Se todos os premium baixarem 100% da cota do plano no mês.') }}</p>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-6">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Downloads totais (desde sempre)') }}</small>
                    <h3 class="fw-bold mb-1">{{ number_format((int) ($summary->total_downloads_all_time ?? 0), 0, ',', '.') }}</h3>
                    <p class="mb-0 text-muted">{{ $formatBytes((int) ($summary->total_bytes_accounted_all_time ?? 0)) }} {{ __('baixados (real) no histórico.') }}</p>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-header border-0 bg-white">
            <div class="d-flex align-items-center justify-content-between">
                <h5 class="mb-0">{{ __('Usuários Premium: Cota Mensal e Grants') }}</h5>
                <small class="text-muted">{{ number_format($rows->total(), 0, ',', '.') }} {{ __('usuários') }}</small>
            </div>
        </div>
        <div class="table-responsive d-none d-lg-block">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th><a href="{{ $sortUrl('name') }}">{{ __('Usuário') }}</a></th>
                        <th><a href="{{ $sortUrl('support_total_12m') }}">{{ __('Doação 12m') }}</a></th>
                        <th><a href="{{ $sortUrl('quota_limit') }}">{{ __('Cota') }}</a></th>
                        <th><a href="{{ $sortUrl('quota_used') }}">{{ __('Uso (Cota)') }}</a></th>
                        <th><a href="{{ $sortUrl('quota_remaining') }}">{{ __('Restante') }}</a></th>
                        <th><a href="{{ $sortUrl('downloads_count_month') }}">{{ __('Downloads (mês)') }}</a></th>
                        <th><a href="{{ $sortUrl('downloads_count_total') }}">{{ __('Downloads (total)') }}</a></th>
                        <th><a href="{{ $sortUrl('bytes_accounted_month') }}">{{ __('Bytes baixados (mês)') }}</a></th>
                        <th><a href="{{ $sortUrl('bytes_accounted_total') }}">{{ __('Bytes baixados (total)') }}</a></th>
                        <th>{{ __('Status grants (mês)') }}</th>
                        <th><a href="{{ $sortUrl('last_download_at_month') }}">{{ __('Últ. download (mês)') }}</a></th>
                        <th><a href="{{ $sortUrl('last_download_at_total') }}">{{ __('Últ. download (total)') }}</a></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td>
                                <strong>{{ $row->name ?: $row->username ?: __('Sem nome') }}</strong><br>
                                <small class="text-muted">ID {{ $row->id }} | {{ $row->email }}</small>
                            </td>
                            <td>
                                R$ {{ number_format((float) $row->support_total_12m, 2, ',', '.') }}<br>
                                <small class="text-muted">{{ __('Última:') }} {{ $fmtDate($row->premium_last_paid_at, 'd/m/Y') }}</small>
                            </td>
                            <td>{{ $formatBytes((int) $row->quota_limit) }}</td>
                            <td>
                                {{ $formatBytes((int) $row->quota_used) }}<br>
                                <small class="text-muted">{{ number_format((float) $row->quota_usage_pct, 2, ',', '.') }}%</small>
                            </td>
                            <td>{{ $formatBytes((int) $row->quota_remaining) }}</td>
                            <td>
                                {{ number_format((int) $row->downloads_count_month, 0, ',', '.') }}<br>
                                <small class="text-muted">{{ number_format((int) $row->devices_count_month, 0, ',', '.') }} {{ __('dispositivo(s)') }}</small>
                            </td>
                            <td>{{ number_format((int) $row->downloads_count_total, 0, ',', '.') }}</td>
                            <td>
                                {{ $formatBytes((int) $row->bytes_accounted_month) }}<br>
                                <small class="text-muted">{{ __('Previsto:') }} {{ $formatBytes((int) $row->bytes_expected_month) }}</small>
                            </td>
                            <td>{{ $formatBytes((int) $row->bytes_accounted_total) }}</td>
                            <td>
                                <span class="badge bg-success me-1">C {{ (int) $row->completed_count }}</span>
                                <span class="badge bg-info me-1">A {{ (int) $row->active_count }}</span>
                                <span class="badge bg-secondary me-1">I {{ (int) $row->issued_count }}</span>
                                <span class="badge bg-warning text-dark">E {{ (int) $row->expired_count }}</span>
                            </td>
                            <td>{{ $fmtDate($row->last_download_at_month) }}</td>
                            <td>
                                {{ $fmtDate($row->last_download_at_total) }}<br>
                                <small class="text-muted">{{ __('Login:') }} {{ $fmtDate($row->last_login_at) }}</small>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="12" class="text-center py-4 text-muted">{{ __('Nenhum usuário premium encontrado para os filtros.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="d-lg-none p-3">
            @forelse($rows as $row)
                <div class="card border rounded-4 mb-3 shadow-sm">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <h6 class="mb-0">{{ $row->name ?: $row->username ?: __('Sem nome') }}</h6>
                                <small class="text-muted">ID {{ $row->id }} | {{ $row->email }}</small>
                            </div>
                            <span class="badge bg-primary">{{ number_format((float) $row->quota_usage_pct, 2, ',', '.') }}%</span>
                        </div>
                        <div class="row g-2 small">
                            <div class="col-6"><strong>{{ __('Doação 12m:') }}</strong><br>R$ {{ number_format((float) $row->support_total_12m, 2, ',', '.') }}</div>
                            <div class="col-6"><strong>{{ __('Última doação:') }}</strong><br>{{ $fmtDate($row->premium_last_paid_at, 'd/m/Y') }}</div>
                            <div class="col-6"><strong>{{ __('Cota:') }}</strong><br>{{ $formatBytes((int) $row->quota_limit) }}</div>
                            <div class="col-6"><strong>{{ __('Usado (cota):') }}</strong><br>{{ $formatBytes((int) $row->quota_used) }}</div>
                            <div class="col-6"><strong>{{ __('Restante:') }}</strong><br>{{ $formatBytes((int) $row->quota_remaining) }}</div>
                            <div class="col-6"><strong>{{ __('Downloads (mês):') }}</strong><br>{{ number_format((int) $row->downloads_count_month, 0, ',', '.') }} ({{ number_format((int) $row->devices_count_month, 0, ',', '.') }} disp.)</div>
                            <div class="col-6"><strong>{{ __('Downloads (total):') }}</strong><br>{{ number_format((int) $row->downloads_count_total, 0, ',', '.') }}</div>
                            <div class="col-6"><strong>{{ __('Baixado mês:') }}</strong><br>{{ $formatBytes((int) $row->bytes_accounted_month) }}</div>
                            <div class="col-6"><strong>{{ __('Baixado total:') }}</strong><br>{{ $formatBytes((int) $row->bytes_accounted_total) }}</div>
                            <div class="col-6"><strong>{{ __('Últ. download (mês):') }}</strong><br>{{ $fmtDate($row->last_download_at_month) }}</div>
                            <div class="col-6"><strong>{{ __('Últ. download (total):') }}</strong><br>{{ $fmtDate($row->last_download_at_total) }}</div>
                            <div class="col-12">
                                <strong>{{ __('Status grants (mês):') }}</strong>
                                <span class="badge bg-success ms-1">C {{ (int) $row->completed_count }}</span>
                                <span class="badge bg-info ms-1">A {{ (int) $row->active_count }}</span>
                                <span class="badge bg-secondary ms-1">I {{ (int) $row->issued_count }}</span>
                                <span class="badge bg-warning text-dark ms-1">E {{ (int) $row->expired_count }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="text-center py-3 text-muted">{{ __('Nenhum usuário premium encontrado para os filtros.') }}</div>
            @endforelse
        </div>
        <div class="card-footer d-flex justify-content-end">
            {{ $rows->links() }}
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-header border-0 bg-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">{{ __('Ranking de Doadores (Total Histórico)') }}</h5>
            <small class="text-muted">{{ __('Top 30 por total acumulado desde sempre') }}</small>
        </div>
        <div class="table-responsive d-none d-lg-block">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>{{ __('Usuário') }}</th>
                        <th>{{ __('Email') }}</th>
                        <th class="text-end">{{ __('Total doado') }}</th>
                        <th>{{ __('Qtd. doações') }}</th>
                        <th>{{ __('Última doação') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($donorRanking as $index => $donor)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td><strong>{{ $donor->name }}</strong><br><small class="text-muted">ID {{ $donor->user_id }}</small></td>
                            <td>{{ $donor->email }}</td>
                            <td class="text-end">R$ {{ number_format((float) $donor->total_donated, 2, ',', '.') }}</td>
                            <td>{{ number_format((int) $donor->donations_count, 0, ',', '.') }}</td>
                            <td>{{ $fmtDate($donor->last_paid_at) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">{{ __('Ainda não há doações aprovadas vinculadas a usuários.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="d-lg-none p-3">
            @forelse($donorRanking as $index => $donor)
                <div class="card border rounded-4 mb-3 shadow-sm">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <h6 class="mb-0">#{{ $index + 1 }} {{ $donor->name }}</h6>
                                <small class="text-muted">ID {{ $donor->user_id }} | {{ $donor->email }}</small>
                            </div>
                            <span class="badge bg-success">R$ {{ number_format((float) $donor->total_donated, 2, ',', '.') }}</span>
                        </div>
                        <div class="row g-2 mt-1 small">
                            <div class="col-6"><strong>{{ __('Doações:') }}</strong><br>{{ number_format((int) $donor->donations_count, 0, ',', '.') }}</div>
                            <div class="col-6"><strong>{{ __('Última:') }}</strong><br>{{ $fmtDate($donor->last_paid_at) }}</div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="text-center py-3 text-muted">{{ __('Ainda não há doações aprovadas vinculadas a usuários.') }}</div>
            @endforelse
        </div>
    </div>
@endsection
