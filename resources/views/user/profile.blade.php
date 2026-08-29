@extends('layouts.admin')
@php
    $avatar  = \Auth::user()->avatar_url;
    $selectedAvatarSource = $userDetail->resolveSelectedAvatarSource();
    $avatarSourceOptions = [
        'auto' => __('Automático (rede social mais recente)'),
        'local' => __('Foto enviada manualmente'),
    ];
    if ($userDetail->google_id) {
        $avatarSourceOptions['google'] = __('Google');
    }
    if ($userDetail->github_id) {
        $avatarSourceOptions['github'] = __('GitHub');
    }
    if ($userDetail->microsoft_id) {
        $avatarSourceOptions['microsoft'] = __('Microsoft');
    }
    if ($userDetail->twitch_id) {
        $avatarSourceOptions['twitch'] = __('Twitch');
    }
    $avatarSourcesMap = [
        'auto' => $userDetail->avatarFromSource('auto'),
        'local' => ($userDetail->avatar && $userDetail->avatar !== 'avatar.png') ? url('storage/upload/profile/' . $userDetail->avatar) : asset('storage/upload/profile/avatar.png'),
        'google' => $userDetail->avatarFromSource('google'),
        'github' => $userDetail->avatarFromSource('github'),
        'microsoft' => $userDetail->avatarFromSource('microsoft'),
        'twitch' => $userDetail->avatarFromSource('twitch'),
    ];

    // counters opcionais (se o controller fornecer)
    $lgpdCounters = $lgpdCounters ?? [
        'device_codes' => null,
        'games'        => null,
        'dlcs'         => null,
        'inspections'  => null,
        'eshop_titles' => null,
    ];
    $donationHistory = $donationHistory ?? collect();
    $premiumSupportSnapshot = $premiumSupportSnapshot ?? [
        'minimum' => 49.90,
        'support_total' => 0,
        'remaining' => 49.90,
        'qualified_at' => null,
        'valid_until' => null,
        'is_active' => false,
    ];
    $hasCounters = collect($lgpdCounters)->filter(fn($v) => $v !== null)->isNotEmpty();
    $allBadges = $allBadges ?? collect();
    $earnedBadgeIds = $earnedBadgeIds ?? [];
    $profileShareUrl = $profileShareUrl ?? route('posts.user', ['user' => \Auth::id()]);
    $referredByUser = $userDetail->referredBy;
    $isReferralLinked = !empty($userDetail->referred_by_user_id) && $referredByUser;
    $rawReferralCode = strtoupper(trim((string) ($userDetail->referral_code ?? '')));
    $canShareReferralLink = $userDetail->canUseReferralProgram()
        && $rawReferralCode !== ''
        && preg_match('/^[A-Z0-9]{1,32}$/', $rawReferralCode);
    $referralConnectUrl = $canShareReferralLink ? route('referral.connect', ['code' => $rawReferralCode]) : null;
@endphp

@section('title')
    {{ __('Meu perfil') }}
@endsection

