@extends('layouts.admin')

@section('title')
    {{ __('Gestão de Catálogo') }}
@endsection

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}">{{ __('Painel') }}</a> / {{ __('Gestão de Catálogo') }}
@endsection

@php
    // Facetas ativas → usadas para preservar querystring nos chips e no select-all.
    $f = $filters;
    $qs = fn (array $over = []) => http_build_query(array_filter(array_merge([
        'search' => $f['search'] ?? '', 'console' => $f['console'] ?? '', 'active' => $f['active'] ?? '',
        'chunk' => $f['chunk'] ?? '', 'rating' => $f['rating'] ?? '', 'provider' => $f['provider'] ?? '',
        'repair' => $f['repair'] ?? '', 'has' => $f['has'] ?? '',
    ], $over), fn ($v) => $v !== '' && $v !== null));
    $base = route('admin.games.manage');
    $chipUrl = fn (array $over) => $base . '?' . $qs($over);

    $humanBytes = function ($b) {
        $b = (float) $b;
        if ($b <= 0) return '—';
        $u = ['B','KB','MB','GB','TB']; $i = 0;
        while ($b >= 1024 && $i < count($u) - 1) { $b /= 1024; $i++; }
        return number_format($b, $b < 10 && $i > 0 ? 1 : 0, ',', '.') . ' ' . $u[$i];
    };
    // Fonte acima do teto de staging da VPS não é chunkável por tamanho = SUCESSO/N-A,
    // não "não-chunkado". Não é lacuna.
    $maxChunk = (int) ($chunkMaxBytes ?? 0);
    $isTooBig = fn ($game) => $maxChunk > 0 && is_null($game->chunked_at) && (int) $game->fileSize > $maxChunk;
@endphp

