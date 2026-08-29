@extends('layouts.admin')

@section('title', 'Relatório de Doadores / Pagantes')
@section('breadcrumb', 'Donativos')

@section('content')
    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Doadores únicos') }}</small>
                    <h3 class="fw-bold">{{ number_format($totalDonors, 0, ',', '.') }}</h3>
                    <p class="mb-0 text-muted">{{ __('Conversão geral:') }} <strong>{{ $conversionRate }}%</strong> {{ __('da base total de') }} {{ number_format($totalUsers, 0, ',', '.') }} {{ __('usuários.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Total arrecadado') }}</small>
                    <h3 class="fw-bold">R$ {{ number_format($totalAmount, 2, ',', '.') }}</h3>
                    <p class="mb-0 text-muted">{{ number_format($totalPayments, 0, ',', '.') }} {{ __('transações aprovadas.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('ALI (R$ / doador)') }}</small>
                    <h3 class="fw-bold">R$ {{ number_format($ali, 2, ',', '.') }}</h3>
                    <p class="mb-0 text-muted">{{ __('Média de receita por doador único.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Premium elegível 12m') }}</small>
                    <h3 class="fw-bold">{{ number_format($annualPlanDonors, 0, ',', '.') }}</h3>
                    <p class="mb-0 text-muted">{{ __('Base com R$') }} {{ number_format((float) $annualSupportThreshold, 2, ',', '.') }}{{ __('+ nos últimos 12 meses. Cobertura:') }} {{ $annualPlanCoverage }}{{ __('% | conversão:') }} {{ $annualPlanConversion }}%.</p>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6 col-lg-3">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body text-center">
                    <p class="text-muted mb-2">{{ __('Suportes últimos 30 dias') }}</p>
                    <h4 class="fw-bold mb-1">{{ number_format($supportersLast30Days, 0, ',', '.') }}</h4>
                    <small class="text-success">{{ __('Engajamento recente') }}</small>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body text-center">
                    <p class="text-muted mb-2">{{ __('Aportes R$') }} {{ number_format((float) $annualSupportThreshold, 2, ',', '.') }}+</p>
                    <h4 class="fw-bold mb-1">{{ number_format($annualPlanTransactions, 0, ',', '.') }}</h4>
                    <small class="text-muted">{{ __('Conta 50,00 como elegível ao corte mínimo.') }}</small>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body text-center">
                    <p class="text-muted mb-2">{{ __('Ticket médio') }}</p>
                    <h4 class="fw-bold mb-1">R$ {{ number_format($averageTicket, 2, ',', '.') }}</h4>
                    <small class="text-muted">{{ __('Receita por transação aprovada.') }}</small>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body text-center">
                    <p class="text-muted mb-2">{{ __('Receita últimos 30 dias') }}</p>
                    <h4 class="fw-bold mb-1">R$ {{ number_format($revenueLast30Days, 2, ',', '.') }}</h4>
                    <small class="text-muted">{{ number_format($repeatDonors, 0, ',', '.') }} {{ __('doadores recorrentes') }} | {{ number_format($microSupporters, 0, ',', '.') }} {{ __('ainda abaixo do premium.') }}</small>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-center">
                <div class="col-lg-4">
                    <p class="mb-1 text-uppercase text-muted small">{{ __('Funil financeiro') }}</p>
                    <h5 class="mb-1">{{ __('Usuário -> doador -> premium') }}</h5>
                    <p class="text-muted mb-0">{{ __('O painel agora separa aquisição, monetização e elegibilidade premium com base no acumulado real dos últimos 12 meses, não apenas em pagamentos exatos de 49,90.') }}</p>
                </div>
                <div class="col-lg-8">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="p-3 rounded-4 bg-light h-100">
                                <small class="text-muted text-uppercase d-block">{{ __('Base total') }}</small>
                                <strong class="fs-4">{{ number_format($totalUsers, 0, ',', '.') }}</strong>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 rounded-4 bg-light h-100">
                                <small class="text-muted text-uppercase d-block">{{ __('Doadores') }}</small>
                                <strong class="fs-4">{{ number_format($totalDonors, 0, ',', '.') }}</strong>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 rounded-4 bg-light h-100">
                                <small class="text-muted text-uppercase d-block">{{ __('Premium 12m') }}</small>
                                <strong class="fs-4">{{ number_format($annualPlanDonors, 0, ',', '.') }}</strong>
                            </div>
                        </div>
                    </div>
                    <div class="progress mt-3" role="progressbar" aria-label="{{ __('Conversão geral') }}" aria-valuenow="{{ (float) $conversionRate }}" aria-valuemin="0" aria-valuemax="100" style="height: 10px;">
                        <div class="progress-bar bg-primary" style="width: {{ min(100, (float) $conversionRate) }}%"></div>
                    </div>
                    <div class="progress mt-2" role="progressbar" aria-label="{{ __('Conversão premium') }}" aria-valuenow="{{ (float) $annualPlanCoverage }}" aria-valuemin="0" aria-valuemax="100" style="height: 10px;">
                        <div class="progress-bar bg-success" style="width: {{ min(100, (float) $annualPlanCoverage) }}%"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-header border-0 bg-white">
            <div class="d-flex align-items-center">
                <h5 class="mb-0">{{ __('Usuários Pagantes') }}</h5>
                <small class="text-muted ms-3">{{ number_format($donorRanking->total(), 0, ',', '.') }} {{ __('registros') }}</small>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-start">{{ __('Usuário') }}</th>
                        <th>{{ __('Email') }}</th>
                        <th>{{ __('Tier') }}</th>
                        <th class="text-end">{{ __('Total (R$)') }}</th>
                        <th class="text-end">{{ __('12m (R$)') }}</th>
                        <th>{{ __('Doações') }}</th>
                        <th>{{ __('Primeira') }}</th>
                        <th>{{ __('Última') }}</th>
                        <th>{{ __('Qualificação') }}</th>
                        <th>{{ __('Cert.') }}</th>
                        <th>{{ __('Último login') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($donorRanking as $donor)
                        <tr>
                            <td>
                                <strong>{{ $donor->name }}</strong><br>
                                <small class="text-muted">ID {{ $donor->user_id }}</small>
                            </td>
                            <td>{{ $donor->email }}</td>
                            <td>
                                <span class="badge {{ $donor->support_tier_class }}">{{ $donor->support_tier }}</span>
                                <small class="d-block text-muted mt-1">{{ ucfirst($donor->type) }}{{ $donor->plan ? ' / plano ' . $donor->plan : '' }}</small>
                            </td>
                            <td class="text-end">R$ {{ number_format($donor->total_amount, 2, ',', '.') }}</td>
                            <td class="text-end">R$ {{ number_format((float) ($donor->amount_last_12m ?? 0), 2, ',', '.') }}</td>
                            <td>{{ number_format($donor->donations_count, 0, ',', '.') }}</td>
                            <td>{{ optional($donor->first_paid_at)->format('d/m/Y') ?: '—' }}</td>
                            <td>{{ optional($donor->last_paid_at)->format('d/m/Y') ?: '—' }}</td>
                            <td>
                                <div>
                                    <span class="badge {{ $donor->paid_annual ? 'bg-success text-white' : 'bg-light text-muted' }}">
                                        {{ $donor->paid_annual ? __('Premium 12m') : __('Abaixo do corte') }}
                                    </span>
                                </div>
                                <small class="text-muted">{{ (int) ($donor->qualifying_payments ?? 0) }} {{ __('aporte(s) >=') }} {{ number_format((float) $annualSupportThreshold, 2, ',', '.') }}</small>
                            </td>
                            <td>
                                <span class="badge {{ $donor->is_certified ? 'bg-success text-white' : 'bg-warning text-dark' }}">
                                    {{ $donor->is_certified ? __('Sim') : __('Não') }}
                                </span>
                            </td>
                            <td>{{ optional($donor->last_login_at)->format('d/m/Y H:i') ?: __('Sem login') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex justify-content-between align-items-center">
            <div>
                <small class="text-muted">{{ __('Ordenado por total arrecadado. A coluna 12m define elegibilidade premium atual.') }}</small>
            </div>
            <div>
                {{ $donorRanking->links() }}
            </div>
        </div>
    </div>
@endsection
