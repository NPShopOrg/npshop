@extends('layouts.admin')

@section('title')
    {{ __('Gerenciar Usuário:') }} {{ $user->name }}
@endsection

@section('breadcrumb')
    <a href="{{ route('admin.users.index') }}">{{ __('Usuários') }}</a> / {{ __('Detalhes') }}
@endsection

@section('content')
@php
    $paidStatuses = ['approved', 'paid'];
    $adminViewer = auth()->user();
    $access = $user->admin_access ?? ['key' => 'padrao', 'is_premium' => false, 'label' => 'Padrão', 'detail' => 'Sem premium ativo', 'badge_class' => 'bg-secondary'];
    $canFinanceView = \App\Support\AdminGovernance::canAccessDomain($adminViewer, 'finance');
    $canFinanceManage = $canFinanceView;
    $canSupportView = \App\Support\AdminGovernance::canAccessDomain($adminViewer, 'support');
    $canUserOpsView = \App\Support\AdminGovernance::canAccessDomain($adminViewer, 'user_ops');
    $canUserOpsManage = $canUserOpsView;
    $canSeeAccount = $canUserOpsView;
    $canSeeConsoles = $canUserOpsView || $canSupportView;
    $canSeeGames = $canUserOpsView;
    $canSeeSaves = $canUserOpsView || $canSupportView;
    $canSeeShares = $canUserOpsView;
    $canSeeDonations = $canFinanceView;
    $canSeeBadges = $canUserOpsView;
    $canSeeFolders = $canUserOpsView;
    $visibleTabs = collect([
        ['id' => 'account', 'label' => __('Conta'), 'icon' => 'fas fa-user-cog', 'visible' => $canSeeAccount],
        ['id' => 'consoles', 'label' => __('Consoles'), 'icon' => 'fas fa-mobile-alt', 'visible' => $canSeeConsoles],
        ['id' => 'games', 'label' => __('Jogos'), 'icon' => 'fas fa-gamepad', 'visible' => $canSeeGames],
        ['id' => 'saves', 'label' => __('Saves'), 'icon' => 'fas fa-database', 'visible' => $canSeeSaves],
        ['id' => 'shares', 'label' => __('Shares') . ' (' . (int) ($user->shares_count ?? $user->shares->count()) . ')', 'icon' => 'fas fa-share-alt', 'visible' => $canSeeShares],
        ['id' => 'donations', 'label' => __('Doações') . ' (' . (int) ($user->donations_count ?? ($donationsForAnalysis ?? collect())->count()) . ')', 'icon' => 'fas fa-donate', 'visible' => $canSeeDonations],
        ['id' => 'badges', 'label' => __('Badges') . ' (' . (int) ($user->badges_count ?? $user->badges->count()) . ')', 'icon' => 'fas fa-award', 'visible' => $canSeeBadges],
        ['id' => 'folders', 'label' => __('Pastas'), 'icon' => 'fas fa-folder', 'visible' => $canSeeFolders],
    ])->filter(fn ($tab) => $tab['visible'])->values();
    $activeSection = isset($activeSection) && $visibleTabs->contains(fn ($tab) => $tab['id'] === $activeSection)
        ? $activeSection
        : ($visibleTabs->first()['id'] ?? null);
    $fmtBytes = function (int $bytes): string {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $power = (int) floor(log($bytes, 1024));
        $power = min($power, count($units) - 1);
        $value = $bytes / (1024 ** $power);

        return number_format($value, $power === 0 ? 0 : 2, ',', '.') . ' ' . $units[$power];
    };
@endphp

