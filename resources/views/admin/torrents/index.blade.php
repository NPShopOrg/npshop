@extends('layouts.admin')

@section('title', 'Torrents')
@section('breadcrumb', 'Torrents')

@section('content')
<div class="container-fluid px-0 px-md-2">

{{-- ── FORMULÁRIO DE ENVIO ─────────────────────────────────────────────── --}}
<div class="card border-0 shadow-sm rounded-4 mb-4">
    <div class="card-body p-3 p-md-4">
        <h5 class="fw-bold mb-1">{{ __('Adicionar torrent') }}</h5>
        <p class="text-muted small mb-3">{{ __('Cole um magnet link') }} <strong>{{ __('ou') }}</strong> {{ __('envie arquivos') }} <code>.torrent</code>/<code>.zip</code>{{ __('. Cada item entra como torrent separado no qBittorrent.') }}</p>

        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show py-2" role="alert">
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger py-2">
                @foreach($errors->all() as $e) <div>{{ $e }}</div> @endforeach
            </div>
        @endif

        <form action="{{ route('admin.torrents.upload') }}" method="POST" enctype="multipart/form-data" id="torrent-upload-form">
            @csrf
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label fw-semibold mb-1">{{ __('Magnet link') }}</label>
                    <textarea name="magnet" rows="3" class="form-control form-control-sm font-monospace"
                              placeholder="magnet:?xt=urn:btih:…">{{ old('magnet') }}</textarea>
                </div>
                <div class="col-12 col-md-7">
                    <label class="form-label fw-semibold mb-1">{{ __('Arquivos') }}</label>
                    {{-- Sem accept restritivo: o iOS Safari não reconhece a UTI de .torrent
                         e acinzenta o arquivo (só deixava escolher .zip). A validação de
                         extensão (.torrent/.zip) é feita no servidor (TorrentController::upload). --}}
                    <input type="file" name="torrent_files[]" id="torrent-files-input" class="form-control form-control-sm" multiple>
                    <div class="form-text small">{{ __('Aceita') }} <code>.torrent</code> {{ __('ou') }} <code>.zip</code> {{ __('(com .torrent dentro). No iPhone, o mais fácil é colar o') }} <strong>magnet</strong> {{ __('acima.') }}</div>
                    <div id="torrent-files-list" class="torrent-file-list mt-2 d-none"></div>
                </div>
                <div class="col-12 col-md-5 d-flex align-items-end">
                    <div class="form-check mb-0">
                        <input type="checkbox" class="form-check-input" name="force_download" id="force_download" value="1">
                        <label class="form-check-label small" for="force_download">
                            {{ __('Forçar magnet') }}
                            <span class="text-muted">{{ __('(ignora filtro de duplicatas)') }}</span>
                        </label>
                    </div>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary px-4" type="submit" id="torrent-submit-btn">
                        <span class="submit-label">{{ __('Adicionar ao qBittorrent') }}</span>
                        <span class="submit-spinner d-none spinner-border spinner-border-sm ms-1" role="status"></span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- ── PAINEL DE STATUS ────────────────────────────────────────────────── --}}
<div class="card border-0 shadow-sm rounded-4">
    <div class="card-header bg-transparent border-0 pt-3 pb-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="fw-bold mb-0">{{ $showArchived ? __('Torrents arquivados') : __('Torrents ativos') }}</h5>
            <small class="text-muted" id="feed-last-updated">{{ __('Atualizando…') }}</small>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <div class="btn-group btn-group-sm" role="group" aria-label="{{ __('Filtro de torrents') }}">
                <a href="{{ route('admin.torrents.ingest-legacy') }}"
                   class="btn {{ $showArchived ? 'btn-outline-primary' : 'btn-primary' }}">{{ __('Ativos') }}</a>
                <a href="{{ route('admin.torrents.ingest-legacy', ['archived' => 1]) }}"
                   class="btn {{ $showArchived ? 'btn-primary' : 'btn-outline-primary' }}">
                    {{ __('Arquivados') }}
                    @if($archivedCount > 0)
                        <span class="badge text-bg-light ms-1">{{ $archivedCount }}</span>
                    @endif
                </a>
            </div>
            @unless($showArchived)
            <form action="{{ route('admin.torrents.archive-completed') }}" method="POST" class="mb-0"
                  onsubmit="return confirm('Arquivar todos os torrents concluídos? Eles sairão do fluxo ativo sem excluir arquivos.')">
                @csrf
                <button class="btn btn-sm btn-outline-success" type="submit" @disabled($completedCount === 0)>
                    {{ __('Arquivar concluídos') }}
                    @if($completedCount > 0)
                        <span class="badge text-bg-success ms-1">{{ $completedCount }}</span>
                    @endif
                </button>
            </form>
            @endunless
            <span id="feed-status-dot" class="d-inline-block rounded-circle bg-secondary" style="width:8px;height:8px"></span>
            <form action="{{ route('admin.torrents.sync') }}" method="POST" class="mb-0">
                @csrf
                <button class="btn btn-sm btn-outline-secondary" type="submit">{{ __('Sincronizar') }}</button>
            </form>
        </div>
    </div>
    <div class="px-3 pt-2">
        <div id="torrent-metrics" class="metrics-strip d-none">
            <div class="metric"><span class="metric-val" id="m-active">0</span><span class="metric-lbl">{{ __('ativos') }}</span></div>
            <div class="metric"><span class="metric-val text-primary" id="m-down">0</span><span class="metric-lbl">{{ __('baixando') }}</span></div>
            <div class="metric"><span class="metric-val text-info" id="m-chunk">0</span><span class="metric-lbl">{{ __('chunkando') }}</span></div>
            <div class="metric"><span class="metric-val text-success" id="m-done">0</span><span class="metric-lbl">{{ __('na biblioteca') }}</span></div>
            <div class="metric"><span class="metric-val" id="m-dl">0 B/s</span><span class="metric-lbl">{{ __('↓ download') }}</span></div>
            <div class="metric"><span class="metric-val" id="m-ul">0 B/s</span><span class="metric-lbl">{{ __('↑ upload') }}</span></div>
        </div>
    </div>
    <div class="card-body p-2 p-md-3 pt-2">
        <div id="torrent-list">
            {{-- carregado via JS --}}
            <div class="text-center text-muted py-5" id="torrent-loading">
                <div class="spinner-border spinner-border-sm me-2" role="status"></div>
                {{ __('Carregando torrents…') }}
            </div>
        </div>

        {{-- paginação SSR para fallback --}}
        <div class="d-none" id="torrent-pagination-ssr">
            {{ $torrents->links() }}
        </div>
    </div>
