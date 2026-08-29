@extends('layouts.landing')

@section('title', 'Contribuições | NPShop')
@section('meta_description', 'Apoie a infraestrutura do NPShop com contribuições seguras via Mercado Pago.')
@section('canonical', route('donate.public'))

@push('landing_styles')
<style>
    .donate-hero {
        background: linear-gradient(135deg, #b3000e 0%, #e60012 65%, #ff5a5f 100%);
    }

    .donate-card {
        border-radius: 18px;
    }

    .payment-card-label {
        display: block;
        border: 2px solid #dee2e6;
        border-radius: 12px;
        padding: 1rem;
        cursor: pointer;
        transition: all 0.25s ease-in-out;
        background-color: #fff;
        text-align: center;
        position: relative;
        overflow: hidden;
    }

    .payment-card-label:hover {
        border-color: #cbd5e1;
        background-color: #f8fafc;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
    }

    .payment-provider-radio:checked + .payment-card-label {
        border-color: #e60012;
        background-color: #fff5f5;
        box-shadow: 0 4px 15px rgba(230, 0, 18, 0.15);
    }

    .payment-provider-radio:checked + .payment-card-label::after {
        content: "\f058";
        font-family: "FontAwesome";
        position: absolute;
        top: 8px;
        right: 8px;
        color: #e60012;
        font-size: 1.15rem;
    }

    .plan-interval-tab {
        cursor: pointer;
        padding: 0.5rem 1.2rem;
        border-radius: 30px;
        font-weight: 600;
        font-size: 0.9rem;
        transition: all 0.2s;
        border: 2px solid transparent;
    }

    .plan-interval-tab.active {
        background: #e60012;
        color: #fff;
        border-color: #e60012;
    }

    .plan-interval-tab:not(.active) {
        background: #f1f3f4;
        color: #555;
        border-color: #dee2e6;
    }

    .plan-interval-tab:not(.active):hover {
        border-color: #e60012;
        color: #e60012;
    }

    .currency-notice {
        font-size: 0.78rem;
        color: #6c757d;
        margin-top: 2px;
    }

    .donation-session-banner {
        border: 1px solid #d1e7dd;
        background: #f3fcf7;
        color: #0f5132;
        border-radius: 12px;
        padding: 0.85rem 1rem;
    }

    .donation-session-banner.guest {
        border-color: #ffe69c;
        background: #fff9e6;
        color: #664d03;
    }

    @media (max-width: 768px) {
        .donate-quick-values .btn {
            flex: 1 1 calc(50% - .5rem);
        }
    }
</style>
@endpush

@section('landing_content')
@php
    $costComponents = (array) (($costBreakdown['components'] ?? []));
    $costTotal = (float) (($costBreakdown['total'] ?? 0));
    $annualMonths = collect((array) (($annualHistory['months'] ?? [])))->reverse()->values();
    $annualSummary = (array) (($annualHistory['summary'] ?? []));
    $premiumSupportSnapshot = $premiumSupportSnapshot ?? null;
    $fmtSignedMoney = static function (float $value): string {
        $abs = number_format(abs($value), 2, ',', '.');
        if ($value < 0) return '-R$ ' . $abs;
        if ($value > 0) return '+R$ ' . $abs;
        return 'R$ ' . $abs;
    };
    $endingBalanceRaw = (float) ($annualSummary['ending_balance'] ?? 0);
    $endingBalanceDisplay = -1 * $endingBalanceRaw;
    $endingBalanceClass = $endingBalanceDisplay < 0 ? 'text-danger' : ($endingBalanceDisplay > 0 ? 'text-success' : '');
    $endingBalanceLabel = $endingBalanceDisplay < 0 ? 'Déficit acumulado' : ($endingBalanceDisplay > 0 ? 'Superávit acumulado' : 'Saldo atual');
    $costLabels = [
        'storage' => 'Armazenamento',
        'egress' => 'Infra compartilhada',
        'vps' => 'Infraestrutura',
        'maintenance' => 'Manutenção',
        'support' => 'Operação',
    ];

    // Currency / coins display
    $currency    = $currency ?? 'USD';
    $countryCode = $countryCode ?? '';
    $monthlyPlans = $monthlyPlans ?? [];
    $annualPlans  = $annualPlans ?? config('npshop_products.annual_plans', []);

    // Format a coins value according to the resolved currency
    $fmtCoins = static function (float $coins, string $cur) use ($currency): string {
        $c = strtoupper($cur ?: $currency);
        return match($c) {
            'BRL'  => 'R$ ' . number_format($coins, 2, ',', '.'),
            'EUR'  => '€' . number_format($coins, 2, '.', ','),
            'GBP'  => '£' . number_format($coins, 2, '.', ','),
            default => 'US$' . number_format($coins, 2, '.', ','),
        };
    };

    $currencyLabel = match(strtoupper($currency)) {
        'BRL'  => 'BRL (Real)',
        'EUR'  => 'EUR (Euro)',
        'GBP'  => 'GBP (Libra)',
        default => 'USD (Dólar)',
    };
@endphp
<section class="section donate-hero text-white">
    <div class="landing-page-container text-center">
        <h1 class="display-6 fw-bold text-white mb-3">{{ __('Apoie a NPShop') }}</h1>
        <p class="lead text-white-50 mb-0">{{ __('Toda contribuição ajuda a manter a operação, a comunidade e a continuidade da plataforma.') }}</p>
    </div>
</section>

<section class="section-sm bg-light">
    <div class="landing-page-container">
        @auth
            <div class="donation-session-banner mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div><strong>{{ __('Sessão ativa:') }}</strong> {{ __('você está logado como') }} <strong>{{ auth()->user()->name }}</strong>. {{ __('Sua doação será vinculada automaticamente à conta.') }}</div>
                <a href="{{ route('settings.index') }}" class="btn btn-sm btn-outline-success">{{ __('Minha conta') }}</a>
            </div>
        @else
            <div class="donation-session-banner guest mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div><strong>{{ __('Você não perdeu conexão.') }}</strong> {{ __('Esta doação funciona também sem login, mas se entrar na conta o vínculo fica automático.') }}</div>
                <a href="{{ route('login') }}" class="btn btn-sm btn-outline-warning">{{ __('Entrar para vincular') }}</a>
            </div>
        @endauth

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card nintendo-card border-0 shadow-sm donate-card h-100">
                    <div class="card-body p-4 p-lg-5">
                        <h2 class="h4 fw-bold mb-3">{{ __('Meta mensal') }}</h2>
                        <div class="d-flex justify-content-between small text-muted mb-2">
                            <span>{{ __('Arrecadado:') }} R$ {{ number_format($total ?? 0, 2, ',', '.') }}</span>
                            <span>{{ __('Meta:') }} R$ {{ number_format($goal ?? 0, 2, ',', '.') }}</span>
                        </div>
                        <div class="progress" style="height: 12px;">
                            <div class="progress-bar" role="progressbar" style="width: {{ $percent ?? 0 }}%"></div>
                        </div>
                        <p class="small text-muted mt-2 mb-2">{{ number_format($percent ?? 0, 1, ',', '.') }}{{ __('% atingido neste mês com') }} {{ $supportersCount ?? 0 }} {{ __('apoiadores.') }}</p>
                        <p class="small text-muted mb-1">{{ __('Meta base mensal:') }} <strong>R$ {{ number_format((float) ($baseGoal ?? 0), 2, ',', '.') }}</strong></p>
                        @if(!empty($carryoverNote))
                            <p class="small text-muted mb-4">{{ $carryoverNote }}</p>
                        @else
                            <p class="small text-muted mb-4">{{ __('Sem transporte de saldo do mês anterior.') }}</p>
                        @endif

                        @php
                            $prefilledReferral = strtoupper((string) request('ref', old('referral_code', '')));
                        @endphp
                        <div class="alert alert-info border-0">
                            <p class="mb-1 small">{{ __('Esta página representa apoio à NPShop, não compra de download, banda ou atendimento individual.') }}</p>
                            <p class="mb-0 small">{{ __('Contribuições aprovadas que somarem 49,90 coins ou mais dentro de até 12 meses marcam a conta com status anual de apoiador por 12 meses a partir da contribuição que completou esse valor. 1 coin = 1 unidade da moeda do seu pagamento (R$, USD, EUR…).') }}</p>
                        </div>

                        @if($premiumSupportSnapshot)
                            <div class="alert {{ !empty($premiumSupportSnapshot['is_active']) ? 'alert-success' : 'alert-warning' }} border-0">
                                @if(!empty($premiumSupportSnapshot['is_active']) && !empty($premiumSupportSnapshot['valid_until']))
                                    <p class="mb-0 small">{{ __('Sua conta já está marcada como apoiadora anual até') }} {{ \Illuminate\Support\Carbon::parse($premiumSupportSnapshot['valid_until'])->format('d/m/Y') }}.</p>
                                @else
                                    <p class="mb-0 small">{{ __('Nos últimos 12 meses sua conta acumula') }} {{ number_format((float) ($premiumSupportSnapshot['support_total'] ?? 0), 2, ',', '.') }} {{ __('coins em contribuições aprovadas. Faltam') }} {{ number_format((float) ($premiumSupportSnapshot['remaining'] ?? 0), 2, ',', '.') }} {{ __('coins para atingir o nível anual de apoio.') }}</p>
                                @endif
                            </div>
                        @endif

                        <form action="{{ route('donate.mercado') }}" method="POST" id="donateForm" class="checkout-form">
                            @csrf
                            <input type="hidden" name="product_type" value="donation">
                            <input type="hidden" name="amount" id="amountInput" value="10.00">

                            <label class="form-label fw-semibold" for="customAmount">{{ __('Valor da contribuição (em coins)') }}</label>
                            <input type="number" id="customAmount" class="form-control form-control-lg mb-3" placeholder="{{ __('Ex.: 25.00') }}" step="0.01" min="1" value="10.00">

                            <div class="d-flex flex-wrap gap-2 donate-quick-values mb-3">
                                <button type="button" class="btn btn-nintendo-soft btn-set-amount" data-amount="5.00">{{ __('5 coins') }}</button>
                                <button type="button" class="btn btn-nintendo-soft btn-set-amount active" data-amount="10.00">{{ __('10 coins') }}</button>
                                <button type="button" class="btn btn-nintendo-soft btn-set-amount" data-amount="25.00">{{ __('25 coins') }}</button>
                                <button type="button" class="btn btn-nintendo-soft btn-set-amount" data-amount="50.00">{{ __('50 coins') }}</button>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-semibold" for="referralCodeInput">{{ __('Código de referral (opcional)') }}</label>
                                <input type="text" id="referralCodeInput" name="referral_code" class="form-control" maxlength="32" value="{{ $prefilledReferral }}" placeholder="{{ __('Ex.: NPAB12CD34') }}">
                                <small class="text-muted">{{ __('Pode liberar desconto/benefício no checkout e gera comissão para o parceiro.') }}</small>
                            </div>

                            <div class="mb-4">
                                <label class="form-label fw-semibold">{{ __('Método de pagamento (Payment Method)') }}</label>
                                <div class="row g-3">
                                    <div class="col-6">
                                        <input class="payment-provider-radio d-none" type="radio" name="payment_provider" id="providerMercado" value="mercado" checked>
                                        <label class="payment-card-label" for="providerMercado">
                                            <div class="payment-card-content text-center py-2">
                                                <div class="payment-card-icon mb-2">
                                                    <i class="fa fa-qrcode fa-2x text-primary"></i>
                                                    <i class="fa fa-credit-card fa-2x text-primary ms-2"></i>
                                                </div>
                                                <div class="payment-card-title fw-bold text-dark small">Mercado Pago</div>
                                                <div class="payment-card-desc text-muted" style="font-size: 0.75rem;">{{ __('PIX / Cartões BR') }}</div>
                                            </div>
                                        </label>
                                    </div>
                                    <div class="col-6">
                                        <input class="payment-provider-radio d-none" type="radio" name="payment_provider" id="providerStripe" value="stripe">
                                        <label class="payment-card-label" for="providerStripe">
                                            <div class="payment-card-content text-center py-2">
                                                <div class="payment-card-icon mb-2">
                                                    <i class="fa fa-globe fa-2x text-success"></i>
                                                    <i class="fa fa-cc-stripe fa-2x text-success ms-2"></i>
                                                </div>
                                                <div class="payment-card-title fw-bold text-dark small">Stripe</div>
                                                <div class="payment-card-desc text-muted" style="font-size: 0.75rem;">{{ __('Internacional / Cards') }}</div>
                                            </div>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            @if(session('error'))
                                <div class="alert alert-danger py-2">{{ session('error') }}</div>
                            @endif

                            <button type="submit" class="btn btn-nintendo btn-lg w-100" id="btnPay">{{ __('Contribuir agora') }}</button>
                        </form>

                        <p class="small text-muted mt-3 mb-0">{{ __('Pagamento processado via Mercado Pago. Aceita PIX e outros métodos disponíveis no checkout.') }}</p>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="landing-card nintendo-card h-100">

                    {{-- ===== PLAN INTERVAL TABS ===== --}}
                    <div class="d-flex gap-2 mb-4 align-items-center flex-wrap">
                        <span class="plan-interval-tab active" id="tabAnnual" onclick="switchPlanTab('annual')">{{ __('Anual') }}</span>
                        <span class="plan-interval-tab" id="tabMonthly" onclick="switchPlanTab('monthly')">{{ __('Mensal') }}</span>
                        <span class="badge bg-success ms-1" style="font-size:0.7rem;">{{ __('Novo') }}</span>
                    </div>

                    {{-- ===== ANNUAL PLANS ===== --}}
                    <div id="annualPlansSection">
                        <h3 class="h5 fw-bold mb-1">{{ __('Níveis anuais de apoio') }}</h3>
                        <p class="text-muted small mb-3">{{ __('Contribuição única para 12 meses, sem renovação automática.') }} <strong>{{ __('Melhor custo-benefício.') }}</strong></p>
                        <div class="d-grid gap-2 mb-4">
                            @foreach($annualPlans as $code => $plan)
                                <form method="POST" action="{{ route('donate.mercado') }}" class="checkout-form">
                                    @csrf
                                    <input type="hidden" name="product_type" value="plan">
                                    <input type="hidden" name="product_code" value="{{ $code }}">
                                    <input type="hidden" name="billing_interval" value="annual">
                                    <input type="hidden" class="referral-code-hidden" name="referral_code" value="{{ $prefilledReferral }}">
                                    <button class="btn btn-outline-primary w-100 text-start d-flex justify-content-between align-items-center position-relative" type="submit">
                                        <span>
                                            <strong>{{ $plan['name'] }}</strong>
                                            <span class="badge bg-success ms-1" style="font-size:0.65rem;">{{ __('Melhor custo-benefício') }}</span>
                                            <br>
                                            <small>{{ __('Contribuição anual para apoiar a continuidade da NPShop.') }}</small>
                                        </span>
                                        <span class="text-end">
                                            <span class="fw-bold">{{ number_format((float)$plan['price'], 2, ',', '.') }} {{ __('coins/ano') }}</span>
                                            <br>
                                            <small class="currency-notice">≈ {{ $fmtCoins((float)$plan['price'], $currency) }}</small>
                                        </span>
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    </div>

                    {{-- ===== MONTHLY PLANS ===== --}}
                    <div id="monthlyPlansSection" style="display:none;">
                        <h3 class="h5 fw-bold mb-1">{{ __('Contribuições mensais recorrentes') }}</h3>
                        <p class="text-muted small mb-1">{{ __('Quer apoiar com mais flexibilidade? As contribuições mensais são recorrentes e podem ser canceladas a qualquer momento.') }}</p>
                        <div class="alert alert-warning border-0 py-2 px-3 mb-3" style="font-size:0.8rem;">
                            <strong>{{ __('O apoio anual é mais econômico.') }}</strong> {{ __('Use o mensal se preferir contribuir de forma flexível.') }}
                        </div>

                        {{-- Currency notice --}}
                        <div class="alert alert-info border-0 py-2 px-3 mb-3" style="font-size:0.78rem;">
                            <i class="fa fa-globe me-1"></i>
                            {{ __('A moeda é definida automaticamente conforme sua localização.') }}<br>
                            <strong>{{ __('Cobrado em:') }} {{ $currencyLabel }}</strong>
                            @if($currency !== 'BRL')
                                <br><small class="text-muted">{{ __('Mercado Pago: cobrado em BRL. Stripe: cobrado em') }} {{ $currency }}.</small>
                            @endif
                        </div>

                        <div class="d-grid gap-2 mb-4">
                            @foreach($monthlyPlans as $code => $plan)
                                @php
                                    $coinsValue = (float) ($plan['coins_value'] ?? 0);
                                    $isStripeOnly = ($currency !== 'BRL');
                                @endphp
                                <div class="border rounded-3 p-3 bg-white">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <strong>{{ $plan['name'] }} {{ __('Mensal') }}</strong>
                                            <span class="badge bg-secondary ms-1" style="font-size:0.65rem;">{{ __('Apoio flexível') }}</span>
                                            <br>
                                            <small class="text-muted">{{ __('Contribuição recorrente mensal.') }}</small>
                                        </div>
                                        <div class="text-end">
                                            <span class="fw-bold">{{ number_format($coinsValue, 2, '.', '') }} {{ __('Coins/mês') }}</span>
                                            <br>
                                            <small class="currency-notice">{{ $fmtCoins($coinsValue, $currency) }}{{ __('/mês') }}</small>
                                            <br>
                                            <small class="currency-notice">{{ __('Cobrado em') }} {{ $currency }}</small>
                                        </div>
                                    </div>

                                    <div class="d-flex gap-2 flex-wrap">
                                        {{-- Mercado Pago (BRL only) --}}
                                        @if($currency === 'BRL')
                                            <form method="POST" action="{{ route('donate.mercado') }}" class="checkout-form flex-fill">
                                                @csrf
                                                <input type="hidden" name="product_type" value="plan">
                                                <input type="hidden" name="product_code" value="{{ $code }}">
                                                <input type="hidden" name="billing_interval" value="monthly">
                                                <input type="hidden" class="referral-code-hidden" name="referral_code" value="{{ $prefilledReferral }}">
                                                <button class="btn btn-outline-primary btn-sm w-100" type="submit">
                                                    <i class="fa fa-qrcode me-1"></i> {{ __('MP · PIX/Cartão') }}
                                                </button>
                                            </form>
                                        @endif

                                        {{-- Stripe (all currencies) --}}
                                        <form method="POST" action="{{ route('donate.stripe') }}" class="checkout-form flex-fill">
                                            @csrf
                                            <input type="hidden" name="product_type" value="plan">
                                            <input type="hidden" name="product_code" value="{{ $code }}">
                                            <input type="hidden" name="billing_interval" value="monthly">
                                            <input type="hidden" name="currency" value="{{ $currency }}">
                                            <input type="hidden" class="referral-code-hidden" name="referral_code" value="{{ $prefilledReferral }}">
                                            <button class="btn btn-outline-success btn-sm w-100" type="submit">
                                                <i class="fa fa-cc-stripe me-1"></i> Stripe · {{ $currency }}
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <h3 class="h5 fw-bold mb-3">{{ __('Perguntas frequentes') }}</h3>
                    <div class="mb-3">
                        <h4 class="h6 fw-bold">{{ __('Qual a diferença entre anual e mensal?') }}</h4>
                        <p class="text-muted small mb-0">{{ __('O apoio anual é uma contribuição única por 12 meses e costuma ser mais econômico. O apoio mensal é recorrente, pode ser cancelado a qualquer momento e funciona melhor para quem prefere contribuir com flexibilidade.') }}</p>
                    </div>
                    <div class="mb-3">
                        <h4 class="h6 fw-bold">{{ __('O que é Coin?') }}</h4>
                        <p class="text-muted small mb-0">{{ __('Coin é a unidade de valor dos planos. 1 Coin = 1 unidade da sua moeda local (R$, USD, EUR, GBP…). O valor numérico é sempre o mesmo; apenas a moeda varia conforme sua localização.') }}</p>
                    </div>
                    <div class="mb-3">
                        <h4 class="h6 fw-bold">{{ __('Preciso pagar para usar o NPShop?') }}</h4>
                        <p class="text-muted small mb-0">{{ __('Não. A plataforma continua acessível. As contribuições existem para sustentar operação, manutenção e continuidade do projeto.') }}</p>
                    </div>
                    <div>
                        <h4 class="h6 fw-bold">{{ __('Como cancelar o apoio mensal?') }}</h4>
                        <p class="text-muted small mb-0">{{ __('Você pode cancelar diretamente na sua conta Stripe ou Mercado Pago. A cobrança não continua depois do cancelamento.') }}</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4 mt-1">
            <div class="col-lg-6">
                <div class="card nintendo-card border-0 shadow-sm donate-card h-100">
                    <div class="card-body p-4">
                        <h3 class="h5 fw-bold mb-3">{{ __('Transparência da Meta Mensal') }}</h3>
                        <p class="text-muted small mb-3">{{ __('A meta mensal é a soma de custos operacionais do mês. Todos os painéis usam exatamente este mesmo valor.') }}</p>
                        <div class="d-grid gap-2">
                            @foreach($costComponents as $key => $value)
                                <div class="border rounded-3 p-3 d-flex justify-content-between align-items-center">
                                    <span>{{ $costLabels[$key] ?? ucfirst((string) $key) }}</span>
                                    <strong>R$ {{ number_format((float) $value, 2, ',', '.') }}</strong>
                                </div>
                            @endforeach
                            <div class="border rounded-3 p-3 d-flex justify-content-between align-items-center bg-light">
                                <span><strong>{{ __('Total da meta base') }}</strong></span>
                                <strong>R$ {{ number_format($costTotal, 2, ',', '.') }}</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card nintendo-card border-0 shadow-sm donate-card h-100">
                    <div class="card-body p-4">
                        <h3 class="h5 fw-bold mb-3">{{ __('Histórico Anual') }}</h3>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <div class="border rounded-3 p-2">
                                    <small class="text-muted d-block">{{ __('Arrecadado no ano') }}</small>
                                    <strong>R$ {{ number_format((float) ($annualSummary['raised_total'] ?? 0), 2, ',', '.') }}</strong>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="border rounded-3 p-2">
                                    <small class="text-muted d-block">{{ $endingBalanceLabel }}</small>
                                    <div class="d-flex align-items-center gap-2">
                                        @if($endingBalanceDisplay < 0)
                                            <span class="badge bg-danger">{{ __('Déficit') }}</span>
                                        @elseif($endingBalanceDisplay > 0)
                                            <span class="badge bg-success">{{ __('Superávit') }}</span>
                                        @else
                                            <span class="badge bg-secondary">{{ __('Neutro') }}</span>
                                        @endif
                                        <strong class="{{ $endingBalanceClass }}">{{ $fmtSignedMoney((float) $endingBalanceDisplay) }}</strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="d-grid gap-2">
                            @forelse($annualMonths as $item)
                                <div class="border rounded-3 p-3">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <strong>{{ $item['month_label'] ?? '—' }}</strong>
                                        <span>{{ number_format((float) ($item['progress_percent'] ?? 0), 1, ',', '.') }}%</span>
                                    </div>
                                    <small class="text-muted d-block">{{ __('Meta:') }} R$ {{ number_format((float) ($item['target_display'] ?? 0), 2, ',', '.') }} | {{ __('Arrecadado:') }} R$ {{ number_format((float) ($item['raised'] ?? 0), 2, ',', '.') }}</small>
                                    @if(!empty($item['carryover_note']))
                                        <small class="text-muted d-block">{{ $item['carryover_note'] }}</small>
                                    @endif
                                </div>
                            @empty
                                <p class="small text-muted mb-0">{{ __('Sem histórico disponível.') }}</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection

@push('landing_scripts')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
    $(function () {
        const $buttons = $('.btn-set-amount');
        const $amountInput = $('#amountInput');
        const $customAmount = $('#customAmount');
        const $form = $('#donateForm');
        const $btnPay = $('#btnPay');
        const $referralInput = $('#referralCodeInput');

        $buttons.on('click', function () {
            const amount = $(this).data('amount');
            $buttons.removeClass('active');
            $(this).addClass('active');
            $amountInput.val(amount);
            $customAmount.val(amount);
        });

        $customAmount.on('input', function () {
            const val = $(this).val();
            if (val && Number(val) > 0) {
                $buttons.removeClass('active');
                $amountInput.val(val);
            }
        });

        // Payment provider routing for the donation form
        const $providerRadios = $('.payment-provider-radio');
        const $checkoutForms = $('.checkout-form');

        function updatePaymentRouting() {
            const selectedProvider = $providerRadios.filter(':checked').val();
            const actionUrl = selectedProvider === 'stripe'
                ? "{{ route('donate.stripe') }}"
                : "{{ route('donate.mercado') }}";
            $('#donateForm').attr('action', actionUrl);
        }

        $providerRadios.on('change', updatePaymentRouting);
        updatePaymentRouting();

        $form.on('submit', function () {
            $btnPay.prop('disabled', true).text('Redirecionando...');
        });

        $checkoutForms.on('submit', function () {
            const referral = String($referralInput.val() || '').trim().toUpperCase();
            $(this).find('.referral-code-hidden').val(referral);
        });
    });

    function switchPlanTab(interval) {
        const isMonthly = interval === 'monthly';
        document.getElementById('annualPlansSection').style.display = isMonthly ? 'none' : '';
        document.getElementById('monthlyPlansSection').style.display = isMonthly ? '' : 'none';
        document.getElementById('tabAnnual').classList.toggle('active', !isMonthly);
        document.getElementById('tabMonthly').classList.toggle('active', isMonthly);
    }
</script>
@endpush