@section('content')
    <style>
        .profile-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 12px;
            padding: 2rem;
            color: white;
            margin-bottom: 2rem;
        }

        .avatar-wrapper {
            position: relative;
            display: inline-block;
        }

        .avatar-wrapper img {
            border: 4px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15);
        }

        .stat-card {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            border-radius: 12px;
            padding: 1.5rem;
            text-align: center;
            border: none;
            transition: transform 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-4px);
        }

        .stat-card .stat-icon {
            font-size: 2rem;
            margin-bottom: 0.5rem;
            opacity: 0.8;
        }

        .stat-card .stat-value {
            font-size: 1.75rem;
            font-weight: 700;
            color: #2d3748;
        }

        .stat-card .stat-label {
            font-size: 0.875rem;
            color: #4a5568;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .donation-card {
            border-radius: 14px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 5px 18px rgba(15, 23, 42, 0.08);
            padding: 1.25rem;
            background: #fff;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .donation-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.2);
        }
        .donation-card .donation-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: #111827;
        }
        .donation-card .donation-meta {
            font-size: 0.85rem;
            color: #6b7280;
        }

        .modern-card {
            border-radius: 12px;
            border: none;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            transition: box-shadow 0.3s ease;
        }

        .modern-card:hover {
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
        }

        .nav-pills .nav-link {
            border-radius: 8px;
            padding: 0.75rem 1.25rem;
            transition: all 0.2s ease;
        }

        .nav-pills .nav-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .tab-mobile-dropdown .dropdown-toggle {
            min-height: 52px;
            border-radius: 12px;
            border: 1px solid #dbe4f1;
            background: #fff;
            font-weight: 600;
        }

        .tab-mobile-dropdown .dropdown-menu {
            width: 100%;
            border-radius: 12px;
        }

        .form-control, .form-select {
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            padding: 0.625rem 0.875rem;
        }

        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .btn-gradient {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            border-radius: 8px;
            padding: 0.625rem 1.5rem;
            font-weight: 600;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .btn-gradient:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
            color: white;
        }

        .info-badge {
            background: rgba(102, 126, 234, 0.1);
            color: #667eea;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 600;
        }

        .map-container {
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .badge-grid-item {
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: .75rem;
            background: #fff;
            height: 100%;
        }

        .badge-grid-item.is-locked {
            opacity: .55;
            filter: grayscale(.15);
        }

        .badge-icon-chip {
            width: 34px;
            height: 34px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid rgba(15, 23, 42, .08);
        }

        .avatar-source-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
            gap: .5rem;
            margin-top: .75rem;
        }

        .avatar-source-item {
            border: 1px solid #dbe4f0;
            border-radius: 10px;
            background: #fff;
            padding: .5rem;
            text-align: center;
            cursor: pointer;
            transition: all .15s ease;
        }

        .avatar-source-item:hover {
            border-color: #667eea;
            box-shadow: 0 2px 10px rgba(102, 126, 234, .2);
        }

        .avatar-source-item.is-active {
            border-color: #667eea;
            background: #eef2ff;
        }

        .avatar-source-thumb {
            width: 46px;
            height: 46px;
            border-radius: 999px;
            object-fit: cover;
            border: 2px solid #fff;
            box-shadow: 0 2px 8px rgba(0,0,0,.12);
            margin-bottom: .35rem;
        }

        .avatar-source-label {
            font-size: .82rem;
            font-weight: 600;
            color: #334155;
            line-height: 1.2;
        }
    </style>

    <div class="row">
        {{-- ALERTAS / FEEDBACK --}}
        <div class="col-12">
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i> {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Fechar') }}"></button>
                </div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <strong>{{ __('Ocorreram alguns problemas:') }}</strong>
                    <ul class="mb-0 mt-1">
                        @foreach($errors->all() as $e)
                            <li>{{ $e }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Fechar') }}"></button>
                </div>
            @endif
        </div>

        {{-- HEADER DO PERFIL --}}
        <div class="col-12">
            <div class="profile-header">
                <div class="row align-items-center">
                    <div class="col-md-auto text-center text-md-start mb-3 mb-md-0">
                        <div class="avatar-wrapper">
                            <img id="avatarPreview" src="{{ $avatar }}" class="rounded-circle" width="120" height="120" alt="{{ __('Avatar') }}" onerror="this.onerror=null;this.src='{{ asset('storage/upload/profile/avatar.png') }}';"/>
                        </div>
                    </div>
                    <div class="col-md">
                        <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
                            <h2 class="mb-0">{{ \Auth::user()->name }}</h2>
                            @include('partials.user_badges', ['user' => $userDetail, 'limit' => 1, 'size' => 'md', 'primaryOnly' => true])
                            @if($isSupporter)
                                <span class="badge bg-success text-white small">{{ __('Supporter') }}</span>
                            @endif
                        </div>
                        <p class="mb-2 opacity-75">
                            <i class="fas fa-envelope me-2"></i>{{ \Auth::user()->email }}
                        </p>
                        <span class="info-badge">
                            <i class="fas fa-user-tag me-1 text-white"></i>{{ $isSupporter ? __('Supporter') : __('Padrão') }}
                        </span>
                        @if(\Auth::user()->plan)
                            @php
                                $planBadgeStyle = [
                                    'Yoshi' => 'background: rgba(34, 197, 94, 0.1); color: #22c55e;',
                                    'Mario' => 'background: rgba(239, 68, 68, 0.1); color: #ef4444;',
                                    'Super Star' => 'background: rgba(234, 179, 8, 0.1); color: #eab308;'
                                ][\Auth::user()->plan] ?? 'background: rgba(99, 102, 241, 0.1); color: #6366f1;';
                            @endphp
                            <span class="info-badge ms-2" style="{{ $planBadgeStyle }}">
                                <i class="fas fa-star me-1"></i>{{ strtoupper(\Auth::user()->plan) }} ({{ __('Expira') }}: {{ \Auth::user()->plan_expire_date ? date('d/y', strtotime(\Auth::user()->plan_expire_date)) : '-' }})
                            </span>
                        @endif

                        @if(!empty($recurringSubscription))
                            @php
                                $subExpire = \Auth::user()->plan_expire_date
                                    ? \Carbon\Carbon::parse(\Auth::user()->plan_expire_date)->format('d/m/Y')
                                    : null;
                                $subCanceled = !empty($recurringSubscription->renewal_canceled_at);
                            @endphp
                            <div class="mt-3 p-3 rounded" style="background: rgba(99,102,241,0.06); border:1px solid rgba(99,102,241,0.18); max-width:520px;">
                                @if($subCanceled)
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <i class="fas fa-circle-info text-warning"></i>
                                        <strong>{{ __('Renovação cancelada') }}</strong>
                                    </div>
                                    <p class="mb-0 small opacity-75">
                                        {{ __('Sua assinatura continua ativa') }}@if($subExpire) {{ __('até') }} <strong>{{ $subExpire }}</strong>@endif. {{ __('Não haverá nova cobrança.') }}
                                    </p>
                                @else
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <i class="fas fa-rotate text-success"></i>
                                        <strong>{{ __('Assinatura ativa') }}</strong>
                                    </div>
                                    <p class="mb-2 small opacity-75">
                                        {{ __('Renova automaticamente.') }}@if($subExpire) {{ __('Ao cancelar, ela continua ativa até') }} <strong>{{ $subExpire }}</strong> {{ __('e não renova mais.') }}@endif
                                    </p>
                                    <form method="POST" action="{{ route('subscription.cancel') }}"
                                          onsubmit="return confirm('{{ __('Cancelar a renovação? Sua assinatura continua ativa até o vencimento.') }}');">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="fas fa-ban me-1"></i>{{ __('Cancelar assinatura') }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        @endif

                    </div>
        </div>
    </div>
</div>

        {{-- HISTÓRICO DE DOAÇÕES --}}
        <div class="col-12 mb-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap">
                        <h5 class="mb-0">{{ __('Histórico de Doações') }}</h5>
                        <small class="text-muted">{{ __('Acompanhe quanto foi investido em cada período.') }}</small>
                    </div>
                    <div class="alert {{ !empty($premiumSupportSnapshot['is_active']) ? 'alert-success' : 'alert-info' }} border-0 mb-4">
                        <div class="fw-semibold mb-1">
                            {{ !empty($premiumSupportSnapshot['is_active']) ? __('Benefício premium anual ativo') : __('Como liberar o premium anual') }}
                        </div>
                        <p class="mb-1 small">
                            {{-- Sem "velocidade total": o download não é mais servido por nós
                                 nem limitado por doação. O premium hoje vale por serviço
                                 online e cloud save nativo. --}}
                            {{ __('O premium não é um plano recorrente. Doações aprovadas que somarem :minimum coins ou mais dentro de até 12 meses liberam o serviço online e o cloud save nativo por 12 meses, a partir da doação que completou esse valor. Os downloads do catálogo são livres para todos. 1 coin = 1 unidade da moeda do seu pagamento.', ['minimum' => number_format((float) ($premiumSupportSnapshot['minimum'] ?? 49.90), 2, ',', '.')]) }}
                        </p>
                        @if(!empty($premiumSupportSnapshot['is_active']) && !empty($premiumSupportSnapshot['valid_until']))
                            <p class="mb-0 small">{{ __('Seu acesso por doação está ativo até :date.', ['date' => \Illuminate\Support\Carbon::parse($premiumSupportSnapshot['valid_until'])->format('d/m/Y')]) }}</p>
                        @else
                            <p class="mb-0 small">{{ __('Você tem :total coins em doações aprovadas nos últimos 12 meses e faltam :remaining coins para liberar o premium anual.', ['total' => number_format((float) ($premiumSupportSnapshot['support_total'] ?? 0), 2, ',', '.'), 'remaining' => number_format((float) ($premiumSupportSnapshot['remaining'] ?? 0), 2, ',', '.')]) }}</p>
                        @endif
                    </div>
                    @if($donationHistory->isEmpty())
                        <div class="text-center text-muted py-5">
                            <i class="fas fa-hand-holding-heart display-6 mb-3"></i>
                            <p class="mb-1">{{ __('Sem doações registradas ainda.') }}</p>
                            <p class="small">{{ __('Quando suas doações aprovadas somarem 49,90 coins dentro de até 12 meses, a conta libera o benefício premium anual.') }}</p>
                        </div>
                    @else
                        <div class="row row-cols-1 row-cols-sm-2 g-3">
                            @foreach($donationHistory as $donation)
                                <div class="col">
                                    <div class="donation-card">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <div>
                                                <small class="text-uppercase text-muted">{{ $donation->provider ?? __('Doação') }}</small>
                                                <h3 class="donation-value mb-0">{{ \App\Models\Utility::priceFormat($donation->amount ?? 0) }}</h3>
                                            </div>
                                            <span class="badge {{ $donation->status === 'approved' ? 'bg-success text-white' : 'bg-warning text-dark' }}">
                                                {{ ucfirst($donation->status ?? __('Pendente')) }}
                                            </span>
                                        </div>
                                        <p class="donation-meta mb-1">
                                            <i class="fas fa-receipt me-2"></i>{{ $donation->transaction_id ?? __('ID não disponível') }}
                                        </p>
                                        <p class="donation-meta mb-0">
                                            <i class="fas fa-calendar-alt me-2"></i>{{ $donation->paid_at ? $donation->paid_at->format('d/m/Y H:i') : __('Sem data') }}
                                        </p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- ESTATÍSTICAS --}}
        @if($hasCounters)
            <div class="col-12 mb-4">
                <div class="row g-3">
                    @if(!is_null($lgpdCounters['games']))
                        <div class="col-md-3 col-6">
                            <div class="stat-card">
                                <div class="stat-icon">🎮</div>
                                <div class="stat-value">{{ $lgpdCounters['games'] }}</div>
                                <div class="stat-label">{{ __('Jogos') }}</div>
                            </div>
                        </div>
                    @endif
                    @if(!is_null($lgpdCounters['dlcs']))
                        <div class="col-md-3 col-6">
                            <div class="stat-card">
                                <div class="stat-icon">🧩</div>
                                <div class="stat-value">{{ $lgpdCounters['dlcs'] }}</div>
                                <div class="stat-label">DLCs</div>
                            </div>
                        </div>
                    @endif
                    @if(!is_null($lgpdCounters['device_codes']))
                        <div class="col-md-3 col-6">
                            <div class="stat-card">
                                <div class="stat-icon">🎛️</div>
                                <div class="stat-value">{{ $lgpdCounters['device_codes'] }}</div>
                                <div class="stat-label">{{ __('Consoles') }}</div>
                                <div class="stat-label">{{ __('Consoles') }}</div>
                            </div>
                        </div>
                    @endif
                    @if(!is_null($lgpdCounters['eshop_titles']))
                        <div class="col-md-3 col-6">
                            <div class="stat-card">
                                <div class="stat-icon">🏪</div>
                                <div class="stat-value">{{ $lgpdCounters['eshop_titles'] }}</div>
                                <div class="stat-label">{{ __('Títulos eShop') }}</div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        {{-- CONTEÚDO PRINCIPAL --}}
        <div class="col-12">
            <div class="card modern-card">
            @section('title')
    {{ __('Meu perfil') }}
@endsection

@push('script-page')
    <script>
        function copyBadgeProfileLink() {
            const url = @json($profileShareUrl);
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url)
                    .then(() => toastr.success('{{ __('Link do perfil copiado!') }}'))
                    .catch(() => toastr.info(url));
                return;
            }
            toastr.info(url);
        }

        function copyReferralConnectLink() {
            const url = @json($referralConnectUrl);
            if (!url) return;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url)
                    .then(() => toastr.success('{{ __('Link de vínculo copiado!') }}'))
                    .catch(() => toastr.info(url));
                return;
            }
            toastr.info(url);
        }
    </script>
