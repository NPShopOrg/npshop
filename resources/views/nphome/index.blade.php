@extends('layouts.admin')

@section('title', 'NPHome')
@section('breadcrumb', 'NPHome')

@section('content')
@php
    $spriteBase = 'https://raw.githubusercontent.com/PokeAPI/sprites/master/sprites/pokemon';
    $sprite = fn ($dex, $shiny) => "{$spriteBase}" . ($shiny ? '/shiny' : '') . "/{$dex}.png";
    $num = fn ($v) => number_format((int) $v, 0, ',', '.');
    $fmtDate = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : '';
    $ownedCount = count($repByDex);
    $realSet = $repByDex + $caughtReal;   // storage + Zukan — só CONFIRMADO (sem estimativa)
    $registered = count($realSet);
    // alvos de export (jogos com save no Drive) — pré-computado p/ não quebrar o @json.
    $nphTargets = $catalog->where('hasSave', true)->map(fn ($g) => ['titleid' => $g->titleid, 'name' => $g->name, 'format' => $g->format])->values();
@endphp

<style>
    .nph { --card:#fff; --bg:#eef2f8; --ink:#0f172a; --muted:#64748b; --line:#e6eaf1; --accent:#e60012; --accent2:#ff3547; --ok:#16a34a;
        --sh:0 1px 2px rgba(15,23,42,.05),0 6px 20px rgba(15,23,42,.06); max-width:1180px; margin:0 auto;
        font-family:'Nunito','Inter',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif; color:var(--ink); }
    :is([data-theme="dark"],.dark,[data-bs-theme="dark"]) .nph { --card:#1b2536; --bg:#0b1220; --ink:#e8eef7; --muted:#93a3b8; --line:#2a3648; --accent:#ff4d5e; }
    .nph * { box-sizing:border-box; }
    .nph-head { display:flex; align-items:center; gap:.7rem; flex-wrap:wrap; margin-bottom:1rem; }
    .nph-head h1 { font-size:1.5rem; font-weight:900; margin:0; letter-spacing:-.02em; display:flex; align-items:center; gap:.5rem; }
    .nph-head .cnt { margin-left:auto; font-weight:800; color:var(--muted); font-size:.85rem; text-align:right; }
    .nph-note { background:var(--card); border:1px solid var(--line); border-left:3px solid var(--accent); border-radius:12px; padding:.7rem .9rem; font-size:.82rem; color:var(--muted); margin-bottom:1rem; box-shadow:var(--sh); }
    .nph-btn { font-size:.82rem; font-weight:800; padding:.45rem .9rem; border-radius:999px; border:1px solid var(--line); background:var(--card); color:var(--ink); cursor:pointer; display:inline-flex; align-items:center; gap:.4rem; transition:all .15s; box-shadow:var(--sh); }
    .nph-btn:hover { border-color:var(--accent); color:#fff; background:var(--accent); }
    .nph-btn:disabled { opacity:.5; cursor:wait; }
    .nph-btn i, .nph-btn svg { width:15px; height:15px; }
    /* barra de topo: sync + tabs */
    .nph-top { display:flex; align-items:center; gap:.7rem; flex-wrap:wrap; margin-bottom:1rem; }
    .nph-sync { background:var(--accent); color:#fff; border-color:var(--accent); font-size:.9rem; padding:.55rem 1.1rem; }
    .nph-sync:hover { filter:brightness(1.05); background:var(--accent); }
    .nph-tabs { display:inline-flex; gap:.2rem; background:var(--bg); border:1px solid var(--line); border-radius:999px; padding:.2rem; }
    .nph-tab { border:0; background:transparent; color:var(--muted); font-weight:800; font-size:.82rem; padding:.35rem .9rem; border-radius:999px; cursor:pointer; }
    .nph-tab.active { background:var(--card); color:var(--ink); box-shadow:var(--sh); }
    /* grid de jogos */
    .nph-gamegrid { display:grid; grid-template-columns:repeat(auto-fill,minmax(155px,1fr)); gap:.6rem; margin-bottom:1.2rem; }
    .nph-game { display:flex; align-items:center; gap:.55rem; text-decoration:none; color:var(--ink); background:var(--card); border:1px solid var(--line); border-radius:14px; padding:.55rem .65rem; box-shadow:var(--sh); transition:all .12s; position:relative; }
    a.nph-game:hover { border-color:var(--accent); transform:translateY(-1px); }
    .nph-game.is-sel { border-color:var(--accent); box-shadow:0 0 0 2px rgba(230,0,18,.18),var(--sh); }
    .nph-game .ng-icon { flex:0 0 auto; width:40px; height:40px; border-radius:11px; background:var(--bg); border:1px solid var(--line); display:grid; place-items:center; overflow:hidden; }
    .nph-game .ng-icon img { width:100%; height:100%; object-fit:contain; }
    .nph-game .ng-icon span { font-size:1.3rem; }
    .nph-game .ng-name { font-weight:800; font-size:.82rem; line-height:1.15; }
    .nph-game .ng-sub { font-size:.68rem; color:var(--muted); font-weight:700; margin-top:.1rem; }
    .nph-game.is-avail { border-style:dashed; }
    .nph-game.is-avail .ng-tag { position:absolute; top:-7px; right:8px; font-size:.55rem; font-weight:900; background:var(--ok); color:#fff; padding:.05rem .35rem; border-radius:999px; text-transform:uppercase; }
    .nph-game.is-locked { opacity:.5; filter:grayscale(1); cursor:not-allowed; }
    .nph-game.is-locked .ng-icon img { filter:grayscale(1); }
    /* toolbar seleção */
    .nph-tools { display:flex; align-items:center; gap:.5rem; flex-wrap:wrap; margin-bottom:.8rem; }
    .nph-toolinfo { font-size:.78rem; color:var(--muted); font-weight:700; margin-left:auto; }
    .nph-box { background:var(--card); border:1px solid var(--line); border-radius:16px; padding:1rem 1.1rem; margin-bottom:1.1rem; box-shadow:var(--sh); }
    .nph-box::before { content:''; display:block; height:3px; width:56px; background:linear-gradient(90deg,var(--accent),var(--accent2)); border-radius:3px; margin-bottom:.7rem; }
    .nph-box h2 { font-size:.95rem; font-weight:900; margin:0 0 .7rem; }
    .nph-grid { display:grid; grid-template-columns:repeat(6,1fr); gap:.55rem; }
    .cell { aspect-ratio:1/1; border:1px solid var(--line); border-radius:12px; background:var(--bg); position:relative; display:grid; place-items:center; overflow:hidden; transition:transform .12s, box-shadow .12s, border-color .12s; }
    .cell.has:hover { transform:translateY(-2px); box-shadow:var(--sh); border-color:var(--accent); z-index:2; }
    .cell img { width:80%; height:80%; object-fit:contain; image-rendering:auto; }
    .cell .lv { position:absolute; bottom:.15rem; right:.3rem; font-size:.6rem; font-weight:900; color:var(--muted); background:var(--card); padding:0 .25rem; border-radius:5px; }
    .cell .sh { position:absolute; top:.15rem; left:.25rem; font-size:.7rem; }
    .cell .nm { position:absolute; inset:auto 0 0 0; background:linear-gradient(to top,rgba(0,0,0,.72),transparent); color:#fff; font-size:.6rem; font-weight:700; padding:.6rem .2rem .15rem; text-align:center; opacity:0; transition:opacity .12s; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .cell.has:hover .nm { opacity:1; }
    .cell.has { cursor:pointer; }
    .cell .ex { position:absolute; top:.15rem; right:.25rem; width:18px; height:18px; display:grid; place-items:center; border-radius:6px; background:var(--accent); color:#fff; opacity:0; transform:scale(.6); transition:opacity .12s, transform .12s; z-index:3; }
    .cell .ex i, .cell .ex svg { width:11px; height:11px; }
    .cell.has:hover .ex, .cell.has:focus .ex { opacity:1; transform:scale(1); }
    .cell.has:focus { outline:2px solid var(--accent); outline-offset:1px; }
    .nph.sel-mode .cell.has { cursor:cell; }
    .nph.sel-mode .cell .ex { display:none; }
    .cell .pick { position:absolute; top:.2rem; left:.2rem; width:18px; height:18px; border-radius:50%; border:2px solid #fff; background:rgba(0,0,0,.25); display:none; place-items:center; z-index:4; box-shadow:0 1px 3px rgba(0,0,0,.3); }
    .nph.sel-mode .cell.has .pick { display:grid; }
    .cell.picked { outline:3px solid var(--accent); outline-offset:-1px; }
    .cell.picked .pick { background:var(--accent); }
    .cell.picked .pick::after { content:'✓'; color:#fff; font-size:.7rem; font-weight:900; line-height:1; }
    .empty-state { background:var(--card); border:1px dashed var(--line); border-radius:16px; padding:2.5rem 1rem; text-align:center; color:var(--muted); }
    .nphx-hint { font-size:.72rem; color:var(--muted); margin:.7rem 0 0; line-height:1.4; }
    .nphx-hint em { font-style:normal; font-weight:800; color:var(--ink); }
    /* Pokédex */
    .nph-dexbar { display:flex; align-items:center; gap:.7rem; margin-bottom:.8rem; }
    .nph-dexbar .pct { font-weight:900; font-size:1.1rem; }
    .nph-dexbar .track { flex:1; height:8px; background:var(--bg); border:1px solid var(--line); border-radius:999px; overflow:hidden; }
    .nph-dexbar .fill { height:100%; background:linear-gradient(90deg,var(--accent),var(--accent2)); }
    .nph-dex { display:grid; grid-template-columns:repeat(auto-fill,minmax(74px,1fr)); gap:.45rem; }
    .dexcell { border:1px solid var(--line); border-radius:12px; background:var(--bg); position:relative; display:flex; flex-direction:column; align-items:center; padding:.1rem .1rem .25rem; overflow:hidden; }
    .dexcell .n { position:absolute; top:.1rem; left:.3rem; font-size:.5rem; font-weight:800; color:var(--muted); z-index:1; }
    .dexcell img { width:100%; aspect-ratio:1/1; object-fit:contain; }
    .dexcell .dn { font-size:.55rem; font-weight:700; text-align:center; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:100%; color:var(--muted); line-height:1.05; }
    .dexcell .sh { position:absolute; top:.12rem; right:.22rem; font-size:.62rem; }
    .dexcell.got { border-color:var(--accent); background:var(--card); cursor:pointer; }
    .dexcell.got .dn { color:var(--ink); }
    .dexcell.got:hover { transform:translateY(-2px); box-shadow:var(--sh); }
    .dexcell.got:focus { outline:2px solid var(--accent); outline-offset:1px; }
    /* capturado (Pokédex real) mas fora do storage: cor cheia + fundo CINZA + borda PRETA
       (achievement alcançado, sem transferência) — distinto do disponível (borda vermelha,
       fundo branco) e do nunca-capturado (silhueta). */
    .dexcell.real { border-color:#0f172a; border-width:2px; background:#c3ccdb; }
    .dexcell.real img { opacity:1; filter:none; }
    .dexcell.real .rb { display:none; }
    .dexcell.real .dn { color:#0f172a; }
    :is([data-theme="dark"],.dark,[data-bs-theme="dark"]) .dexcell.real { border-color:#e8eef7; background:#39465a; }
    :is([data-theme="dark"],.dark,[data-bs-theme="dark"]) .dexcell.real .dn { color:#e8eef7; }
    .dexcell.infer img { filter:grayscale(.55) opacity(.75); }
    .dexcell.infer .ev { position:absolute; top:.05rem; right:.2rem; font-size:.72rem; color:var(--accent); font-weight:900; line-height:1; }
    .dexcell.infer .dn { color:var(--muted); }
    .dexcell.miss img { filter:grayscale(1) brightness(.6) opacity(.42); }
    .dexcell.js-dex { cursor:pointer; }
    .dexcell.js-dex:hover { transform:translateY(-2px); box-shadow:var(--sh); }
    /* busca + ficha */
    .nph-dexsearch { width:100%; padding:.55rem .8rem; border:1px solid var(--line); border-radius:12px; background:var(--card); color:var(--ink); font-size:.9rem; font-weight:700; margin-bottom:.8rem; box-shadow:var(--sh); }
    .nph-dexsearch::placeholder { color:var(--muted); font-weight:600; }
    .nph-dextools { display:flex; align-items:center; gap:.6rem; flex-wrap:wrap; margin-bottom:.7rem; }
    .nph-viewtoggle, .nph-cols { display:inline-flex; align-items:center; gap:.1rem; background:var(--bg); border:1px solid var(--line); border-radius:999px; padding:.2rem; }
    .nph-cols span { font-size:.66rem; font-weight:800; color:var(--muted); padding:0 .45rem; }
    .nph-viewtoggle button, .nph-cols button { display:inline-flex; align-items:center; gap:.3rem; border:0; background:transparent; color:var(--muted); font-weight:800; font-size:.78rem; padding:.32rem .7rem; border-radius:999px; cursor:pointer; }
    .nph-viewtoggle button i, .nph-viewtoggle button svg { width:14px; height:14px; }
    .nph-cols button { padding:.3rem .6rem; }
    .nph-viewtoggle button.on, .nph-cols button.on { background:var(--card); color:var(--ink); box-shadow:var(--sh); }
    /* colunas configuráveis (var --dexcols) */
    .nph-dex { grid-template-columns: repeat(var(--dexcols,4), 1fr) !important; }
    /* modo DETALHADO: lista (1/3) + ficha (2/3) */
    .nph-dexwrap.mode-lista .nph-dexdetail { display:none; }
    .nph-dexwrap.mode-detalhado { display:flex; gap:1rem; align-items:flex-start; }
    .nph-dexwrap.mode-detalhado .nph-dex { flex:0 0 33%; max-height:74vh; overflow-y:auto; grid-template-columns:repeat(2,1fr) !important; }
    .nph-dexwrap.mode-detalhado .nph-dexdetail { flex:1 1 auto; background:var(--card); border:1px solid var(--line); border-radius:16px; padding:1rem 1.1rem; box-shadow:var(--sh); position:sticky; top:.5rem; max-height:82vh; overflow-y:auto; }
    @media (max-width:767px){
        .nph-dexwrap.mode-detalhado { flex-direction:column; }
        .nph-dexwrap.mode-detalhado .nph-dex { flex:none; width:100%; max-height:40vh; grid-template-columns:repeat(var(--dexcols,4),1fr) !important; }
        .nph-dexwrap.mode-detalhado .nph-dexdetail { width:100%; position:static; }
    }
    .nph-dethead { display:flex; align-items:center; gap:1rem; margin-bottom:.6rem; }
    .nph-dethead img { width:92px; height:92px; object-fit:contain; background:var(--bg); border:1px solid var(--line); border-radius:14px; }
    .nph-dethead .dt-num { font-size:.75rem; font-weight:800; color:var(--muted); }
    .nph-dethead .dt-name { font-size:1.3rem; font-weight:900; letter-spacing:-.02em; }
    .nph-types { display:flex; gap:.35rem; flex-wrap:wrap; margin-top:.35rem; }
    .type-chip { font-size:.66rem; font-weight:800; text-transform:uppercase; letter-spacing:.03em; color:#fff; padding:.18rem .55rem; border-radius:999px; }
    .nph-detsec h4 { font-size:.7rem; font-weight:800; text-transform:uppercase; letter-spacing:.04em; color:var(--muted); margin:.7rem 0 .4rem; }
    .weak-chips { display:flex; gap:.3rem; flex-wrap:wrap; }
    .weak-chip { font-size:.66rem; font-weight:800; padding:.15rem .45rem; border-radius:8px; color:#fff; }
    .stat-row { display:grid; grid-template-columns:78px 1fr 30px; align-items:center; gap:.5rem; font-size:.72rem; font-weight:700; margin-bottom:.25rem; }
    .stat-row .bar { height:8px; background:var(--bg); border-radius:999px; overflow:hidden; }
    .stat-row .bar span { display:block; height:100%; background:linear-gradient(90deg,var(--accent2),var(--accent)); }
    .learn-game { margin-bottom:.5rem; }
    .learn-game .lg-title { font-size:.72rem; font-weight:800; color:var(--ink); margin-bottom:.25rem; }
    .learn-moves { display:flex; flex-direction:column; gap:.05rem; max-height:200px; overflow:auto; }
    .learn-move { display:grid; grid-template-columns:38px 1fr; font-size:.72rem; gap:.4rem; }
    .learn-move .lv { font-weight:800; color:var(--muted); text-align:right; }
    .det-loading { font-size:.82rem; color:var(--muted); padding:1.2rem 0; text-align:center; }
    .det-status { font-size:.7rem; font-weight:800; padding:.2rem .5rem; border-radius:999px; display:inline-block; }
    .det-status.got { background:rgba(230,0,18,.1); color:var(--accent); }
    .det-status.real { background:var(--line); color:var(--ink); }
    .det-status.miss { background:var(--bg); color:var(--muted); }
    .det-gamesel { display:flex; gap:.3rem; flex-wrap:wrap; margin-bottom:.5rem; }
    .det-gamesel button { display:inline-flex; align-items:center; gap:.3rem; font-size:.7rem; font-weight:800; padding:.25rem .6rem .25rem .35rem; border-radius:999px; border:1px solid var(--line); background:var(--card); color:var(--muted); cursor:pointer; }
    .det-gamesel button img { width:20px; height:20px; object-fit:contain; }
    .det-gamesel button.on { background:var(--accent); color:#fff; border-color:var(--accent); }
    /* barra flutuante de seleção */
    .nph-selbar { position:fixed; left:50%; transform:translateX(-50%); bottom:calc(80px + env(safe-area-inset-bottom)); z-index:10070; background:var(--ink); color:#fff; border-radius:999px; padding:.5rem .6rem .5rem 1rem; display:flex; align-items:center; gap:.7rem; box-shadow:0 12px 30px rgba(0,0,0,.35); }
    .nph-selbar[hidden] { display:none; }
    .nph-selbar .n { font-weight:900; font-size:.9rem; }
    .nph-selbar button { border:0; border-radius:999px; font-weight:800; font-size:.82rem; padding:.45rem 1rem; cursor:pointer; }
    .nph-selbar .go { background:var(--accent); color:#fff; }
    .nph-selbar .clr { background:transparent; color:#cbd5e1; }
    @media (min-width:768px){ .nph-selbar { bottom:24px; } }
    /* Histórico */
    .nph-hist-list { list-style:none; margin:0; padding:0; display:flex; flex-direction:column; gap:.5rem; }
    .nph-hist { display:flex; align-items:center; gap:.7rem; padding:.6rem .7rem; border:1px solid var(--line); border-radius:12px; background:var(--bg); }
    .nph-hist-badge { flex:0 0 auto; font-weight:900; font-size:.72rem; color:#fff; background:var(--accent); border-radius:8px; padding:.2rem .45rem; }
    .nph-hist-main { flex:1 1 auto; min-width:0; display:flex; flex-direction:column; gap:.1rem; }
    .nph-hist-main strong { font-size:.88rem; font-weight:800; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .nph-hist-sub { font-size:.72rem; color:var(--muted); font-weight:700; }
    .nph-hist-ok { color:var(--ok); font-weight:800; }
    .nph-hist-fail { color:var(--accent); font-weight:800; }
    .nph-hist-cnt { flex:0 0 auto; font-size:.78rem; font-weight:800; color:var(--muted); }
    /* Modal */
    .nph-modal { position:fixed; inset:0; z-index:10080; display:grid; place-items:center; padding:1rem; background:rgba(15,23,42,.55); backdrop-filter:blur(2px); }
    .nph-modal[hidden] { display:none; }
    .nph-modal-card { background:var(--card); color:var(--ink); border:1px solid var(--line); border-radius:18px; box-shadow:0 24px 60px rgba(15,23,42,.35); width:100%; max-width:420px; padding:1.2rem; position:relative; animation:nphpop .16s ease; max-height:88vh; overflow:auto; }
    @keyframes nphpop { from{transform:translateY(8px) scale(.98);opacity:0;} to{transform:none;opacity:1;} }
    .nph-modal-x { position:absolute; top:.6rem; right:.7rem; border:0; background:transparent; color:var(--muted); font-size:1.4rem; line-height:1; cursor:pointer; }
    .nph-modal-head { display:flex; align-items:center; gap:.8rem; margin-bottom:1rem; }
    .nph-modal-head img { width:64px; height:64px; object-fit:contain; background:var(--bg); border:1px solid var(--line); border-radius:12px; }
    .nphx-name { font-weight:900; font-size:1.05rem; }
    .nphx-meta { font-size:.76rem; color:var(--muted); font-weight:700; }
    .nph-modal label { display:block; font-size:.7rem; font-weight:800; text-transform:uppercase; letter-spacing:.04em; color:var(--muted); margin:.6rem 0 .25rem; }
    .nph-modal select, .nph-modal input { width:100%; padding:.5rem .6rem; border:1px solid var(--line); border-radius:10px; background:var(--bg); color:var(--ink); font-size:.9rem; font-weight:700; }
    .nphx-row { display:grid; grid-template-columns:1fr 1fr; gap:.6rem; }
    .nph-btn-cta { width:100%; justify-content:center; margin-top:1rem; background:var(--accent); color:#fff; border-color:var(--accent); }
    .nph-btn-cta:hover { filter:brightness(1.05); background:var(--accent); }
    .nphx-warn { font-size:.78rem; color:var(--accent); font-weight:700; margin:.7rem 0 0; }
    .nph-tl { margin:.4rem 0 .2rem; border-top:1px solid var(--line); padding-top:.7rem; }
    .nph-tl-title { font-size:.7rem; font-weight:800; text-transform:uppercase; letter-spacing:.04em; color:var(--muted); margin-bottom:.5rem; }
    .nph-tl-list { display:flex; flex-direction:column; gap:.4rem; }
    .nph-tl-row { display:flex; align-items:center; gap:.6rem; font-size:.8rem; }
    .nph-tl-row img { width:30px; height:30px; object-fit:contain; background:var(--bg); border:1px solid var(--line); border-radius:8px; }
    .nph-tl-date { font-weight:800; }
    .nph-tl-sub { color:var(--muted); font-weight:700; font-size:.72rem; }
    .nph-tl-empty { font-size:.78rem; color:var(--muted); }
    .hidden { display:none !important; }
    @media (max-width:640px){ .nph-grid{grid-template-columns:repeat(5,1fr);gap:.4rem;} .nph-head h1{font-size:1.25rem;} .nph-dex{grid-template-columns:repeat(5,1fr);} }
    @media (max-width:400px){ .nph-grid{grid-template-columns:repeat(4,1fr);} .nph-dex{grid-template-columns:repeat(4,1fr);} }
</style>

<div class="nph page-section" id="nphRoot">
    <div class="nph-head">
        <h1>🏠 {{ __('NPHome') }}</h1>
        <span class="cnt">
            {{ $num($ownedCount) }} {{ __('espécies') }} · {{ $catalog->where('imported', true)->count() }} {{ __('jogos') }}
        </span>
    </div>

    <div class="nph-note">
        {{ __('Um NPHome pra todos os seus jogos. Toque em Sincronizar pra varrer seus saves do Drive — cada save vira um snapshot datado. Clique num Pokémon pra ver a linha do tempo dele (por indivíduo).') }}
    </div>

    <div class="nph-top">
        <button type="button" class="nph-btn nph-sync" id="nphSync"><i data-feather="refresh-cw"></i> {{ __('Sincronizar meus saves') }}</button>
        <div class="nph-tabs">
            <button type="button" class="nph-tab active" data-tab="jogos">{{ __('Jogos') }}</button>
            <button type="button" class="nph-tab" data-tab="pokedex">{{ __('Pokédex') }}</button>
        </div>
    </div>

    {{-- ===================== TAB JOGOS ===================== --}}
    <div id="tab-jogos">
        <div class="nph-gamegrid">
            @foreach($catalog as $g)
                @if($g->imported)
                    <a class="nph-game {{ $selectedGame && $selectedGame->titleid === $g->titleid ? 'is-sel' : '' }}" href="{{ route('nphome.index', ['game' => $g->titleid]) }}">
                        <div class="ng-icon">@if($g->mascot)<img src="{{ $sprite($g->mascot, false) }}" alt="" loading="lazy">@else<span>🎮</span>@endif</div>
                        <div>
                            <div class="ng-name">{{ $g->name }}</div>
                            <div class="ng-sub">{{ $num($g->mon_count) }} · {{ $g->snapshots }} {{ $g->snapshots == 1 ? __('versão') : __('versões') }}</div>
                        </div>
                    </a>
                @elseif($g->hasSave)
                    <div class="nph-game is-avail" title="{{ __('Toque em Sincronizar') }}">
                        <span class="ng-tag">{{ __('novo') }}</span>
                        <div class="ng-icon">@if($g->mascot)<img src="{{ $sprite($g->mascot, false) }}" alt="" loading="lazy">@else<span>🎮</span>@endif</div>
                        <div>
                            <div class="ng-name">{{ $g->name }}</div>
                            <div class="ng-sub">{{ __('save encontrado') }}</div>
                        </div>
                    </div>
                @else
                    <div class="nph-game is-locked" title="{{ __('Sem save deste jogo no seu Drive') }}">
                        <div class="ng-icon">@if($g->mascot)<img src="{{ $sprite($g->mascot, false) }}" alt="" loading="lazy">@else<span>🎮</span>@endif</div>
                        <div>
                            <div class="ng-name">{{ $g->name }}</div>
                            <div class="ng-sub">{{ __('sem save') }}</div>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>

        @if($selected)
            <div class="nph-tools">
                <button type="button" class="nph-btn" id="nphSelToggle"><i data-feather="check-square"></i> {{ __('Selecionar vários') }}</button>
                <span class="nph-toolinfo">{{ $selectedGame->name }} · {{ $fmtDate($selectedGame->latest_at) }} · {{ $num($total) }} {{ __('Pokémon') }}</span>
            </div>

            @foreach($boxes as $boxIndex => $mons)
                @php $bySlot = $mons->keyBy('slot'); $per = $selectedGame && $selectedGame->format === 'pb7' ? 25 : 30; @endphp
                <div class="nph-box">
                    <h2>{{ __('Box') }} {{ $boxIndex + 1 }}</h2>
                    <div class="nph-grid">
                        @for($s = 0; $s < $per; $s++)
                            @php $m = $bySlot->get($s); @endphp
                            @if($m)
                                <div class="cell has js-mon" role="button" tabindex="0" title="{{ $m->nickname }}"
                                     data-id="{{ $m->id }}" data-format="{{ strtolower($m->format ?? 'pk8') }}"
                                     data-dex="{{ $m->dex_num }}" data-forme="{{ $m->forme_num ?? 0 }}" data-shiny="{{ $m->is_shiny ? 1 : 0 }}"
                                     data-level="{{ $m->level }}" data-name="{{ $m->nickname ?: ('#'.$m->dex_num) }}"
                                     data-ec="{{ $m->ec }}">
                                    <img src="{{ $sprite($m->dex_num, $m->is_shiny) }}" alt="#{{ $m->dex_num }}" loading="lazy"
                                         onerror="this.onerror=null;this.src='{{ $sprite($m->dex_num, false) }}';">
                                    @if($m->is_shiny)<span class="sh">✨</span>@endif
                                    @if($m->level)<span class="lv">L{{ $m->level }}</span>@endif
                                    <span class="pick" aria-hidden="true"></span>
                                    <span class="ex" aria-hidden="true"><i data-feather="upload"></i></span>
                                    <span class="nm">{{ $m->nickname ?: ('#'.$m->dex_num) }}</span>
                                </div>
                            @else
                                <div class="cell"></div>
                            @endif
                        @endfor
                    </div>
                </div>
            @endforeach
        @else
            <div class="empty-state">
                <div style="font-size:2.2rem;margin-bottom:.4rem;">🏠</div>
                <strong>{{ __('Seu NPHome está vazio') }}</strong><br>
                {{ __('Toque em "Sincronizar meus saves" pra montar sua coleção a partir dos seus saves do Drive.') }}
            </div>
        @endif
    </div>

    {{-- ===================== TAB POKÉDEX ===================== --}}
    <div id="tab-pokedex" class="hidden">
        <div class="nph-dexbar">
            <span class="pct">{{ $num($registered) }}<span style="color:var(--muted);font-size:.8rem">/{{ $num($dexMax) }}</span></span>
            <div class="track"><div class="fill" style="width:{{ $dexMax ? round($registered / $dexMax * 100, 1) : 0 }}%"></div></div>
            <span style="font-size:.72rem;color:var(--muted);font-weight:800">{{ __('confirmados') }}</span>
        </div>
        <p class="nphx-hint" style="margin:0 0 .6rem;">{!! __('Só o CONFIRMADO: storage (●, exportáveis) + capturadas na Pokédex real (Zukan). Toque num Pokémon pra ver a ficha (tipos, fraquezas, stats, golpes por jogo).') !!}</p>
        <div class="nph-dextools">
            <div class="nph-viewtoggle" id="nphDexViewToggle">
                <button type="button" data-view="lista" class="on"><i data-feather="grid" class="feather-sm"></i> {{ __('Lista') }}</button>
                <button type="button" data-view="detalhado"><i data-feather="sidebar" class="feather-sm"></i> {{ __('Detalhado') }}</button>
            </div>
            <div class="nph-cols" id="nphDexCols"><span>{{ __('Colunas') }}</span>
                <button type="button" data-cols="2">2</button><button type="button" data-cols="3">3</button><button type="button" data-cols="4">4</button><button type="button" data-cols="5">5</button><button type="button" data-cols="6">6</button>
            </div>
        </div>
        <input type="search" id="nphDexSearch" class="nph-dexsearch" placeholder="{{ __('Buscar por nome ou número…') }}" autocomplete="off">
        <div class="nph-dexwrap mode-lista" id="nphDexWrap">
        <div class="nph-dex" id="nphDexGrid">
            @for($d = 1; $d <= $dexMax; $d++)
                @php
                    $nm = $dexNames[$d] ?? ('#'.$d);
                    $rp = $repByDex[$d] ?? null;
                    $state = $rp ? 'got' : (isset($caughtReal[$d]) ? 'real' : 'miss');
                @endphp
                <div class="dexcell {{ $state }} js-dex" role="button" tabindex="0" title="{{ $nm }}"
                     data-dex="{{ $d }}" data-name="{{ $nm }}" data-state="{{ $state }}"
                     @if($rp) data-id="{{ $rp->id }}" data-format="{{ strtolower($rp->format ?? 'pk8') }}" data-shiny="{{ $rp->is_shiny ? 1 : 0 }}" data-level="{{ $rp->level }}" data-ec="{{ $rp->ec }}" @endif>
                    <span class="n">{{ $d }}</span>
                    <img src="{{ $sprite($d, $rp && $rp->is_shiny) }}" alt="#{{ $d }}" loading="lazy"
                         onerror="this.onerror=null;this.src='{{ $sprite($d, false) }}';">
                    @if($rp && $rp->is_shiny)<span class="sh">✨</span>@endif
                    <span class="dn">{{ $nm }}</span>
                </div>
            @endfor
        </div>
        <div class="nph-dexdetail" id="nphDexDetail"><div class="det-loading">{{ __('Toque num Pokémon pra ver a ficha.') }}</div></div>
        </div>
        <div id="nphDexEmpty" class="nph-tl-empty hidden" style="text-align:center;padding:1.5rem;">{{ __('Nada encontrado.') }}</div>
    </div>

    @if($exports->isNotEmpty())
        <div class="nph-box" style="margin-top:1.1rem;">
            <h2>{{ __('Histórico de exports') }}</h2>
            <ul class="nph-hist-list">
                @foreach($exports as $e)
                    <li class="nph-hist">
                        <span class="nph-hist-badge">#{{ $e->id }}</span>
                        <span class="nph-hist-main">
                            <strong>{{ $e->summary }}</strong>
                            <span class="nph-hist-sub">
                                {{ $e->game }} · {{ \Illuminate\Support\Carbon::parse($e->created_at)->format('d/m/Y H:i') }}
                                @if($e->status === 'done') · <span class="nph-hist-ok">{{ __('no seu Drive') }}</span>
                                @elseif($e->status === 'failed') · <span class="nph-hist-fail">{{ __('falhou') }}</span>
                                @else · {{ __('processando') }} @endif
                            </span>
                        </span>
                        <span class="nph-hist-cnt">{{ $e->count }} 🐾</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>

<div class="nph-selbar" id="nphSelBar" hidden>
    <span class="n"><span id="nphSelCount">0</span> {{ __('selecionados') }}</span>
    <button type="button" class="go" id="nphSelExport">{{ __('Exportar →') }}</button>
    <button type="button" class="clr" id="nphSelClear">{{ __('Limpar') }}</button>
</div>

{{-- modal: 1 mon (timeline + export) --}}
<div class="nph-modal" id="nphExport" hidden aria-modal="true" role="dialog">
    <div class="nph-modal-card nph">
        <button type="button" class="nph-modal-x" id="nphxClose" aria-label="{{ __('Fechar') }}">&times;</button>
        <div class="nph-modal-head">
            <img id="nphxSprite" src="" alt="">
            <div><div class="nphx-name" id="nphxName"></div><div class="nphx-meta" id="nphxMeta"></div></div>
        </div>
        <div class="nph-tl">
            <div class="nph-tl-title">{{ __('Linha do tempo (snapshots)') }}</div>
            <div class="nph-tl-list" id="nphxTlList"><div class="nph-tl-empty">{{ __('carregando…') }}</div></div>
        </div>
        <label for="nphxTarget">{{ __('Exportar para o save') }}</label>
        <select id="nphxTarget"></select>
        <label class="nphx-auto" style="display:flex;align-items:center;gap:.45rem;font-size:.85rem;font-weight:700;margin:.3rem 0 .5rem;cursor:pointer;"><input type="checkbox" id="nphxAuto" checked> {{ __('Colocar num box vazio automaticamente (não sobrescreve nada)') }}</label>
        <div class="nphx-row" id="nphxManual" hidden>
            <div><label for="nphxBox">{{ __('Box') }}</label><input type="number" id="nphxBox" min="1" max="40" value="1"></div>
            <div><label for="nphxSlot">{{ __('Slot') }}</label><input type="number" id="nphxSlot" min="1" max="30" value="1"></div>
        </div>
        <p class="nphx-warn" id="nphxWarn" hidden></p>
        <button type="button" class="nph-btn nph-btn-cta" id="nphxGo"><i data-feather="upload-cloud"></i> {{ __('Enviar pro meu Drive') }}</button>
        <p class="nphx-hint">{{ __('Gera um save novo no seu Drive com o Pokémon num box vazio (sem sobrescrever nada). Restaure pelo console.') }} {{ __('Alvo com ⚠ = outra geração: o Pokémon é convertido (pode não ser legal no jogo destino).') }}</p>
    </div>
</div>

{{-- modal: multi export --}}
<div class="nph-modal" id="nphMulti" hidden aria-modal="true" role="dialog">
    <div class="nph-modal-card nph">
        <button type="button" class="nph-modal-x" id="nphmClose" aria-label="{{ __('Fechar') }}">&times;</button>
        <div class="nphx-name" style="margin-bottom:.2rem;">{{ __('Exportar selecionados') }}</div>
        <div class="nphx-meta" id="nphmMeta"></div>
        <label for="nphmTarget" style="margin-top:.8rem;">{{ __('Exportar para o save') }}</label>
        <select id="nphmTarget"></select>
        <label class="nphx-auto" style="display:flex;align-items:center;gap:.45rem;font-size:.85rem;font-weight:700;margin:.3rem 0 .5rem;cursor:pointer;"><input type="checkbox" id="nphmAuto" checked> {{ __('Colocar num box vazio automaticamente (não sobrescreve nada)') }}</label>
        <div class="nphx-row" id="nphmManual" hidden>
            <div><label for="nphmBox">{{ __('Box inicial') }}</label><input type="number" id="nphmBox" min="1" max="40" value="1"></div>
            <div><label for="nphmSlot">{{ __('Slot inicial') }}</label><input type="number" id="nphmSlot" min="1" max="30" value="1"></div>
        </div>
        <p class="nphx-warn" id="nphmWarn" hidden></p>
        <button type="button" class="nph-btn nph-btn-cta" id="nphmGo"><i data-feather="upload-cloud"></i> {{ __('Enviar pro meu Drive') }}</button>
        <p class="nphx-hint">{{ __('Os Pokémon vão para um box vazio, em slots sequenciais (sem sobrescrever nada). Gera um save novo no seu Drive.') }}</p>
    </div>
</div>

{{-- modal: ficha detalhada da Pokédex --}}
<div class="nph-modal" id="nphDetail" hidden aria-modal="true" role="dialog">
    <div class="nph-modal-card nph">
        <button type="button" class="nph-modal-x" id="nphdClose" aria-label="{{ __('Fechar') }}">&times;</button>
        <div id="nphdBody"><div class="det-loading">{{ __('carregando…') }}</div></div>
    </div>
</div>

@include('partials.progress_modal')

<script>
    if (window.feather) window.feather.replace();
    const feather = () => { if (window.feather) window.feather.replace(); };
    const csrf = '{{ csrf_token() }}';
    const spriteBase = @json($spriteBase);
    // saves compatíveis por formato (só jogos importados/sincronizados servem de alvo de export)
    const NPH_TARGETS = @json($nphTargets);
    const STAGE_FORMAT = @json($selectedGame->format ?? 'pk8');
    const GAME_LABEL = { pk8:'SwSh', pk9:'SV', pa8:'Legends Arceus', pa9:'Legends Z-A', pb7:"Let's Go", pb8:'BDSP' };

    // qual espécie existe em qual jogo (mesmo guard do backend) — pra só oferecer alvos válidos.
    const GAME_MAX = { pk8: 898, pk9: 1025, pa8: 905, pa9: 1025, pb8: 493 };
    // Legalidade real (softwareAppearIds do HOME): espécie por jogo + gate de forma regional.
    const NPH_LEGAL = @json($nphLegality ?? []);
    const NPH_GAMES = NPH_LEGAL.games || {};
    const NPH_LEGAL_SET = {}; for (const k in NPH_GAMES) NPH_LEGAL_SET[k] = new Set(NPH_GAMES[k]);
    const NPH_REG_FORMES = NPH_LEGAL.regional_formes || {};   // dex -> { forme: sabor }
    const NPH_REG_SUPPORT = NPH_LEGAL.regional_support || {}; // sabor -> [fmt...]
    function speciesValidFor(fmt, dex, forme) {
        if (!dex) return true;
        const s = NPH_LEGAL_SET[fmt];
        if (s) { if (!s.has(dex)) return false; }
        else if (fmt === 'pb7') { if (!((dex >= 1 && dex <= 151) || dex === 808 || dex === 809)) return false; }
        else if (!(dex >= 1 && dex <= (GAME_MAX[fmt] || 1025))) return false;
        if (forme) {                                     // forma regional só nos jogos que a suportam
            const byDex = NPH_REG_FORMES[dex];
            const flavor = byDex && byDex[forme];
            if (flavor && !(NPH_REG_SUPPORT[flavor] || []).includes(fmt)) return false;
        }
        return true;
    }
    function fillTargets(sel, fmt, monList) {
        sel.innerHTML = '';
        // só jogos que comportam TODAS as espécies+formas (ex.: Wailmer não vai pra Let's Go; Growlithe-Hisui não vai pra SwSh).
        const ok = (f) => !monList || !monList.length || monList.every(m => speciesValidFor(f, m.dex, m.forme));
        const same = NPH_TARGETS.filter(x => x.format === fmt && ok(x.format));
        const cross = NPH_TARGETS.filter(x => x.format !== fmt && ok(x.format));
        if (!same.length && !cross.length) return false;
        same.forEach(x => { const o = document.createElement('option'); o.value = x.titleid; o.textContent = x.name; sel.appendChild(o); });
        cross.forEach(x => { const o = document.createElement('option'); o.value = x.titleid; o.textContent = x.name + ' — converte ⚠'; sel.appendChild(o); });
        return true;
    }

    // ---- Sincronizar (um botão, varre todos os saves) ----
    document.getElementById('nphSync').addEventListener('click', async function () {
        const b = this, orig = b.innerHTML;
        b.disabled = true; b.textContent = '{{ __('Sincronizando…') }}';
        try {
            const body = new FormData(); body.append('_token', csrf);
            const res = await fetch('{{ route('nphome.sync') }}', { method:'POST', credentials:'same-origin', headers:{'Accept':'application/json'}, body });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.ok) throw new Error(data.error || 'Falha ao sincronizar.');
            if (window.toastr) toastr.success(data.message || 'Sincronizado!'); else alert(data.message);
            setTimeout(() => location.reload(), 900);
        } catch (e) {
            if (window.toastr) toastr.error(e.message || 'Erro.'); else alert(e.message);
            b.disabled = false; b.innerHTML = orig; feather();
        }
    });

    // ---- Tabs ----
    document.querySelectorAll('.nph-tab').forEach(t => t.addEventListener('click', function () {
        document.querySelectorAll('.nph-tab').forEach(x => x.classList.remove('active'));
        this.classList.add('active');
        document.getElementById('tab-jogos').classList.toggle('hidden', this.dataset.tab !== 'jogos');
        document.getElementById('tab-pokedex').classList.toggle('hidden', this.dataset.tab !== 'pokedex');
    }));

    // ---- Seleção múltipla ----
    const root = document.getElementById('nphRoot');
    const selBar = document.getElementById('nphSelBar');
    const selCount = document.getElementById('nphSelCount');
    const selected = new Set();
    let selMode = false;
    function refreshSel() { selCount.textContent = selected.size; selBar.hidden = selected.size === 0; }
    function clearSel() { selected.clear(); document.querySelectorAll('.cell.picked').forEach(c => c.classList.remove('picked')); refreshSel(); }
    const selToggle = document.getElementById('nphSelToggle');
    if (selToggle) selToggle.addEventListener('click', function () {
        selMode = !selMode; root.classList.toggle('sel-mode', selMode);
        this.style.background = selMode ? 'var(--accent)' : ''; this.style.color = selMode ? '#fff' : '';
        this.innerHTML = selMode ? '<i data-feather="x"></i> {{ __('Cancelar seleção') }}' : '<i data-feather="check-square"></i> {{ __('Selecionar vários') }}';
        feather();
        if (!selMode) clearSel();
    });
    document.getElementById('nphSelClear').addEventListener('click', clearSel);

    document.querySelectorAll('.js-mon').forEach(function (cell) {
        const act = () => {
            if (selMode) {
                const id = cell.dataset.id;
                if (selected.has(id)) { selected.delete(id); cell.classList.remove('picked'); }
                else { selected.add(id); cell.classList.add('picked'); }
                refreshSel();
            } else openExport(cell.dataset);
        };
        cell.addEventListener('click', act);
        cell.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); act(); } });
    });

    // ---- Modal 1 mon: timeline + export ----
    const modal = document.getElementById('nphExport');
    const elSprite = document.getElementById('nphxSprite'), elName = document.getElementById('nphxName'), elMeta = document.getElementById('nphxMeta');
    const elTarget = document.getElementById('nphxTarget'), elBox = document.getElementById('nphxBox'), elSlot = document.getElementById('nphxSlot');
    const elWarn = document.getElementById('nphxWarn'), elGo = document.getElementById('nphxGo'), tlList = document.getElementById('nphxTlList');
    let current = null;

    async function loadTimeline(ec) {
        tlList.innerHTML = '<div class="nph-tl-empty">{{ __('carregando…') }}</div>';
        if (!ec) { tlList.innerHTML = '<div class="nph-tl-empty">{{ __('Sem identidade (EC).') }}</div>'; return; }
        try {
            const res = await fetch('{{ route('nphome.timeline') }}?ec=' + encodeURIComponent(ec), { credentials:'same-origin', headers:{'Accept':'application/json'} });
            const data = await res.json(); const pts = (data && data.points) || [];
            if (!pts.length) { tlList.innerHTML = '<div class="nph-tl-empty">{{ __('Aparece em 1 snapshot só.') }}</div>'; return; }
            tlList.innerHTML = '';
            pts.forEach(p => {
                const d = p.taken_at ? new Date(p.taken_at.replace(' ', 'T')) : null;
                const ds = d && !isNaN(d) ? d.toLocaleDateString('pt-BR') : '—';
                const row = document.createElement('div'); row.className = 'nph-tl-row';
                row.innerHTML = `<img src="${spriteBase}${p.is_shiny ? '/shiny' : ''}/${p.dex_num}.png" onerror="this.onerror=null;this.src='${spriteBase}/${p.dex_num}.png'">`
                    + `<span><span class="nph-tl-date">${ds}</span> · L${p.level ?? '?'} <span class="nph-tl-sub">#${p.dex_num} · Box ${p.box + 1}/Slot ${p.slot + 1}</span></span>`;
                tlList.appendChild(row);
            });
        } catch (e) { tlList.innerHTML = '<div class="nph-tl-empty">{{ __('Erro ao carregar.') }}</div>'; }
    }

    function openExport(d) {
        current = d;
        const shiny = d.shiny === '1';
        elSprite.src = `${spriteBase}${shiny ? '/shiny' : ''}/${d.dex}.png`;
        elSprite.onerror = () => { elSprite.onerror = null; elSprite.src = `${spriteBase}/${d.dex}.png`; };
        elName.textContent = d.name;
        elMeta.textContent = `#${d.dex}${d.level ? (' · L' + d.level) : ''} · ${(d.format || 'pk8').toUpperCase()}${d.ec ? (' · EC ' + d.ec) : ''}`;
        if (fillTargets(elTarget, d.format, [{ dex: parseInt(d.dex, 10), forme: parseInt(d.forme, 10) || 0 }])) { elWarn.hidden = true; elGo.disabled = false; }
        else { elWarn.hidden = false; elWarn.textContent = '{{ __('Nenhum jogo seu comporta essa espécie.') }}'; elGo.disabled = true; elTarget.innerHTML = '<option>—</option>'; }
        elBox.value = 1; elSlot.value = 1;
        { const a = document.getElementById('nphxAuto'), m = document.getElementById('nphxManual'); if (a) a.checked = true; if (m) m.hidden = true; }
        modal.hidden = false; feather(); loadTimeline(d.ec);
    }
    function closeExport() { modal.hidden = true; current = null; }
    document.getElementById('nphxClose').addEventListener('click', closeExport);
    modal.addEventListener('click', e => { if (e.target === modal) closeExport(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') { if (!modal.hidden) closeExport(); if (!multi.hidden) closeMulti(); } });
    // toggle auto (box vazio) <-> manual (box/slot)
    document.getElementById('nphxAuto')?.addEventListener('change', function () { const m = document.getElementById('nphxManual'); if (m) m.hidden = this.checked; });
    document.getElementById('nphmAuto')?.addEventListener('change', function () { const m = document.getElementById('nphmManual'); if (m) m.hidden = this.checked; });

    elGo.addEventListener('click', async function () {
        if (!current) return;
        const orig = elGo.innerHTML; elGo.disabled = true; elGo.textContent = '{{ __('Enviando…') }}';
        try {
            const body = new FormData();
            body.append('_token', csrf); body.append('id', current.id); body.append('target_titleid', elTarget.value);
            const elAuto = document.getElementById('nphxAuto'), autoOn = !elAuto || elAuto.checked;
            body.append('auto', autoOn ? '1' : '0');
            if (!autoOn) {
                body.append('box', Math.max(0, (parseInt(elBox.value, 10) || 1) - 1));
                body.append('slot', Math.max(0, (parseInt(elSlot.value, 10) || 1) - 1));
            }
            const res = await fetch('{{ route('nphome.export') }}', { method:'POST', credentials:'same-origin', headers:{'Accept':'application/json'}, body });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.ok) throw new Error(data.error || 'Falha ao enviar.');
            if (window.toastr) toastr.success(data.message || 'Enviado!'); else alert(data.message);
            closeExport(); setTimeout(() => location.reload(), 900);
        } catch (e) { if (window.toastr) toastr.error(e.message || 'Erro.'); else alert(e.message); }
        finally { elGo.disabled = false; elGo.innerHTML = orig; feather(); }
    });

    // ---- Multi export ----
    const multi = document.getElementById('nphMulti');
    const mMeta = document.getElementById('nphmMeta'), mTarget = document.getElementById('nphmTarget');
    const mBox = document.getElementById('nphmBox'), mSlot = document.getElementById('nphmSlot');
    const mWarn = document.getElementById('nphmWarn'), mGo = document.getElementById('nphmGo');
    function openMulti() {
        if (!selected.size) return;
        mMeta.textContent = selected.size + ' {{ __('Pokémon selecionados') }} · ' + (GAME_LABEL[STAGE_FORMAT] || STAGE_FORMAT);
        const mons = [...selected].map(id => { const c = document.querySelector('.js-mon[data-id="' + id + '"]'); return c ? { dex: parseInt(c.dataset.dex, 10), forme: parseInt(c.dataset.forme, 10) || 0 } : null; }).filter(Boolean);
        if (fillTargets(mTarget, STAGE_FORMAT, mons)) { mWarn.hidden = true; mGo.disabled = false; }
        else { mWarn.hidden = false; mWarn.textContent = '{{ __('Nenhum jogo seu comporta todas as espécies selecionadas.') }}'; mGo.disabled = true; mTarget.innerHTML = '<option>—</option>'; }
        mBox.value = 1; mSlot.value = 1;
        { const a = document.getElementById('nphmAuto'), m = document.getElementById('nphmManual'); if (a) a.checked = true; if (m) m.hidden = true; }
        multi.hidden = false; feather();
    }
    function closeMulti() { multi.hidden = true; }
    document.getElementById('nphSelExport').addEventListener('click', openMulti);
    document.getElementById('nphmClose').addEventListener('click', closeMulti);
    multi.addEventListener('click', e => { if (e.target === multi) closeMulti(); });

    mGo.addEventListener('click', async function () {
        const orig = mGo.innerHTML; mGo.disabled = true; mGo.textContent = '{{ __('Enviando…') }}';
        try {
            const body = new FormData(); body.append('_token', csrf);
            selected.forEach(id => body.append('ids[]', id));
            body.append('target_titleid', mTarget.value);
            const mAuto = document.getElementById('nphmAuto'), mAutoOn = !mAuto || mAuto.checked;
            body.append('auto', mAutoOn ? '1' : '0');
            if (!mAutoOn) {
                body.append('box', Math.max(0, (parseInt(mBox.value, 10) || 1) - 1));
                body.append('slot', Math.max(0, (parseInt(mSlot.value, 10) || 1) - 1));
            }
            const res = await fetch('{{ route('nphome.export') }}', { method:'POST', credentials:'same-origin', headers:{'Accept':'application/json'}, body });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.ok) throw new Error(data.error || 'Falha ao enviar.');
            if (window.toastr) toastr.success(data.message || 'Enviado!'); else alert(data.message);
            closeMulti(); clearSel(); setTimeout(() => location.reload(), 900);
        } catch (e) { if (window.toastr) toastr.error(e.message || 'Erro.'); else alert(e.message); }
        finally { mGo.disabled = false; mGo.innerHTML = orig; feather(); }
    });

    // ---- Pokédex: busca + ficha detalhada (dados da PokéAPI on-demand) ----
    const TYPE_COLORS = { normal:'#9099a1',fire:'#ff6b3d',water:'#4d90d5',electric:'#f3d23b',grass:'#63bb5b',ice:'#74cec0',fighting:'#ce4265',poison:'#ab6ac8',ground:'#d97845',flying:'#8fa8dd',psychic:'#f97176',bug:'#90c12c',rock:'#c7b78b',ghost:'#5269ac',dragon:'#0a6dc4',dark:'#5a5366',steel:'#5a8ea1',fairy:'#ec8fe6' };
    const STAT_LABEL = { hp:'HP', attack:'Ataque', defense:'Defesa', 'special-attack':'Sp. Atk', 'special-defense':'Sp. Def', speed:'Velocidade' };
    // version-groups do Switch → nome limpo + mascote (ícone). Só esses aparecem no learnset.
    const VG_GAMES = {
        'lets-go-pikachu-lets-go-eevee': { n: "Let's Go", m: 25 },
        'sword-shield': { n: 'Sword/Shield', m: 889 },
        'brilliant-diamond-and-shining-pearl': { n: 'BD/SP', m: 483 },
        'legends-arceus': { n: 'Legends Arceus', m: 493 },
        'scarlet-violet': { n: 'Scarlet/Violet', m: 1007 },
    };
    const VG_ORDER = ['lets-go-pikachu-lets-go-eevee', 'sword-shield', 'brilliant-diamond-and-shining-pearl', 'legends-arceus', 'scarlet-violet'];
    const dexGrid = document.getElementById('nphDexGrid');
    const dexEmpty = document.getElementById('nphDexEmpty');
    const dexSearch = document.getElementById('nphDexSearch');
    const dexCells = dexGrid ? [...dexGrid.querySelectorAll('.js-dex')] : [];

    if (dexSearch) dexSearch.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase(); let shown = 0;
        dexCells.forEach(c => {
            const ok = !q || c.dataset.name.toLowerCase().includes(q) || String(c.dataset.dex) === q.replace(/^#?0*/, '');
            c.style.display = ok ? '' : 'none'; if (ok) shown++;
        });
        if (dexEmpty) dexEmpty.classList.toggle('hidden', shown > 0);
    });

    // colunas configuráveis (Pokédex) + modo lista/detalhado — persistidos.
    const dexWrap = document.getElementById('nphDexWrap');
    const dexDetailPanel = document.getElementById('nphDexDetail');
    const isMobile = () => window.matchMedia('(max-width:767px)').matches;
    function setCols(c) { if (dexWrap) dexWrap.style.setProperty('--dexcols', c); document.querySelectorAll('#nphDexCols button').forEach(b => b.classList.toggle('on', b.dataset.cols === c)); try { localStorage.setItem('nph_dexcols', c); } catch (e) {} }
    document.querySelectorAll('#nphDexCols button').forEach(b => b.addEventListener('click', () => setCols(b.dataset.cols)));
    setCols((function () { try { return localStorage.getItem('nph_dexcols') || '4'; } catch (e) { return '4'; } })());
    let dexView = 'lista';
    function setView(v) { dexView = v; if (dexWrap) { dexWrap.classList.toggle('mode-lista', v === 'lista'); dexWrap.classList.toggle('mode-detalhado', v === 'detalhado'); } document.querySelectorAll('#nphDexViewToggle button').forEach(b => b.classList.toggle('on', b.dataset.view === v)); try { localStorage.setItem('nph_dexview', v); } catch (e) {} }
    document.querySelectorAll('#nphDexViewToggle button').forEach(b => b.addEventListener('click', () => setView(b.dataset.view)));
    setView((function () { try { return localStorage.getItem('nph_dexview') || 'lista'; } catch (e) { return 'lista'; } })());

    const detModal = document.getElementById('nphDetail');
    const detBody = document.getElementById('nphdBody');
    const pokeCache = {};
    async function pokeGet(url) { if (pokeCache[url]) return pokeCache[url]; const r = await fetch(url); const j = await r.json(); pokeCache[url] = j; return j; }
    function prettyMove(n) { return n.split('-').map(w => w.charAt(0).toUpperCase() + w.slice(1)).join(' '); }

    dexCells.forEach(c => {
        const open = () => openDetail(c.dataset);
        c.addEventListener('click', open);
        c.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); } });
    });
    document.getElementById('nphdClose').addEventListener('click', () => detModal.hidden = true);
    detModal.addEventListener('click', e => { if (e.target === detModal) detModal.hidden = true; });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !detModal.hidden) detModal.hidden = true; });

    async function openDetail(d) {
        const inline = dexView === 'detalhado' || isMobile();
        if (inline && dexView !== 'detalhado') setView('detalhado'); // mobile em lista → vira detalhado
        const target = inline ? dexDetailPanel : detBody;
        if (inline) { try { dexDetailPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (e) {} }
        else detModal.hidden = false;
        target.innerHTML = '<div class="det-loading">{{ __('carregando ficha…') }}</div>';
        try {
            const p = await pokeGet('https://pokeapi.co/api/v2/pokemon/' + d.dex);
            const types = p.types.map(t => t.type.name);
            const mult = {};
            for (const tn of types) {
                const td = await pokeGet('https://pokeapi.co/api/v2/type/' + tn);
                td.damage_relations.double_damage_from.forEach(x => mult[x.name] = (mult[x.name] || 1) * 2);
                td.damage_relations.half_damage_from.forEach(x => mult[x.name] = (mult[x.name] || 1) * 0.5);
                td.damage_relations.no_damage_from.forEach(x => mult[x.name] = (mult[x.name] || 1) * 0);
            }
            const weak = Object.entries(mult).filter(([, m]) => m > 1).sort((a, b) => b[1] - a[1]);
            const stats = p.stats.map(s => ({ name: s.stat.name, val: s.base_stat }));
            const byGame = {};
            p.moves.forEach(m => m.version_group_details.forEach(v => {
                if (v.move_learn_method.name !== 'level-up') return;
                (byGame[v.version_group.name] = byGame[v.version_group.name] || []).push({ lv: v.level_learned_at, mv: m.move.name });
            }));
            renderDetail(d, p, types, weak, stats, byGame, target);
        } catch (e) {
            target.innerHTML = '<div class="det-loading">{{ __('Não foi possível carregar a ficha (PokéAPI).') }}</div>';
        }
    }

    function renderDetail(d, p, types, weak, stats, byGame, target) {
        const stateLbl = { got: '{{ __('No seu storage · exportável') }}', real: '{{ __('Registrado — não disponível para transferência') }}', miss: '{{ __('Nunca capturado') }}' };
        const art = (p.sprites.other && p.sprites.other['official-artwork'] && p.sprites.other['official-artwork'].front_default) || (spriteBase + '/' + d.dex + '.png');
        const games = VG_ORDER.filter(g => byGame[g] && byGame[g].some(m => m.lv > 0)); // só jogos Switch com learnset
        let html = '';
        html += '<div class="nph-dethead"><img src="' + art + '" onerror="this.onerror=null;this.src=\'' + spriteBase + '/' + d.dex + '.png\'">'
            + '<div><div class="dt-num">Nº ' + String(d.dex).padStart(4, '0') + '</div><div class="dt-name">' + d.name + '</div>'
            + '<div class="nph-types">' + types.map(t => '<span class="type-chip" style="background:' + (TYPE_COLORS[t] || '#888') + '">' + t + '</span>').join('') + '</div>'
            + '<div style="margin-top:.4rem"><span class="det-status ' + d.state + '">' + stateLbl[d.state] + '</span></div></div></div>';
        html += '<div class="nph-detsec"><h4>{{ __('Fraquezas') }}</h4><div class="weak-chips">'
            + (weak.length ? weak.map(([t, m]) => '<span class="weak-chip" style="background:' + (TYPE_COLORS[t] || '#888') + '">' + t + ' ×' + m + '</span>').join('') : '{{ __('nenhuma') }}') + '</div></div>';
        html += '<div class="nph-detsec"><h4>{{ __('Stats base') }}</h4>'
            + stats.map(s => '<div class="stat-row"><span>' + (STAT_LABEL[s.name] || s.name) + '</span><div class="bar"><span style="width:' + Math.min(100, s.val / 255 * 100) + '%"></span></div><span style="text-align:right">' + s.val + '</span></div>').join('') + '</div>';
        html += '<div class="nph-detsec"><h4>{{ __('Golpes por nível — escolha o jogo') }}</h4>';
        if (games.length) html += '<div class="det-gamesel">' + games.map((g, i) => '<button data-g="' + g + '" class="' + (i === 0 ? 'on' : '') + '"><img src="' + spriteBase + '/' + VG_GAMES[g].m + '.png" alt="" onerror="this.style.display=\'none\'"> ' + VG_GAMES[g].n + '</button>').join('') + '</div><div class="det-learn"></div>';
        else html += '<div class="nph-tl-empty">{{ __('Sem golpes de nível nos jogos do Switch.') }}</div>';
        html += '</div>';
        if (d.state === 'got' && d.id) html += '<button type="button" class="nph-btn nph-btn-cta det-export"><i data-feather="upload-cloud"></i> {{ __('Exportar este Pokémon') }}</button>';
        target.innerHTML = html; feather();
        const learnEl = target.querySelector('.det-learn');
        function showGame(g) {
            const moves = (byGame[g] || []).filter(m => m.lv > 0).sort((a, b) => a.lv - b.lv || a.mv.localeCompare(b.mv));
            learnEl.innerHTML = '<div class="learn-moves">' + (moves.length ? moves.map(m => '<div class="learn-move"><span class="lv">L' + m.lv + '</span><span>' + prettyMove(m.mv) + '</span></div>').join('') : '—') + '</div>';
        }
        const gsel = target.querySelector('.det-gamesel');
        if (games.length && gsel) {
            showGame(games[0]);
            gsel.addEventListener('click', e => {
                const b = e.target.closest('button'); if (!b) return;
                gsel.querySelectorAll('button').forEach(x => x.classList.remove('on')); b.classList.add('on'); showGame(b.dataset.g);
            });
        }
        const de = target.querySelector('.det-export');
        if (de) de.addEventListener('click', () => { detModal.hidden = true; openExport(d); });
    }
</script>
@endsection