@section('content')
<div class="dashx">
<style>
    .dashx { --card:#fff; --bg:#f1f5f9; --ink:#0f172a; --muted:#64748b; --line:#e2e8f0; --accent:#e60012; --ok:#16a34a; --warn:#d97706; --bad:#dc2626; }
    :is([data-theme="dark"],.dark,[data-bs-theme="dark"]) .dashx { --card:#1e293b; --bg:#0f172a; --ink:#e2e8f0; --muted:#94a3b8; --line:#334155; }
    .dashx .panel { background:var(--card); border:1px solid var(--line); border-radius:14px; }
    .facet { display:inline-flex; align-items:center; gap:.3rem; font-size:.74rem; font-weight:700; padding:.28rem .65rem; border-radius:999px; border:1px solid var(--line); color:var(--muted); text-decoration:none; background:var(--card); }
    .facet:hover { border-color:var(--accent); color:var(--accent); }
    .facet.on { background:var(--accent); color:#fff; border-color:var(--accent); }
    .facet-group { display:flex; gap:.35rem; flex-wrap:wrap; align-items:center; }
    .facet-lbl { font-size:.66rem; text-transform:uppercase; letter-spacing:.04em; color:var(--muted); font-weight:800; margin-right:.15rem; }
    .hchip { font-size:.66rem; font-weight:700; padding:.12rem .45rem; border-radius:6px; border:1px solid var(--line); color:var(--muted); text-decoration:none; white-space:nowrap; display:inline-block; }
    .hchip.ok { color:var(--ok); border-color:rgba(22,163,74,.35); }
    .hchip.bad { color:var(--bad); border-color:rgba(220,38,38,.35); }
    .hchip.warn { color:var(--warn); border-color:rgba(217,119,6,.35); }
    .hchip.na { color:var(--muted); border-color:var(--line); background:rgba(148,163,184,.12); }
    .hchip.base { background:#0f172a; color:#fff; border-color:#0f172a; }
    .dashx table td, .dashx table th { vertical-align:middle; }
    .dashx code { color:var(--accent); }
    .bulkbar { position:sticky; top:0; z-index:5; display:none; gap:.5rem; align-items:center; flex-wrap:wrap; padding:.6rem .8rem; background:var(--bg); border:1px solid var(--line); border-radius:10px; margin-bottom:.8rem; }
    .bulkbar.show { display:flex; }

    /* Grade de cards de jogo com arte + dados. */
    .gcards { display:grid; grid-template-columns:repeat(auto-fill,minmax(230px,1fr)); gap:1rem; padding:1rem; }
    .gcard { position:relative; background:var(--card); border:1px solid var(--line); border-radius:14px; overflow:hidden; display:flex; flex-direction:column;
        transition:transform .16s ease, box-shadow .16s ease, border-color .16s ease; }
    .gcard:hover { transform:translateY(-3px); box-shadow:0 8px 24px rgba(15,23,42,.12); border-color:var(--accent); }
    .gcard.sel { border-color:var(--accent); box-shadow:0 0 0 2px var(--accent) inset; }
    .gcard.off { opacity:.6; }
    .gc-art { position:relative; aspect-ratio:1/1; background:linear-gradient(135deg,var(--bg),var(--card)); display:grid; place-items:center; overflow:hidden; }
    .gc-art img { width:100%; height:100%; object-fit:cover; display:block; }
    .gc-art .ph { font-size:2.2rem; font-weight:900; letter-spacing:.04em; color:var(--muted); opacity:.35; text-transform:uppercase; }
    .gc-art::after { content:''; position:absolute; inset:auto 0 0 0; height:38%; background:linear-gradient(to top,rgba(0,0,0,.45),transparent); pointer-events:none; }
    .gc-ov { position:absolute; z-index:2; }
    .gc-ov.tl { top:.45rem; left:.45rem; display:flex; gap:.25rem; }
    .gc-ov.tr { top:.45rem; right:.45rem; }
    .gc-ov.bl { left:.55rem; bottom:.5rem; right:.55rem; display:flex; gap:.3rem; align-items:center; }
    .gc-ov.tr input { width:1.2rem; height:1.2rem; cursor:pointer; box-shadow:0 1px 3px rgba(0,0,0,.4); }
    .gc-ver { font-size:.64rem; font-weight:800; color:#fff; background:rgba(0,0,0,.55); padding:.1rem .4rem; border-radius:5px; backdrop-filter:blur(2px); }
    .gc-size { font-size:.64rem; font-weight:800; color:#fff; margin-left:auto; text-shadow:0 1px 2px rgba(0,0,0,.6); }
    .gc-body { padding:.65rem .75rem; display:flex; flex-direction:column; gap:.4rem; flex:1; }
    .gc-title { font-weight:800; font-size:.86rem; line-height:1.22; color:var(--ink);
        display:-webkit-box; -webkit-line-clamp:2; line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; min-height:2.1em; }
    .gc-tid { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; color:var(--accent); font-weight:700; font-size:.7rem; letter-spacing:-.01em; }
    .gc-chips { display:flex; flex-wrap:wrap; gap:.25rem; }
    .gc-foot { display:flex; align-items:center; gap:.7rem; padding:.5rem .75rem; border-top:1px solid var(--line); background:var(--bg); font-size:.68rem; color:var(--muted); font-weight:700; }
    .gc-foot .stat { display:inline-flex; align-items:center; gap:.25rem; }
    .gc-foot .stat b { color:var(--ink); font-weight:800; }
    .gc-foot .acts { margin-left:auto; }
    .gc-foot .acts .btn { --bs-btn-padding-y:.1rem; --bs-btn-padding-x:.45rem; --bs-btn-font-size:.9rem; line-height:1; }
    @media (max-width:520px){ .gcards { grid-template-columns:repeat(2,1fr); gap:.7rem; padding:.7rem; } .gc-title{font-size:.8rem;} }

    /* O nps_shell força TODO <a> do .page-wrapper a vermelho; nossos chips/facetas
       são <a> e ficariam vermelhos (facet ativa = vermelho sobre vermelho). Re-afirma
       as cores semânticas — a regra do nps_shell não usa !important, então isto vence. */
    .dashx .facet { color:var(--muted) !important; }
    .dashx .facet:hover { color:var(--accent) !important; }
    .dashx .facet.on { color:#fff !important; }
    .dashx .hchip { color:var(--muted) !important; }
    .dashx .hchip.ok { color:var(--ok) !important; }
    .dashx .hchip.bad { color:var(--bad) !important; }
    .dashx .hchip.warn { color:var(--warn) !important; }
    .dashx .hchip.na { color:var(--muted) !important; }
    .dashx .hchip.base { color:#fff !important; }
    .dashx .gc-tid { color:var(--accent) !important; }
</style>

{{-- Barra de busca universal + escopo --}}
<div class="panel p-3 mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h4 class="mb-1">{{ __('Painel de trabalho do catálogo') }}</h4>
            <p class="text-muted mb-0 small">{{ __('Busque, filtre por sinais reais de saúde e aja — chunk, faixa, reparo, provider.') }}</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-secondary btn-sm">{{ __('Voltar ao painel') }}</a>
    </div>

    <form method="GET" action="{{ $base }}" class="row g-2 align-items-center">
        <div class="col-md-7">
            <input type="text" name="search" value="{{ $f['search'] ?? '' }}" class="form-control"
                   placeholder="{{ __('Título, TitleID (hex parcial), nome de arquivo ou NSUID') }}">
        </div>
        <div class="col-md-3">
            <select name="provider" class="form-select">
                <option value="">{{ __('Qualquer provider') }}</option>
                @foreach(['google','onedrive','b2'] as $p)
                    <option value="{{ $p }}" @selected(($f['provider'] ?? '') === $p)>{{ strtoupper($p) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2 d-grid">
            <button class="btn btn-danger">{{ __('Buscar') }}</button>
        </div>
        {{-- preserva as facetas de chip ao submeter a busca --}}
        @foreach(['console','active','chunk','rating','repair','has'] as $hidden)
            @if(($f[$hidden] ?? '') !== '')<input type="hidden" name="{{ $hidden }}" value="{{ $f[$hidden] }}">@endif
        @endforeach
    </form>

    {{-- Facetas em chips (só reescrevem a querystring) --}}
    <div class="mt-3 d-flex flex-column gap-2">
        <div class="facet-group">
            <span class="facet-lbl">{{ __('Console') }}</span>
            <a class="facet {{ ($f['console'] ?? '')==='' ? 'on' : '' }}" href="{{ $chipUrl(['console'=>'']) }}">{{ __('Todos') }}</a>
            <a class="facet {{ ($f['console'] ?? '')==='Switch' ? 'on' : '' }}" href="{{ $chipUrl(['console'=>'Switch']) }}">Switch</a>
            <a class="facet {{ ($f['console'] ?? '')==='retro' ? 'on' : '' }}" href="{{ $chipUrl(['console'=>'retro']) }}">Retro</a>
        </div>
        <div class="facet-group">
            <span class="facet-lbl">{{ __('Visibilidade') }}</span>
            <a class="facet {{ ($f['active'] ?? '')==='' ? 'on' : '' }}" href="{{ $chipUrl(['active'=>'']) }}">{{ __('Todos') }}</a>
            <a class="facet {{ ($f['active'] ?? '')==='1' ? 'on' : '' }}" href="{{ $chipUrl(['active'=>'1']) }}">{{ __('Ativos') }}</a>
            <a class="facet {{ ($f['active'] ?? '')==='0' ? 'on' : '' }}" href="{{ $chipUrl(['active'=>'0']) }}">{{ __('Inativos') }}</a>
        </div>
        <div class="facet-group">
            <span class="facet-lbl">Chunk</span>
            <a class="facet {{ ($f['chunk'] ?? '')==='' ? 'on' : '' }}" href="{{ $chipUrl(['chunk'=>'']) }}">{{ __('Todos') }}</a>
            <a class="facet {{ ($f['chunk'] ?? '')==='done' ? 'on' : '' }}" href="{{ $chipUrl(['chunk'=>'done']) }}">✓ {{ __('Chunkado') }}</a>
            <a class="facet {{ ($f['chunk'] ?? '')==='missing' ? 'on' : '' }}" href="{{ $chipUrl(['chunk'=>'missing']) }}">✗ {{ __('Faltante') }}</a>
            <a class="facet {{ ($f['chunk'] ?? '')==='toobig' ? 'on' : '' }}" href="{{ $chipUrl(['chunk'=>'toobig']) }}">{{ __('Grande demais (N/A)') }}</a>
        </div>
        <div class="facet-group">
            <span class="facet-lbl">{{ __('Sinais') }}</span>
            <a class="facet {{ ($f['rating'] ?? '')==='missing' ? 'on' : '' }}" href="{{ $chipUrl(['rating'=> ($f['rating'] ?? '')==='missing' ? '' : 'missing']) }}">{{ __('Sem faixa etária') }}</a>
            <a class="facet {{ ($f['repair'] ?? '')==='1' ? 'on' : '' }}" href="{{ $chipUrl(['repair'=> ($f['repair'] ?? '')==='1' ? '' : '1']) }}">{{ __('Em reparo') }}</a>
            <a class="facet {{ ($f['has'] ?? '')==='no_update' ? 'on' : '' }}" href="{{ $chipUrl(['has'=> ($f['has'] ?? '')==='no_update' ? '' : 'no_update']) }}">{{ __('Sem update') }}</a>
            <a class="facet {{ ($f['has'] ?? '')==='no_dlc' ? 'on' : '' }}" href="{{ $chipUrl(['has'=> ($f['has'] ?? '')==='no_dlc' ? '' : 'no_dlc']) }}">{{ __('Sem DLC') }}</a>
            @if($qs() !== '')<a class="facet" href="{{ $base }}">✕ {{ __('Limpar') }}</a>@endif
        </div>
    </div>
</div>

{{-- Bulk-actions: seleção por linha (página atual). O form contém só os botões;
     os checkboxes vivem na tabela e se associam via atributo form= (HTML5), pra não
     aninhar os forms de ação por linha dentro do form de bulk. --}}
<form id="bulk-form" method="POST" action="{{ route('admin.catalog.games.bulk') }}">
    @csrf
    <div class="bulkbar" id="bulkbar">
        <strong class="small"><span id="bulk-count">0</span> {{ __('selecionados') }}</strong>
        <div class="ms-auto d-flex gap-2 flex-wrap">
            <button name="action" value="chunk" class="btn btn-sm btn-outline-primary">{{ __('Chunkar v3') }}</button>
            <button name="action" value="cache-images" class="btn btn-sm btn-outline-primary">{{ __('Recachear imagem') }}</button>
            <button name="action" value="activate" class="btn btn-sm btn-outline-success">{{ __('Ativar') }}</button>
            <button name="action" value="deactivate" class="btn btn-sm btn-outline-warning"
                    onclick="return confirm('{{ __('Desativar os jogos selecionados? Somem do catálogo.') }}')">{{ __('Desativar') }}</button>
        </div>
    </div>
</form>

    <div class="panel">
        <div class="d-flex align-items-center gap-2 px-3 pt-3">
            <label class="d-inline-flex align-items-center gap-2 small text-muted mb-0" style="cursor:pointer;">
                <input type="checkbox" id="check-all" class="form-check-input mt-0"> {{ __('Selecionar a página') }}
            </label>
            <span class="ms-auto small text-muted">{{ number_format($games->total(), 0, ',', '.') }} {{ __('jogos') }}</span>
        </div>
        <div class="gcards">
            @forelse($games as $game)
                @php
                    $isSwitch = ($game->console === 'Switch');
                    $chunked  = !is_null($game->chunked_at);
                    $noRating = $isSwitch && is_null($game->age_rating);
                    $repair   = !is_null($game->needs_repair_at);
                    $tooBig   = $isTooBig($game);
                    $img      = $game->image_url;
                    $mono     = strtoupper(mb_substr(preg_replace('/[^\p{L}\p{N}]/u','',$game->title ?: $game->titleid ?: '?'), 0, 2));
                @endphp
                <div class="gcard {{ $game->is_active ? '' : 'off' }}" data-card>
                    <div class="gc-art">
                        @if($img)
                            <img src="{{ $img }}" alt="" loading="lazy" onerror="this.style.display='none';this.nextElementSibling.style.display='grid';">
                            <span class="ph" style="display:none;position:absolute;inset:0;place-items:center;">{{ $mono }}</span>
                        @else
                            <span class="ph">{{ $mono }}</span>
                        @endif
                        <div class="gc-ov tl">
                            <span class="hchip base">{{ $isSwitch ? 'SWITCH' : strtoupper($game->console ?: 'RETRO') }}</span>
                            @if(!$game->is_active)<span class="hchip warn" style="background:rgba(0,0,0,.5);">{{ __('inativo') }}</span>@endif
                        </div>
                        <div class="gc-ov tr">
                            <input type="checkbox" name="ids[]" value="{{ $game->id }}" class="form-check-input row-check" form="bulk-form">
                        </div>
                        <div class="gc-ov bl">
                            @if($game->version)<span class="gc-ver">v{{ $game->version }}</span>@endif
                            <span class="gc-size">{{ $humanBytes($game->fileSize) }}</span>
                        </div>
                    </div>
                    <div class="gc-body">
                        <div class="gc-title" title="{{ $game->title }}">{{ $game->title ?: __('Sem título') }}</div>
                        <div class="gc-tid">{{ $game->titleid ?: '—' }}</div>
                        <div class="gc-chips">
                            @if($chunked)
                                <a class="hchip ok" href="{{ $chipUrl(['chunk'=>'done']) }}">✓ chunk</a>
                            @elseif($tooBig)
                                <a class="hchip na" href="{{ $chipUrl(['chunk'=>'toobig']) }}" title="{{ __('Fonte grande demais para chunkar — servida direta (N/A, não é lacuna)') }}">◇ {{ __('grande') }}</a>
                            @else
                                <a class="hchip bad" href="{{ $chipUrl(['chunk'=>'missing']) }}">✗ chunk</a>
                            @endif
                            @if($isSwitch)
                                <a class="hchip {{ $noRating ? 'warn' : 'ok' }}" href="{{ $chipUrl(['rating'=> $noRating ? 'missing' : '']) }}">{{ $game->age_rating ?: __('sem faixa') }}</a>
                            @endif
                            <span class="hchip">{{ strtoupper($game->storage_provider ?: '—') }}</span>
                            @if($repair)<a class="hchip bad" href="{{ $chipUrl(['repair'=>'1']) }}">{{ __('reparo') }}</a>@endif
                        </div>
                    </div>
                    <div class="gc-foot">
                        <span class="stat" title="{{ __('Updates') }}"><b>{{ $game->updates_count }}</b> upd</span>
                        <span class="stat" title="DLCs"><b>{{ $game->dlcs_count }}</b> dlc</span>
                        <span class="stat" title="{{ __('Na biblioteca') }}"><i data-feather="users" style="width:.75rem;height:.75rem;"></i> <b>{{ number_format($game->library_users_count, 0, ',', '.') }}</b></span>
                        <div class="acts dropdown">
                            <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="dropdown" aria-expanded="false">⋮</button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li>
                                    <form action="{{ route('admin.catalog.games.toggle-active', $game->id) }}" method="POST">
                                        @csrf<input type="hidden" name="active" value="{{ $game->is_active ? 0 : 1 }}">
                                        <button class="dropdown-item">{{ $game->is_active ? __('Desativar (ocultar)') : __('Ativar (mostrar)') }}</button>
                                    </form>
                                </li>
                                <li>
                                    <form action="{{ route('admin.catalog.games.rechunk', $game->id) }}" method="POST">
                                        @csrf<button class="dropdown-item">{{ __('(Re)chunkar v3') }}</button>
                                    </form>
                                </li>
                                <li>
                                    <form action="{{ route('admin.games.verify-provider', $game->id) }}" method="POST">
                                        @csrf<button class="dropdown-item">{{ __('Verificar provider') }}</button>
                                    </form>
                                </li>
                                <li><a class="dropdown-item" href="{{ route('admin.integrity.games.source-check', $game->id) }}">{{ __('Checar fontes') }}</a></li>
                                <li><a class="dropdown-item" href="{{ route('admin.integrity.games.edit', $game->id) }}">{{ __('Editar arte / metadados') }}</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <div class="px-3 py-1">
                                        <form action="{{ route('admin.integrity.games.metadata', $game->id) }}" method="POST" class="d-flex gap-1 align-items-center">
                                            @csrf @method('PATCH')
                                            <select name="age_rating" class="form-select form-select-sm" style="width:auto;">
                                                <option value="">{{ __('faixa…') }}</option>
                                                @foreach(['L','10+','12+','14+','16+','18+'] as $r)
                                                    <option value="{{ $r }}" @selected($game->age_rating === $r)>{{ $r }}</option>
                                                @endforeach
                                            </select>
                                            <button class="btn btn-sm btn-outline-primary">{{ __('Salvar') }}</button>
                                        </form>
                                    </div>
                                </li>
                                @if($game->user_id)
                                    <li><a class="dropdown-item" href="{{ route('admin.users.show', ['id' => $game->user_id, 'section' => 'games']) }}">{{ __('Abrir dono') }}</a></li>
                                @endif
                            </ul>
                        </div>
                    </div>
                </div>
            @empty
                <div class="text-center py-5 text-muted" style="grid-column:1/-1;">{{ __('Nenhum jogo encontrado.') }}</div>
            @endforelse
        </div>
    </div>

<div class="mt-3">{{ $games->links() }}</div>

{{-- NICE / próximos passos:
     - "selecionar todos os N do filtro" (além da página) exige o endpoint bulk aceitar filter[]
       em vez de ids[] — hoje a seleção é por página (limite 500 ids). Marcado como próximo passo.
     - ordenação "pior primeiro" (health score por item), presets salvos de filtro. --}}
</div>

@include('partials.progress_modal')

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.feather) window.feather.replace();

    const bar = document.getElementById('bulkbar');
    const count = document.getElementById('bulk-count');
    const all = document.getElementById('check-all');
    const boxes = () => Array.from(document.querySelectorAll('.row-check'));

    function markCard(b) {
        const card = b.closest('[data-card]');
        if (card) card.classList.toggle('sel', b.checked);
    }
    function refresh() {
        const n = boxes().filter(b => b.checked).length;
        count.textContent = n;
        bar.classList.toggle('show', n > 0);
        boxes().forEach(markCard);
    }
    boxes().forEach(b => b.addEventListener('change', refresh));
    if (all) all.addEventListener('change', function () {
        boxes().forEach(b => { b.checked = all.checked; });
        refresh();
    });
});
</script>
</div>
@endsection
