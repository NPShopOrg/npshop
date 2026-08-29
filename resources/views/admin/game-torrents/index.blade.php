@extends('layouts.admin')

@section('title', 'Torrents do catálogo')
@section('breadcrumb', 'Catálogo / Torrents')

@section('content')
<div class="container-fluid px-0 px-md-2">

    @if (session('success'))
        <div class="alert alert-success rounded-4">{{ session('success') }}</div>
    @endif
    @if (session('warning'))
        <div class="alert alert-warning rounded-4">{{ session('warning') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger rounded-4">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    {{-- ── ENVIO ───────────────────────────────────────────────────────── --}}
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-3 p-md-4">
            <h5 class="fw-bold mb-1">{{ __('Publicar torrent no catálogo') }}</h5>
            <p class="text-muted small mb-3">
                {{ __('O .torrent é lido aqui mesmo: cada .nsp/.nsz de dentro dele vira uma entrada de catálogo (base, update ou DLC) pelo title-ID do nome do arquivo — então dá para baixar só o update de quem já tem a base, como se o NSP estivesse guardado por nós. Ao publicar a base, a capa é baixada e fica na VPS para o app e o site. Envie um .zip para processar vários de uma vez. Magnet sozinho não traz a lista de arquivos, então fica despublicado até o .torrent chegar.') }}
            </p>

            <form action="{{ route('admin.catalog.torrents.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md-5">
                        <label class="form-label small fw-semibold">{{ __('Arquivo .torrent ou .zip') }}</label>
                        <input type="file" name="torrent_file" accept=".torrent,.zip" class="form-control">
                    </div>
                    <div class="col-12 col-md-5">
                        <label class="form-label small fw-semibold">{{ __('ou Magnet') }}</label>
                        <input type="text" name="magnet" class="form-control" placeholder="magnet:?xt=urn:btih:...">
                    </div>
                    <div class="col-12 col-md-2 d-grid">
                        <button class="btn btn-primary rounded-3">{{ __('Publicar') }}</button>
                    </div>
                </div>
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" name="publish" value="1" id="publishNow" checked>
                    <label class="form-check-label small" for="publishNow">
                        {{ __('Publicar imediatamente para os consoles') }}
                    </label>
                </div>
            </form>
        </div>
    </div>

    {{-- ── RELATÓRIO DO LOTE ───────────────────────────────────────────── --}}
    @if (session('import_rows'))
        @php $rows = session('import_rows'); @endphp
        <div class="card border-0 shadow-sm rounded-4 mb-4">
            <div class="card-body p-3 p-md-4">
                <h6 class="fw-bold mb-3">{{ __('Resultado do envio') }} <span class="text-muted">({{ count($rows) }})</span></h6>
                <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="small text-muted">
                            <tr>
                                <th>{{ __('Torrent') }}</th>
                                <th class="text-center">{{ __('Base') }}</th>
                                <th class="text-center">{{ __('Updates') }}</th>
                                <th class="text-center">{{ __('DLCs') }}</th>
                                <th>{{ __('Detalhe') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach ($rows as $r)
                            <tr>
                                <td class="small">
                                    @php
                                        $tone = ['ok' => 'success', 'ignorado' => 'secondary', 'aviso' => 'warning'][$r['status']] ?? 'danger';
                                    @endphp
                                    <span class="badge bg-{{ $tone }}-subtle text-{{ $tone }}-emphasis me-1">{{ $r['status'] }}</span>
                                    {{ \Illuminate\Support\Str::limit($r['name'], 60) }}
                                </td>
                                <td class="text-center small">{{ $r['games'] ?: '—' }}</td>
                                <td class="text-center small">{{ $r['updates'] ?: '—' }}</td>
                                <td class="text-center small">{{ $r['dlcs'] ?: '—' }}</td>
                                <td class="small text-muted">{{ $r['message'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    {{-- ── LISTA ───────────────────────────────────────────────────────── --}}
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h5 class="fw-bold mb-0">{{ __('Publicados') }}</h5>
                <form method="GET" class="d-flex gap-2">
                    <input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm"
                           placeholder="{{ __('nome, infohash ou title-ID') }}">
                    <button class="btn btn-sm btn-outline-secondary">{{ __('Buscar') }}</button>
                </form>
            </div>

            @forelse ($torrents as $torrent)
                <div class="border rounded-4 p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                        <div class="flex-grow-1">
                            <div class="fw-semibold">{{ $torrent->name }}</div>
                            <div class="text-muted small font-monospace">{{ $torrent->info_hash }}</div>
                            <div class="text-muted small mt-1">
                                {{ $torrent->files_count }} {{ __('arquivo(s) instalável(is)') }}
                                @if ($torrent->total_bytes)
                                    · {{ number_format($torrent->total_bytes / 1073741824, 2) }} GB
                                @endif
                                @if ($torrent->piece_length)
                                    · {{ __('peça') }} {{ number_format($torrent->piece_length / 1024) }} KB
                                @endif
                            </div>

                            {{-- Saúde do swarm. O número que importa é "fontes alcançáveis":
                                 o tracker anuncia dezenas de peers, mas a maioria está atrás
                                 de NAT e nunca aceita conexão. --}}
                            <div class="small mt-2">
                                @if ($torrent->health_checked_at)
                                    @php
                                        $alc = (int) $torrent->peers_connectable;
                                        $tone = $alc >= 3 ? 'success' : ($alc > 0 ? 'warning' : 'danger');
                                        $label = $alc >= 3 ? __('Saudável') : ($alc > 0 ? __('Fraco') : __('Sem fontes'));
                                    @endphp
                                    <span class="badge bg-{{ $tone }}-subtle text-{{ $tone }}-emphasis">{{ $label }}</span>
                                    <span class="text-muted">
                                        {{ $alc }}/{{ (int) $torrent->peers_known }} {{ __('fontes alcançáveis') }}
                                        · {{ (int) $torrent->seeders }} {{ __('seeds') }}
                                        · {{ __('trackers') }} {{ (int) $torrent->trackers_ok }}/{{ (int) $torrent->trackers_tried }}
                                        · {{ __('checado') }} {{ $torrent->health_checked_at->diffForHumans() }}
                                    </span>
                                    @if ($torrent->health_note)
                                        <div class="text-warning-emphasis">{{ $torrent->health_note }}</div>
                                    @endif
                                @else
                                    <span class="badge bg-secondary-subtle text-secondary">{{ __('Fontes não verificadas') }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="d-flex gap-2 align-items-center">
                            @if ($torrent->is_active && $torrent->published_at)
                                <span class="badge bg-success-subtle text-success">{{ __('Publicado') }}</span>
                            @else
                                <span class="badge bg-secondary-subtle text-secondary">{{ __('Despublicado') }}</span>
                            @endif

                            <form action="{{ route('admin.catalog.torrents.toggle', $torrent->id) }}" method="POST">
                                @csrf
                                <button class="btn btn-sm btn-outline-secondary rounded-3">
                                    {{ $torrent->is_active ? __('Despublicar') : __('Publicar') }}
                                </button>
                            </form>

                            <form action="{{ route('admin.catalog.torrents.health', $torrent->id) }}" method="POST">
                                @csrf
                                <button class="btn btn-sm btn-outline-info rounded-3"
                                        title="{{ __('Consulta os trackers e testa conexão com as fontes. Leva alguns segundos.') }}">
                                    {{ __('Verificar fontes') }}
                                </button>
                            </form>

                            <form action="{{ route('admin.catalog.torrents.republish', $torrent->id) }}" method="POST">
                                @csrf
                                <button class="btn btn-sm btn-outline-primary rounded-3"
                                        title="{{ __('Recria as entradas de catálogo (base/update/DLC) e rebusca a capa') }}">
                                    {{ __('Reprocessar') }}
                                </button>
                            </form>

                            <form action="{{ route('admin.catalog.torrents.destroy', $torrent->id) }}" method="POST"
                                  onsubmit="return confirm('{{ __('Remover este torrent do catálogo?') }}')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger rounded-3">{{ __('Remover') }}</button>
                            </form>
                        </div>
                    </div>

                    @if ($torrent->files->isNotEmpty())
                        <div class="table-responsive mt-3">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="small text-muted">
                                    <tr>
                                        <th>#</th>
                                        <th>{{ __('Tipo') }}</th>
                                        <th>{{ __('Title-ID') }}</th>
                                        <th>{{ __('Versão') }}</th>
                                        <th>{{ __('Tamanho') }}</th>
                                        <th>{{ __('Catálogo') }}</th>
                                        <th>{{ __('Arquivo') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="small">
                                    @foreach ($torrent->files as $file)
                                        <tr>
                                            <td class="text-muted">{{ $file->file_index }}</td>
                                            <td><span class="badge bg-light text-dark">{{ $file->kind }}</span></td>
                                            <td class="font-monospace">{{ $file->title_id }}</td>
                                            <td>{{ $file->version ?? '—' }}</td>
                                            <td>{{ number_format($file->size_bytes / 1048576, 1) }} MB</td>
                                            <td>
                                                @if ($file->game_id)
                                                    <a href="{{ route('game.show', $file->game_id) }}">{{ __('vinculado') }}</a>
                                                @else
                                                    <span class="text-warning">{{ __('sem jogo') }}</span>
                                                @endif
                                            </td>
                                            <td class="text-truncate" style="max-width:320px">{{ basename($file->path) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="alert alert-warning small mt-3 mb-0 rounded-3">
                            {{ __('Sem mapa de arquivos — cadastrado por magnet. Envie o .torrent correspondente para publicar.') }}
                        </div>
                    @endif
                </div>
            @empty
                <p class="text-muted mb-0">{{ __('Nenhum torrent no catálogo ainda.') }}</p>
            @endforelse

            {{ $torrents->links() }}
        </div>
    </div>

</div>
@endsection
