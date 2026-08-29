@extends('layouts.admin')
@section('title', __('Central de Operações'))
@section('breadcrumb', __('Central de Operações'))

@section('content')
@php
    $viewer = auth()->user();
    $gov = \App\Support\AdminGovernance::class;
    $canCatalog   = $gov::canAccessDomain($viewer, 'catalog');
    $canInfra     = $gov::canAccessDomain($viewer, 'infra');
    $canSupport   = $gov::canAccessDomain($viewer, 'support');
    $canUserOps   = $gov::canAccessDomain($viewer, 'user_ops');
    $canGovernance= $gov::canAccessDomain($viewer, 'governance');

    $num   = fn ($v) => number_format((int) $v, 0, ',', '.');
@endphp

<style>
    .dash {
        --card:#ffffff; --card-2:#f8fafc; --bg:#eef2f8; --ink:#0f172a; --ink-soft:#334155;
        --muted:#64748b; --line:#e6eaf1; --accent:#e60012; --accent-2:#ff3547; --accent-soft:rgba(230,0,18,.08);
        --ok:#16a34a; --warn:#d97706; --bad:#dc2626;
        --sh:0 1px 2px rgba(15,23,42,.04), 0 6px 20px rgba(15,23,42,.05);
        --sh-h:0 6px 16px rgba(15,23,42,.08), 0 18px 40px rgba(15,23,42,.10);
        --r:16px;
        max-width:1220px; margin:0 auto; color:var(--ink);
        font-family:'Nunito','Inter',system-ui,-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;
        -webkit-font-smoothing:antialiased; text-rendering:optimizeLegibility;
    }
    :is([data-theme="dark"],.dark,[data-bs-theme="dark"]) .dash {
        --card:#1b2536; --card-2:#141d2c; --bg:#0b1220; --ink:#e8eef7; --ink-soft:#cbd5e1;
        --muted:#93a3b8; --line:#2a3648; --accent:#ff4d5e; --accent-2:#ff6b78; --accent-soft:rgba(255,77,94,.14);
        --sh:0 1px 2px rgba(0,0,0,.3), 0 8px 24px rgba(0,0,0,.35);
        --sh-h:0 8px 20px rgba(0,0,0,.4), 0 20px 48px rgba(0,0,0,.5);
    }
    .dash * { box-sizing:border-box; }
    .dash [data-feather] { width:1.05em; height:1.05em; stroke-width:2.3; vertical-align:-.14em; flex:none; }
    .dash :is(h1,h2) { font-family:inherit; }
    .dash .num { font-variant-numeric:tabular-nums; font-feature-settings:"tnum"; }

    @keyframes dFadeUp { from { opacity:0; transform:translateY(12px); } to { opacity:1; transform:none; } }
    @keyframes dPop { from { opacity:0; transform:scale(.94); } to { opacity:1; transform:none; } }
    .dash-growth, .dash-grid > .sect { animation:dFadeUp .5s cubic-bezier(.22,.61,.36,1) both; }
    .dash-grid > .sect:nth-child(1){animation-delay:.06s} .dash-grid > .sect:nth-child(2){animation-delay:.10s}
    .dash-grid > .sect:nth-child(3){animation-delay:.14s} .dash-grid > .sect:nth-child(4){animation-delay:.18s}
    .dash-grid > .sect:nth-child(5){animation-delay:.22s} .dash-grid > .sect:nth-child(n+6){animation-delay:.26s}

    /* Defensivo: o nps_shell força TODO <a> do .page-wrapper a vermelho por herança.
       Colorir o FILHO de texto diretamente vence a herança (independe de especificidade). */
    .dash .mini .nm, .dash .pri-name { color:var(--ink); }
    .dash .dash-chips { display:flex; gap:.45rem; flex-wrap:wrap; justify-content:flex-end; margin-bottom:1rem; }
    .chip { font-size:.72rem; font-weight:800; padding:.3rem .7rem; border-radius:999px; border:1px solid var(--line); color:var(--muted); background:var(--card); box-shadow:var(--sh); }
    .chip.ok { color:var(--ok); border-color:rgba(22,163,74,.28); } .chip.bad { color:var(--bad); border-color:rgba(220,38,38,.3); background:var(--accent-soft); }

    .dash-growth { display:grid; grid-template-columns:repeat(4,1fr); gap:.9rem; margin-bottom:1.2rem; }
    .gcell { background:var(--card); border:1px solid var(--line); border-radius:var(--r); padding:.95rem 1rem; box-shadow:var(--sh); transition:transform .18s ease, box-shadow .18s ease, border-color .18s ease; }
    .gcell.link { text-decoration:none; display:block; } .gcell.link:hover { transform:translateY(-3px); box-shadow:var(--sh-h); border-color:var(--accent); }
    .gc-top { display:flex; align-items:center; gap:.5rem; margin-bottom:.4rem; }
    .gc-ic { width:30px; height:30px; border-radius:9px; display:grid; place-items:center; background:var(--accent-soft); color:var(--accent); }
    .gc-ic [data-feather]{ width:16px; height:16px; }
    .gcell .lbl { font-size:.72rem; color:var(--muted); font-weight:800; text-transform:uppercase; letter-spacing:.04em; }
    .gcell .big { font-size:1.7rem; font-weight:900; color:var(--ink); line-height:1.05; margin:.1rem 0 .2rem; letter-spacing:-.02em; }
    .gcell .sub { font-size:.73rem; color:var(--muted); font-weight:600; }
    .gcell .up { color:var(--ok); font-weight:800; } .gcell .down { color:var(--bad); font-weight:800; }

    .btn-mut { font-size:.78rem; font-weight:800; padding:.48rem .9rem; border-radius:999px; border:1px solid var(--line); background:var(--card); color:var(--ink); text-decoration:none; cursor:pointer; display:inline-flex; align-items:center; gap:.4rem; transition:all .16s ease; box-shadow:var(--sh); }
    .btn-mut:hover { border-color:var(--accent); color:#fff; background:var(--accent); transform:translateY(-1px); }
    .btn-mut:hover [data-feather]{ color:#fff; }
    .btn-mut [data-feather]{ color:var(--accent); }
    /* nps_shell força <a> a vermelho; o btn-mut é <a> e quer ink (branco no hover). */
    .dash .btn-mut { color:var(--ink) !important; }
    .dash .btn-mut:hover { color:#fff !important; }

    .dash-grid { columns:2; column-gap:1.1rem; }
    .sect { background:var(--card); border:1px solid var(--line); border-radius:var(--r); padding:1.1rem 1.2rem; box-shadow:var(--sh);
        break-inside:avoid; -webkit-column-break-inside:avoid; page-break-inside:avoid; margin-bottom:1.1rem; display:inline-block; width:100%; transition:box-shadow .18s ease, transform .18s ease; }
    .sect:hover { box-shadow:var(--sh-h); }
    .sect-head { display:flex; align-items:center; gap:.5rem; margin-bottom:.9rem; }
    .sect-head h2 { font-size:1.02rem; font-weight:900; margin:0; color:var(--ink); display:flex; align-items:center; gap:.5rem; letter-spacing:-.01em; }
    .sect-head h2 [data-feather]{ color:var(--accent); }
    .sect-head .go { margin-left:auto; font-size:.78rem; font-weight:800; color:var(--accent); text-decoration:none; white-space:nowrap; display:inline-flex; align-items:center; gap:.15rem; transition:gap .15s; }
    .sect-head .go:hover { gap:.4rem; }
    .kpis { display:grid; grid-template-columns:repeat(3,1fr); gap:.6rem; }
    .kpi { background:var(--card-2); border:1px solid var(--line); border-radius:12px; padding:.6rem .7rem; text-decoration:none; display:block; position:relative; transition:transform .15s ease, border-color .15s ease, box-shadow .15s ease; }
    .kpi.link:hover { transform:translateY(-2px); border-color:var(--accent); box-shadow:var(--sh); }
    .kpi .v { font-size:1.25rem; font-weight:900; color:var(--ink); line-height:1.05; letter-spacing:-.02em; font-variant-numeric:tabular-nums; }
    .kpi .k { font-size:.7rem; color:var(--muted); font-weight:700; margin-top:.05rem; }
    .kpi.attn { border-color:rgba(217,119,6,.35); } .kpi.attn .v { color:var(--warn); }
    .kpi.crit { border-color:rgba(220,38,38,.35); background:var(--accent-soft); } .kpi.crit .v { color:var(--bad); }
    .mini { margin-top:.8rem; border-top:1px dashed var(--line); padding-top:.65rem; }
    .mini .row { display:flex; justify-content:space-between; gap:.5rem; font-size:.82rem; padding:.32rem .4rem; margin:0 -.4rem; color:var(--ink); align-items:center; border-radius:8px; }
    .mini .row.link { text-decoration:none; transition:background .13s; } .mini .row.link:hover { background:var(--accent-soft); }
    .mini .row .nm { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-weight:600; }
    .mini .row .vv { color:var(--muted); font-weight:800; white-space:nowrap; display:flex; gap:.4rem; align-items:center; font-variant-numeric:tabular-nums; }
    .mini .row .act { font-size:.7rem; font-weight:800; color:var(--accent); text-decoration:none; white-space:nowrap; padding:.14rem .5rem; border:1px solid var(--line); border-radius:7px; transition:all .14s; }
    .mini .row .act:hover { border-color:var(--accent); background:var(--accent); color:#fff; }
    .mini .head { font-size:.7rem; color:var(--muted); font-weight:800; text-transform:uppercase; letter-spacing:.04em; margin-bottom:.3rem; }
    .empty { color:var(--muted); font-size:.82rem; padding:.4rem 0; font-weight:600; }
    .ptag { font-size:.65rem; font-weight:800; padding:.12rem .42rem; border-radius:6px; white-space:nowrap; }
    .ptag.mut { color:var(--muted); background:var(--bg); }
    .qa { display:flex; gap:.4rem; flex-wrap:wrap; align-items:center; margin-top:.8rem; }
    .qa input { flex:1; min-width:90px; padding:.42rem .55rem; border:1px solid var(--line); border-radius:8px; background:var(--card-2); color:var(--ink); font-size:.8rem; }
    .qa input:focus { outline:none; border-color:var(--accent); }

    @media (max-width:900px){ .dash-grid{columns:1;} }
    @media (max-width:640px){
        .dash-growth{grid-template-columns:repeat(2,1fr); gap:.7rem;}
        .dash-chips{margin-bottom:.8rem;}
        .kpis{grid-template-columns:repeat(2,1fr); gap:.5rem;}
        .sect{padding:1rem;} .gcell .big{font-size:1.5rem;}
        .btn-mut{flex:1 1 auto; justify-content:center;}
    }
    @media (max-width:380px){ .dash-growth{grid-template-columns:1fr;} }
    @media (prefers-reduced-motion:reduce){ .dash *{animation:none !important; transition:none !important;} }
</style>

<div class="dash page-section">
    <div class="dash-chips">
        <span class="chip {{ ($health['storage_link'] ?? false) ? 'ok' : 'bad' }}">storage:link {{ (($health['storage_link'] ?? false)) ? 'ok' : 'off' }}</span>
        @if(($health['debug_mode'] ?? false))<span class="chip bad">debug ON</span>@endif
        <span class="chip {{ ($realtimeSnapshot['jobs_pending'] ?? 0) > 100 ? 'bad' : 'ok' }}">{{ $num($realtimeSnapshot['jobs_pending'] ?? 0) }} {{ __('jobs na fila') }}</span>
    </div>

    {{-- ===================== Faixa de crescimento (todos os admins) ===================== --}}
    @php $growthIcons = ['Usuários'=>'users','Usuarios'=>'users','Jogos'=>'package','Consoles'=>'cpu','Saves'=>'save']; @endphp
    <div class="dash-growth">
        @foreach($growthBoard as $i => $g)
            @php $isGames = ($g['label'] ?? '') === 'Jogos'; $gic = $growthIcons[$g['label'] ?? ''] ?? 'bar-chart-2'; @endphp
            <{{ ($isGames && $canCatalog) ? 'a' : 'div' }} class="gcell {{ ($isGames && $canCatalog) ? 'link' : '' }}"
                @if($isGames && $canCatalog) href="{{ route('admin.games.manage') }}" @endif>
                <div class="gc-top">
                    <span class="gc-ic"><i data-feather="{{ $gic }}"></i></span>
                    <div class="lbl">{{ __($g['label']) }}</div>
                </div>
                <div class="big num">{{ $num($g['total']) }}</div>
                <div class="sub">
                    +<span class="num">{{ $num($g['last_24h']) }}</span> /24h ·
                    <span class="{{ ($g['growth_pct'] ?? 0) >= 0 ? 'up' : 'down' }}">{{ ($g['growth_pct'] ?? 0) >= 0 ? '▲' : '▼' }} {{ abs($g['growth_pct'] ?? 0) }}%</span> /7d
                </div>
            </{{ ($isGames && $canCatalog) ? 'a' : 'div' }}>
        @endforeach
    </div>

    <div class="dash-grid">

        {{-- ===================== Servidores (infra online) ===================== --}}
        @if($canInfra)
        <section class="sect">
            <div class="sect-head">
                <h2><i data-feather="server"></i> {{ __('Servidores') }}</h2>
            </div>
            <div class="mini" style="margin-top:0;border-top:none;padding-top:0;">
                @foreach(($serverStatus ?? []) as $s)
                    <div class="row">
                        <span class="nm">{{ __($s['label']) }}</span>
                        <span class="vv" style="color:{{ $s['active'] ? 'var(--ok)' : ($s['status'] === 'unknown' ? 'var(--muted)' : 'var(--bad)') }}">
                            @if($s['active']) ● {{ __('no ar') }}
                            @elseif($s['status'] === 'unknown') — {{ __('desconhecido') }}
                            @else ● {{ __('fora') }}
                            @endif
                        </span>
                    </div>
                @endforeach
            </div>
        </section>
        @endif

        {{-- ===================== Beta testers ===================== --}}
        @if($canUserOps)
        <section class="sect">
            <div class="sect-head">
                <h2><i data-feather="users"></i> {{ __('Beta testers') }}</h2>
                <a class="go" href="{{ route('admin.app-updates.index') }}">{{ __('Gerenciar') }} ›</a>
            </div>
            <div class="kpis" style="grid-template-columns:1fr;">
                <div class="kpi"><div class="v">{{ $num($betaTesters['active_count'] ?? 0) }}</div><div class="k">{{ __('beta testers ativos') }}</div></div>
            </div>
            <form method="POST" action="{{ route('admin.app-updates.beta-access.store') }}" class="qa">
                @csrf
                <input type="number" name="user_id" placeholder="{{ __('user id') }}">
                <input type="text" name="device_id" placeholder="{{ __('ou device id') }}">
                <button type="submit" class="btn-mut"><i data-feather="plus"></i> {{ __('Adicionar') }}</button>
            </form>
            <div class="mini">
                <div class="head">{{ __('Recentes') }}</div>
                @forelse(($betaTesters['recent'] ?? []) as $bt)
                    <div class="row">
                        <span class="nm">{{ $bt->user?->name ?? $bt->user?->email ?? ($bt->user_id ? ('user #'.$bt->user_id) : ($bt->device_id ?: '—')) }}</span>
                        <span class="vv">
                            @if($bt->user_id && $bt->device_id)<span class="ptag mut">{{ \Illuminate\Support\Str::limit((string) $bt->device_id, 10, '…') }}</span>@endif
                            {{ optional($bt->created_at)->diffForHumans() }}
                        </span>
                    </div>
                @empty
                    <div class="empty">{{ __('Nenhum beta tester ainda.') }}</div>
                @endforelse
            </div>
        </section>
        @endif

        {{-- ===================== Infra & Torrents (preservado) ===================== --}}
        @if($canInfra)
        <section class="sect">
            <div class="sect-head">
                <h2><i data-feather="hard-drive"></i> {{ __('Infra & Torrents') }}</h2>
                <a class="go" href="{{ route('admin.torrents.index') }}">{{ __('Abrir torrents') }} ›</a>
            </div>
            <div class="kpis">
                <div class="kpi"><div class="v">{{ $num($torrentSnapshot['total'] ?? 0) }}</div><div class="k">torrents</div></div>
                <div class="kpi {{ ($torrentSnapshot['with_error'] ?? 0) > 0 ? 'crit' : '' }}"><div class="v">{{ $num($torrentSnapshot['with_error'] ?? 0) }}</div><div class="k">{{ __('com erro') }}</div></div>
                <div class="kpi {{ ($torrentSnapshot['ref_lost'] ?? 0) > 0 ? 'crit' : '' }}"><div class="v">{{ $num($torrentSnapshot['ref_lost'] ?? 0) }}</div><div class="k">{{ __('ref. B2 perdida') }}</div></div>
                <div class="kpi {{ ($torrentSnapshot['chunk_pending'] ?? 0) > 0 ? 'attn' : '' }}"><div class="v">{{ $num($torrentSnapshot['chunk_pending'] ?? 0) }}</div><div class="k">chunk pendente</div></div>
                <div class="kpi {{ ($realtimeSnapshot['jobs_pending'] ?? 0) > 100 ? 'attn' : '' }}"><div class="v">{{ $num($realtimeSnapshot['jobs_pending'] ?? 0) }}</div><div class="k">jobs na fila</div></div>
                <div class="kpi"><div class="v">{{ $num($realtimeSnapshot['new_games_24h'] ?? 0) }}</div><div class="k">{{ __('novos jogos /24h') }}</div></div>
            </div>
            <div class="mini">
                <div class="head">{{ __('Torrents por status') }}</div>
                @forelse(($torrentSnapshot['by_status'] ?? []) as $st => $c)
                    <div class="row"><span class="nm">{{ $st }}</span><span class="vv">{{ $num($c) }}</span></div>
                @empty
                    <div class="empty">{{ __('Nenhum torrent ativo.') }}</div>
                @endforelse
            </div>
        </section>
        @endif

        {{-- ===================== Usuários & Acessos (preservado) ===================== --}}
        @if($canUserOps)
        <section class="sect">
            <div class="sect-head">
                <h2><i data-feather="users"></i> {{ __('Usuários & Acessos') }}</h2>
                <a class="go" href="{{ route('admin.users.index') }}">{{ __('Abrir usuários') }} ›</a>
            </div>
            <div class="kpis">
                <div class="kpi"><div class="v">{{ $num($userOpsSnapshot['total'] ?? 0) }}</div><div class="k">{{ __('usuários') }}</div></div>
                <div class="kpi"><div class="v">{{ $num($userOpsSnapshot['new_24h'] ?? 0) }}</div><div class="k">{{ __('novos /24h') }}</div></div>
                <div class="kpi"><div class="v">{{ $num($userOpsSnapshot['new_7d'] ?? 0) }}</div><div class="k">{{ __('novos /7d') }}</div></div>
                <div class="kpi"><div class="v">{{ $num($userOpsSnapshot['premium_eligible'] ?? 0) }}</div><div class="k">{{ __('premium elegíveis') }}</div></div>
                <div class="kpi"><div class="v">{{ $num($userOpsSnapshot['contributors'] ?? 0) }}</div><div class="k">{{ __('contribuidores') }}</div></div>
                <div class="kpi {{ ($userOpsSnapshot['banned'] ?? 0) > 0 ? 'attn' : '' }}"><div class="v">{{ $num($userOpsSnapshot['banned'] ?? 0) }}</div><div class="k">{{ __('banidos') }}</div></div>
            </div>
        </section>
        @endif

        {{-- ===================== Suporte (preservado) ===================== --}}
        @if($canSupport)
        <section class="sect">
            <div class="sect-head">
                <h2><i data-feather="life-buoy"></i> {{ __('Suporte') }}</h2>
                <a class="go" href="{{ route('admin.support.tickets.index') }}">{{ __('Abrir tickets') }} ›</a>
            </div>
            <div class="kpis">
                <div class="kpi {{ ($realtimeSnapshot['broken_open'] ?? 0) > 0 ? 'attn' : '' }}"><div class="v">{{ $num($realtimeSnapshot['broken_open'] ?? 0) }}</div><div class="k">{{ __('reports abertos') }}</div></div>
                <div class="kpi"><div class="v">{{ $num($realtimeSnapshot['new_users_24h'] ?? 0) }}</div><div class="k">{{ __('novos users /24h') }}</div></div>
            </div>
        </section>
        @endif

        {{-- ===================== Sistema & Backup (preservado) ===================== --}}
        @if($canGovernance)
        <section class="sect">
            <div class="sect-head">
                <h2><i data-feather="settings"></i> {{ __('Sistema & Backup') }}</h2>
                <a class="go" href="{{ route('admin.governance.access') }}">{{ __('Acessos admin') }} ›</a>
            </div>
            <div class="mini" style="margin-top:0;border-top:none;padding-top:0;">
                <div class="row"><span class="nm">storage:link</span><span class="vv" style="color:{{ ($health['storage_link'] ?? false) ? 'var(--ok)' : 'var(--bad)' }}">{{ ($health['storage_link'] ?? false) ? 'ok' : 'off' }}</span></div>
                <div class="row"><span class="nm">Google Drive (backup)</span><span class="vv" style="color:{{ ($backupDriveState['ok'] ?? false) ? 'var(--ok)' : 'var(--bad)' }}">{{ $backupDriveState['label'] ?? '—' }}</span></div>
                <div class="row"><span class="nm">Google OAuth</span><span class="vv">{{ ($health['env_gdrive'] ?? false) ? 'ok' : '—' }}</span></div>
                <div class="row"><span class="nm">OneDrive OAuth</span><span class="vv">{{ ($health['env_onedrive'] ?? false) ? 'ok' : '—' }}</span></div>
                <div class="row"><span class="nm">debug mode</span><span class="vv" style="color:{{ ($health['debug_mode'] ?? false) ? 'var(--bad)' : 'var(--muted)' }}">{{ ($health['debug_mode'] ?? false) ? 'ON' : 'off' }}</span></div>
                <div class="row"><span class="nm">{{ __('jobs na fila') }}</span><span class="vv">{{ $num($realtimeSnapshot['jobs_pending'] ?? 0) }}</span></div>
                <div class="row"><span class="nm">{{ __('admins ativos') }}</span><span class="vv">{{ $num($userOpsSnapshot['admins'] ?? 0) }}</span></div>
            </div>
        </section>
        @endif

    </div>
</div>

@include('partials.progress_modal')

<script>
    if (window.feather) { window.feather.replace(); }
</script>
@endsection
