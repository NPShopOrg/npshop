@extends('layouts.admin')
@section('title', __('Dashboard'))

@php
    $user = \Auth::user();

    $fmtBytes = function ($bytes, $precision = 1) {
        if (!$bytes || $bytes <= 0) return '0 B';
        $base = log($bytes) / log(1024);
        $suffixes = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = (int) floor($base);
        return round(pow(1024, $base - $i), $precision) . ' ' . ($suffixes[$i] ?? 'TB');
    };

    $firstName = explode(' ', trim((string) $user->name))[0] ?? 'Player';
    $recentGames = ($recentGames ?? collect())->take(6);
    $popularGames = ($popularGames ?? collect())->take(6);
    $recentCatalogGames = ($recentCatalogGames ?? collect())->take(6);
    $recentConsoles = ($recentConsoles ?? collect())->take(4);
    $feedItems = ($feedItems ?? collect())->take(5);
    $isPremiumDonor = (bool) ($isPremiumDonor ?? ($user?->hasReachedAnnualSupport() ?? false));
    $canUseSysmoduleQueue = (bool) ($canUseSysmoduleQueue ?? $isPremiumDonor);
    $sysmoduleQueueDevices = collect($sysmoduleQueueDevices ?? []);
    $latestAnnouncement = ($announcementPosts ?? collect())->first();
    $canOperateSupportTickets = (bool) ($canOperateSupportTickets ?? false);
    $homeLibraryRoute = 'shares.community';
    $homeLibraryLabel = __('Catálogo');
    $supportTicketSummary = (array) ($supportTicketSummary ?? []);
    $donationCarryoverIn = (float) ($donationCarryoverIn ?? 0);
    $donationCarryoverDisplay = -1 * $donationCarryoverIn;
    $donationEstimatedCost = (float) ($donationBaseGoal ?? $goal ?? 0) + $donationCarryoverIn;
    $donationCarryoverClass = $donationCarryoverDisplay > 0.009
        ? 'text-success'
        : ($donationCarryoverDisplay < -0.009 ? 'text-danger' : 'text-body');
    $donationMonthSurplus = max(0, (float) ($donationTotal ?? 0) - (float) ($donationBaseGoal ?? $goal ?? 0));
    $donationNextMonthBalance = (float) ($donationTotal ?? 0) - (float) $donationEstimatedCost;
    $donationNextMonthDisplay = abs($donationNextMonthBalance);
    $donationNextMonthIsPositive = $donationNextMonthBalance > 0.009;
    $donationNextMonthIsNegative = $donationNextMonthBalance < -0.009;
    $donationBeatGoal = $donationMonthSurplus > 0.009;
    $heroTone = match (true) {
        $jogosCount >= 200 => __('Seu catálogo pessoal está em fase lendária.'),
        $jogosCount >= 75 => __('Seu acervo pessoal já está bem estabelecido.'),
        $jogosCount >= 20 => __('Seu catálogo pessoal está ganhando uma boa base.'),
        default => __('Seu espaço está pronto para crescer com calma.'),
    };
@endphp