@endpush
                {{-- Tabs --}}
                <div class="px-4 pt-4 d-md-none">
                    <div class="dropdown tab-mobile-dropdown mb-3">
                        <button class="btn btn-light w-100 dropdown-toggle d-flex align-items-center justify-content-between"
                                type="button" data-bs-toggle="dropdown" aria-expanded="false" id="profileTabMobileCurrent">
                            <span class="d-inline-flex align-items-center gap-2">
                                <i class="fas fa-user"></i> {{ __('Perfil') }}
                            </span>
                        </button>
                        <ul class="dropdown-menu shadow-sm" id="profileTabMobileMenu">
                            <li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-mobile-tab-target="#tab-perfil" data-mobile-tab-trigger="#pills-profile-tab"><i class="fas fa-user"></i> {{ __('Perfil') }}</button></li>
                            <li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-mobile-tab-target="#tab-badges" data-mobile-tab-trigger="#pills-badges-tab"><i class="fas fa-award"></i> {{ __('Badges') }}</button></li>
                            <li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-mobile-tab-target="#tab-privacidade" data-mobile-tab-trigger="#pills-privacy-tab"><i class="fas fa-shield-alt"></i> {{ __('Privacidade') }}</button></li>
                            <li><button type="button" class="dropdown-item d-flex align-items-center gap-2" data-mobile-tab-target="#tab-doacoes" data-mobile-tab-trigger="#pills-donations-tab"><i class="fas fa-hand-holding-heart"></i> {{ __('Doações') }}</button></li>
                        </ul>
                    </div>
                </div>
                <ul class="nav nav-pills px-4 pt-4 d-none d-md-flex" id="pills-tab" role="tablist">
                    <li class="nav-item me-2">
                        <a class="nav-link active" id="pills-profile-tab" data-bs-toggle="pill" href="#tab-perfil" role="tab">
                            <i class="fas fa-user me-2"></i>{{ __('Perfil') }}
                        </a>
                    </li>
                    <li class="nav-item me-2">
                        <a class="nav-link" id="pills-badges-tab" data-bs-toggle="pill" href="#tab-badges" role="tab">
                            <i class="fas fa-award me-2"></i>{{ __('Badges') }}
                        </a>
                    </li>
                    <li class="nav-item me-2">
                        <a class="nav-link" id="pills-setting-tab" data-bs-toggle="pill" href="#tab-senha" role="tab">
                            <i class="fas fa-lock me-2"></i>{{ __('Senha') }}
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" id="pills-privacy-tab" data-bs-toggle="pill" href="#tab-privacidade" role="tab">
                            <i class="fas fa-shield-alt me-2"></i>{{ __('Privacidade') }}
                        </a>
                    </li>
                    <li class="nav-item ms-2">
                        <a class="nav-link" id="pills-donations-tab" data-bs-toggle="pill" href="#tab-doacoes" role="tab">
                            <i class="fas fa-hand-holding-heart me-2"></i>{{ __('Doações') }}
                        </a>
                    </li>
                </ul>

                <div class="tab-content p-4" id="pills-tabContent">
                    {{-- TAB: PERFIL --}}
                    <div class="tab-pane fade show active" id="tab-perfil" role="tabpanel">
                        {{ Form::model($userDetail, ['route' => ['update.account'], 'files' => true, 'method' => 'post', 'enctype' => 'multipart/form-data', 'id' => 'formProfile']) }}
                        @csrf
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">{{ __('Nome completo') }}</label>
                                {{ Form::text('name', null, ['class' => 'form-control', 'autocomplete' => 'name']) }}
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">{{ __('Email') }}</label>
                                {{ Form::email('email', null, ['class' => 'form-control', 'autocomplete' => 'email']) }}
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold">{{ __('Foto de perfil') }}</label>
                                <div class="input-group mb-2">
                                    <input type="file" name="avatar" id="avatarInput" class="form-control" accept="image/*">
                                    <button type="button" class="btn btn-outline-secondary" id="btnAvatarClear">
                                        <i class="fas fa-times me-1"></i>{{ __('Limpar') }}
                                    </button>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label fw-semibold" for="avatarSource">{{ __('Origem do avatar') }}</label>
                                    <select name="avatar_source" id="avatarSource" class="form-select" onchange="window.setAvatarSource && window.setAvatarSource(this.value)">
                                        @foreach($avatarSourceOptions as $sourceKey => $sourceLabel)
                                            <option value="{{ $sourceKey }}" {{ $selectedAvatarSource === $sourceKey ? 'selected' : '' }}>
                                                {{ $sourceLabel }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="avatar-source-grid" id="avatarSourceGrid">
                                    @foreach($avatarSourceOptions as $sourceKey => $sourceLabel)
                                        @php
                                            $thumb = $avatarSourcesMap[$sourceKey] ?? asset('storage/upload/profile/avatar.png');
                                        @endphp
                                        <button type="button"
                                                class="avatar-source-item {{ $selectedAvatarSource === $sourceKey ? 'is-active' : '' }}"
                                                data-avatar-source-item="{{ $sourceKey }}"
                                                onclick="window.setAvatarSource && window.setAvatarSource('{{ $sourceKey }}')">
                                            <img src="{{ $thumb }}"
                                                 class="avatar-source-thumb"
                                                 onerror="this.onerror=null;this.src='{{ asset('storage/upload/profile/avatar.png') }}';"
                                                 loading="eager"
                                                 referrerpolicy="no-referrer"
                                                 alt="{{ $sourceLabel }}">
                                            <div class="avatar-source-label">{{ $sourceLabel }}</div>
                                        </button>
                                    @endforeach
                                </div>
                                <small class="text-muted">{{ __('Escolha qual conta conectada deve fornecer sua foto. Se enviar uma nova foto, ela será usada quando selecionar "Foto enviada manualmente".') }}</small>
                            </div>

                            <div class="col-12"><hr class="my-4"></div>

                            {{-- SOCIAL ACCOUNTS SECTION MOVED HERE --}}
                            <div class="col-12">
                                <h6 class="mb-3"><i class="fas fa-link me-2"></i>{{ __('Contas Conectadas') }}</h6>
                                <div class="alert alert-info py-2">
                                    <i class="fas fa-info-circle me-2"></i>
                                    {{ __('Conecte suas redes sociais para facilitar o login e sincronizar sua foto de perfil.') }}
                                </div>
                                <div class="row g-3">
                                    {{-- Google --}}
                                    <div class="col-md-3">
                                        <div class="card border shadow-none h-100 mb-0">
                                            <div class="card-body text-center p-3">
                                                <i class="fab fa-google fa-2x text-danger mb-2"></i>
                                                <h6 class="mb-1">Google</h6>
                                                @if($userDetail->google_id)
                                                    <span class="badge bg-success mb-2"><i class="fas fa-check me-1"></i>{{ __('Conectado') }}</span>
                                                @else
                                                    <a href="{{ route('social.redirect', 'google') }}" class="btn btn-outline-danger btn-sm w-100 mt-1">{{ __('Conectar') }}</a>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
        
                                    {{-- GitHub --}}
                                    <div class="col-md-3">
                                        <div class="card border shadow-none h-100 mb-0">
                                            <div class="card-body text-center p-3">
                                                <i class="fab fa-github fa-2x text-dark mb-2"></i>
                                                <h6 class="mb-1">GitHub</h6>
                                                @if($userDetail->github_id)
                                                    <span class="badge bg-success mb-2"><i class="fas fa-check me-1"></i>{{ __('Conectado') }}</span>
                                                @else
                                                    <a href="{{ route('social.redirect', 'github') }}" class="btn btn-outline-dark btn-sm w-100 mt-1">{{ __('Conectar') }}</a>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
        
                                    {{-- Microsoft --}}
                                    <div class="col-md-3">
                                        <div class="card border shadow-none h-100 mb-0">
                                            <div class="card-body text-center p-3">
                                                <i class="fab fa-microsoft fa-2x text-primary mb-2"></i>
                                                <h6 class="mb-1">Microsoft</h6>
                                                @if($userDetail->microsoft_id)
                                                    <span class="badge bg-success mb-2"><i class="fas fa-check me-1"></i>{{ __('Conectado') }}</span>
                                                @else
                                                    <a href="{{ route('social.redirect', 'microsoft') }}" class="btn btn-outline-primary btn-sm w-100 mt-1">{{ __('Conectar') }}</a>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Twitch --}}
                                    <div class="col-md-3">
                                        <div class="card border shadow-none h-100 mb-0">
                                            <div class="card-body text-center p-3">
                                                <i class="fab fa-twitch fa-2x text-secondary mb-2"></i>
                                                <h6 class="mb-1">Twitch</h6>
                                                @if($userDetail->twitch_id)
                                                    <span class="badge bg-success mb-2"><i class="fas fa-check me-1"></i>{{ __('Conectado') }}</span>
                                                @else
                                                    <a href="{{ route('social.redirect', 'twitch') }}" class="btn btn-outline-secondary btn-sm w-100 mt-1">{{ __('Conectar') }}</a>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Discord --}}
                                    <div class="col-md-3">
                                        <div class="card border shadow-none h-100 mb-0">
                                            <div class="card-body text-center p-3">
                                                <i class="fab fa-discord fa-2x text-primary mb-2"></i>
                                                <h6 class="mb-1">Discord</h6>
                                                @if($userDetail->discord_id)
                                                    <span class="badge bg-success mb-2"><i class="fas fa-check me-1"></i>{{ __('Conectado') }}</span>
                                                    @if(!empty($discordStatus['discord_username']))
                                                        <div class="small text-muted mb-1">
                                                            <i class="fab fa-discord me-1"></i>{{ $discordStatus['discord_username'] }}
                                                        </div>
                                                    @endif
                                                    @if(!empty($discordStatus['discord_nick']) && $discordStatus['discord_nick'] !== $discordStatus['discord_username'])
                                                        <div class="small text-muted mb-1">
                                                            <i class="fas fa-tag me-1"></i>{{ $discordStatus['discord_nick'] }}
                                                        </div>
                                                    @endif
                                                    <div class="d-flex justify-content-center flex-wrap gap-1 mb-2">
                                                        @if(!empty($discordStatus['configured']))
                                                            @if($discordStatus['is_member'] === true)
                                                                <span class="badge bg-info">{{ __('No servidor') }}</span>
                                                            @elseif($discordStatus['is_member'] === false)
                                                                <span class="badge bg-warning text-dark">{{ __('Fora do servidor') }}</span>
                                                            @endif

                                                            @if(!empty($discordStatus['beta_role_id']) && $discordStatus['has_beta_role'] !== null)
                                                                @if($discordStatus['has_beta_role'])
                                                                    <span class="badge bg-primary">{{ __('Cargo beta ativo') }}</span>
                                                                @else
                                                                    <span class="badge bg-secondary">{{ __('Sem cargo beta') }}</span>
                                                                @endif
                                                            @endif
                                                        @endif
                                                    </div>

                                                    @if(!empty($discordStatus['error']))
                                                        <div class="small text-danger mb-2">{{ __('Falha ao consultar Discord no momento.') }}</div>
                                                    @endif

                                                    <form action="{{ route('profile.discord.sync') }}" method="POST" class="mt-1">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline-primary btn-sm w-100">
                                                            {{ __('Sincronizar cargos') }}
                                                        </button>
                                                    </form>
                                                @else
                                                    <a href="{{ route('social.redirect', 'discord') }}" class="btn btn-outline-primary btn-sm w-100 mt-1">{{ __('Conectar') }}</a>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12 text-end mt-4">
                                <button type="submit" class="btn btn-gradient" data-loading-text="{{ __('Salvando...') }}">
                                    <span class="btn-text"><i class="fas fa-save me-2"></i>{{ __('Atualizar Perfil') }}</span>
                                    <span class="spinner-border spinner-border-sm ms-2 d-none" role="status"></span>
                                </button>
                            </div>
                        </div>
                        {{ Form::close() }}

                        <div class="card border shadow-none mt-4 mb-0">
                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                                    <h6 class="mb-0"><i class="fas fa-user-plus me-2"></i>{{ __('Vínculo de Referral') }}</h6>
                                    @if($canShareReferralLink)
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="copyReferralConnectLink()">
                                            <i class="fas fa-link me-1"></i>{{ __('Copiar link de vínculo') }}
                                        </button>
                                    @endif
                                </div>

                                @if($isReferralLinked)
                                    <div class="alert alert-success py-2 mb-0">
                                        <i class="fas fa-check-circle me-2"></i>
                                        {{ __('Sua conta está vinculada ao divulgador :name (:code).', [
                                            'name' => $referredByUser->name,
                                            'code' => strtoupper((string) $referredByUser->referral_code),
                                        ]) }}
                                    </div>
                                @else
                                    <p class="text-muted small mb-3">
                                        {{ __('Se você criou a conta sem indicação, pode vincular agora usando um código de referral válido.') }}
                                    </p>
                                    <form action="{{ route('profile.referral.apply') }}" method="POST" class="row g-2">
                                        @csrf
                                        <div class="col-md-8">
                                            <input type="text"
                                                   name="referral_code"
                                                   class="form-control"
                                                   maxlength="32"
                                                   placeholder="{{ __('Digite o código do divulgador') }}"
                                                   value="{{ old('referral_code') }}"
                                                   required>
                                        </div>
                                        <div class="col-md-4 d-grid">
                                            <button type="submit" class="btn btn-outline-primary">
                                                <i class="fas fa-check me-1"></i>{{ __('Vincular código') }}
                                            </button>
                                        </div>
                                    </form>
                                @endif

                                @if($canShareReferralLink)
                                    <div class="mt-3 small text-muted">
                                        {{ __('Seu endpoint compartilhável para vincular contas já cadastradas:') }}
                                        <div><code>{{ $referralConnectUrl }}</code></div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="tab-badges" role="tabpanel">
                        <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
                            <div>
                                <h5 class="mb-0">{{ __('Conquistas e Badges') }}</h5>
                                <small class="text-muted">{{ __('Recompensas visuais por participação na plataforma. Estes ícones aparecem ao lado do seu nome no mural/comentários.') }}</small>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-primary">{{ count($earnedBadgeIds) }} / {{ $allBadges->count() }} {{ __('desbloqueados') }}</span>
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="copyBadgeProfileLink()">
                                    <i class="fas fa-share-alt me-1"></i> {{ __('Compartilhar perfil') }}
                                </button>
                            </div>
                        </div>
                        <div class="row g-2">
                            @forelse($allBadges as $badge)
                                @php $earned = in_array($badge->id, $earnedBadgeIds, true); @endphp
                                <div class="col-12 col-md-6 col-xl-4">
                                    <div class="badge-grid-item {{ $earned ? '' : 'is-locked' }}">
                                        <div class="d-flex align-items-start gap-2">
                                            <span class="badge-icon-chip"
                                                  style="background: {{ $badge->bg_color ?? '#eef2ff' }}; color: {{ $badge->color ?? '#4338ca' }};">
                                                <i class="bi {{ $badge->icon ?? 'bi-award' }}"></i>
                                            </span>
                                            <div class="flex-grow-1">
                                                <div class="d-flex align-items-center justify-content-between">
                                                    <strong class="small">{{ $badge->name }}</strong>
                                                    <span class="badge {{ $earned ? 'bg-success' : 'bg-secondary' }}">
                                                        {{ $earned ? __('Desbloqueado') : __('Bloqueado') }}
                                                    </span>
                                                </div>
                                                <div class="small text-muted mt-1">{{ $badge->description }}</div>
                                                @if($earned)
                                                    <form action="{{ route('profile.badges.primary') }}" method="POST" class="mt-2">
                                                        @csrf
                                                        <input type="hidden" name="badge_id" value="{{ (int)$badge->id }}">
                                                        @if((int)($userDetail->primary_badge_id ?? 0) === (int)$badge->id)
                                                            <button class="btn btn-sm btn-success" type="button" disabled>
                                                                <i class="bi bi-pin-angle-fill me-1"></i>{{ __('Badge principal') }}
                                                            </button>
                                                            <button class="btn btn-sm btn-outline-secondary" type="submit" name="badge_id" value="">
                                                                {{ __('Desfixar') }}
                                                            </button>
                                                        @else
                                                            <button class="btn btn-sm btn-outline-primary" type="submit">
                                                                <i class="bi bi-pin-angle me-1"></i>{{ __('Fixar como principal') }}
                                                            </button>
                                                        @endif
                                                    </form>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <div class="col-12">
                                    <div class="text-muted small">{{ __('Nenhum badge cadastrado no sistema ainda.') }}</div>
                                </div>
                            @endforelse
                        </div>
                    </div>

                    <div class="tab-pane fade" id="tab-privacidade" role="tabpanel">
                        <div class="row g-4">
                            <div class="col-12 col-lg-7">
                                <div class="card border shadow-none h-100 mb-0">
                                    <div class="card-body">
                                        <h5 class="mb-2"><i class="fas fa-user-shield me-2"></i>{{ __('Privacidade social') }}</h5>
                                        <p class="text-muted small mb-4">{{ __('Controle global do seu perfil social, DMs e dados de contato no mural.') }}</p>

                                        <form action="{{ route('update.account') }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="name" value="{{ old('name', $userDetail->name) }}">
                                            <input type="hidden" name="email" value="{{ old('email', $userDetail->email) }}">
                                            <input type="hidden" name="avatar_source" value="{{ $selectedAvatarSource }}">

                                            <div class="form-check form-switch mb-4">
                                                <input class="form-check-input" type="checkbox" id="social_profile_private" name="social_profile_private" value="1" {{ old('social_profile_private', $userDetail->social_profile_private) ? 'checked' : '' }}>
                                                <label class="form-check-label fw-semibold" for="social_profile_private">{{ __('Perfil privado') }}</label>
                                                <div class="small text-muted mt-1">{{ __('Somente seguidores veem seu perfil social e posts do mural.') }}</div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label fw-semibold" for="social_dm_privacy">{{ __('Quem pode enviar DM') }}</label>
                                                <select class="form-select" id="social_dm_privacy" name="social_dm_privacy">
                                                    <option value="everyone" {{ old('social_dm_privacy', $userDetail->social_dm_privacy ?? 'everyone') === 'everyone' ? 'selected' : '' }}>{{ __('Todos') }}</option>
                                                    <option value="followers" {{ old('social_dm_privacy', $userDetail->social_dm_privacy ?? 'everyone') === 'followers' ? 'selected' : '' }}>{{ __('Somente seguidores') }}</option>
                                                    <option value="nobody" {{ old('social_dm_privacy', $userDetail->social_dm_privacy ?? 'everyone') === 'nobody' ? 'selected' : '' }}>{{ __('Ninguém') }}</option>
                                                </select>
                                            </div>

                                            <div class="mb-4">
                                                <label class="form-label fw-semibold" for="social_contact_privacy">{{ __('Quem pode ver telefone e WhatsApp') }}</label>
                                                <select class="form-select" id="social_contact_privacy" name="social_contact_privacy">
                                                    <option value="followers" {{ old('social_contact_privacy', $userDetail->social_contact_privacy ?? 'followers') === 'followers' ? 'selected' : '' }}>{{ __('Somente seguidores') }}</option>
                                                    <option value="everyone" {{ old('social_contact_privacy', $userDetail->social_contact_privacy ?? 'followers') === 'everyone' ? 'selected' : '' }}>{{ __('Todos') }}</option>
                                                    <option value="nobody" {{ old('social_contact_privacy', $userDetail->social_contact_privacy ?? 'followers') === 'nobody' ? 'selected' : '' }}>{{ __('Ninguém') }}</option>
                                                </select>
                                            </div>

                                            <div class="text-end">
                                                <button type="submit" class="btn btn-gradient">
                                                    <i class="fas fa-save me-2"></i>{{ __('Salvar privacidade') }}
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12 col-lg-5">
                                <div class="card border shadow-none h-100 mb-0 bg-light">
                                    <div class="card-body">
                                        <h6 class="fw-bold mb-3">{{ __('Resumo atual') }}</h6>
                                        <div class="d-flex flex-column gap-3 small">
                                            <div>
                                                <div class="text-muted">{{ __('Perfil') }}</div>
                                                <strong>{{ ($userDetail->social_profile_private ?? false) ? __('Privado') : __('Público') }}</strong>
                                            </div>
                                            <div>
                                                <div class="text-muted">{{ __('DM') }}</div>
                                                <strong>{{ $userDetail->social_dm_privacy_label }}</strong>
                                            </div>
                                            <div>
                                                <div class="text-muted">{{ __('Telefone / WhatsApp') }}</div>
                                                <strong>{{ $userDetail->social_contact_privacy_label }}</strong>
                                            </div>
                                        </div>

                                        <hr>

                                        <ul class="small text-muted mb-0 ps-3">
                                            <li>{{ __('O feed esconde seus posts de quem não puder ver seu perfil.') }}</li>
                                            <li>{{ __('DM, telefone e WhatsApp obedecem essa regra em todo o mural.') }}</li>
                                            <li>{{ __('Super admins continuam com acesso de moderação.') }}</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card border-danger shadow-none mb-0">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                                            <div>
                                                <h5 class="text-danger mb-2"><i class="fas fa-trash-alt me-2"></i>{{ __('Excluir minha conta') }}</h5>
                                                <p class="text-muted small mb-0">
                                                    {{ __('Remove permanentemente sua conta e tudo relacionado na NPShop, incluindo consoles, jogos, saves, shares, doações, badges, posts, tokens e sessões.') }}
                                                </p>
                                            </div>
                                            <a href="{{ route('account.delete.confirm') }}" class="btn btn-outline-danger">
                                                {{ __('Excluir minha conta') }}
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="tab-doacoes" role="tabpanel">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="mb-0">{{ __('Histórico de Doações') }}</h5>
                            <a href="{{ route('donate.public') }}" class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-plus me-1"></i>{{ __('Nova Doação') }}
                            </a>
                        </div>
                        <div class="alert {{ !empty($premiumSupportSnapshot['is_active']) ? 'alert-success' : 'alert-warning' }} border-0">
                            <p class="mb-1 small">
                                {{ __('Premium é um benefício anual por apoio, não uma assinatura. Doações aprovadas que somarem :minimum coins dentro de até 12 meses liberam o acesso premium por 12 meses a partir da última doação que completou esse valor. 1 coin = 1 unidade da moeda do seu pagamento.', ['minimum' => number_format((float) ($premiumSupportSnapshot['minimum'] ?? 49.90), 2, ',', '.')]) }}
                            </p>
                            @if(!empty($premiumSupportSnapshot['is_active']) && !empty($premiumSupportSnapshot['valid_until']))
                                <p class="mb-0 small">{{ __('Acesso atual válido até :date.', ['date' => \Illuminate\Support\Carbon::parse($premiumSupportSnapshot['valid_until'])->format('d/m/Y')]) }}</p>
                            @else
                                <p class="mb-0 small">{{ __('Nos últimos 12 meses você acumula :total coins e faltam :remaining coins para liberar o premium.', ['total' => number_format((float) ($premiumSupportSnapshot['support_total'] ?? 0), 2, ',', '.'), 'remaining' => number_format((float) ($premiumSupportSnapshot['remaining'] ?? 0), 2, ',', '.')]) }}</p>
                            @endif
                        </div>

                        @if($donationHistory->isEmpty())
                            <div class="alert alert-light border mb-0">
                                {{ __('Nenhuma doação registrada para esta conta ainda.') }}
                            </div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead class="bg-light">
                                        <tr>
                                            <th>{{ __('Data') }}</th>
                                            <th>{{ __('ID Transação') }}</th>
                                            <th>{{ __('Valor') }}</th>
                                            <th>{{ __('Status') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($donationHistory as $donation)
                                            <tr>
                                                <td>
                                                    {{ $donation->paid_at ? $donation->paid_at->format('d/m/Y H:i') : $donation->created_at->format('d/m/Y H:i') }}
                                                </td>
                                                <td><small class="text-muted font-monospace">{{ $donation->transaction_id }}</small></td>
                                                <td class="fw-bold text-success">
                                                    {{ number_format($donation->amount, 2, ',', '.') }} coins
                                                </td>
                                                <td>
                                                    @php
                                                        $statusMap = [
                                                            'paid' => ['success', __('Aprovado')],
                                                            'approved' => ['success', __('Aprovado')],
                                                            'pending' => ['warning', __('Pendente')],
                                                            'refunded' => ['danger', __('Devolvido')],
                                                            'cancelled' => ['secondary', __('Cancelado')],
                                                        ];
                                                        [$color, $label] = $statusMap[$donation->status] ?? ['secondary', $donation->status];
                                                    @endphp
                                                    <span class="badge bg-{{ $color }}">{{ $label }}</span>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

@endsection

@push('script-page')
    <script>
        const avatarSourceUrls = @json($avatarSourcesMap);
        const defaultAvatarUrl = @json(asset('storage/upload/profile/avatar.png'));

        // Avatar preview + clear
        (function() {
            const input = document.getElementById('avatarInput');
            const img   = document.getElementById('avatarPreview');
            const btnCl = document.getElementById('btnAvatarClear');
            const sourceSelect = document.getElementById('avatarSource');
            const sourceGrid = document.getElementById('avatarSourceGrid');

            function refreshActiveSource() {
                if (!sourceGrid || !sourceSelect) return;
                sourceGrid.querySelectorAll('[data-avatar-source-item]').forEach((el) => {
                    el.classList.toggle('is-active', el.getAttribute('data-avatar-source-item') === sourceSelect.value);
                });
            }

            if (input && img) {
                input.addEventListener('change', function(e) {
                    const file = e.target.files && e.target.files[0];
                    if (!file) return;
                    const url = URL.createObjectURL(file);
                    img.src = url;
                    img.onload = () => URL.revokeObjectURL(url);
                });
            }
            if (btnCl && input) {
                btnCl.addEventListener('click', function() {
                    input.value = '';
                    const source = sourceSelect ? sourceSelect.value : 'local';
                    img.src = avatarSourceUrls[source] || defaultAvatarUrl;
                });
            }
            window.setAvatarSource = function(source) {
                if (!sourceSelect || !img) return;
                sourceSelect.value = source;
                img.src = avatarSourceUrls[source] || defaultAvatarUrl;
                refreshActiveSource();
            };

            if (sourceSelect) {
                sourceSelect.addEventListener('change', function() {
                    window.setAvatarSource(sourceSelect.value);
                });
            }

            refreshActiveSource();
        })();

        (function() {
            const menu = document.getElementById('profileTabMobileMenu');
            const current = document.getElementById('profileTabMobileCurrent');
            const triggers = {
                '#tab-perfil': document.querySelector('#pills-profile-tab'),
                '#tab-badges': document.querySelector('#pills-badges-tab'),
                '#tab-privacidade': document.querySelector('#pills-privacy-tab'),
                '#tab-doacoes': document.querySelector('#pills-donations-tab'),
            };

            function syncMobileLabel(tabId) {
                if (!current) return;
                const labels = {
                    '#tab-perfil': '<i class="fas fa-user"></i> {{ __('Perfil') }}',
                    '#tab-badges': '<i class="fas fa-award"></i> {{ __('Badges') }}',
                    '#tab-privacidade': '<i class="fas fa-shield-alt"></i> {{ __('Privacidade') }}',
                    '#tab-doacoes': '<i class="fas fa-hand-holding-heart"></i> {{ __('Doações') }}',
                };
                current.querySelector('span').innerHTML = labels[tabId] || labels['#tab-perfil'];
            }

            if (menu) {
                menu.querySelectorAll('[data-mobile-tab-target]').forEach((btn) => {
                    btn.addEventListener('click', function() {
                        const target = btn.getAttribute('data-mobile-tab-target');
                        const trigger = triggers[target];
                        if (trigger && window.bootstrap?.Tab) {
                            new bootstrap.Tab(trigger).show();
                            syncMobileLabel(target);
                        }
                    });
                });
            }

            Object.entries(triggers).forEach(([tabId, trigger]) => {
                if (!trigger) return;
                trigger.addEventListener('shown.bs.tab', () => syncMobileLabel(tabId));
            });
        })();

        // Submit buttons with loading state
        (function() {
            function wireForm(formId) {
                const form = document.getElementById(formId);
                if (!form) return;
                form.addEventListener('submit', function() {
                    const btn = form.querySelector('button[type="submit"]');
                    if (!btn) return;
                    const textEl = btn.querySelector('.btn-text');
                    const spinEl = btn.querySelector('.spinner-border');
                    const loadingText = btn.getAttribute('data-loading-text') || '{{ __('Processando...') }}';
                    btn.disabled = true;
                    if (textEl) textEl.textContent = loadingText;
                    if (spinEl) spinEl.classList.remove('d-none');
                }, { once: true });
            }
            ['formProfile','formPassword','formReport','formErase'].forEach(wireForm);
        })();
    </script>
@endpush
