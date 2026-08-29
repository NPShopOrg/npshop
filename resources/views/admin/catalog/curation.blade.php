@extends('layouts.admin')

@section('title')
    {{ __('Curadoria de Catálogo') }}
@endsection

@section('content')
    @php
        $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
        $kpiTiles = [
            ['label' => __('Jogos ativos'), 'value' => $kpis['games_active'], 'icon' => 'grid', 'tone' => 'ink'],
            ['label' => __('Updates'), 'value' => $kpis['updates'], 'icon' => 'refresh-cw', 'tone' => 'ink'],
            ['label' => __('DLCs'), 'value' => $kpis['dlcs'], 'icon' => 'package', 'tone' => 'ink'],
            ['label' => __('Requests abertos'), 'value' => $kpis['requests_open'], 'icon' => 'inbox', 'tone' => 'blue'],
            ['label' => __('Updates antigos'), 'value' => $kpis['stale_updates'], 'icon' => 'clock', 'tone' => 'gold'],
            ['label' => __('Sem metadados'), 'value' => $kpis['missing_metadata'], 'icon' => 'image', 'tone' => 'gold'],
            ['label' => __('Precisam reparo'), 'value' => $kpis['needs_repair'], 'icon' => 'alert-triangle', 'tone' => 'red'],
        ];
    @endphp

    <style>
        .cur-wrap { --cur-line:#e2e8f0; --cur-muted:#64748b; --cur-ink:#0f172a; }
        body[data-theme="dark"] .cur-wrap { --cur-line:#2b3648; --cur-muted:#93a1b5; --cur-ink:#e8eef7; }
        .cur-head { display:flex; justify-content:space-between; gap:1rem; flex-wrap:wrap; align-items:flex-end; margin-bottom:1.1rem; }
        .cur-eyebrow { font-size:.72rem; text-transform:uppercase; letter-spacing:.14em; font-weight:800; color:var(--cur-muted); }
        .cur-title { font-size:clamp(1.4rem,2vw,2rem); font-weight:900; margin:.3rem 0 .35rem; color:var(--cur-ink); line-height:1.05; }
        .cur-sub { color:var(--cur-muted); max-width:720px; margin:0; }
        .cur-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:.7rem; margin-bottom:1.4rem; }
        .cur-kpi { border:1px solid var(--cur-line); border-radius:16px; padding:.85rem .95rem; background:rgba(148,163,184,.05); }
        .cur-kpi .k-label { display:flex; align-items:center; gap:.4rem; font-size:.72rem; text-transform:uppercase; letter-spacing:.06em; font-weight:700; color:var(--cur-muted); }
        .cur-kpi .k-label svg { width:14px; height:14px; }
        .cur-kpi .k-value { font-size:1.55rem; font-weight:900; margin-top:.25rem; color:var(--cur-ink); }
        .cur-kpi.blue .k-value { color:#2563eb; } .cur-kpi.gold .k-value { color:#b45309; } .cur-kpi.red .k-value { color:#dc2626; }
        body[data-theme="dark"] .cur-kpi.blue .k-value { color:#60a5fa; } body[data-theme="dark"] .cur-kpi.gold .k-value { color:#fbbf24; } body[data-theme="dark"] .cur-kpi.red .k-value { color:#f87171; }
        .cur-section { border:1px solid var(--cur-line); border-radius:18px; padding:1.1rem; margin-bottom:1.4rem; }
        .cur-section-head { display:flex; justify-content:space-between; align-items:center; gap:.8rem; flex-wrap:wrap; margin-bottom:.9rem; }
        .cur-section-head h2 { font-size:1.05rem; font-weight:800; margin:0; color:var(--cur-ink); display:flex; align-items:center; gap:.5rem; }
        .cur-badge { font-size:.7rem; font-weight:800; padding:.15rem .5rem; border-radius:999px; background:rgba(37,99,235,.12); color:#2563eb; }
        .cur-req { border:1px solid var(--cur-line); border-radius:14px; padding:.9rem 1rem; margin-bottom:.7rem; }
        .cur-req-top { display:flex; justify-content:space-between; gap:.8rem; flex-wrap:wrap; }
        .cur-req-title { font-weight:800; color:var(--cur-ink); }
        .cur-req-meta { font-size:.8rem; color:var(--cur-muted); margin-top:.15rem; }
        .cur-req-meta a { font-weight:700; }
        .cur-chips { display:flex; gap:.4rem; flex-wrap:wrap; margin-top:.5rem; }
        .cur-chip { font-size:.72rem; font-weight:700; padding:.12rem .5rem; border-radius:8px; border:1px solid var(--cur-line); color:var(--cur-muted); }
        .cur-chip.open { border-color:#2563eb; color:#2563eb; } .cur-chip.done { border-color:#16a34a; color:#16a34a; }
        .cur-actions { display:flex; gap:.5rem; flex-wrap:wrap; margin-top:.7rem; }
        .cur-actions details { flex:0 0 auto; }
        .cur-actions summary { list-style:none; cursor:pointer; display:inline-flex; align-items:center; gap:.35rem; font-size:.8rem; font-weight:700;
            padding:.35rem .7rem; border-radius:9px; border:1px solid var(--cur-line); color:var(--cur-ink); user-select:none; }
        .cur-actions summary::-webkit-details-marker { display:none; }
        .cur-actions summary svg { width:14px; height:14px; }
        .cur-pop { margin-top:.5rem; padding:.7rem; border:1px solid var(--cur-line); border-radius:11px; min-width:min(320px,80vw); }
        .cur-pop textarea { width:100%; }
        .cur-table { width:100%; font-size:.85rem; border-collapse:collapse; }
        .cur-table th { text-align:left; font-size:.7rem; text-transform:uppercase; letter-spacing:.05em; color:var(--cur-muted); padding:.4rem .6rem; border-bottom:1px solid var(--cur-line); }
        .cur-table td { padding:.5rem .6rem; border-bottom:1px solid var(--cur-line); color:var(--cur-ink); vertical-align:middle; }
        .cur-scroll { overflow-x:auto; }
        .cur-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(190px,1fr)); gap:.8rem; }
        .cur-game { border:1px solid var(--cur-line); border-radius:13px; overflow:hidden; display:flex; flex-direction:column; }
        .cur-game .thumb { aspect-ratio:1/1; background:rgba(148,163,184,.12); background-size:cover; background-position:center; }
        .cur-game .body { padding:.6rem .7rem; }
        .cur-game .g-title { font-weight:700; font-size:.85rem; color:var(--cur-ink); line-height:1.2; }
        .cur-game .g-tid { font-size:.72rem; color:var(--cur-muted); font-family:ui-monospace,monospace; }
        .cur-empty { text-align:center; padding:1.6rem; color:var(--cur-muted); font-size:.9rem; }
        .cur-miss { display:inline-block; font-size:.65rem; font-weight:700; padding:.05rem .35rem; border-radius:6px; background:rgba(180,83,9,.14); color:#b45309; margin:.15rem .15rem 0 0; }
        .cur-demand { display:flex; flex-direction:column; gap:.4rem; }
        .cur-demand-row { display:grid; grid-template-columns:1.6rem 1fr auto; align-items:center; gap:.6rem; }
        .cur-demand-rank { font-size:.8rem; font-weight:800; color:var(--cur-muted); text-align:right; }
        .cur-demand-main { min-width:0; }
        .cur-demand-name { font-weight:700; font-size:.86rem; color:var(--cur-ink); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .cur-demand-bar { height:6px; border-radius:999px; background:rgba(148,163,184,.18); margin-top:.28rem; overflow:hidden; }
        .cur-demand-bar > span { display:block; height:100%; border-radius:999px; background:#2563eb; }
        .cur-demand-meta { display:flex; align-items:center; gap:.4rem; white-space:nowrap; }
        .cur-demand-count { font-weight:900; font-size:1rem; color:var(--cur-ink); }
        .cur-tag-cat { font-size:.66rem; font-weight:700; padding:.08rem .4rem; border-radius:6px; border:1px solid #16a34a; color:#16a34a; }
        .cur-tag-new { font-size:.66rem; font-weight:700; padding:.08rem .4rem; border-radius:6px; border:1px solid #b45309; color:#b45309; }
    </style>

    <div class="cur-wrap">
        @foreach (['success' => 'success', 'error' => 'danger'] as $key => $variant)
            @if (session($key))
                <div class="alert alert-{{ $variant }}">{{ session($key) }}</div>
            @endif
        @endforeach

        <div class="cur-head">
            <div>
                <div class="cur-eyebrow">{{ __('Catálogo · Curadoria') }}</div>
                <h1 class="cur-title">{{ __('Curadoria de Catálogo') }}</h1>
                <p class="cur-sub">{{ __('Fila de pedidos da comunidade, updates candidatos a re-sourcing e jogos precisando de metadados. Fale direto com quem pediu.') }}</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('admin.catalog.operations') }}" class="btn btn-sm btn-outline-secondary">
                    <i data-feather="layers" style="width:15px;height:15px;"></i> {{ __('Operações') }}
                </a>
                <a href="{{ route('admin.games.manage') }}" class="btn btn-sm btn-outline-secondary">
                    <i data-feather="grid" style="width:15px;height:15px;"></i> {{ __('Jogos') }}
                </a>
            </div>
        </div>

        <div class="cur-kpis">
            @foreach ($kpiTiles as $t)
                <div class="cur-kpi {{ $t['tone'] }}">
                    <span class="k-label"><i data-feather="{{ $t['icon'] }}"></i> {{ $t['label'] }}</span>
                    <span class="k-value">{{ $fmt($t['value']) }}</span>
                </div>
            @endforeach
        </div>

        {{-- Demanda: jogos mais pedidos --}}
        @if ($topRequested->isNotEmpty())
            @php $demandMax = max(1, (int) $topRequested->max('total')); @endphp
            <section class="cur-section">
                <div class="cur-section-head">
                    <h2><i data-feather="trending-up" style="width:18px;height:18px;"></i> {{ __('Mais pedidos') }}
                        <span class="cur-badge">{{ __('o que priorizar') }}</span>
                    </h2>
                </div>
                <div class="cur-demand">
                    @foreach ($topRequested as $i => $d)
                        <div class="cur-demand-row">
                            <div class="cur-demand-rank">{{ $i + 1 }}</div>
                            <div class="cur-demand-main">
                                <div class="cur-demand-name">
                                    {{ $d->title }}
                                    @if ($d->any_match)
                                        <span class="cur-tag-cat">{{ __('no catálogo') }}</span>
                                    @else
                                        <span class="cur-tag-new">{{ __('sourcing') }}</span>
                                    @endif
                                </div>
                                <div class="cur-demand-bar"><span style="width:{{ round(($d->total / $demandMax) * 100) }}%"></span></div>
                            </div>
                            <div class="cur-demand-meta">
                                <span class="cur-demand-count">{{ $d->total }}×</span>
                                <span class="cur-chip">{{ $d->users }} {{ trans_choice('{1}usuário|[2,*]usuários', (int) $d->users) }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- 1) Fila de Game Requests --}}
        <section class="cur-section">
            <div class="cur-section-head">
                <h2><i data-feather="inbox" style="width:18px;height:18px;"></i> {{ __('Fila de Game Requests') }}
                    <span class="cur-badge">{{ $fmt($kpis['requests_open']) }} {{ __('abertos') }}</span>
                </h2>
                <div class="d-flex gap-2">
                    <a href="{{ route('admin.catalog.curation', ['show_completed' => $showCompleted ? 0 : 1]) }}" class="btn btn-sm btn-outline-secondary">
                        {{ $showCompleted ? __('Ocultar concluídos') : __('Mostrar concluídos') }}
                    </a>
                </div>
            </div>

            @forelse ($requests as $req)
                @php
                    $reqUser = $req->user;
                    $reqName = $reqUser?->name ?: $reqUser?->username ?: ($reqUser?->email ?? __('Usuário removido'));
                    $isDone = $req->status === 'completed';
                @endphp
                <article class="cur-req">
                    <div class="cur-req-top">
                        <div>
                            <div class="cur-req-title">{{ $req->requested_title }}</div>
                            <div class="cur-req-meta">
                                @if ($reqUser)
                                    <a href="{{ route('admin.users.show', $reqUser->id) }}">{{ $reqName }}</a>
                                @else
                                    {{ $reqName }}
                                @endif
                                · {{ $req->created_at?->diffForHumans() }}
                                @if ($req->search_query)
                                    · <span title="{{ __('Busca') }}">🔎 {{ $req->search_query }}</span>
                                @endif
                            </div>
                            @if ($req->notes)
                                <div class="cur-req-meta">📝 {{ \Illuminate\Support\Str::limit($req->notes, 180) }}</div>
                            @endif
                            <div class="cur-chips">
                                <span class="cur-chip {{ $isDone ? 'done' : 'open' }}">{{ $isDone ? __('concluído') : __('aberto') }}</span>
                                @if ($req->matchedGame)
                                    <a class="cur-chip" href="{{ route('admin.integrity.games.edit', $req->matchedGame->id) }}">
                                        🎮 {{ $req->matchedGame->title ?: $req->matchedGame->titleid }}
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="cur-actions">
                        @if ($reqUser)
                            <details>
                                <summary><i data-feather="send"></i> {{ __('Mandar DM') }}</summary>
                                <form class="cur-pop" method="POST" action="{{ route('admin.catalog.curation.dm', $req->id) }}">
                                    @csrf
                                    <textarea name="body" class="form-control form-control-sm mb-2" rows="3" maxlength="2000" required
                                        placeholder="{{ __('Mensagem para :name…', ['name' => $reqName]) }}">{{ __("Olá! Sobre o seu pedido \":title\": ", ['title' => $req->requested_title]) }}</textarea>
                                    <button class="btn btn-sm btn-primary" type="submit">{{ __('Enviar DM') }}</button>
                                </form>
                            </details>
                        @endif

                        @if (!$isDone)
                            <details>
                                <summary><i data-feather="check-circle"></i> {{ __('Marcar concluído') }}</summary>
                                <form class="cur-pop" method="POST" action="{{ route('games.requests.complete', $req->id) }}">
                                    @csrf
                                    <textarea name="resolution_notes" class="form-control form-control-sm mb-2" rows="2" maxlength="800"
                                        placeholder="{{ __('Nota de resolução (opcional)') }}"></textarea>
                                    <button class="btn btn-sm btn-success" type="submit">{{ __('Concluir e notificar') }}</button>
                                </form>
                            </details>
                        @else
                            <form method="POST" action="{{ route('games.requests.reopen', $req->id) }}">
                                @csrf
                                <button class="btn btn-sm btn-outline-secondary" type="submit">
                                    <i data-feather="rotate-ccw" style="width:14px;height:14px;"></i> {{ __('Reabrir') }}
                                </button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <div class="cur-empty">{{ __('Nenhum pedido na fila. 🎉') }}</div>
            @endforelse
        </section>

        {{-- 2) Updates antigos --}}
        <section class="cur-section">
            <div class="cur-section-head">
                <h2><i data-feather="clock" style="width:18px;height:18px;"></i> {{ __('Updates mais antigos') }}
                    <span class="cur-badge">{{ $fmt($kpis['stale_updates']) }} {{ __('> 6 meses') }}</span>
                </h2>
            </div>
            <div class="cur-scroll">
                <table class="cur-table">
                    <thead>
                        <tr>
                            <th>{{ __('Jogo') }}</th>
                            <th>{{ __('Title ID') }}</th>
                            <th>{{ __('Versão') }}</th>
                            <th>{{ __('Provedor') }}</th>
                            <th>{{ __('Adicionado') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($staleUpdates as $u)
                            <tr>
                                <td>{{ $u->game_title ?: '—' }} @if($u->needs_repair_at)<span class="cur-miss">{{ __('reparo') }}</span>@endif</td>
                                <td style="font-family:ui-monospace,monospace;font-size:.78rem;">{{ $u->base_title_id }}</td>
                                <td>{{ $u->version ?: '—' }}</td>
                                <td>{{ $u->storage_provider ?: '—' }}</td>
                                <td>{{ $u->created_at ? \Illuminate\Support\Carbon::parse($u->created_at)->diffForHumans() : '—' }}</td>
                                <td>
                                    @if ($u->game_id)
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.integrity.games.edit', $u->game_id) }}">{{ __('Editar') }}</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="cur-empty">{{ __('Sem updates para exibir.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- 3) Jogos precisando de metadados/assets --}}
        <section class="cur-section">
            <div class="cur-section-head">
                <h2><i data-feather="image" style="width:18px;height:18px;"></i> {{ __('Jogos precisando de metadados/assets') }}
                    <span class="cur-badge">{{ $fmt($kpis['missing_metadata']) }} {{ __('no total') }}</span>
                </h2>
            </div>
            @if ($needsMetadata->isEmpty())
                <div class="cur-empty">{{ __('Nenhum jogo pendente. Catálogo limpo. ✨') }}</div>
            @else
                <div class="cur-grid">
                    @foreach ($needsMetadata as $g)
                        <a class="cur-game" href="{{ route('admin.integrity.games.edit', $g->id) }}">
                            <div class="thumb" @if($g->image) style="background-image:url('{{ $g->image }}')" @endif></div>
                            <div class="body">
                                <div class="g-title">{{ \Illuminate\Support\Str::limit($g->title ?: __('Sem título'), 42) }}</div>
                                <div class="g-tid">{{ $g->titleid ?: '—' }}</div>
                                <div>
                                    @if (is_null($g->age_rating)) <span class="cur-miss">{{ __('sem faixa etária') }}</span> @endif
                                    @if (!$g->image) <span class="cur-miss">{{ __('sem imagem') }}</span> @endif
                                    @if (!$g->banner) <span class="cur-miss">{{ __('sem banner') }}</span> @endif
                                </div>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.feather) { window.feather.replace(); }
        });
    </script>
@endsection