</div>

{{-- ── GAME REQUESTS ───────────────────────────────────────────────────── --}}
@if($openGameRequests->isNotEmpty())
<div class="card border-0 shadow-sm rounded-4 mt-4">
    <div class="card-header bg-transparent border-0 d-flex justify-content-between align-items-center">
        <h5 class="fw-bold mb-0">{{ __('Game Requests abertos') }}</h5>
        <a href="{{ route('games.requests.index') }}" class="btn btn-sm btn-outline-primary">{{ __('Ver todos') }}</a>
    </div>
    <div class="card-body p-2 p-md-3">
        <div class="row g-2">
            @foreach($openGameRequests as $req)
            <div class="col-12 col-lg-6">
                <div class="border rounded-3 p-3">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <div class="fw-semibold small">#{{ $req->id }} · {{ $req->requested_title }}</div>
                        <span class="badge bg-secondary">{{ strtoupper((string)$req->status) }}</span>
                    </div>
                    <div class="small text-muted">{{ $req->user?->name }} · {{ $req->user?->email }}</div>
                    @if($req->notes)
                        <div class="small text-muted mt-1">{{ \Str::limit($req->notes, 100) }}</div>
                    @endif
                    <div class="d-flex gap-2 mt-2">
                        <form method="POST" action="{{ route('games.requests.complete', $req) }}"
                              onsubmit="return confirm('Fechar como concluído?')">
                            @csrf
                            <input type="hidden" name="resolution_notes" value="Concluído via painel de torrents">
                            <button class="btn btn-sm btn-success">{{ __('Fechar') }}</button>
                        </form>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    </div>
</div>
@endif

</div><!-- /container -->

