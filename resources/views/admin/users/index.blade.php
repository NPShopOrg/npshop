@extends('layouts.admin')

@section('title')
    {{ __('Gerenciamento de Usuários') }}
@endsection

@section('breadcrumb')
    {{ __('Usuários') }}
@endsection

@section('content')
@php
    $sortOptions = [
        'created_at' => __('Mais recentes'),
        'id' => __('ID'),
        'name' => __('Nome'),
        'email' => __('Email'),
        'games_count' => __('Jogos'),
        'consoles_count' => __('Consoles'),
        'saves_count' => __('Saves'),
        'effective_access' => __('Acesso efetivo'),
        'last_device_active_at' => __('Último device'),
    ];
@endphp

<style>
    .admin-users-shell {
        display: grid;
        gap: 1.25rem;
    }

    .admin-users-hero,
    .admin-users-panel,
    .admin-user-card {
        border-radius: 24px;
        background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
        border: 1px solid #e7ecf3;
        box-shadow: 0 16px 40px rgba(15, 23, 42, 0.06);
    }

    .admin-users-hero,
    .admin-users-panel {
        padding: 1.25rem;
    }

    .admin-users-kicker {
        display: inline-flex;
        align-items: center;
        gap: .5rem;
        padding: .45rem .8rem;
        border-radius: 999px;
        background: rgba(230, 0, 18, .08);
        color: #e60012;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .08em;
        text-transform: uppercase;
    }

    .admin-users-headline {
        display: flex;
        justify-content: space-between;
        gap: 1rem;
        flex-wrap: wrap;
        margin-top: 1rem;
    }

    .admin-users-headline h1 {
        margin: 0 0 .35rem;
        font-size: clamp(1.8rem, 3vw, 2.5rem);
        font-weight: 800;
        letter-spacing: -.04em;
        color: #111827;
    }

    .admin-users-headline p {
        margin: 0;
        color: #667085;
        max-width: 62ch;
    }

    .admin-users-summary {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
        gap: .85rem;
    }

    .admin-users-summary-card {
        border-radius: 20px;
        padding: .95rem 1rem;
        border: 1px solid #e7ecf3;
        background: #f8fbff;
    }

    .admin-users-summary-card .label {
        display: block;
        color: #667085;
        font-size: .74rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .08em;
        margin-bottom: .35rem;
    }

    .admin-users-summary-card strong {
        display: block;
        font-size: 1.55rem;
        line-height: 1;
        letter-spacing: -.04em;
        color: #111827;
    }

    .admin-users-summary-card small {
        color: #98a2b3;
    }

    .admin-users-toolbar {
        display: grid;
        gap: .9rem;
    }

    .admin-users-form-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.6fr) repeat(3, minmax(180px, .5fr));
        gap: .85rem;
    }

    .admin-users-toolbar label {
        display: block;
        color: #475467;
        font-size: .76rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .08em;
        margin-bottom: .45rem;
    }

    .admin-users-toolbar .form-control,
    .admin-users-toolbar .form-select {
        border-radius: 16px;
        border-color: #d9e2ec;
        min-height: 52px;
        box-shadow: none;
    }

    .admin-users-toolbar .form-control:focus,
    .admin-users-toolbar .form-select:focus {
        border-color: #e60012;
        box-shadow: 0 0 0 4px rgba(230, 0, 18, .08);
    }

    .admin-users-toolbar-actions {
        display: flex;
        align-items: flex-end;
        gap: .65rem;
        flex-wrap: wrap;
    }

    .admin-users-toolbar .btn {
        border-radius: 999px;
        min-height: 48px;
        padding-inline: 1rem;
    }

    .admin-users-filter-badges {
        display: flex;
        flex-wrap: wrap;
        gap: .6rem;
    }

    .admin-users-filter-badge {
        display: inline-flex;
        align-items: center;
        gap: .45rem;
        padding: .45rem .7rem;
        border-radius: 999px;
        background: #fff;
        border: 1px solid #e4ebf5;
        color: #334155;
        font-size: .78rem;
        font-weight: 700;
    }

    .admin-users-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(310px, 1fr));
        gap: 1rem;
    }

    .admin-user-card {
        padding: 1.1rem;
        display: grid;
        gap: 1rem;
    }

    .admin-user-card.is-recent {
        border-color: rgba(16, 185, 129, 0.28);
        box-shadow: 0 18px 40px rgba(16, 185, 129, 0.12);
    }

    .admin-user-card.is-empty {
        border-style: dashed;
        border-color: rgba(148, 163, 184, 0.4);
        background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
    }

    .admin-user-card-top {
        display: grid;
        grid-template-columns: 76px minmax(0, 1fr);
        gap: .9rem;
        align-items: center;
    }

    .admin-user-avatar {
        width: 76px;
        height: 76px;
        border-radius: 24px;
        object-fit: cover;
        background: #fff;
        border: 1px solid #dce6f2;
        box-shadow: 0 10px 22px rgba(15, 23, 42, 0.12);
        opacity: 0;
        transition: opacity .18s ease;
    }

    .admin-user-avatar.is-ready {
        opacity: 1;
    }

    .admin-user-name {
        margin: 0;
        color: #111827;
        font-size: 1.05rem;
        font-weight: 800;
        letter-spacing: -.03em;
    }

    .admin-user-subline {
        color: #667085;
        font-size: .9rem;
        margin-top: .2rem;
        word-break: break-word;
    }

    .admin-user-chips {
        display: flex;
        flex-wrap: wrap;
        gap: .45rem;
        margin-top: .65rem;
    }

    .admin-user-chip {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        min-height: 32px;
        padding: .35rem .65rem;
        border-radius: 999px;
        background: #fff;
        border: 1px solid #e3eaf4;
        color: #334155;
        font-size: .74rem;
        font-weight: 700;
    }

    .admin-user-chip.is-recent {
        background: rgba(16, 185, 129, 0.08);
        border-color: rgba(16, 185, 129, 0.18);
        color: #047857;
    }

    .admin-user-chip.is-empty {
        background: rgba(148, 163, 184, 0.12);
        border-color: rgba(148, 163, 184, 0.22);
        color: #475467;
    }

    .admin-user-card-meta {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .75rem;
    }

    .admin-user-stat {
        border-radius: 18px;
        border: 1px solid #e7ecf3;
        background: #f8fafc;
        padding: .85rem .9rem;
    }

    .admin-user-stat span {
        display: block;
        color: #667085;
        font-size: .72rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .08em;
        margin-bottom: .35rem;
    }

    .admin-user-stat strong {
        display: block;
        color: #111827;
        font-size: 1.3rem;
        font-weight: 800;
        letter-spacing: -.04em;
    }

    .admin-user-foot {
        display: grid;
        gap: .55rem;
        color: #667085;
        font-size: .84rem;
    }

    .admin-user-foot code {
        font-size: .76rem;
        word-break: break-all;
    }

    .admin-user-actions {
        display: flex;
        gap: .7rem;
        flex-wrap: wrap;
        margin-top: .15rem;
    }

    .admin-user-actions .btn {
        border-radius: 999px;
        min-height: 44px;
        padding-inline: 1rem;
    }

    .admin-user-consoles {
        display: grid;
        gap: .55rem;
    }

    .admin-user-consoles-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: .75rem;
    }

    .admin-user-consoles-head strong {
        color: #111827;
        font-size: .88rem;
        font-weight: 800;
        letter-spacing: -.02em;
    }

    .admin-user-console-list {
        display: grid;
        gap: .55rem;
    }

    .admin-user-console-item {
        display: grid;
        grid-template-columns: 58px minmax(0, 1fr);
        gap: .65rem;
        padding: .75rem .8rem;
        border-radius: 16px;
        border: 1px solid #e7ecf3;
        background: #f8fafc;
    }

    .admin-user-console-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 58px;
        min-width: 58px;
        height: 58px;
        border-radius: 18px;
        background: #fff;
        border: 1px solid #e2e8f0;
        overflow: hidden;
    }

    .admin-user-console-icon img {
        width: 100%;
        max-width: 58px;
        display: block;
    }

    .admin-user-console-copy {
        display: grid;
        gap: .15rem;
        min-width: 0;
    }

    .admin-user-console-item strong {
        color: #111827;
        font-size: .86rem;
        font-weight: 800;
    }

    .admin-user-console-item span {
        color: #667085;
        font-size: .78rem;
    }

    .admin-user-console-storage {
        margin-top: .35rem;
        display: grid;
        gap: .35rem;
    }

    .admin-user-console-storage-card {
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: .4rem .5rem;
        background: #fff;
    }

    .admin-user-console-storage-head {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: .5rem;
        font-size: .72rem;
        color: #475467;
    }

    .admin-user-console-storage-head strong {
        font-size: .72rem;
        font-weight: 700;
        color: #0f172a;
    }

    .admin-user-console-storage-track {
        margin-top: .28rem;
        height: 6px;
        border-radius: 999px;
        background: #e2e8f0;
        overflow: hidden;
    }

    .admin-user-console-storage-fill {
        height: 100%;
        border-radius: 999px;
        background: linear-gradient(90deg, #2563eb 0%, #06b6d4 100%);
    }

    .admin-user-console-storage-meta {
        margin-top: .2rem;
        font-size: .68rem;
        color: #667085;
    }

    .admin-user-console-accounts {
        margin-top: .35rem;
        display: flex;
        flex-wrap: wrap;
        gap: .3rem;
    }

    .admin-user-console-account {
        display: inline-flex;
        align-items: center;
        gap: .3rem;
        border: 1px solid #e2e8f0;
        border-radius: 999px;
        background: #fff;
        padding: .18rem .4rem;
    }

    .admin-user-console-account-avatar {
        width: 18px;
        height: 18px;
        border-radius: 50%;
        object-fit: cover;
        border: 1px solid #d1d5db;
    }

    .admin-user-console-account-name {
        font-size: .7rem;
        color: #475467;
        max-width: 92px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .admin-user-shortcuts {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
    }

    .admin-user-shortcuts .btn {
        border-radius: 999px;
        min-height: 36px;
        padding: .45rem .8rem;
        font-size: .78rem;
    }

    .admin-users-empty {
        text-align: center;
        padding: 2.4rem 1.5rem;
        border-radius: 24px;
        border: 1px dashed rgba(15, 23, 42, 0.14);
        background: linear-gradient(135deg, #fff 0%, #f8fafc 100%);
        color: #667085;
    }

    @media (max-width: 1199.98px) {
        .admin-users-form-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 767.98px) {
        .admin-users-form-grid,
        .admin-user-card-meta {
            grid-template-columns: 1fr;
        }

        .admin-user-card-top {
            grid-template-columns: 1fr;
        }

        .admin-user-avatar {
            width: 88px;
            height: 88px;
        }

        .admin-user-console-item {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="admin-users-shell">
    <section class="admin-users-hero">
        <span class="admin-users-kicker">
            <i class="fas fa-users-cog"></i>
            {{ __('Administração de usuários') }}
        </span>

        <div class="admin-users-headline">
            <div>
                <h1>{{ __('Usuários') }}</h1>
                <p>{{ __('Visualize rapidamente perfil, avatar, acesso, consoles e volume de conteúdo. O botão de detalhes abre a ficha completa do usuário com todas as funções administrativas disponíveis.') }}</p>
            </div>
            <div class="admin-users-summary">
                <div class="admin-users-summary-card">
                    <span class="label">{{ __('Mostrando') }}</span>
                    <strong>{{ number_format($users->count(), 0, ',', '.') }}</strong>
                    <small>{{ __('nesta página') }}</small>
                </div>
                <div class="admin-users-summary-card">
                    <span class="label">{{ __('Total') }}</span>
                    <strong>{{ number_format($users->total(), 0, ',', '.') }}</strong>
                    <small>{{ __('usuários') }}</small>
                </div>
            </div>
        </div>
    </section>

    <section class="admin-users-panel">
        <form action="{{ route('admin.users.index') }}" method="GET" class="admin-users-toolbar">
            <div class="admin-users-form-grid">
                <div>
                    <label for="users-search">{{ __('Buscar') }}</label>
                    <input id="users-search" type="text" name="search" class="form-control" placeholder="{{ __('Nome, email, username, ID, device_id, serial ou user code') }}" value="{{ request('search') }}">
                </div>
                <div>
                    <label for="users-access">{{ __('Acesso') }}</label>
                    <select id="users-access" name="access" class="form-select">
                        @foreach(($accessOptions ?? []) as $value => $label)
                            <option value="{{ $value }}" @selected((string) ($accessFilter ?? '') === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="users-sort">{{ __('Ordenar por') }}</label>
                    <select id="users-sort" name="sort" class="form-select">
                        @foreach($sortOptions as $value => $label)
                            <option value="{{ $value }}" @selected((string) ($sort ?? 'created_at') === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="users-direction">{{ __('Direção') }}</label>
                    <select id="users-direction" name="direction" class="form-select">
                        <option value="desc" @selected(($direction ?? 'desc') === 'desc')>{{ __('Decrescente') }}</option>
                        <option value="asc" @selected(($direction ?? 'desc') === 'asc')>{{ __('Crescente') }}</option>
                    </select>
                </div>
            </div>

            <div class="admin-users-toolbar-actions">
                <button class="btn btn-primary" type="submit">{{ __('Aplicar filtros') }}</button>
                @if(request('search') || !empty($accessFilter) || ($sort ?? 'created_at') !== 'created_at' || ($direction ?? 'desc') !== 'desc')
                    <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary">{{ __('Limpar') }}</a>
                @endif
            </div>

            <div class="form-text">{{ __('Busca inteligente por nome, email, username, ID do usuário, serial, user code e device_id do console.') }}</div>
        </form>
    </section>

    @if(!empty($accessSummary))
        <section class="admin-users-panel">
            <div class="admin-users-filter-badges">
                @foreach($accessSummary as $summary)
                    <span class="admin-users-filter-badge">
                        <span class="badge {{ $summary['badge_class'] }}">{{ $summary['label'] }}</span>
                        <span>{{ number_format((int) $summary['count'], 0, ',', '.') }}</span>
                    </span>
                @endforeach
            </div>
        </section>
    @endif

    @if($users->count() > 0)
        <section class="admin-users-grid">
            @foreach($users as $user)
                @php
                    $access = $user->admin_access ?? ['is_premium' => false, 'label' => __('Padrão'), 'detail' => __('Sem premium ativo'), 'badge_class' => 'bg-secondary'];
                    $createdAt = optional($user->created_at)?->format('d/m/Y');
                    $lastDeviceAt = !empty($user->last_device_active_at)
                        ? \Illuminate\Support\Carbon::parse($user->last_device_active_at)->format('d/m/Y H:i')
                        : __('Nunca visto');
                    $supportTotal = (float) ($user->support_total_12m ?? 0);
                    $consolePreview = ($user->consoles ?? collect())->take(3);
                    $latestConsoleSeenAt = ($user->consoles ?? collect())
                        ->map(fn ($console) => $console->telemetry_last_seen_at)
                        ->filter()
                        ->sortDesc()
                        ->first();
                    $hasRecentConsoleTelemetry = $latestConsoleSeenAt && \Illuminate\Support\Carbon::parse($latestConsoleSeenAt)->gte(now()->subDays(7));
                    $hasNoConsoles = (int) $user->consoles_count === 0;
                @endphp

                <article class="admin-user-card {{ $hasRecentConsoleTelemetry ? 'is-recent' : '' }} {{ $hasNoConsoles ? 'is-empty' : '' }}">
                    <div class="admin-user-card-top">
                        <img
                            src="{{ $user->avatar_url }}"
                            alt="{{ $user->name }}"
                            class="admin-user-avatar js-avatar-timeout"
                            data-fallback="{{ asset('storage/upload/profile/avatar.png') }}"
                            loading="lazy">

                        <div>
                            <h3 class="admin-user-name">{{ $user->name }}</h3>
                            <div class="admin-user-subline">{{ $user->email }}</div>
                            <div class="admin-user-subline">{{ '@' . ($user->username ?: __('sem-username')) }}</div>

                            <div class="admin-user-chips">
                                <span class="admin-user-chip">
                                    <span class="badge {{ $user->normalized_type === 'super admin' ? 'bg-danger' : 'bg-info text-dark' }}">{{ $user->type_label }}</span>
                                </span>
                                <span class="admin-user-chip">
                                    <span class="badge {{ $access['badge_class'] }}">{{ $access['label'] }}</span>
                                </span>
                                <span class="admin-user-chip">
                                    <span class="badge {{ $user->is_active ? 'bg-success' : 'bg-danger' }}">{{ $user->is_active ? __('Ativo') : __('Inativo') }}</span>
                                </span>
                                @if($hasRecentConsoleTelemetry)
                                    <span class="admin-user-chip is-recent">{{ __('Console ativo recente') }}</span>
                                @elseif($hasNoConsoles)
                                    <span class="admin-user-chip is-empty">{{ __('Sem consoles') }}</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="admin-user-card-meta">
                        <div class="admin-user-stat">
                            <span>{{ __('Jogos') }}</span>
                            <strong>{{ number_format((int) $user->games_count, 0, ',', '.') }}</strong>
                        </div>
                        <div class="admin-user-stat">
                            <span>{{ __('Consoles') }}</span>
                            <strong>{{ number_format((int) $user->consoles_count, 0, ',', '.') }}</strong>
                        </div>
                        <div class="admin-user-stat">
                            <span>{{ __('Saves') }}</span>
                            <strong>{{ number_format((int) $user->saves_count, 0, ',', '.') }}</strong>
                        </div>
                        <div class="admin-user-stat">
                            <span>{{ __('Doações 12m') }}</span>
                            <strong>R$ {{ number_format($supportTotal, 2, ',', '.') }}</strong>
                        </div>
                    </div>

                    <div class="admin-user-foot">
                        <div>{{ __('Acesso efetivo') }}: <strong>{{ $access['detail'] }}</strong></div>
                        <div>{{ __('Criado em') }}: <strong>{{ $createdAt ?: '-' }}</strong></div>
                        <div>{{ __('Último device') }}: <strong>{{ $lastDeviceAt }}</strong></div>
                        @if(!empty($user->admin_device_id))
                            <div>{{ __('Device principal') }}: <code>{{ $user->admin_device_id }}</code></div>
                        @endif
                    </div>

                    <div class="admin-user-consoles">
                        <div class="admin-user-consoles-head">
                            <strong>{{ __('Consoles') }}</strong>
                            <span class="admin-user-chip">{{ number_format((int) $user->consoles_count, 0, ',', '.') }} {{ __('registrados') }}</span>
                        </div>

                        @if($consolePreview->isNotEmpty())
                            <div class="admin-user-console-list">
                                @foreach($consolePreview as $console)
                                    @php
                                        $telemetrySeenAt = $console->telemetry_last_seen_at
                                            ? \Illuminate\Support\Carbon::parse($console->telemetry_last_seen_at)->format('d/m/Y H:i')
                                            : null;
                                        $fmtBytes = function ($bytes) {
                                            if (!is_numeric($bytes) || (float) $bytes < 0) {
                                                return null;
                                            }
                                            $value = (float) $bytes;
                                            $units = ['B', 'KB', 'MB', 'GB', 'TB'];
                                            $u = 0;
                                            while ($value >= 1024 && $u < count($units) - 1) {
                                                $value /= 1024;
                                                $u++;
                                            }
                                            return number_format($value, $u === 0 ? 0 : 1, ',', '.') . ' ' . $units[$u];
                                        };
                                        $switchModelRaw = trim((string) ($console->switch_model ?? ''));
                                        $switchModelNorm = strtolower($switchModelRaw);
                                        if ($switchModelNorm === '' || in_array($switchModelNorm, ['padrao', 'padrão', 'standard', 'default', 'hac'], true)) {
                                            $switchModelLabel = 'V1';
                                        } elseif (str_contains($switchModelNorm, 'lite')) {
                                            $switchModelLabel = 'Lite';
                                        } elseif (str_contains($switchModelNorm, 'oled') || str_contains($switchModelNorm, 'heg')) {
                                            $switchModelLabel = 'OLED';
                                        } elseif (str_contains($switchModelNorm, 'v2') || str_contains($switchModelNorm, 'mariko') || str_contains($switchModelNorm, 'hac-001(-01)')) {
                                            $switchModelLabel = 'V2';
                                        } elseif (str_contains($switchModelNorm, 'v1') || str_contains($switchModelNorm, 'erista') || str_contains($switchModelNorm, 'hac-001')) {
                                            $switchModelLabel = 'V1';
                                        } else {
                                            $switchModelLabel = $switchModelRaw !== '' ? strtoupper($switchModelRaw) : __('Modelo não informado');
                                        }
                                        $telemetryVersionLine = collect([
                                            !empty($console->telemetry_version_hos) ? 'HOS ' . $console->telemetry_version_hos : null,
                                            !empty($console->telemetry_version_app) ? 'App ' . $console->telemetry_version_app : null,
                                            !empty($console->telemetry_version_cfw) ? 'Atmosphere ' . $console->telemetry_version_cfw . (!empty($console->telemetry_version_cfw_build) ? ' ' . $console->telemetry_version_cfw_build : '') : null,
                                        ])->filter()->implode(' • ');
                                        $telemetryUsageLine = collect([
                                            (int) ($console->telemetry_games_count ?? 0) > 0 ? __('Jogos') . ': ' . (int) $console->telemetry_games_count : null,
                                            (int) ($console->telemetry_saves_count ?? 0) > 0 ? __('Saves') . ': ' . (int) $console->telemetry_saves_count : null,
                                            (int) ($console->telemetry_accounts_count ?? 0) > 0 ? __('Contas') . ': ' . (int) $console->telemetry_accounts_count : null,
                                        ])->filter()->implode(' • ');
                                        $storageEntries = collect($console->telemetry_storage_entries ?? [])
                                            ->filter(fn ($entry) => is_array($entry))
                                            ->map(function (array $entry) use ($fmtBytes) {
                                                $mount = strtoupper(trim((string) ($entry['mount'] ?? '')));
                                                $label = str_starts_with($mount, 'SDMC')
                                                    ? 'SD'
                                                    : (str_starts_with($mount, 'USER') ? __('Interno') : ($mount !== '' ? $mount : 'Storage'));
                                                $used = $entry['used_bytes'] ?? null;
                                                $total = $entry['total_bytes'] ?? null;
                                                $free = $entry['free_bytes'] ?? ($entry['available_bytes'] ?? null);
                                                $progress = isset($entry['progress']) && is_numeric($entry['progress']) ? (int) $entry['progress'] : null;
                                                return [
                                                    'label' => $label,
                                                    'used_display' => $fmtBytes($used),
                                                    'total_display' => $fmtBytes($total),
                                                    'free_display' => $fmtBytes($free),
                                                    'progress' => $progress,
                                                ];
                                            })
                                            ->take(2)
                                            ->values();
                                        $accountsPreview = collect($console->telemetry_accounts_preview ?? [])
                                            ->filter(fn ($account) => is_array($account))
                                            ->take(3)
                                            ->values();
                                    @endphp
                                    <div class="admin-user-console-item">
                                        <div class="admin-user-console-icon">
                                            <img src="{{ $console->dashboard_icon ?? asset('images/switch.png') }}" alt="{{ $console->console_name ?: 'Nintendo Switch' }}">
                                        </div>
                                        <div class="admin-user-console-copy">
                                            <strong>{{ $console->console_name ?: __('Nintendo Switch') }}</strong>
                                            <span>{{ $switchModelLabel }} • {{ ucfirst((string) ($console->status ?? __('desconhecido'))) }}</span>
                                            <span><code>{{ $console->device_id ?: 'N/A' }}</code></span>
                                            <span>{{ $telemetrySeenAt ? __('Última telemetria') . ': ' . $telemetrySeenAt : __('Sem telemetria recente') }}</span>
                                            @if($telemetryVersionLine !== '')
                                                <span>{{ $telemetryVersionLine }}</span>
                                            @endif
                                            @if($telemetryUsageLine !== '')
                                                <span>{{ $telemetryUsageLine }}</span>
                                            @endif
                                            @if($storageEntries->isNotEmpty())
                                                <div class="admin-user-console-storage">
                                                    @foreach($storageEntries as $entry)
                                                        <div class="admin-user-console-storage-card">
                                                            <div class="admin-user-console-storage-head">
                                                                <span>{{ $entry['label'] }}</span>
                                                                <strong>
                                                                    @if($entry['used_display'] && $entry['total_display'])
                                                                        {{ $entry['used_display'] }} / {{ $entry['total_display'] }}
                                                                    @elseif($entry['total_display'])
                                                                        {{ $entry['total_display'] }}
                                                                    @elseif($entry['free_display'])
                                                                        {{ __('Livre: :v', ['v' => $entry['free_display']]) }}
                                                                    @else
                                                                        —
                                                                    @endif
                                                                </strong>
                                                            </div>
                                                            @if(is_numeric($entry['progress']))
                                                                <div class="admin-user-console-storage-track">
                                                                    <div class="admin-user-console-storage-fill" style="width: {{ max(0, min(100, (int) $entry['progress'])) }}%"></div>
                                                                </div>
                                                            @endif
                                                            <div class="admin-user-console-storage-meta">
                                                                @if(is_numeric($entry['progress']))
                                                                    {{ (int) $entry['progress'] }}% {{ __('utilizado') }}
                                                                @elseif($entry['free_display'])
                                                                    {{ __('Espaço livre: :v', ['v' => $entry['free_display']]) }}
                                                                @else
                                                                    {{ __('Sem detalhes de ocupação') }}
                                                                @endif
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @endif
                                            @if($accountsPreview->isNotEmpty())
                                                <div class="admin-user-console-accounts">
                                                    @foreach($accountsPreview as $account)
                                                        <span class="admin-user-console-account">
                                                            <img src="{{ $account['avatar'] ?? asset('storage/upload/profile/avatar.png') }}" alt="{{ $account['name'] ?? __('Perfil') }}" class="admin-user-console-account-avatar">
                                                            <span class="admin-user-console-account-name">{{ $account['name'] ?? __('Perfil') }}</span>
                                                        </span>
                                                    @endforeach
                                                    @if((int) ($console->telemetry_accounts_count ?? 0) > $accountsPreview->count())
                                                        <span class="admin-user-console-account">
                                                            <span class="admin-user-console-account-name">+{{ (int) $console->telemetry_accounts_count - $accountsPreview->count() }} {{ __('perfis') }}</span>
                                                        </span>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="admin-user-console-item">
                                <div class="admin-user-console-copy">
                                    <strong>{{ __('Sem consoles cadastrados') }}</strong>
                                    <span>{{ __('Nenhum vínculo encontrado para este usuário.') }}</span>
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="admin-user-shortcuts">
                        <a href="{{ route('admin.users.show', ['id' => $user->id, 'section' => 'account']) }}" class="btn btn-outline-secondary">{{ __('Conta') }}</a>
                        <a href="{{ route('admin.users.show', ['id' => $user->id, 'section' => 'consoles']) }}" class="btn btn-outline-secondary">{{ __('Consoles') }}</a>
                        <a href="{{ route('admin.users.show', ['id' => $user->id, 'section' => 'saves']) }}" class="btn btn-outline-secondary">{{ __('Saves') }}</a>
                        <a href="{{ route('admin.users.show', ['id' => $user->id, 'section' => 'donations']) }}" class="btn btn-outline-secondary">{{ __('Doações') }}</a>
                    </div>

                    <div class="admin-user-actions">
                        <a href="{{ route('admin.users.show', ['id' => $user->id, 'section' => 'account']) }}" class="btn btn-primary flex-fill">
                            <i class="fas fa-arrow-right me-1"></i>{{ __('Detalhes') }}
                        </a>
                    </div>
                </article>
            @endforeach
        </section>
    @else
        <section class="admin-users-empty">
            <div class="fw-bold mb-2">{{ __('Nenhum usuário encontrado') }}</div>
            <div>{{ __('Ajuste os filtros ou limpe a busca para ver mais resultados.') }}</div>
        </section>
    @endif

    <div class="d-flex justify-content-center">
        {{ $users->withQueryString()->links() }}
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.js-avatar-timeout').forEach(function (img) {
            const fallback = img.dataset.fallback || '';
            let settled = false;

            const finalize = function () {
                if (settled) return;
                settled = true;
                img.classList.add('is-ready');
            };

            const applyFallback = function () {
                if (img.dataset.fallbackApplied === '1') {
                    finalize();
                    return;
                }

                img.dataset.fallbackApplied = '1';
                if (fallback) {
                    img.src = fallback;
                }
                finalize();
            };

            const timer = window.setTimeout(function () {
                applyFallback();
            }, 2500);

            img.addEventListener('load', function () {
                window.clearTimeout(timer);
                finalize();
            }, { once: true });

            img.addEventListener('error', function () {
                window.clearTimeout(timer);
                applyFallback();
            }, { once: true });

            if (img.complete && img.naturalWidth > 0) {
                window.clearTimeout(timer);
                finalize();
            }
        });
    });
</script>
@endsection