@section('content')
    @include('partials.progress_modal')

    <style>
        .home-dashboard {
            display: grid;
            gap: 1.25rem;
            padding-bottom: 1rem;
            width: 100%;
            max-width: 100%;
            overflow-x: clip;
        }

        .home-dashboard,
        .home-dashboard * {
            box-sizing: border-box;
        }

        .home-panel {
            border-radius: 20px;
            background: #ffffff;
            border: 1px solid #eaeef4;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
            max-width: 100%;
        }

        .home-dashboard > *,
        .home-panel > *,
        .console-item > * {
            min-width: 0;
        }

        /* Linha de atalhos estilo barra inferior da Home do Switch */
        .sys-row {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: .75rem;
        }

        .sys-tile {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: .5rem;
            padding: 1rem .6rem;
            border-radius: 18px;
            background: #ffffff;
            border: 1px solid #eaeef4;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
            color: #334155;
            font-size: .84rem;
            font-weight: 700;
            text-decoration: none;
            text-align: center;
            transition: transform .15s ease, border-color .15s ease, box-shadow .15s ease;
        }

        .sys-tile:hover {
            transform: translateY(-3px);
            border-color: rgba(230, 0, 18, .35);
            box-shadow: 0 12px 26px rgba(230, 0, 18, .12);
            color: #111827;
        }

        .sys-tile .ico {
            display: grid;
            place-items: center;
            width: 46px;
            height: 46px;
            border-radius: 14px;
            background: rgba(230, 0, 18, .08);
            color: #e60012;
            font-size: 1.35rem;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 1rem;
        }

        .stat-card {
            padding: 1rem 1.05rem;
        }

        .stat-card span {
            display: block;
            color: #667085;
            font-size: .78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .08em;
            margin-bottom: .45rem;
        }

        .stat-card strong {
            display: block;
            color: #111827;
            font-size: 1.7rem;
            font-weight: 800;
            letter-spacing: -.04em;
        }

        .stat-card small {
            display: block;
            color: #98a2b3;
            margin-top: .35rem;
        }

        .foot-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1rem;
        }

        .panel-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .panel-head h3,
        .panel-head h4 {
            margin: 0;
            color: #111827;
            font-weight: 800;
            letter-spacing: -.03em;
        }

        .panel-head p {
            margin: .2rem 0 0;
            color: #667085;
            font-size: .92rem;
        }

        .home-panel {
            padding: 1.15rem;
        }

        .console-list {
            display: grid;
            gap: 1rem;
        }

        .console-item {
            display: grid;
            grid-template-columns: 1fr;
            gap: .3rem;
            align-items: start;
            padding: 1.1rem;
            border-radius: 18px;
            background: #ffffff;
            border: 1px solid #e7ecf3;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        }

        .console-item > img {
            width: 100%;
            max-width: 116px;
            display: block;
            margin: 0 auto .12rem;
        }

        .console-item strong {
            display: block;
            color: #111827;
            font-size: 1.12rem;
            text-align: center;
            line-height: 1.3;
        }

        .console-item span {
            display: block;
            color: #667085;
            font-size: .95rem;
            margin-top: .2rem;
            text-align: center;
            overflow-wrap: anywhere;
        }

        .console-telemetry {
            display: flex;
            flex-wrap: wrap;
            gap: .5rem;
            margin-top: .75rem;
            justify-content: center;
        }

        .telemetry-chip {
            display: inline-flex;
            align-items: center;
            padding: .34rem .72rem;
            border-radius: 999px;
            border: 1px solid #dbe4f1;
            background: #fff;
            color: #334155;
            font-size: .82rem;
            font-weight: 700;
            line-height: 1.2;
            white-space: nowrap;
        }

        .console-storage-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: .62rem;
            margin-top: .72rem;
        }

        .console-storage {
            margin-top: 0;
            padding: .72rem .8rem;
            border-radius: 12px;
            background: #fff;
            border: 1px solid #e2eaf5;
        }

        .console-storage-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .5rem;
            margin-bottom: .34rem;
        }

        .console-storage-head span {
            margin: 0;
            color: #475467;
            font-size: .8rem;
            font-weight: 700;
            letter-spacing: .02em;
            text-transform: uppercase;
        }

        .console-storage-head strong {
            color: #111827;
            font-size: .92rem;
            font-weight: 800;
        }

        .console-storage-track {
            height: 10px;
            border-radius: 999px;
            background: #e8eef8;
            overflow: hidden;
        }

        .console-storage-fill {
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, #2563eb 0%, #0ea5e9 100%);
        }

        .console-storage-meta {
            margin-top: .34rem;
            color: #667085;
            font-size: .82rem;
            line-height: 1.2;
        }

        .console-accounts {
            display: flex;
            flex-wrap: wrap;
            gap: .52rem;
            margin-top: .72rem;
        }

        .console-account {
            display: flex;
            align-items: center;
            gap: .75rem;
            min-width: 0;
            flex: 1 1 280px;
            padding: .52rem .86rem .52rem .48rem;
            border-radius: 12px;
            background: #fff;
            border: 1px solid #dbe4f1;
        }

        .console-account-avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            object-fit: cover;
            flex-shrink: 0;
            border: 1px solid #e5e7eb;
            background: #eef2f7;
        }

        .console-account-name {
            color: #334155;
            font-size: 1.02rem;
            font-weight: 700;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .console-account-more {
            display: inline-flex;
            align-items: center;
            padding: .42rem .68rem;
            border-radius: 999px;
            border: 1px dashed #cdd8e8;
            color: #667085;
            font-size: .9rem;
            font-weight: 700;
            background: #fff;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: .4rem .7rem;
            border-radius: 999px;
            background: #fff;
            border: 1px solid #dbe4f1;
            color: #334155;
            font-size: .78rem;
            font-weight: 700;
            white-space: nowrap;
        }

        .donation-soft {
            background: linear-gradient(180deg, #fff 0%, #fffafa 100%);
        }

        .donation-progress {
            height: 10px;
            border-radius: 999px;
            background: #f1f5f9;
            overflow: hidden;
        }

        .donation-progress-bar {
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, #e60012 0%, #ff8a7a 100%);
        }

        .donation-meta {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: .75rem;
            margin-top: 1rem;
        }

        .donation-meta .meta-box {
            padding: .85rem .9rem;
            border-radius: 16px;
            background: #fff;
            border: 1px solid #ece7ea;
        }

        .donation-meta span {
            display: block;
            color: #667085;
            font-size: .78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .08em;
        }

        .donation-meta strong {
            display: block;
            color: #111827;
            font-size: 1.08rem;
            margin-top: .3rem;
        }

        .support-ops-panel {
            background: linear-gradient(180deg, #ffffff 0%, #f4f8ff 100%);
        }

        .support-ops-list {
            display: grid;
            gap: .65rem;
        }

        .support-ops-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: .75rem;
            padding: .78rem .85rem;
            border: 1px solid #dce7f5;
            border-radius: 14px;
            background: #fff;
            color: #1f2937;
            text-decoration: none;
            font-weight: 700;
        }

        .support-ops-item:hover {
            border-color: #b9d0f0;
            background: #f8fbff;
        }

        .support-ops-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 34px;
            padding: .2rem .55rem;
            border-radius: 999px;
            font-size: .8rem;
            font-weight: 800;
            background: #e8f1ff;
            color: #0b57a4;
        }

        .support-ops-count.is-critical {
            background: #ffe9e8;
            color: #b42318;
        }

        .empty-state {
            padding: 1rem;
            border-radius: 18px;
            background: #f8fafc;
            border: 1px dashed #d7e1ee;
            color: #667085;
        }

        body[data-theme="dark"] .home-panel,
        body[data-theme="dark"] .sys-tile,
        body[data-theme="dark"] .console-item,
        body[data-theme="dark"] .donation-meta .meta-box,
        body[data-theme="dark"] .support-ops-item,
        body[data-theme="dark"] .empty-state {
            border-color: var(--nps-theme-border);
            background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-soft) 100%);
            box-shadow: var(--nps-theme-shadow);
        }

        body[data-theme="dark"] .sys-tile,
        body[data-theme="dark"] .stat-card strong,
        body[data-theme="dark"] .panel-head h3,
        body[data-theme="dark"] .panel-head h4,
        body[data-theme="dark"] .console-item strong,
        body[data-theme="dark"] .donation-meta strong,
        body[data-theme="dark"] .home-dashboard .text-dark {
            color: var(--nps-theme-text) !important;
        }

        body[data-theme="dark"] .stat-card span,
        body[data-theme="dark"] .stat-card small,
        body[data-theme="dark"] .panel-head p,
        body[data-theme="dark"] .console-item span,
        body[data-theme="dark"] .donation-meta span,
        body[data-theme="dark"] .empty-state {
            color: var(--nps-theme-text-soft) !important;
        }

        body[data-theme="dark"] .support-ops-panel,
        body[data-theme="dark"] .donation-soft {
            border-color: var(--nps-theme-border);
            background: linear-gradient(180deg, var(--nps-theme-surface) 0%, var(--nps-theme-surface-strong) 100%);
        }

        body[data-theme="dark"] .sys-tile:hover {
            border-color: #3a516e;
            color: var(--nps-theme-text);
        }

        body[data-theme="dark"] .telemetry-chip,
        body[data-theme="dark"] .console-storage,
        body[data-theme="dark"] .console-account,
        body[data-theme="dark"] .console-account-more,
        body[data-theme="dark"] .status-pill {
            background: var(--nps-theme-surface-soft);
            border-color: var(--nps-theme-border);
            color: var(--nps-theme-text);
        }

        body[data-theme="dark"] .console-storage-track,
        body[data-theme="dark"] .donation-progress {
            background: #2c3a4d;
        }

        body[data-theme="dark"] .home-dashboard .btn-light.border,
        body[data-theme="dark"] .home-dashboard .btn.btn-light.border {
            background-color: var(--nps-theme-surface-soft);
            border-color: var(--nps-theme-border) !important;
            color: var(--nps-theme-text);
        }

        body[data-theme="dark"] .support-ops-item:hover {
            border-color: #3a516e;
            background: var(--nps-theme-surface-strong);
        }

        body[data-theme="dark"] .support-ops-count {
            background: rgba(52, 142, 255, 0.2);
            color: #9fd0ff;
        }

        @media (max-width: 767.98px) {
            .home-panel {
                border-radius: 20px;
                padding: 1rem;
            }

            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .donation-meta {
                grid-template-columns: 1fr;
            }

            .console-item {
                grid-template-columns: 1fr;
            }

            .console-storage-grid {
                grid-template-columns: 1fr;
            }

            .console-accounts {
                display: grid;
                grid-template-columns: 1fr;
            }

            .console-account {
                flex: initial;
                width: 100%;
            }

            .status-pill {
                justify-self: start;
            }
        }

        @media (max-width: 600px) {
            .home-dashboard {
                gap: 1rem;
            }

            .sys-tile {
                padding: .85rem .4rem;
                font-size: .74rem;
                border-radius: 16px;
            }

            .sys-tile .ico {
                width: 40px;
                height: 40px;
                font-size: 1.2rem;
            }

            .stat-card strong {
                font-size: 1.45rem;
            }

            .panel-head {
                gap: .6rem;
            }

            .panel-head .btn {
                flex: 0 0 auto;
            }
        }

        @media (max-width: 400px) {
            .stats-grid,
            .sys-row {
                gap: .6rem;
            }

            .stat-card {
                padding: .8rem .85rem;
            }
        }
    </style>

    <div class="home-dashboard">
        @include("home.partials.switch_hub")
        @include('partials.eshop_spotlight', ['featured' => $featured ?? collect()])
        <section class="sys-row" aria-label="{{ __('Atalhos') }}">
            <a href="{{ route('game.index') }}" class="sys-tile">
                <span class="ico"><i class="bi bi-collection-fill"></i></span>{{ __('Jogos') }}
            </a>
            <a href="{{ route($homeLibraryRoute) }}" class="sys-tile">
                <span class="ico"><i class="bi bi-collection-fill"></i></span>{{ $homeLibraryLabel }}
            </a>
            <a href="{{ route('devices.index') }}" class="sys-tile">
                <span class="ico"><i class="bi bi-nintendo-switch"></i></span>{{ __('Consoles') }}
            </a>
            <a href="{{ route('settings.index') }}" class="sys-tile">
                <span class="ico"><i class="bi bi-gear-fill"></i></span>{{ __('Ajustes') }}
            </a>
        </section>

        <section class="stats-grid">
            <div class="home-panel stat-card">
                <span>{{ __('Jogos') }}</span>
                <strong>{{ (int) $jogosCount }}</strong>
                <small>{{ __('Meu catálogo pessoal') }}</small>
            </div>
            <div class="home-panel stat-card">
                <span>{{ __('Saves') }}</span>
                <strong>{{ (int) $saves }}</strong>
                <small>{{ __('Progresso sincronizado') }}</small>
            </div>
            <div class="home-panel stat-card">
                <span>{{ __('Consoles') }}</span>
                <strong>{{ (int) $consoleCount }}</strong>
                <small>{{ __('Vinculados à conta') }}</small>
            </div>
            <div class="home-panel stat-card">
                <span>{{ __('Armazenamento') }}</span>
                <strong>{{ $fmtBytes((float) ($totalSize ?? 0), 1) }}</strong>
                <small>{{ __('Total estimado do catálogo pessoal') }}</small>
            </div>
        </section>

        @if($recentConsoles->isNotEmpty())
                <div class="home-panel">
                    <div class="panel-head">
                        <div>
                            <h3>{{ __('Consoles recentes') }}</h3>
                            <p>{{ __('Status rápido dos aparelhos conectados à sua conta.') }}</p>
                        </div>
                        <a href="{{ route('devices.index') }}" class="btn btn-sm btn-light border">{{ __('Gerenciar') }}</a>
                    </div>

                    @if($recentConsoles->isNotEmpty())
                        <div class="console-list">
                            @foreach($recentConsoles as $console)
                                <div class="console-item">
                                    <img src="{{ $console->dashboard_icon }}"
                                         alt="{{ $console->dashboard_name }}"
                                         loading="lazy">
                                    <div>
                                        @php
                                            $telemetryChips = [];
                                            $accountsCount = (int) ($console->telemetry_accounts_count ?? 0);
                                            $savesCount = (int) ($console->telemetry_saves_count ?? 0);
                                            $gamesCount = (int) ($console->telemetry_games_count ?? 0);
                                            $versionApp = trim((string) ($console->telemetry_version_app ?? ''));
                                            $versionHos = trim((string) ($console->telemetry_version_hos ?? ''));
                                            $platform = trim((string) ($console->telemetry_platform ?? ''));
                                            $region = trim((string) ($console->telemetry_region ?? ''));
                                            $mode = trim((string) ($console->telemetry_mode ?? ''));
                                            $cfw = trim((string) ($console->telemetry_cfw ?? ''));
                                            $cfwVersion = trim((string) ($console->telemetry_cfw_version ?? ''));
                                            $model = trim((string) ($console->telemetry_model ?? ''));
                                            $modelNorm = strtolower($model);
                                            if ($modelNorm === '' || in_array($modelNorm, ['padrao', 'padrão', 'standard', 'default', 'hac'], true)) {
                                                $model = 'V1';
                                            } elseif (str_contains($modelNorm, 'lite')) {
                                                $model = 'Lite';
                                            } elseif (str_contains($modelNorm, 'oled') || str_contains($modelNorm, 'heg')) {
                                                $model = 'OLED';
                                            } elseif (str_contains($modelNorm, 'v2') || str_contains($modelNorm, 'mariko') || str_contains($modelNorm, 'hac-001(-01)')) {
                                                $model = 'V2';
                                            } elseif (str_contains($modelNorm, 'v1') || str_contains($modelNorm, 'erista') || str_contains($modelNorm, 'hac-001')) {
                                                $model = 'V1';
                                            }
                                            $batteryPercent = trim((string) ($console->telemetry_battery_percent ?? ''));
                                            $isDocked = $console->telemetry_docked ?? null;
                                            $accountName = trim((string) ($console->telemetry_account_name ?? ''));
                                            $storageEntries = collect($console->telemetry_storage_entries ?? []);
                                            $reportAt = $console->telemetry_report_at ?? null;
                                            $accountsPreview = collect($console->telemetry_accounts_preview ?? []);
                                            $hasStorage = $storageEntries->isNotEmpty();

                                            if ($versionHos !== '') {
                                                $telemetryChips[] = __('Sistema: :v', ['v' => $versionHos]);
                                            }
                                            if ($versionApp !== '') {
                                                $telemetryChips[] = __('App NPShop: :v', ['v' => $versionApp]);
                                            }

                                            if ($gamesCount > 0 || $savesCount > 0) {
                                                $telemetryChips[] = __('Jogos: :n', ['n' => $gamesCount]);
                                                $telemetryChips[] = __('Saves: :n', ['n' => $savesCount]);
                                            }

                                            if ($reportAt) {
                                                $telemetryChips[] = __('Última sincronização: :t', ['t' => \Illuminate\Support\Carbon::parse($reportAt)->format('d/m H:i')]);
                                            }
                                            if ($model !== '') {
                                                $telemetryChips[] = __('Modelo: :v', ['v' => $model]);
                                            }
                                            if ($platform !== '') {
                                                $telemetryChips[] = __('Plataforma: :v', ['v' => $platform]);
                                            }
                                            if ($region !== '') {
                                                $telemetryChips[] = __('Região: :v', ['v' => $region]);
                                            }
                                            if ($mode !== '') {
                                                $telemetryChips[] = __('Modo: :v', ['v' => $mode]);
                                            } elseif ($isDocked !== null) {
                                                $telemetryChips[] = __('Modo: :v', ['v' => $isDocked ? 'Docked' : __('Portátil')]);
                                            }
                                            if ($cfwVersion !== '' || $cfw !== '') {
                                                $telemetryChips[] = __('Atmosphere: :v', ['v' => trim($cfwVersion !== '' ? $cfwVersion : $cfw)]);
                                            }
                                            if ($batteryPercent !== '') {
                                                $telemetryChips[] = __('Bateria: :v%', ['v' => $batteryPercent]);
                                            }
                                            if ($accountName !== '') {
                                                $telemetryChips[] = __('Perfil: :v', ['v' => $accountName]);
                                            }
                                        @endphp
                                        <strong>{{ $console->dashboard_name }}</strong>
                                        <span>{{ $console->device_id }}</span>
                                        @if(!empty($telemetryChips))
                                            <div class="console-telemetry">
                                                @foreach($telemetryChips as $chip)
                                                    <span class="telemetry-chip">{{ $chip }}</span>
                                                @endforeach
                                            </div>
                                        @endif
                                        @if($hasStorage)
                                            <div class="console-storage-grid">
                                                @foreach($storageEntries as $storage)
                                                    @php
                                                        $mountRaw = trim((string) ($storage['mount'] ?? ''));
                                                        $mount = strtoupper($mountRaw);
                                                        $mountLabel = __('Armazenamento');
                                                        if (str_starts_with($mount, 'USER')) {
                                                            $mountLabel = __('Memória interna');
                                                        } elseif (str_starts_with($mount, 'SDMC')) {
                                                            $mountLabel = __('Cartão SD');
                                                        } elseif ($mountRaw !== '') {
                                                            $mountLabel = __('Armazenamento') . ' (' . $mountRaw . ')';
                                                        }
                                                        $usedBytes = $storage['used_bytes'] ?? null;
                                                        $totalBytes = $storage['total_bytes'] ?? null;
                                                        $freeBytes = $storage['free_bytes'] ?? null;
                                                        $progress = $storage['progress'] ?? null;
                                                        $usedDisplay = is_numeric($usedBytes) && (int) $usedBytes >= 0 ? $fmtBytes((float) $usedBytes) : null;
                                                        $totalDisplay = is_numeric($totalBytes) && (int) $totalBytes > 0 ? $fmtBytes((float) $totalBytes) : null;
                                                        $freeDisplay = is_numeric($freeBytes) && (int) $freeBytes >= 0 ? $fmtBytes((float) $freeBytes) : null;
                                                    @endphp
                                                    <div class="console-storage">
                                                        <div class="console-storage-head">
                                                            <span>{{ $mountLabel }}</span>
                                                            <strong>
                                                                @if($usedDisplay && $totalDisplay)
                                                                    {{ $usedDisplay }} / {{ $totalDisplay }}
                                                                @elseif($totalDisplay)
                                                                    {{ $totalDisplay }}
                                                                @elseif($freeDisplay)
                                                                    {{ __('Livre: :v', ['v' => $freeDisplay]) }}
                                                                @else
                                                                    —
                                                                @endif
                                                            </strong>
                                                        </div>
                                                        @if(is_numeric($progress))
                                                            <div class="console-storage-track">
                                                                <div class="console-storage-fill" style="width: {{ max(0, min(100, (int) $progress)) }}%"></div>
                                                            </div>
                                                        @endif
                                                        <div class="console-storage-meta">
                                                            @if(is_numeric($progress))
                                                                {{ (int) $progress }}% {{ __('utilizado') }}
                                                            @elseif($freeDisplay)
                                                                {{ __('Espaço livre: :v', ['v' => $freeDisplay]) }}
                                                            @else
                                                                {{ __('Sem detalhes de ocupação') }}
                                                            @endif
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                        @if($accountsPreview->isNotEmpty())
                                            <div class="console-accounts">
                                                @foreach($accountsPreview as $account)
                                                    <div class="console-account">
                                                        @if(!empty($account['avatar']))
                                                            <img src="{{ $account['avatar'] }}" alt="{{ $account['name'] ?? __('Perfil') }}" class="console-account-avatar">
                                                        @else
                                                            <img src="{{ asset('storage/upload/profile/avatar.png') }}" alt="{{ $account['name'] ?? __('Perfil') }}" class="console-account-avatar">
                                                        @endif
                                                        <span class="console-account-name">{{ $account['name'] ?? __('Perfil') }}</span>
                                                    </div>
                                                @endforeach
                                                @if($accountsCount > $accountsPreview->count())
                                                    <span class="console-account-more">+{{ $accountsCount - $accountsPreview->count() }} {{ __('perfis') }}</span>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="empty-state">{{ __('Nenhum console recente para mostrar ainda.') }}</div>
                    @endif
                </div>
            @endif

            <section class="foot-grid">
                <div class="home-panel donation-soft">
                    <div class="panel-head">
                        <div>
                            <h4>{{ __('Infraestrutura') }}</h4>
                            <p>{{ __('Acompanhamento discreto da meta mensal do serviço.') }}</p>
                        </div>
                        <a href="{{ route('donate.public') }}" class="btn btn-sm btn-light border">{{ __('Apoiar') }}</a>
                    </div>
                    <div>
                        <div class="small text-muted">{{ __('Meta do mês') }}</div>
                        <div class="fs-4 fw-bold text-dark">R$ {{ number_format((float) $donationEstimatedCost, 2, ',', '.') }}</div>
                    </div>
                </div>

                @if($canOperateSupportTickets)
                    <div class="home-panel support-ops-panel">
                        <div class="panel-head">
                            <div>
                                <h4>{{ __('Operação de suporte') }}</h4>
                            <p>{{ __('Atalhos rápidos para fila de tickets.') }}</p>
                        </div>
                        <a href="{{ route('admin.support.tickets.index') }}" class="btn btn-sm btn-light border">{{ __('Abrir fila') }}</a>
                    </div>

                    <div class="support-ops-list">
                        <a href="{{ route('admin.support.tickets.index', ['status' => 'pending_support']) }}" class="support-ops-item">
                            <span>{{ __('Aguardando suporte') }}</span>
                            <span class="support-ops-count">{{ (int) ($supportTicketSummary['pending_support'] ?? 0) }}</span>
                        </a>
                        <a href="{{ route('admin.support.tickets.index', ['status' => 'pending_support', 'priority' => 'urgent']) }}" class="support-ops-item">
                            <span>{{ __('Urgentes aguardando suporte') }}</span>
                            <span class="support-ops-count is-critical">{{ (int) ($supportTicketSummary['urgent_pending_support'] ?? 0) }}</span>
                        </a>
                        <a href="{{ route('admin.support.tickets.index', ['status' => 'pending_user']) }}" class="support-ops-item">
                            <span>{{ __('Aguardando usuário') }}</span>
                            <span class="support-ops-count">{{ (int) ($supportTicketSummary['pending_user'] ?? 0) }}</span>
                        </a>
                    </div>
                </div>
                @endif
            </section>

        @if(($shouldShowAds ?? false) === true)
            <section>
                @include('partials.adsense_dashboard')
            </section>
        @endif
    </div>
@endsection
