@extends('layouts.admin')

@section('title', 'Financeiro Executivo')
@section('breadcrumb', 'Painel Admin / Financeiro')

@section('content')
    @php
        $series = collect($chartSeries ?? $financeMonths ?? []);
        $chartMax = max(1, (float) $series->max(fn ($row) => max((float) ($row['raised'] ?? 0), (float) ($row['goal'] ?? 0))));
        $cohorts = collect($cohortRows ?? []);
        $retention = collect($retentionSeries ?? []);
        $alerts = collect($strategicAlerts ?? []);
        $actions = collect($priorityActions ?? []);
        $retentionSvgWidth = max(240, $retention->count() * 46);
        $retentionSvgHeight = 150;
        $retentionPoints = function (string $metric) use ($retention, $retentionSvgWidth, $retentionSvgHeight) {
            $count = max(1, $retention->count());
            $stepX = $count > 1 ? (($retentionSvgWidth - 24) / ($count - 1)) : 0;

            return $retention->values()->map(function ($row, $index) use ($metric, $stepX, $retentionSvgHeight) {
                $x = 12 + ($index * $stepX);
                $value = max(0, min(100, (float) ($row[$metric] ?? 0)));
                $y = ($retentionSvgHeight - 18) - (($value / 100) * ($retentionSvgHeight - 34));

                return round($x, 1) . ',' . round($y, 1);
            })->implode(' ');
        };
    @endphp

    <style>
        .fin-shell {
            background: linear-gradient(180deg, #f8fbff 0%, #eef4fb 100%);
            border: 1px solid #dbe4ee;
            border-radius: 24px;
            padding: 1rem;
            box-shadow: 0 18px 42px rgba(15, 23, 42, .08);
            max-width: 100%;
        }

        .fin-grid {
            display: grid;
            grid-template-columns: repeat(12, minmax(0, 1fr));
            gap: 1rem;
        }

        .fin-card {
            grid-column: span 12;
            background: #fff;
            border: 1px solid #dbe4ee;
            border-radius: 20px;
            padding: 1rem;
            min-width: 0;
        }

        .fin-head {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            align-items: flex-start;
            margin-bottom: 1rem;
        }

        .fin-head > * {
            min-width: 0;
        }

        .fin-toolbar {
            display: flex;
            gap: .75rem;
            flex-wrap: wrap;
            align-items: center;
            min-width: 0;
        }

        .fin-filter-form {
            display: flex;
            gap: .65rem;
            flex-wrap: wrap;
            align-items: center;
            min-width: 0;
        }

        .fin-select {
            min-width: 130px;
            border: 1px solid #dbe4ee;
            border-radius: 14px;
            padding: .72rem .85rem;
            background: #fff;
            color: #0f172a;
            font-weight: 700;
        }

        .fin-toggle {
            display: inline-flex;
            background: #e2e8f0;
            padding: .25rem;
            border-radius: 999px;
            gap: .25rem;
        }

        .fin-toggle a {
            text-decoration: none;
            color: #334155;
            padding: .55rem .85rem;
            border-radius: 999px;
            font-size: .82rem;
            font-weight: 800;
        }

        .fin-toggle a.active {
            background: #0f172a;
            color: #fff;
        }

        .fin-eyebrow {
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .1em;
            color: #64748b;
            font-weight: 800;
        }

        .fin-title {
            font-size: 1.05rem;
            font-weight: 900;
            color: #0f172a;
            margin: .2rem 0 0;
            overflow-wrap: anywhere;
        }

        .fin-note {
            color: #64748b;
            font-size: .88rem;
            margin: .35rem 0 0;
            overflow-wrap: anywhere;
        }

        .fin-kpis {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: .8rem;
        }

        .fin-kpi {
            padding: .95rem;
            border-radius: 18px;
            border: 1px solid #dbe4ee;
            background: #f8fafc;
        }

        .fin-kpi .label {
            display: block;
            color: #64748b;
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .08em;
            font-weight: 700;
        }

        .fin-kpi .value {
            display: block;
            margin-top: .3rem;
            font-size: 1.32rem;
            font-weight: 900;
            color: #0f172a;
        }

        .fin-kpi .meta {
            display: block;
            margin-top: .35rem;
            font-size: .82rem;
            color: #64748b;
        }

        .fin-chart {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(74px, 1fr));
            gap: .85rem;
            align-items: end;
        }

        .fin-chart-wrap {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            padding-bottom: .35rem;
        }

        .fin-col {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: .45rem;
        }

        .fin-bars {
            width: 100%;
            height: 210px;
            display: flex;
            align-items: end;
            justify-content: center;
            gap: .3rem;
        }

        .fin-bar {
            width: 18px;
            min-height: 8px;
            border-radius: 999px 999px 6px 6px;
        }

        .fin-bar.goal { background: rgba(51, 65, 85, .22); }
        .fin-bar.raised { background: linear-gradient(180deg, #2563eb, #16a34a); }

        .fin-axis {
            font-size: .76rem;
            font-weight: 700;
            color: #64748b;
        }

        .fin-small {
            font-size: .74rem;
            color: #64748b;
            text-align: center;
        }

        .fin-board {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .8rem;
        }

        .fin-cell {
            padding: .95rem;
            border: 1px solid #dbe4ee;
            border-radius: 18px;
            background: #fff;
        }

        .fin-cell strong {
            display: block;
            font-size: 1.12rem;
            color: #0f172a;
        }

        .fin-table-wrap {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .fin-table {
            width: 100%;
            min-width: 620px;
            border-collapse: separate;
            border-spacing: 0;
        }

        .fin-table th,
        .fin-table td {
            padding: .8rem .75rem;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
            white-space: nowrap;
        }

        .fin-table th {
            color: #64748b;
            font-size: .74rem;
            text-transform: uppercase;
            letter-spacing: .08em;
        }

        .fin-pills {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: .8rem;
        }

        .fin-pill {
            padding: .95rem;
            border-radius: 18px;
            color: #fff;
        }

        .fin-pill.blue { background: linear-gradient(135deg, #2563eb, #1d4ed8); }
        .fin-pill.green { background: linear-gradient(135deg, #16a34a, #15803d); }
        .fin-pill.amber { background: linear-gradient(135deg, #d97706, #b45309); }
        .fin-pill.slate { background: linear-gradient(135deg, #334155, #1e293b); }

        .fin-pill span {
            display: block;
        }

        .fin-pill .label {
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .08em;
            opacity: .84;
        }

        .fin-pill .value {
            font-size: 1.4rem;
            font-weight: 900;
            margin-top: .35rem;
        }

        .fin-link {
            display: inline-flex;
            align-items: center;
            gap: .45rem;
            font-weight: 800;
            color: #1d4ed8;
            text-decoration: none;
            min-width: 0;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .fin-retention-bars {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: .8rem;
        }

        .fin-retention-item {
            padding: .9rem;
            border: 1px solid #dbe4ee;
            border-radius: 18px;
            background: #f8fafc;
        }

        .fin-retention-track {
            height: 10px;
            border-radius: 999px;
            background: #e2e8f0;
            overflow: hidden;
            margin-top: .55rem;
        }

        .fin-retention-track > span {
            display: block;
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, #2563eb, #16a34a);
        }

        .fin-alerts {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .8rem;
        }

        .fin-alert {
            padding: .95rem 1rem;
            border-radius: 18px;
            border: 1px solid #dbe4ee;
        }

        .fin-alert.danger {
            background: #fff1f2;
            border-color: #fecdd3;
            color: #9f1239;
        }

        .fin-alert.warning {
            background: #fff7ed;
            border-color: #fed7aa;
            color: #9a3412;
        }

        .fin-alert.info {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: #1d4ed8;
        }

        .fin-alert.success {
            background: #ecfdf5;
            border-color: #a7f3d0;
            color: #047857;
        }

        .fin-alert .title {
            display: block;
            font-size: .88rem;
            font-weight: 900;
            margin-bottom: .25rem;
        }

        .fin-alert .desc {
            display: block;
            font-size: .84rem;
            line-height: 1.45;
        }

        .fin-channel-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .8rem;
        }

        .fin-channel-card {
            padding: .95rem;
            border: 1px solid #dbe4ee;
            border-radius: 18px;
            background: #fff;
        }

        .fin-channel-card .top {
            display: flex;
            justify-content: space-between;
            gap: .75rem;
            align-items: center;
            margin-bottom: .55rem;
        }

        .fin-channel-card .name {
            font-weight: 900;
            color: #0f172a;
            overflow-wrap: anywhere;
        }

        .fin-channel-card .pill {
            padding: .32rem .55rem;
            border-radius: 999px;
            background: #eff6ff;
            color: #1d4ed8;
            font-size: .72rem;
            font-weight: 800;
        }

        .fin-svg-wrap {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            padding-bottom: .35rem;
        }

        .fin-svg {
            display: block;
            min-width: 100%;
        }

        .fin-action-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .8rem;
        }

        .fin-action {
            padding: .95rem 1rem;
            border-radius: 18px;
            border: 1px solid #dbe4ee;
            background: #fff;
        }

        .fin-action .score {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 48px;
            height: 32px;
            padding: 0 .7rem;
            border-radius: 999px;
            background: #0f172a;
            color: #fff;
            font-size: .8rem;
            font-weight: 900;
        }

        .fin-action .title {
            display: block;
            margin-top: .7rem;
            font-weight: 900;
            color: #0f172a;
            overflow-wrap: anywhere;
        }

        .fin-action .desc {
            display: block;
            margin-top: .3rem;
            font-size: .84rem;
            line-height: 1.45;
            color: #64748b;
            overflow-wrap: anywhere;
        }

        @media (max-width: 1199.98px) {
            .fin-kpis,
            .fin-pills { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }

        @media (max-width: 991.98px) {
            .fin-board,
            .fin-alerts,
            .fin-channel-grid,
            .fin-action-list { grid-template-columns: 1fr; }
        }

        @media (max-width: 767.98px) {
            .fin-shell {
                padding: .75rem;
                border-radius: 18px;
                overflow-x: hidden;
            }

            .fin-grid {
                grid-template-columns: 1fr;
                gap: .75rem;
            }

            .fin-card {
                grid-column: 1 / -1 !important;
                padding: .85rem;
                border-radius: 16px;
            }

            .fin-head {
                display: flex;
                flex-direction: column;
                margin-bottom: .8rem;
            }

            .fin-toolbar,
            .fin-filter-form {
                width: 100%;
                display: flex;
                flex-direction: column;
                align-items: stretch;
            }

            .fin-select {
                width: 100%;
            }

            .fin-toggle {
                width: 100%;
                justify-content: space-between;
            }

            .fin-toggle a {
                flex: 1 1 0;
                text-align: center;
            }

            .fin-kpis,
            .fin-pills,
            .fin-board,
            .fin-alerts,
            .fin-channel-grid,
            .fin-action-list {
                grid-template-columns: 1fr !important;
            }

            .fin-retention-bars {
                grid-template-columns: 1fr;
            }

            .fin-channel-card .top {
                flex-direction: column;
                align-items: flex-start;
            }

            .fin-pill,
            .fin-kpi,
            .fin-cell,
            .fin-retention-item,
            .fin-alert,
            .fin-action,
            .fin-channel-card {
                width: 100%;
            }

            .fin-chart {
                display: flex;
                gap: .55rem;
                min-width: max-content;
            }

            .fin-bars {
                height: 150px;
            }

            .fin-bar {
                width: 14px;
            }

            .fin-col {
                min-width: 72px;
            }

            .fin-link {
                width: 100%;
                display: flex;
                flex-wrap: wrap;
                justify-content: flex-start;
            }

            .fin-table {
                min-width: 560px;
            }
        }
    </style>

    <div class="fin-shell">
        <div class="fin-grid">
            <section class="fin-card">
                <div class="fin-head">
                    <div>
                        <div class="fin-eyebrow">{{ __('Financeiro Executivo') }}</div>
                        <h1 class="fin-title">{{ __('Sustentabilidade, retenção e crescimento do modelo comunitário') }}</h1>
                        <p class="fin-note">{{ __('O objetivo é medir se a base gratuita gera suporte suficiente para manter operação, crescer premium e orientar estratégia.') }}</p>
                    </div>
                    <div class="fin-toolbar">
                        <form method="GET" action="{{ route('admin.finance.dashboard') }}" class="fin-filter-form">
                            <select name="period" class="fin-select" onchange="this.form.submit()">
                                @foreach($periodOptions as $period)
                                    <option value="{{ $period }}" @selected($selectedPeriod === $period)>{{ $period }} {{ __('meses') }}</option>
                                @endforeach
                            </select>
                            <input type="hidden" name="view" value="{{ $selectedView }}">
                        </form>
                        <div class="fin-toggle">
                            <a href="{{ route('admin.finance.dashboard', ['period' => $selectedPeriod, 'view' => 'month']) }}" class="{{ $selectedView === 'month' ? 'active' : '' }}">{{ __('Mensal') }}</a>
                            <a href="{{ route('admin.finance.dashboard', ['period' => $selectedPeriod, 'view' => 'quarter']) }}" class="{{ $selectedView === 'quarter' ? 'active' : '' }}">{{ __('Trimestral') }}</a>
                        </div>
                    </div>
                </div>
                <div class="fin-kpis">
                    <div class="fin-kpi">
                        <span class="label">{{ __('Receita total') }}</span>
                        <span class="value">R$ {{ number_format((float) ($businessSnapshot['total_revenue'] ?? 0), 2, ',', '.') }}</span>
                        <span class="meta">{{ __('Aprovada historicamente') }}</span>
                    </div>
                    <div class="fin-kpi">
                        <span class="label">{{ __('Receita mensal') }}</span>
                        <span class="value">R$ {{ number_format((float) ($businessSnapshot['current_month_revenue'] ?? 0), 2, ',', '.') }}</span>
                        <span class="meta">{{ number_format((float) ($businessSnapshot['revenue_growth_pct'] ?? 0), 1, ',', '.') }}% {{ __('vs mês anterior') }}</span>
                    </div>
                    <div class="fin-kpi">
                        <span class="label">{{ __('Conversão em doador') }}</span>
                        <span class="value">{{ number_format((float) ($businessSnapshot['donor_conversion_pct'] ?? 0), 2, ',', '.') }}%</span>
                        <span class="meta">{{ number_format((int) ($businessSnapshot['total_donors'] ?? 0), 0, ',', '.') }} {{ __('doadores únicos') }}</span>
                    </div>
                    <div class="fin-kpi">
                        <span class="label">{{ __('Cobertura premium') }}</span>
                        <span class="value">{{ number_format((float) ($businessSnapshot['premium_conversion_pct'] ?? 0), 2, ',', '.') }}%</span>
                        <span class="meta">{{ __('Corte:') }} R$ {{ number_format((float) ($businessSnapshot['annual_support_threshold'] ?? 0), 2, ',', '.') }} {{ __('em 12m') }}</span>
                    </div>
                </div>
            </section>

            <section class="fin-card" style="grid-column: span 7;">
                <div class="fin-head">
                    <div>
                        <div class="fin-eyebrow">{{ __('Serie Temporal') }}</div>
                        <h3 class="fin-title">{{ __('Receita x meta') }} {{ $selectedView === 'quarter' ? 'trimestral' : 'mensal' }}</h3>
                    </div>
                </div>
                <div class="fin-chart-wrap">
                    <div class="fin-chart">
                        @foreach($series as $row)
                            @php
                                $goalHeight = max(8, (((float) ($row['goal'] ?? 0)) / $chartMax) * 190);
                                $raisedHeight = max(8, (((float) ($row['raised'] ?? 0)) / $chartMax) * 190);
                            @endphp
                            <div class="fin-col">
                                <div class="fin-bars">
                                    <div class="fin-bar goal" style="height: {{ $goalHeight }}px;"></div>
                                    <div class="fin-bar raised" style="height: {{ $raisedHeight }}px;"></div>
                                </div>
                                <div class="fin-axis">{{ $row['label'] }}</div>
                                <div class="fin-small">{{ number_format((float) ($row['progress_percent'] ?? 0), 1, ',', '.') }}%</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            <section class="fin-card" style="grid-column: span 5;">
                <div class="fin-head">
                    <div>
                        <div class="fin-eyebrow">{{ __('Estratégia') }}</div>
                        <h3 class="fin-title">{{ __('Leituras de governança') }}</h3>
                    </div>
                </div>
                <div class="fin-board">
                    <div class="fin-cell">
                        <div class="fin-eyebrow">Repeat donor rate</div>
                        <strong>{{ number_format((float) ($strategySnapshot['repeat_donor_rate_pct'] ?? 0), 1, ',', '.') }}%</strong>
                        <div class="fin-note">{{ __('Quanto da base pagante volta a apoiar.') }}</div>
                    </div>
                    <div class="fin-cell">
                        <div class="fin-eyebrow">Drop 30d vs 90d</div>
                        <strong>{{ number_format((float) ($strategySnapshot['recent_donor_drop_pct'] ?? 0), 1, ',', '.') }}%</strong>
                        <div class="fin-note">{{ __('Sinal rápido de perda recente de tração.') }}</div>
                    </div>
                    <div class="fin-cell">
                        <div class="fin-eyebrow">Premium share</div>
                        <strong>{{ number_format((float) ($strategySnapshot['premium_share_of_donors_pct'] ?? 0), 1, ',', '.') }}%</strong>
                        <div class="fin-note">{{ __('Quanto dos doadores já virou base premium.') }}</div>
                    </div>
                    <div class="fin-cell">
                        <div class="fin-eyebrow">{{ __('Cohorts observadas') }}</div>
                        <strong>{{ number_format((int) ($strategySnapshot['cohort_count'] ?? 0), 0, ',', '.') }}</strong>
                        <div class="fin-note">{{ __('Grupos mensais para retenção e churn.') }}</div>
                    </div>
                </div>
            </section>

            <section class="fin-card">
                <div class="fin-head">
                    <div>
                        <div class="fin-eyebrow">{{ __('Previsão Operacional') }}</div>
                        <h3 class="fin-title">{{ __('Ritmo diário, projeção e runway') }}</h3>
                    </div>
                </div>
                <div class="fin-kpis">
                    <div class="fin-kpi">
                        <span class="label">{{ __('Receita média por dia') }}</span>
                        <span class="value">R$ {{ number_format((float) ($strategySnapshot['avg_daily_revenue'] ?? 0), 2, ',', '.') }}</span>
                        <span class="meta">{{ number_format((int) ($strategySnapshot['days_elapsed'] ?? 0), 0, ',', '.') }} {{ __('dias decorridos') }}</span>
                    </div>
                    <div class="fin-kpi">
                        <span class="label">{{ __('Necessário por dia') }}</span>
                        <span class="value">R$ {{ number_format((float) ($businessSnapshot['required_daily_revenue'] ?? 0), 2, ',', '.') }}</span>
                        <span class="meta">{{ number_format((int) ($strategySnapshot['days_remaining'] ?? 0), 0, ',', '.') }} {{ __('dias restantes') }}</span>
                    </div>
                    <div class="fin-kpi">
                        <span class="label">{{ __('Projeção do mês') }}</span>
                        <span class="value">R$ {{ number_format((float) ($businessSnapshot['projected_month_revenue'] ?? 0), 2, ',', '.') }}</span>
                        <span class="meta">{{ number_format((float) ($businessSnapshot['projected_progress_pct'] ?? 0), 1, ',', '.') }}% {{ __('da meta se mantiver o ritmo') }}</span>
                    </div>
                    <div class="fin-kpi">
                        <span class="label">{{ __('Runway de cobertura') }}</span>
                        <span class="value">{{ number_format((float) ($businessSnapshot['runway_months'] ?? 0), 2, ',', '.') }}x</span>
                        <span class="meta">{{ __('Média 90d comparada ao custo/meta atual') }}</span>
                    </div>
                </div>
            </section>

            <section class="fin-card">
                <div class="fin-head">
                    <div>
                        <div class="fin-eyebrow">{{ __('Retenção Visual') }}</div>
                        <h3 class="fin-title">{{ __('Média recente de permanência') }}</h3>
                        <p class="fin-note">{{ __('Leitura rápida das cohorts mais recentes para não depender só da tabela.') }}</p>
                    </div>
                </div>
                <div class="fin-retention-bars">
                    @foreach([
                        ['label' => 'M1', 'value' => (float) ($retentionSummary['m1'] ?? 0)],
                        ['label' => 'M3', 'value' => (float) ($retentionSummary['m3'] ?? 0)],
                        ['label' => 'M6', 'value' => (float) ($retentionSummary['m6'] ?? 0)],
                    ] as $item)
                        <div class="fin-retention-item">
                            <div class="fin-eyebrow">{{ $item['label'] }}</div>
                            <div class="fin-title mb-0">{{ number_format($item['value'], 1, ',', '.') }}%</div>
                            <div class="fin-retention-track">
                                <span style="width: {{ min(100, $item['value']) }}%"></span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="fin-card">
                <div class="fin-head">
                    <div>
                        <div class="fin-eyebrow">{{ __('Curva de Retenção') }}</div>
                        <h3 class="fin-title">{{ __('Tendência por cohort recente') }}</h3>
                        <p class="fin-note">{{ __('SVG leve para acompanhar retenção sem depender de biblioteca pesada. Funciona melhor no mobile que gráficos complexos.') }}</p>
                    </div>
                </div>
                <div class="fin-svg-wrap">
                    <svg class="fin-svg" width="{{ $retentionSvgWidth }}" height="{{ $retentionSvgHeight }}" viewBox="0 0 {{ $retentionSvgWidth }} {{ $retentionSvgHeight }}" aria-label="{{ __('Curva de retenção') }}">
                        <line x1="12" y1="132" x2="{{ $retentionSvgWidth - 12 }}" y2="132" stroke="#cbd5e1" stroke-width="1" />
                        <line x1="12" y1="18" x2="12" y2="132" stroke="#cbd5e1" stroke-width="1" />
                        <polyline fill="none" stroke="#2563eb" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" points="{{ $retentionPoints('m1') }}" />
                        <polyline fill="none" stroke="#16a34a" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" points="{{ $retentionPoints('m3') }}" />
                        <polyline fill="none" stroke="#d97706" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" points="{{ $retentionPoints('m6') }}" />
                        @foreach($retention->values() as $index => $row)
                            @php
                                $count = max(1, $retention->count());
                                $stepX = $count > 1 ? (($retentionSvgWidth - 24) / ($count - 1)) : 0;
                                $x = 12 + ($index * $stepX);
                            @endphp
                            <text x="{{ round($x, 1) }}" y="146" text-anchor="middle" font-size="10" fill="#64748b">{{ $row['cohort_month'] }}</text>
                        @endforeach
                    </svg>
                </div>
                <div class="d-flex gap-3 flex-wrap mt-3 small text-muted">
                    <span><span style="display:inline-block;width:12px;height:12px;border-radius:999px;background:#2563eb;margin-right:6px;"></span>M1</span>
                    <span><span style="display:inline-block;width:12px;height:12px;border-radius:999px;background:#16a34a;margin-right:6px;"></span>M3</span>
                    <span><span style="display:inline-block;width:12px;height:12px;border-radius:999px;background:#d97706;margin-right:6px;"></span>M6</span>
                </div>
            </section>

            <section class="fin-card">
                <div class="fin-head">
                    <div>
                        <div class="fin-eyebrow">{{ __('Alertas Estratégicos') }}</div>
                        <h3 class="fin-title">{{ __('Sinais que pedem ação de gestão') }}</h3>
                    </div>
                </div>
                <div class="fin-alerts">
                    @foreach($alerts as $alert)
                        <div class="fin-alert {{ $alert['tone'] }}">
                            <span class="title">{{ $alert['title'] }}</span>
                            <span class="desc">{{ $alert['description'] }}</span>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="fin-card">
                <div class="fin-head">
                    <div>
                        <div class="fin-eyebrow">{{ __('Ações Prioritárias') }}</div>
                        <h3 class="fin-title">{{ __('Fila de decisão da gestão') }}</h3>
                        <p class="fin-note">{{ __('Ordenação por criticidade para facilitar execução semanal.') }}</p>
                    </div>
                </div>
                <div class="fin-action-list">
                    @foreach($actions as $action)
                        <div class="fin-action">
                            <span class="score">Score {{ $action['score'] }}</span>
                            <span class="title">{{ $action['title'] }}</span>
                            <span class="desc">{{ $action['description'] }}</span>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="fin-card">
                <div class="fin-head">
                    <div>
                        <div class="fin-eyebrow">{{ __('Metas por Canal') }}</div>
                        <h3 class="fin-title">{{ __('Onde puxar crescimento agora') }}</h3>
                        <p class="fin-note">{{ __('Canal aqui significa alavanca prática de gestão: comunidade, referral, premium e afiliado.') }}</p>
                    </div>
                </div>
                <div class="fin-channel-grid">
                    @foreach($channelGoals as $channel)
                        <div class="fin-channel-card">
                            <div class="top">
                                <div class="name">{{ $channel['channel'] }}</div>
                                <div class="pill">{{ $channel['unit'] }}</div>
                            </div>
                            <div class="fin-kpi p-0 border-0 bg-transparent">
                                <span class="label">{{ __('Atual') }}</span>
                                <span class="value">{{ number_format((int) ($channel['actual'] ?? 0), 0, ',', '.') }}</span>
                                <span class="meta">{{ __('Meta operacional:') }} {{ number_format((int) ($channel['meta'] ?? 0), 0, ',', '.') }} {{ $channel['unit'] }}</span>
                            </div>
                            <div class="fin-note">{{ $channel['note'] }}</div>
                        </div>
                    @endforeach
                </div>
                <p class="fin-note mt-3">{{ __('Ainda não há rastreamento fechado de receita real por afiliado no banco. Por enquanto o painel usa capacidade comercial e cobertura operacional das ofertas monitoradas.') }}</p>
            </section>

            <section class="fin-card">
                <div class="fin-head">
                    <div>
                        <div class="fin-eyebrow">{{ __('Cohort & Retenção') }}</div>
                        <h3 class="fin-title">{{ __('Primeira doação e permanência') }}</h3>
                        <p class="fin-note">{{ __('Estimativa por cohort mensal, útil para entender se o premium barato está criando hábito ou apenas compra isolada.') }}</p>
                    </div>
                </div>
                <div class="fin-table-wrap">
                    <table class="fin-table">
                        <thead>
                            <tr>
                                <th>Cohort</th>
                                <th>{{ __('Tamanho') }}</th>
                                <th>M1</th>
                                <th>M3</th>
                                <th>M6</th>
                                <th>{{ __('Churn estimado') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($cohorts as $cohort)
                                <tr>
                                    <td>{{ $cohort['cohort_month'] }}</td>
                                    <td>{{ number_format((int) ($cohort['size'] ?? 0), 0, ',', '.') }}</td>
                                    <td>{{ number_format((float) ($cohort['m1_retention_pct'] ?? 0), 1, ',', '.') }}%</td>
                                    <td>{{ number_format((float) ($cohort['m3_retention_pct'] ?? 0), 1, ',', '.') }}%</td>
                                    <td>{{ number_format((float) ($cohort['m6_retention_pct'] ?? 0), 1, ',', '.') }}%</td>
                                    <td>{{ number_format((float) ($cohort['estimated_churn_pct'] ?? 0), 1, ',', '.') }}%</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-muted">{{ __('Sem cohorts suficientes ainda.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="fin-card">
                <div class="fin-head">
                    <div>
                        <div class="fin-eyebrow">{{ __('Ofertas & Afiliados') }}</div>
                        <h3 class="fin-title">{{ __('Monitoramento integrado ao admin') }}</h3>
                    </div>
                </div>
                <div class="fin-pills">
                    <div class="fin-pill blue">
                        <span class="label">{{ __('Watches ativos') }}</span>
                        <span class="value">{{ number_format((int) ($offersSnapshot['active_watches'] ?? 0), 0, ',', '.') }}</span>
                    </div>
                    <div class="fin-pill green">
                        <span class="label">{{ __('Ofertas ativas') }}</span>
                        <span class="value">{{ number_format((int) ($offersSnapshot['active_offers'] ?? 0), 0, ',', '.') }}</span>
                    </div>
                    <div class="fin-pill amber">
                        <span class="label">{{ __('Afiliadas') }}</span>
                        <span class="value">{{ number_format((int) ($offersSnapshot['affiliate_offers'] ?? 0), 0, ',', '.') }}</span>
                    </div>
                    <div class="fin-pill slate">
                        <span class="label">{{ __('Atualizadas 7d') }}</span>
                        <span class="value">{{ number_format((int) ($offersSnapshot['offers_updated_7d'] ?? 0), 0, ',', '.') }}</span>
                    </div>
                </div>
            </section>
        </div>
    </div>
@endsection