<style>
/* ── Torrent card ────────────────────────────── */
.torrent-card {
    border: 1px solid #e9ecef;
    border-radius: 16px;
    background: #fff;
    transition: box-shadow .15s;
}
.torrent-card:hover { box-shadow: 0 4px 16px rgba(0,0,0,.08); }
.torrent-card.tc-failed { border-color: #f5c2c7; background: #fffafa; }
.torrent-card.tc-uploaded { border-color: #c3e6cb; background: #f8fff9; }
.torrent-card.tc-downloading { border-color: #b8d4f8; }
.torrent-card.tc-archived { border-color: #d3d6da; background: #f8f9fa; }
.torrent-card.tc-warning { border-color: #ffe69c; background: #fffdf6; }
.torrent-card.tc-info { border-color: #b6effb; background: #f7fdff; }

/* ── Operational stage grid ─────────────────── */
.torrent-health {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    border-radius: 999px;
    padding: .25rem .65rem;
    font-size: .76rem;
    font-weight: 700;
    line-height: 1;
    white-space: nowrap;
}
.torrent-health.primary { background:#e7f1ff; color:#084298; }
.torrent-health.info { background:#cff4fc; color:#055160; }
.torrent-health.success { background:#d1e7dd; color:#0f5132; }
.torrent-health.warning { background:#fff3cd; color:#664d03; }
.torrent-health.danger { background:#f8d7da; color:#842029; }
.torrent-health.muted { background:#e9ecef; color:#495057; }
.stage-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(88px, 1fr));
    gap: .5rem;
}
.stage-cell {
    border: 1px solid #e9ecef;
    border-radius: 8px;
    background: rgba(255,255,255,.78);
    padding: .55rem .65rem;
    min-width: 0;
}
.stage-title {
    font-size: .68rem;
    font-weight: 700;
    color: #6c757d;
    text-transform: uppercase;
}
.stage-label {
    display: flex;
    align-items: center;
    gap: .35rem;
    min-width: 0;
    font-size: .85rem;
    font-weight: 700;
}
.stage-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    flex: 0 0 8px;
}
.stage-detail {
    min-height: 1rem;
    font-size: .72rem;
    color: #6c757d;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.stage-bar {
    height: 4px;
    border-radius: 4px;
    background: #eef1f4;
    overflow: hidden;
    margin-top: .45rem;
}
.stage-bar-fill {
    height: 100%;
    border-radius: 4px;
    transition: width .5s ease;
}
.b2-progress-panel {
    border: 1px solid #d7f3fa;
    border-radius: 8px;
    background: #f6fdff;
    padding: .6rem .7rem;
    margin-bottom: .65rem;
}
.b2-progress-head {
    display: flex;
    justify-content: space-between;
    gap: .75rem;
    align-items: center;
    min-width: 0;
    font-size: .76rem;
    font-weight: 700;
    color: #055160;
}
.b2-progress-file {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.b2-progress-meta {
    display: flex;
    flex-wrap: wrap;
    gap: .25rem .65rem;
    margin-top: .35rem;
    color: #6c757d;
    font-size: .72rem;
}
.b2-progress-track {
    height: 5px;
    border-radius: 5px;
    background: #e9f7fb;
    overflow: hidden;
    margin-top: .45rem;
}
.b2-progress-fill {
    height: 100%;
    border-radius: 5px;
    background: #0aa2c0;
    transition: width .5s ease;
}
.tone-primary { color:#0d6efd; }
.tone-info { color:#0aa2c0; }
.tone-success { color:#198754; }
.tone-warning { color:#b58100; }
.tone-danger { color:#dc3545; }
.tone-muted { color:#6c757d; }
.bg-tone-primary { background:#0d6efd; }
.bg-tone-info { background:#0aa2c0; }
.bg-tone-success { background:#198754; }
.bg-tone-warning { background:#ffc107; }
.bg-tone-danger { background:#dc3545; }
.bg-tone-muted { background:#adb5bd; }
@media (max-width: 767.98px) {
    .stage-grid { grid-template-columns: 1fr; }
}

/* ── Stats row ───────────────────────────────── */
.torrent-stats {
    display: flex;
    flex-wrap: wrap;
    gap: .4rem .8rem;
    font-size: .75rem;
    color: #6c757d;
}
.torrent-stat-item { display: flex; align-items: center; gap: .25rem; }
.torrent-stat-item svg { flex-shrink: 0; }

/* ── Action buttons ──────────────────────────── */
.torrent-actions { display: flex; gap: .4rem; flex-wrap: wrap; }
.torrent-actions .btn { font-size: .75rem; padding: .2rem .6rem; }
.torrent-file-list {
    border: 1px solid #e9ecef;
    border-radius: 8px;
    overflow: hidden;
}
.torrent-file-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: .75rem;
    align-items: center;
    padding: .5rem .65rem;
    background: #fff;
    border-top: 1px solid #f1f3f5;
}
.torrent-file-row:first-child { border-top: 0; }
.torrent-file-name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: .78rem;
}
.torrent-file-force {
    white-space: nowrap;
    font-size: .74rem;
}
</style>

{{-- ── MODAL: seletor de arquivos por torrent ──────────────────────────── --}}
<div class="modal fade" id="torrentFilesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">{{ __('Selecionar arquivos') }} <span class="text-muted fw-normal" id="tfm-name"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Fechar') }}"></button>
            </div>
            <div class="modal-body">
                <div id="tfm-loading" class="text-center text-muted py-4">
                    <span class="spinner-border spinner-border-sm me-2"></span>{{ __('Carregando arquivos do qBittorrent…') }}
                </div>
                <div id="tfm-error" class="alert alert-warning d-none mb-0"></div>
                <div id="tfm-toolbar" class="d-none align-items-center gap-2 mb-2 flex-wrap d-flex">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="tfm-all">{{ __('Marcar todos') }}</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="tfm-none">{{ __('Desmarcar todos') }}</button>
                    <input type="search" id="tfm-filter" class="form-control form-control-sm" style="max-width:240px" placeholder="{{ __('Filtrar por nome…') }}">
                    <span class="ms-auto small text-muted" id="tfm-summary"></span>
                </div>
                <div id="tfm-list" class="tfm-list"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancelar') }}</button>
                <button type="button" class="btn btn-primary px-4" id="tfm-apply" disabled>
                    <span class="tfm-apply-label">{{ __('Aplicar seleção') }}</span>
                    <span class="tfm-apply-spinner d-none spinner-border spinner-border-sm ms-1"></span>
                </button>
            </div>
        </div>
    </div>
</div>
{{-- ── BARRA DE AÇÕES EM MASSA ──────────────────────────────────────────── --}}
<div id="bulk-bar" class="bulk-bar d-none">
    <div class="bulk-bar-inner">
        <span class="fw-semibold"><span id="bulk-count">0</span> {{ __('selecionado(s)') }}</span>
        <button type="button" class="btn btn-sm btn-outline-light" data-bulk="resume">{{ __('Retomar') }}</button>
        <button type="button" class="btn btn-sm btn-outline-light" data-bulk="pause">{{ __('Pausar') }}</button>
        <button type="button" class="btn btn-sm btn-outline-light" data-bulk="archive">{{ __('Arquivar') }}</button>
        <button type="button" class="btn btn-sm btn-outline-light" data-bulk="restore">{{ __('Restaurar') }}</button>
        <button type="button" class="btn btn-sm btn-danger" data-bulk="delete">{{ __('Excluir') }}</button>
        <button type="button" class="btn btn-sm btn-link text-light text-decoration-none ms-1" id="bulk-clear">{{ __('Limpar') }}</button>
    </div>
</div>
<style>
.metrics-strip { display:grid; grid-template-columns:repeat(6, minmax(0,1fr)); gap:.5rem; }
.metrics-strip .metric { background:#f8fafc; border:1px solid #eef0f2; border-radius:.7rem; padding:.5rem .6rem; text-align:center; min-width:0; }
.metrics-strip .metric-val { display:block; font-weight:800; font-size:1.05rem; font-variant-numeric:tabular-nums; line-height:1.1; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.metrics-strip .metric-lbl { display:block; font-size:.68rem; color:#64748b; text-transform:uppercase; letter-spacing:.04em; margin-top:.1rem; }
@media (max-width:575.98px){ .metrics-strip { grid-template-columns:repeat(3, minmax(0,1fr)); } }
body[data-theme="dark"] .metrics-strip .metric { background:#1e293b; border-color:#334155; }
.bulk-bar { position:fixed; left:50%; bottom:18px; transform:translateX(-50%); z-index:1050; max-width:calc(100vw - 24px); }
.bulk-bar-inner { display:flex; align-items:center; gap:.5rem; flex-wrap:wrap; background:#1e293b; color:#fff; padding:.55rem .8rem; border-radius:999px; box-shadow:0 10px 30px rgba(2,6,23,.35); }
.bulk-bar-inner .btn { white-space:nowrap; }
.tfm-list { display:flex; flex-direction:column; gap:.25rem; }
.tfm-row { display:flex; align-items:center; gap:.6rem; padding:.45rem .6rem; border:1px solid #eef0f2; border-radius:.6rem; }
.tfm-row:hover { background:#f8f9fa; }
.tfm-row .tfm-fname { flex:1 1 auto; min-width:0; font-size:.82rem; word-break:break-word; }
.tfm-row .tfm-fsize { flex:0 0 auto; font-variant-numeric:tabular-nums; color:#64748b; font-size:.78rem; }
.tfm-row.tfm-off { opacity:.5; }
</style>

<script>
(function () {
    'use strict';

    const feedUrl   = @json(route('admin.torrents.feed', $showArchived ? ['archived' => 1] : []));
    const baseUrl   = @json(url('/admin/torrents'));
    const csrf      = @json(csrf_token());
    const showArchived = @json($showArchived);
    const listEl    = document.getElementById('torrent-list');
    const loadingEl = document.getElementById('torrent-loading');
    const dotEl     = document.getElementById('feed-status-dot');
    const updatedEl = document.getElementById('feed-last-updated');
    const selectedIds = new Set();

    // ── helpers ────────────────────────────────────────────────────────
    function humanSpeed(n) {
        const u = ['B/s','KB/s','MB/s','GB/s']; let i = 0; n = Number(n) || 0;
        while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; }
        return `${n.toFixed(n < 10 && i > 0 ? 1 : 0)} ${u[i]}`;
    }

    function updateMetrics(items) {
        const strip = document.getElementById('torrent-metrics');
        if (!strip) return;
        if (!items || items.length === 0) { strip.classList.add('d-none'); return; }
        let active = 0, downloading = 0, chunking = 0, inLib = 0, dl = 0, ul = 0;
        const activeStates = ['queued','downloading','processing','uploading','library_sync'];
        items.forEach(it => {
            if (activeStates.includes(it.status)) active++;
            if (it.status === 'downloading') downloading++;
            if (it.chunk_state === 'running' || it.chunk_state === 'queued') chunking++;
            if (it.status === 'uploaded') inLib++;
            dl += Number(it.dlspeed) || 0;
            ul += Number(it.upspeed) || 0;
        });
        const set = (id, v) => { const e = document.getElementById(id); if (e) e.textContent = v; };
        set('m-active', active); set('m-down', downloading); set('m-chunk', chunking);
        set('m-done', inLib); set('m-dl', humanSpeed(dl)); set('m-ul', humanSpeed(ul));
        strip.classList.remove('d-none');
    }

    function esc(v) {
        return String(v ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    const STATUS_META = {
        queued:       { label:'Na fila',         color:'#6c757d', progress: null },
        downloading:  { label:'Baixando',         color:'#0d6efd', progress: 'dl' },
        completed:    { label:'Download OK',      color:'#20c997', progress: null },
        processing:   { label:'Processando',      color:'#6610f2', progress: null },
        uploading:    { label:'Enviando B2',       color:'#fd7e14', progress: 'ul' },
        library_sync: { label:'Sincron. lib.',    color:'#6f42c1', progress: null },
        uploaded:     { label:'Concluído',         color:'#198754', progress: null },
        failed:       { label:'Falhou',            color:'#dc3545', progress: null },
    };

    function tone(toneName) {
        const allowed = ['primary','info','success','warning','danger','muted'];
        return allowed.includes(toneName) ? toneName : 'muted';
    }

    function clampPct(value) {
        const n = parseFloat(value || 0);
        return Math.max(0, Math.min(100, Number.isFinite(n) ? n : 0));
    }

    function stageProgress(item, stage) {
        if (stage === 'download') {
            return ['completed','processing','uploading','library_sync','uploaded'].includes(item.status)
                ? 100
                : clampPct(item.download_progress_percent);
        }
        if (stage === 'b2') {
            if (['library_sync','uploaded'].includes(item.status)) return 100;
            return item.status === 'uploading' ? clampPct(item.upload_progress_percent) : 0;
        }
        if (stage === 'chunk') {
            if (item.chunk_stage_percent !== null && item.chunk_stage_percent !== undefined) return clampPct(item.chunk_stage_percent);
            return ['done'].includes(item.chunk_state) ? 100 : 0;
        }
        if (stage === 'library') {
            if (item.status === 'uploaded') return 100;
            if (item.status === 'library_sync') return 65;
            return 0;
        }

        return 0;
    }

    function stageHtml(title, label, toneName, detail, pct) {
        const t = tone(toneName);
        const safePct = clampPct(pct);

        return `<div class="stage-cell">
            <div class="stage-title">${esc(title)}</div>
            <div class="stage-label tone-${t}">
                <span class="stage-dot bg-tone-${t}"></span>
                <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(label || '-')}</span>
            </div>
            <div class="stage-detail" title="${esc(detail || '')}">${esc(detail || '')}</div>
            <div class="stage-bar"><div class="stage-bar-fill bg-tone-${t}" style="width:${safePct}%"></div></div>
        </div>`;
    }

    const PHASE_META = {
        ok:       { t: 'success', l: 'OK' },
        running:  { t: 'info',    l: 'Rodando' },
        partial:  { t: 'warning', l: 'Parcial' },
        error:    { t: 'danger',  l: 'Erro' },
        skipped:  { t: 'muted',   l: 'N/A' },
        deferred: { t: 'warning', l: 'Adiado' },
        pending:  { t: 'muted',   l: 'Pendente' },
    };

    function phaseCell(title, key, item) {
        const ph = item.phases && item.phases[key];
        if (!ph) return null; // sem fase persistida → sinaliza fallback
        const m = PHASE_META[ph.state] || { t: 'muted', l: ph.state || '-' };
        const pct = (ph.progress != null) ? ph.progress : (ph.state === 'ok' ? 100 : 0);
        return stageHtml(title, m.l, m.t, ph.message || '', pct);
    }

    function stageGridHtml(item) {
        // Ordem real: download → conversão → publicação B2 (chunks) → biblioteca.
        const cells = [
            phaseCell('Download', 'download', item),
            phaseCell('Conversão', 'convert', item),
            phaseCell('Publicação B2', 'upload', item),
            phaseCell('Chunks + JSON', 'chunk', item),
            phaseCell('Biblioteca', 'library', item),
        ];
        // Fallback pros torrents antigos sem `phases`: grid derivado de 4 fases.
        if (cells.some(c => c === null)) {
            return `<div class="stage-grid my-2">
                ${stageHtml('Download', item.download_stage_label, item.download_stage_tone, item.download_stage_detail, stageProgress(item, 'download'))}
                ${stageHtml('B2', item.b2_stage_label, item.b2_stage_tone, item.b2_stage_detail, stageProgress(item, 'b2'))}
                ${stageHtml('Chunk', item.chunk_stage_label, item.chunk_stage_tone, item.chunk_stage_detail, stageProgress(item, 'chunk'))}
                ${stageHtml('Biblioteca', item.library_stage_label, item.library_stage_tone, item.library_stage_detail, stageProgress(item, 'library'))}
            </div>`;
        }
        return `<div class="stage-grid my-2">${cells.join('')}</div>`;
    }

    function itemSignature(item) {
        return [
            item.status,
            item.progress_percent,
            item.download_progress_percent,
            item.upload_progress_percent,
            item.health_key,
            item.health_label,
            item.health_detail,
            item.download_stage_label,
            item.download_stage_detail,
            item.b2_stage_label,
            item.b2_stage_detail,
            item.library_stage_label,
            item.library_stage_detail,
            item.chunk_stage_label,
            item.chunk_stage_detail,
            item.chunk_stage_percent,
            item.chunk_state,
            JSON.stringify(item.phases || null),
            item.b2_phase,
            item.b2_current_file,
            item.b2_current_remote_path,
            item.b2_file_index,
            item.b2_file_count,
            item.b2_uploaded_human,
            item.b2_total_human,
            item.b2_file_uploaded_human,
            item.b2_file_size_human,
            item.b2_file_progress_percent,
            item.b2_speed_human,
            item.b2_eta_human,
            item.b2_progress_updated_at,
            item.b2_waiting,
            item.b2_waiting_label,
            item.b2_waiting_detail,
            item.b2_waiting_payload_label,
            item.b2_waiting_qbit_label,
            item.b2_waiting_next_step,
            item.qbit_selected_downloaded_human,
            item.qbit_selected_total_human,
            item.qbit_total_human,
            item.qbit_skipped_human,
            item.qbit_selected_files_count,
            item.qbit_skipped_files_count,
            item.dlspeed_human,
            item.upspeed_human,
            item.eta_human,
            item.live_found,
            item.updated_at_iso,
            item.uploaded_files_count,
            item.is_archived,
        ].join('|');
    }

    function svgIcon(name) {
        const icons = {
            speed:   '<svg width="11" height="11" fill="currentColor" viewBox="0 0 16 16"><path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"/><path d="M4.146 8.854a.5.5 0 0 1 0-.708l3-3a.5.5 0 1 1 .708.708L5.707 8H11.5a.5.5 0 0 1 0 1H5.707l2.147 2.146a.5.5 0 0 1-.708.708l-3-3z"/></svg>',
            eta:     '<svg width="11" height="11" fill="currentColor" viewBox="0 0 16 16"><path d="M8 3.5a.5.5 0 0 0-1 0V9a.5.5 0 0 0 .252.434l3.5 2a.5.5 0 0 0 .496-.868L8 8.71V3.5z"/><path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16zm7-8A7 7 0 1 1 1 8a7 7 0 0 1 14 0z"/></svg>',
            size:    '<svg width="11" height="11" fill="currentColor" viewBox="0 0 16 16"><path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/><path d="M7.646 1.146a.5.5 0 0 1 .708 0l3 3a.5.5 0 0 1-.708.708L8.5 2.707V11.5a.5.5 0 0 1-1 0V2.707L5.354 4.854a.5.5 0 1 1-.708-.708l3-3z"/></svg>',
            seeds:   '<svg width="11" height="11" fill="currentColor" viewBox="0 0 16 16"><path d="M7 14s-1 0-1-1 1-4 5-4 5 3 5 4-1 1-1 1H7zm4-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6z"/><path fill-rule="evenodd" d="M5.216 14A2.238 2.238 0 0 1 5 13c0-1.355.68-2.75 1.936-3.72A6.325 6.325 0 0 0 5 9c-4 0-5 3-5 4s1 1 1 1h4.216z"/><path d="M4.5 8a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z"/></svg>',
            file:    '<svg width="11" height="11" fill="currentColor" viewBox="0 0 16 16"><path d="M9.293 0H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V4.707A1 1 0 0 0 13.707 4L10 .293A1 1 0 0 0 9.293 0zM9.5 3.5v-2l3 3h-2a1 1 0 0 1-1-1z"/></svg>',
        };
        return icons[name] ?? '';
    }

    function actionsHtml(item) {
        const s = item.status;
        const isArchived  = Boolean(item.is_archived);
        const isUploaded   = s === 'uploaded';
        const isFailed     = s === 'failed';
        const isProcessing = ['processing','uploading','library_sync'].includes(s);
        const isActive     = ['queued','downloading'].includes(s);

        const retryLabel = isFailed ? 'Reprocessar' : 'Retry';
        const retryClass = isFailed ? 'btn-danger' : 'btn-outline-warning';

        let html = '<div class="torrent-actions">';

        if (isArchived) {
            html += `<form action="${baseUrl}/${item.id}/restore" method="POST" style="display:contents">
                <input type="hidden" name="_token" value="${csrf}">
                <button class="btn btn-outline-primary">Restaurar</button>
            </form>`;
        } else if (!isUploaded && !isProcessing) {
            html += `<form action="${baseUrl}/${item.id}/retry" method="POST" style="display:contents">
                <input type="hidden" name="_token" value="${csrf}">
                <button class="btn ${retryClass}">${esc(retryLabel)}</button>
            </form>`;
        }

        if (!isArchived && (isFailed || !isActive)) {
            html += `<form action="${baseUrl}/${item.id}/retry" method="POST" style="display:contents"
                         onsubmit="return confirm('Forçar download completo, ignorando filtros?')">
                <input type="hidden" name="_token" value="${csrf}">
                <input type="hidden" name="force_download" value="1">
                <button class="btn btn-outline-secondary" title="Ignorar filtro de duplicatas">Forçar</button>
            </form>`;
        }

        if (!isArchived && item.live_found) {
            html += `<button type="button" class="btn btn-outline-info" data-files-btn data-id="${item.id}" data-name="${esc(item.name)}">Arquivos</button>`;
        }

        if (item.can_archive) {
            html += `<form action="${baseUrl}/${item.id}/archive" method="POST" style="display:contents"
                         onsubmit="return confirm('Arquivar este torrent concluído? Ele sairá do fluxo ativo sem excluir arquivos.')">
                <input type="hidden" name="_token" value="${csrf}">
                <button class="btn btn-outline-success">Arquivar</button>
            </form>`;
        }

        html += `<form action="${baseUrl}/${item.id}" method="POST" style="display:contents"
                     onsubmit="return confirm('Excluir torrent?')">
            <input type="hidden" name="_token" value="${csrf}">
            <input type="hidden" name="_method" value="DELETE">
            <button class="btn btn-outline-danger">Excluir</button>
        </form>`;

        html += '</div>';
        return html;
    }

    function b2ProgressHtml(item) {
        if (!['uploading','library_sync'].includes(item.status) || !item.b2_phase) {
            return '';
        }

        const totalPct = clampPct(item.upload_progress_percent);
        const filePct = item.b2_file_progress_percent !== null && item.b2_file_progress_percent !== undefined
            ? clampPct(item.b2_file_progress_percent)
            : null;
        const position = item.b2_file_index && item.b2_file_count
            ? `Arquivo ${esc(item.b2_file_index)}/${esc(item.b2_file_count)}`
            : 'B2';
        const current = item.b2_current_file || item.b2_current_remote_path || item.b2_phase;
        const totalBytes = item.b2_total_human
            ? `${esc(item.b2_uploaded_human || '0 B')} / ${esc(item.b2_total_human)}`
            : `${totalPct.toFixed(1)}%`;
        const fileBytes = item.b2_file_size_human
            ? `${esc(item.b2_file_uploaded_human || '0 B')} / ${esc(item.b2_file_size_human)}`
            : null;

        const meta = [
            totalBytes,
            filePct !== null ? `arquivo atual ${filePct.toFixed(1)}%` : null,
            fileBytes,
            item.b2_speed_human ? esc(item.b2_speed_human) : null,
            item.b2_eta_human ? `ETA ${esc(item.b2_eta_human)}` : null,
            item.b2_progress_stale ? 'sem atualização recente' : null,
        ].filter(Boolean).map(v => `<span>${v}</span>`).join('');

        const fileBar = filePct !== null
            ? `<div class="b2-progress-track" title="Progresso do arquivo atual">
                <div class="b2-progress-fill" style="width:${filePct}%"></div>
               </div>`
            : '';

        return `<div class="b2-progress-panel">
            <div class="b2-progress-head">
                <span>${position}</span>
                <span>${totalPct.toFixed(1)}%</span>
            </div>
            <div class="b2-progress-file mt-1" title="${esc(item.b2_current_remote_path || current)}">${esc(current)}</div>
            <div class="b2-progress-track" title="Progresso total do B2">
                <div class="b2-progress-fill" style="width:${totalPct}%"></div>
            </div>
            ${fileBar}
            ${meta ? `<div class="b2-progress-meta">${meta}</div>` : ''}
        </div>`;
    }

    function renderCard(item) {
        const meta   = STATUS_META[item.status] || STATUS_META.queued;
        const ul     = parseFloat(item.upload_progress_percent || 0);
        const pct    = parseFloat(item.progress_percent || 0);
        const isFailed = item.status === 'failed';
        const isUploaded = item.status === 'uploaded';
        const isArchived = Boolean(item.is_archived);

        const healthTone = tone(item.health_tone);
        const cardClass = isArchived
            ? 'tc-archived'
            : (isFailed
                ? 'tc-failed'
                : (isUploaded
                    ? 'tc-uploaded'
                    : (healthTone === 'warning'
                        ? 'tc-warning'
                        : (healthTone === 'info' ? 'tc-info' : (item.status === 'downloading' ? 'tc-downloading' : '')))));

        // Stats chips
        let statsHtml = '';
        if (item.status === 'downloading') {
            if (item.dlspeed_human) statsHtml += `<span class="torrent-stat-item">${svgIcon('speed')} ${esc(item.dlspeed_human)}</span>`;
            if (item.eta_human)     statsHtml += `<span class="torrent-stat-item">${svgIcon('eta')} ${esc(item.eta_human)}</span>`;
            if (item.qbit_selected_downloaded_human && item.qbit_selected_total_human) {
                statsHtml += `<span class="torrent-stat-item">${svgIcon('size')} selecionado ${esc(item.qbit_selected_downloaded_human)} / ${esc(item.qbit_selected_total_human)}</span>`;
                if (item.qbit_skipped_files_count > 0) {
                    statsHtml += `<span class="torrent-stat-item text-success">${svgIcon('file')} ignorado no B2 ${esc(item.qbit_skipped_human || '0 B')} (${esc(item.qbit_skipped_files_count)} arquivo(s))</span>`;
                }
            } else if (item.downloaded_human && item.total_size_human) {
                statsHtml += `<span class="torrent-stat-item">${svgIcon('size')} qBit ${esc(item.downloaded_human)} / ${esc(item.total_size_human)}</span>`;
            }
            if (item.peers_summary) statsHtml += `<span class="torrent-stat-item">${svgIcon('seeds')} ${esc(item.peers_summary)}</span>`;
        } else if (item.status === 'uploading') {
            statsHtml += `<span class="torrent-stat-item">${svgIcon('size')} B2 ${ul.toFixed(1)}%</span>`;
            if (item.b2_speed_human) statsHtml += `<span class="torrent-stat-item">${svgIcon('speed')} ${esc(item.b2_speed_human)}</span>`;
            if (item.b2_eta_human) statsHtml += `<span class="torrent-stat-item">${svgIcon('eta')} ${esc(item.b2_eta_human)}</span>`;
        } else if (isUploaded && item.uploaded_files_count > 0) {
            statsHtml += `<span class="torrent-stat-item">${svgIcon('file')} ${esc(item.uploaded_files_count)} arquivo(s) no catálogo</span>`;
        }
        if (!item.live_found && !isFailed && !isUploaded)
            statsHtml += `<span class="torrent-stat-item text-warning">Sem vínculo no qBittorrent</span>`;

        const libraryLink = item.library_game_details_url
            ? `<a href="${esc(item.library_game_details_url)}" class="small text-success" target="_blank" rel="noopener">
                Ver: ${esc(item.library_game_title || '#'+item.library_game_id)}</a>`
            : '';

        const uploadedFiles = (isUploaded && Array.isArray(item.uploaded_files) && item.uploaded_files.length)
            ? `<details class="mt-1"><summary class="small text-muted" style="cursor:pointer">Arquivos (${esc(item.uploaded_files_count)})</summary>
                <ul class="small mb-0 mt-1 ps-3">${item.uploaded_files.map(p=>`<li class="font-monospace" style="font-size:.7rem">${esc(p)}</li>`).join('')}</ul>
               </details>`
            : '';

        const errorHtml = item.error
            ? `<div class="alert alert-danger py-1 px-2 mt-2 mb-0 small">${esc(item.error)}</div>` : '';

        const failedHint = item.failed_before_qbit
            ? `<div class="small text-muted mt-1">Reenvie o arquivo .torrent no formulário acima.</div>` : '';

        const b2WaitingHtml = item.b2_waiting
            ? `<div class="alert alert-${tone(item.b2_waiting_tone) === 'danger' ? 'danger' : (tone(item.b2_waiting_tone) === 'warning' ? 'warning' : 'info')} py-2 px-2 mt-2 mb-0 small">
                <div class="fw-semibold">${esc(item.b2_waiting_label || 'Aguardando B2')}</div>
                ${item.b2_waiting_detail ? `<div>${esc(item.b2_waiting_detail)}</div>` : ''}
                <div class="text-muted mt-1">
                    ${item.b2_waiting_payload_label ? esc(item.b2_waiting_payload_label) : ''}
                    ${item.b2_waiting_qbit_label ? ` · ${esc(item.b2_waiting_qbit_label)}` : ''}
                </div>
                ${item.b2_waiting_save_path ? `<div class="font-monospace text-muted mt-1" style="font-size:.7rem">${esc(item.b2_waiting_save_path)}</div>` : ''}
                ${item.b2_waiting_next_step ? `<div class="mt-1">${esc(item.b2_waiting_next_step)}</div>` : ''}
              </div>`
            : '';

        return `
        <div class="torrent-card ${cardClass} p-3 mb-3" data-torrent-id="${item.id}">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-2" style="min-width:0">
                <div class="d-flex align-items-start gap-2" style="min-width:0;flex:1 1 0">
                    <input type="checkbox" class="form-check-input mt-1 flex-shrink-0 tsel" data-id="${item.id}" title="Selecionar" ${selectedIds.has(String(item.id)) ? 'checked' : ''}>
                    <div style="min-width:0;flex:1 1 0">
                    <div class="fw-semibold" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="${esc(item.name)}">${esc(item.name)}</div>
                    <div class="d-flex align-items-center gap-2 mt-1 flex-wrap">
                        <span class="torrent-health ${healthTone}">${esc(item.health_label || meta.label)}</span>
                        ${item.health_detail ? `<span class="text-muted" style="font-size:.72rem">${esc(item.health_detail)}</span>` : ''}
                        ${isArchived ? `<span class="badge text-bg-secondary" style="font-size:.7rem">Arquivado</span>` : ''}
                        <span class="text-muted" style="font-size:.7rem">${esc(item.source_type === 'magnet' ? 'magnet' : '.torrent')} · #${item.id}</span>
                        ${item.qbit_state ? `<span class="text-muted" style="font-size:.7rem">qBit: ${esc(item.qbit_state)}</span>` : ''}
                        ${item.archived_at_human ? `<span class="text-muted" style="font-size:.7rem">arquivado ${esc(item.archived_at_human)}</span>` : ''}
                    </div>
                    </div>
                </div>
                <div class="text-end flex-shrink-0">
                    <div class="fw-bold" style="font-size:.85rem">${pct.toFixed(1)}%</div>
                    <div class="text-muted" style="font-size:.68rem">geral</div>
                    <div class="text-muted" style="font-size:.68rem">${esc(item.updated_at_human || '-')}</div>
                </div>
            </div>

            ${stageGridHtml(item)}
            ${b2ProgressHtml(item)}

            ${statsHtml ? `<div class="torrent-stats mb-2">${statsHtml}</div>` : ''}
            ${libraryLink ? `<div class="mb-1">${libraryLink}</div>` : ''}
            ${uploadedFiles}
            ${errorHtml}
            ${failedHint}
            ${b2WaitingHtml}

            <div class="mt-2 pt-2 border-top">
                ${actionsHtml(item)}
            </div>
        </div>`;
    }

    function renderSelectedTorrentFiles() {
        const input = document.getElementById('torrent-files-input');
        const list = document.getElementById('torrent-files-list');
        if (!input || !list) return;

        const files = Array.from(input.files || []);
        if (!files.length) {
            list.classList.add('d-none');
            list.innerHTML = '';
            return;
        }

        list.classList.remove('d-none');
        list.innerHTML = files.map((file, index) => {
            const ext = String(file.name || '').split('.').pop().toLowerCase();
            const label = ext === 'zip' ? 'force no ZIP' : 'force';
            return `<label class="torrent-file-row">
                <span class="torrent-file-name" title="${esc(file.name)}">${esc(file.name)}</span>
                <span class="torrent-file-force">
                    <input type="checkbox" class="form-check-input me-1" name="torrent_force[${index}]" value="1">
                    ${label}
                </span>
            </label>`;
        }).join('');
    }

    // ── Feed polling ────────────────────────────────────────────────────
    let firstLoad = true;

    async function refreshFeed() {
        try {
            const resp = await fetch(feedUrl, {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
            });
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const data = await resp.json();
            const items = Array.isArray(data.items) ? data.items : [];

            if (firstLoad) {
                loadingEl && loadingEl.remove();
                firstLoad = false;
            }

            dotEl.style.background = '#28a745';

            if (!items.length) {
                listEl.innerHTML = `<div class="text-center text-muted py-5">${showArchived ? 'Nenhum torrent arquivado.' : 'Nenhum torrent ativo.'}</div>`;
                return;
            }

            // Atualizar apenas os cards que mudaram (evita flash)
            const existing = new Set([...listEl.querySelectorAll('[data-torrent-id]')].map(el => el.dataset.torrentId));
            const incoming = new Set(items.map(i => String(i.id)));

            // Remover cards que sumiram
            listEl.querySelectorAll('[data-torrent-id]').forEach(el => {
                if (!incoming.has(el.dataset.torrentId)) el.remove();
            });

            // Limpar da seleção torrents que não existem mais (ex.: excluídos)
            let prunedSelection = false;
            selectedIds.forEach(id => { if (!incoming.has(id)) { selectedIds.delete(id); prunedSelection = true; } });
            if (prunedSelection && window.__torrentBulkSync) window.__torrentBulkSync();

            updateMetrics(items);

            items.forEach(item => {
                const html = renderCard(item);
                const existing = listEl.querySelector(`[data-torrent-id="${item.id}"]`);
                const curSig = itemSignature(item);
                if (existing) {
                    // Só substituir se algum dado operacional mudou (evita flash e mantém o feed fiel).
                    if (existing.dataset.lastSig !== curSig) {
                        const tmp = document.createElement('div');
                        tmp.innerHTML = html;
                        const newCard = tmp.firstElementChild;
                        newCard.dataset.lastSig = curSig;
                        existing.replaceWith(newCard);
                    }
                } else {
                    const tmp = document.createElement('div');
                    tmp.innerHTML = html;
                    const newCard = tmp.firstElementChild;
                    newCard.dataset.lastSig = curSig;
                    listEl.prepend(newCard);
                }
            });

            // Reordenar para manter a ordem do feed (mais recente primeiro)
            const sortedIds = items.map(i => String(i.id));
            sortedIds.forEach((id, idx) => {
                const el = listEl.querySelector(`[data-torrent-id="${id}"]`);
                if (el && listEl.children[idx] !== el) {
                    listEl.insertBefore(el, listEl.children[idx] || null);
                }
            });

            if (updatedEl) {
                const now = new Date();
                updatedEl.textContent = 'Atualizado às ' + now.toLocaleTimeString('pt-BR', {hour:'2-digit',minute:'2-digit',second:'2-digit'});
            }
        } catch (e) {
            dotEl.style.background = '#dc3545';
            if (updatedEl) updatedEl.textContent = 'Erro ao atualizar feed';
            console.warn('Torrent feed error', e);
        }
    }

    // Spinner no submit
    document.getElementById('torrent-upload-form')?.addEventListener('submit', function () {
        const btn = document.getElementById('torrent-submit-btn');
        if (!btn) return;
        btn.disabled = true;
        btn.querySelector('.submit-label').textContent = 'Enviando ao qBittorrent…';
        btn.querySelector('.submit-spinner').classList.remove('d-none');
    });
    document.getElementById('torrent-files-input')?.addEventListener('change', renderSelectedTorrentFiles);

    // ── Seletor de arquivos por torrent ────────────────────────────────
    (function setupFileSelector() {
        const modalEl = document.getElementById('torrentFilesModal');
        if (!modalEl || !window.bootstrap) return;
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        const nameEl = document.getElementById('tfm-name');
        const loadingEl2 = document.getElementById('tfm-loading');
        const errorEl = document.getElementById('tfm-error');
        const toolbarEl = document.getElementById('tfm-toolbar');
        const listEl2 = document.getElementById('tfm-list');
        const summaryEl = document.getElementById('tfm-summary');
        const filterEl = document.getElementById('tfm-filter');
        const applyBtn = document.getElementById('tfm-apply');
        let currentId = null;
        let files = [];

        function showError(msg) {
            loadingEl2.classList.add('d-none');
            toolbarEl.classList.add('d-none');
            applyBtn.disabled = true;
            errorEl.textContent = msg;
            errorEl.classList.remove('d-none');
        }

        function updateSummary() {
            const sel = files.filter(f => f.selected);
            const bytes = sel.reduce((a, f) => a + (f.size || 0), 0);
            summaryEl.textContent = `${sel.length}/${files.length} · ${humanBytes(bytes)}`;
            applyBtn.disabled = sel.length === 0;
        }

        function humanBytes(n) {
            const u = ['B','KB','MB','GB','TB']; let i = 0; n = Number(n) || 0;
            while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; }
            return `${n.toFixed(n < 10 && i > 0 ? 2 : 0)} ${u[i]}`;
        }

        function renderList() {
            const q = (filterEl.value || '').toLowerCase();
            listEl2.innerHTML = files.map(f => {
                const hidden = q && !f.name.toLowerCase().includes(q);
                return `<label class="tfm-row ${f.selected ? '' : 'tfm-off'}" style="${hidden ? 'display:none' : ''}">
                    <input type="checkbox" class="form-check-input m-0" data-idx="${f.index}" ${f.selected ? 'checked' : ''}>
                    <span class="tfm-fname">${esc(f.name)}</span>
                    <span class="tfm-fsize">${esc(f.size_human)}</span>
                </label>`;
            }).join('');
            updateSummary();
        }

        async function open(id, name) {
            currentId = id;
            files = [];
            nameEl.textContent = name ? '· ' + name : '';
            errorEl.classList.add('d-none');
            toolbarEl.classList.add('d-none');
            listEl2.innerHTML = '';
            loadingEl2.classList.remove('d-none');
            applyBtn.disabled = true;
            modal.show();
            try {
                const res = await fetch(`${baseUrl}/${id}/files`, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                if (!res.ok || !data.ok) { showError(data.error || 'Não foi possível listar os arquivos.'); return; }
                files = data.files || [];
                if (files.length === 0) { showError('Este torrent não tem arquivos listados.'); return; }
                loadingEl2.classList.add('d-none');
                toolbarEl.classList.remove('d-none');
                renderList();
            } catch (e) {
                showError('Erro de rede ao buscar os arquivos.');
            }
        }

        listEl2.addEventListener('change', (ev) => {
            const cb = ev.target.closest('input[type=checkbox]');
            if (!cb) return;
            const idx = parseInt(cb.dataset.idx, 10);
            const f = files.find(x => x.index === idx);
            if (f) { f.selected = cb.checked; cb.closest('.tfm-row').classList.toggle('tfm-off', !cb.checked); }
            updateSummary();
        });
        filterEl.addEventListener('input', renderList);
        document.getElementById('tfm-all').addEventListener('click', () => { files.forEach(f => f.selected = true); renderList(); });
        document.getElementById('tfm-none').addEventListener('click', () => { files.forEach(f => f.selected = false); renderList(); });

        applyBtn.addEventListener('click', async () => {
            if (!currentId) return;
            const selected = files.filter(f => f.selected).map(f => f.index);
            if (selected.length === 0) return;
            applyBtn.disabled = true;
            applyBtn.querySelector('.tfm-apply-spinner').classList.remove('d-none');
            try {
                const res = await fetch(`${baseUrl}/${currentId}/files`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ selected }),
                });
                const data = await res.json();
                if (!res.ok || !data.ok) { alert(data.error || 'Falha ao aplicar seleção.'); return; }
                modal.hide();
                refreshFeed();
            } catch (e) {
                alert('Erro de rede ao aplicar a seleção.');
            } finally {
                applyBtn.disabled = false;
                applyBtn.querySelector('.tfm-apply-spinner').classList.add('d-none');
            }
        });

        listEl.addEventListener('click', (ev) => {
            const btn = ev.target.closest('[data-files-btn]');
            if (!btn) return;
            ev.preventDefault();
            open(parseInt(btn.dataset.id, 10), btn.dataset.name || '');
        });
    })();

    // ── Ações em massa ─────────────────────────────────────────────────
    (function setupBulkActions() {
        const bar = document.getElementById('bulk-bar');
        const countEl = document.getElementById('bulk-count');
        if (!bar || !countEl) return;

        window.__torrentBulkSync = function () {
            countEl.textContent = String(selectedIds.size);
            bar.classList.toggle('d-none', selectedIds.size === 0);
        };

        listEl.addEventListener('change', (ev) => {
            const cb = ev.target.closest('.tsel');
            if (!cb) return;
            const id = String(cb.dataset.id);
            if (cb.checked) selectedIds.add(id); else selectedIds.delete(id);
            window.__torrentBulkSync();
        });

        document.getElementById('bulk-clear').addEventListener('click', () => {
            selectedIds.clear();
            listEl.querySelectorAll('.tsel:checked').forEach(cb => { cb.checked = false; });
            window.__torrentBulkSync();
        });

        const labels = { pause:'pausar', resume:'retomar', archive:'arquivar', restore:'restaurar', delete:'EXCLUIR' };
        bar.querySelectorAll('[data-bulk]').forEach(btn => {
            btn.addEventListener('click', async () => {
                const action = btn.dataset.bulk;
                const ids = Array.from(selectedIds).map(Number);
                if (ids.length === 0) return;
                if (action === 'delete' && !confirm(`Excluir ${ids.length} torrent(s)? Esta ação remove do qBittorrent e do catálogo.`)) return;

                bar.querySelectorAll('button').forEach(b => b.disabled = true);
                try {
                    const res = await fetch(`${baseUrl}/bulk`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ action, ids }),
                    });
                    const data = await res.json();
                    if (!res.ok || !data.ok) { alert(data.message || data.error || `Falha ao ${labels[action]}.`); return; }
                    selectedIds.clear();
                    window.__torrentBulkSync();
                    refreshFeed();
                } catch (e) {
                    alert(`Erro de rede ao ${labels[action]}.`);
                } finally {
                    bar.querySelectorAll('button').forEach(b => b.disabled = false);
                }
            });
        });
    })();

    refreshFeed();
    setInterval(refreshFeed, 3000);
})();
</script>
@endsection