<style>
    .user-profile-card {
        border: none;
        border-radius: 15px;
        overflow: hidden;
    }
    .user-profile-header {
        background: linear-gradient(135deg, #0d6efd 0%, #14b8a6 100%);
        padding: 30px 20px;
        text-align: center;
        color: white;
    }
    .user-avatar-main {
        width: 112px;
        height: 112px;
        border-radius: 50%;
        border: 4px solid rgba(255,255,255,0.3);
        object-fit: cover;
        background: white;
    }
    .status-badge-floating {
        position: absolute;
        bottom: 4px;
        right: 4px;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        border: 2px solid white;
    }
    .nav-tabs-custom {
        border-bottom: none;
        background: #f8fafc;
        padding: 10px 10px 0;
        border-radius: 12px 12px 0 0;
        overflow-x: auto;
        flex-wrap: nowrap;
    }
    .nav-tabs-custom .nav-link {
        border: none;
        color: #556;
        font-weight: 600;
        padding: 10px 16px;
        border-radius: 8px;
        margin-right: 6px;
        white-space: nowrap;
    }
    .nav-tabs-custom .nav-link.active {
        background: white;
        color: #0d6efd;
        box-shadow: 0 4px 12px rgba(0,0,0,.08);
    }
    .stat-mini-card {
        background: #f8f9fa;
        border-radius: 10px;
        padding: 12px;
        text-align: center;
        border: 1px solid #edf2f7;
    }
    .stat-mini-card i {
        font-size: 1.2rem;
        margin-bottom: 5px;
        display: block;
    }
    .mobile-entity-card {
        border: 1px solid #e9ecef;
        border-radius: 12px;
        padding: 14px;
        background: #fff;
    }
    .mobile-entity-card code {
        word-break: break-all;
    }
    .mobile-card-title {
        font-weight: 700;
        font-size: .95rem;
        line-height: 1.25;
    }
    .mobile-card-subtitle {
        color: #6c757d;
        font-size: .8rem;
    }
    .badge-chip {
        display: inline-flex;
        align-items: center;
        gap: .4rem;
        padding: .25rem .55rem;
        border-radius: 999px;
        font-size: .75rem;
        border: 1px solid rgba(15,23,42,.08);
        white-space: nowrap;
    }
    .admin-readonly [data-bs-target*="edit"],
    .admin-readonly form[action*="/admin/users/"] {
        display: none !important;
    }
</style>

<div class="row">
    <div class="col-xl-4 col-lg-5">
        <div class="card user-profile-card shadow-sm mb-4">
            <div class="user-profile-header">
                <div class="position-relative d-inline-block mb-3">
                    <img src="{{ $user->avatar_url }}" class="user-avatar-main" onerror="this.onerror=null;this.src='{{ asset('storage/upload/profile/avatar.png') }}';">
                    <div class="status-badge-floating {{ $user->is_active ? 'bg-success' : 'bg-danger' }}"></div>
                </div>
                <h4 class="mb-1 fw-bold text-white">{{ $user->name }}</h4>
                <p class="opacity-75 mb-1">{{ $user->email }}</p>
                <div class="d-flex flex-wrap justify-content-center gap-2">
                    <span class="badge bg-white text-primary px-3 py-2 rounded-pill">{{ strtoupper($user->type_label) }}</span>
                    <span class="badge {{ $user->is_active ? 'bg-success' : 'bg-danger' }} px-3 py-2 rounded-pill">{{ $user->is_active ? __('Ativo') : __('Inativo') }}</span>
                    <span class="badge {{ $access['badge_class'] }} px-3 py-2 rounded-pill">{{ $access['label'] }}</span>
                </div>
            </div>
            <div class="card-body">
                <div class="border rounded-3 p-3 mb-3 bg-light-subtle">
                    <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                        <div>
                            <div class="small text-muted mb-1">{{ __('Acesso efetivo') }}</div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge {{ $access['badge_class'] }}">{{ $access['label'] }}</span>
                                <span class="badge {{ $user->normalized_type === 'super admin' ? 'bg-danger' : 'bg-info text-dark' }}">{{ $user->type_label }}</span>
                            </div>
                            <div class="small text-muted mt-2">{{ $access['detail'] }}</div>
                        </div>
                        @if(!empty($user->admin_device_id))
                            <div class="text-start text-md-end">
                                <div class="small text-muted mb-1">{{ __('Device principal') }}</div>
                                <code>{{ $user->admin_device_id }}</code>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    @if($canSeeGames)
                        <div class="col-4"><div class="stat-mini-card"><i class="fas fa-gamepad text-primary"></i><span class="d-block fw-bold h5 mb-0">{{ (int) ($user->games_count ?? $user->games->count()) }}</span><small class="text-muted">{{ __('Jogos') }}</small></div></div>
                    @endif
                    @if($canSeeConsoles)
                        <div class="col-4"><div class="stat-mini-card"><i class="fas fa-mobile-alt text-success"></i><span class="d-block fw-bold h5 mb-0">{{ (int) ($user->consoles_count ?? $user->consoles->count()) }}</span><small class="text-muted">{{ __('Consoles') }}</small></div></div>
                    @endif
                    @if($canSeeSaves)
                        <div class="col-4"><div class="stat-mini-card"><i class="fas fa-database text-info"></i><span class="d-block fw-bold h5 mb-0">{{ (int) ($user->saves_count ?? $user->saves->count()) }}</span><small class="text-muted">{{ __('Saves') }}</small></div></div>
                    @endif
                    @if($canSeeShares)
                        <div class="col-4"><div class="stat-mini-card"><i class="fas fa-share-alt text-warning"></i><span class="d-block fw-bold h5 mb-0">{{ (int) ($user->shares_count ?? $user->shares->count()) }}</span><small class="text-muted">{{ __('Shares') }}</small></div></div>
                    @endif
                    @if($canSeeBadges)
                        <div class="col-4"><div class="stat-mini-card"><i class="fas fa-medal text-dark"></i><span class="d-block fw-bold h5 mb-0">{{ (int) ($user->badges_count ?? $user->badges->count()) }}</span><small class="text-muted">{{ __('Badges') }}</small></div></div>
                    @endif
                    @if($canSeeDonations)
                        <div class="col-4"><div class="stat-mini-card"><i class="fas fa-donate text-danger"></i><span class="d-block fw-bold h6 mb-0">R$ {{ number_format($donationStats['total'] ?? 0, 2, ',', '.') }}</span><small class="text-muted">{{ __('Doações') }}</small></div></div>
                    @endif
                </div>

                @if($canSeeSaves || $canSeeConsoles)
                <div class="border rounded-3 p-3 mb-3 bg-light-subtle">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-semibold">{{ __('Banda (mês atual)') }}</span>
                        <span class="badge bg-light text-dark border">{{ $bandwidthStats['window_key'] ?? now()->format('Y-m') }}</span>
                    </div>
                    <div class="small text-muted mb-2">
                        {{ __('Usado na cota') }}: <strong>{{ $fmtBytes((int) ($bandwidthStats['bytes_used'] ?? 0)) }}</strong>
                        / {{ __('Cota') }}: <strong>{{ $fmtBytes((int) ($bandwidthStats['bytes_limit'] ?? 0)) }}</strong>
                        ({{ number_format((float) ($bandwidthStats['usage_pct'] ?? 0), 2, ',', '.') }}%)
                    </div>
                    <div class="small text-muted mb-2">
                        {{ __('Franquia mensal restante') }}: <strong>{{ $fmtBytes((int) ($bandwidthStats['bytes_remaining'] ?? 0)) }}</strong>
                        | {{ __('Banda extra') }}: <strong>{{ $fmtBytes((int) ($bandwidthStats['bonus_bytes'] ?? 0)) }}</strong>
                        | {{ __('Disponível total') }}: <strong>{{ $fmtBytes((int) ($bandwidthStats['bytes_total_available'] ?? 0)) }}</strong>
                    </div>
                    <div class="small text-muted mb-2">
                        {{ __('Downloads no mês') }}: <strong>{{ (int) ($bandwidthStats['downloads_count_month'] ?? 0) }}</strong>
                        | {{ __('Total') }}: <strong>{{ (int) ($bandwidthStats['downloads_count_total'] ?? 0) }}</strong>
                    </div>
                    <div class="small text-muted">
                        {{ __('Baixado real no mês') }}: <strong>{{ $fmtBytes((int) ($bandwidthStats['downloaded_bytes_month'] ?? 0)) }}</strong>
                        | {{ __('Debitado (uso real 1:1)') }}: <strong>{{ $fmtBytes((int) ($bandwidthStats['quota_debit_by_policy_month'] ?? 0)) }}</strong>
                    </div>
                </div>
                @endif

                <ul class="list-group list-group-flush border-top">
                    <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-2"><span class="text-muted">{{ __('Username') }}</span><span class="fw-semibold">{{ $user->username }}</span></li>
                    <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-2"><span class="text-muted">{{ __('Membro desde') }}</span><span class="fw-semibold">{{ $user->created_at->format('d/m/Y') }}</span></li>
                    <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-2"><span class="text-muted">{{ __('Último login') }}</span><span class="fw-semibold">{{ optional($user->last_login_at)->format('d/m/Y H:i') ?: '-' }}</span></li>
                    @if($canSeeDonations)
                        <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-2"><span class="text-muted">{{ __('Premium 12m') }}</span><span class="fw-semibold">R$ {{ number_format((float) ($premiumSupportTotal12m ?? 0), 2, ',', '.') }}</span></li>
                    @endif
                    <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-2"><span class="text-muted">{{ __('Acesso efetivo') }}</span><span class="fw-semibold">{{ $access['label'] }}</span></li>
                    <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-2"><span class="text-muted">{{ __('ID Sistema') }}</span><code>#{{ $user->id }}</code></li>
                    @if(!empty($user->admin_device_id))
                        <li class="list-group-item d-flex justify-content-between align-items-center px-0 py-2"><span class="text-muted">{{ __('Device principal') }}</span><code>{{ $user->admin_device_id }}</code></li>
                    @endif
                </ul>

                <div class="mt-3 d-grid gap-2">
                    <form action="{{ route('admin.users.toggle-status', $user->id) }}" method="POST">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn w-100 {{ $user->is_active ? 'btn-outline-danger' : 'btn-success' }}">
                            {{ $user->is_active ? __('Desativar Conta') : __('Ativar Conta') }}
                        </button>
                    </form>
                    @if($canSeeAccount)
                        <a href="{{ route('admin.users.show', ['id' => $user->id, 'section' => 'account']) }}" class="btn btn-outline-primary">{{ __('Editar Conta') }}</a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-8 col-lg-7">
        <div class="card border-0 shadow-sm" style="border-radius: 15px; overflow: hidden;">
            <ul class="nav nav-tabs nav-tabs-custom" id="userTabs" role="tablist">
                @foreach($visibleTabs as $tab)
                    <li class="nav-item">
                        <a class="nav-link {{ $tab['id'] === $activeSection ? 'active' : '' }}" href="{{ route('admin.users.show', ['id' => $user->id, 'section' => $tab['id']]) }}">
                            <i class="{{ $tab['icon'] }} me-1"></i>{{ $tab['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>

            <div class="card-body p-0">
                @php
                    $sectionPartials = [
                        'account' => 'admin.users.sections.account',
                        'consoles' => 'admin.users.sections.consoles',
                        'games' => 'admin.users.sections.games',
                        'saves' => 'admin.users.sections.saves',
                        'shares' => 'admin.users.sections.shares',
                        'donations' => 'admin.users.sections.donations',
                        'badges' => 'admin.users.sections.badges',
                        'folders' => 'admin.users.sections.folders',
                    ];
                    $sectionVisibility = [
                        'account' => $canSeeAccount,
                        'consoles' => $canSeeConsoles,
                        'games' => $canSeeGames,
                        'saves' => $canSeeSaves,
                        'shares' => $canSeeShares,
                        'donations' => $canSeeDonations,
                        'badges' => $canSeeBadges,
                        'folders' => $canSeeFolders,
                    ];
                @endphp
                <div class="tab-content" id="userTabsContent">
                    @if(($sectionVisibility[$activeSection] ?? false) && isset($sectionPartials[$activeSection]))
                        @include($sectionPartials[$activeSection])
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('user-account-form');
    if (!form) return;
    form.addEventListener('submit', function () {
        const submitBtn = form.querySelector('button[type="submit"]');
        if (!submitBtn) return;
        submitBtn.disabled = true;
        submitBtn.textContent = 'Salvando...';
    });
});
</script>
@endsection
