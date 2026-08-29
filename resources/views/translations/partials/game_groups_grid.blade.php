@php
    $emptyMessage = $emptyMessage ?? __('Nenhuma tradução encontrada para os filtros aplicados.');
    $modalPrefix = $modalPrefix ?? 'translations';
    $canManageTranslations = $canManageTranslations ?? false;
@endphp

<div class="row g-3" id="translationsGrid">
    @forelse($gameGroups as $group)
        @php
            $titleId = $group['titleId'];
            $imageEndpoint = nps_resolve_game_assets(
                titleId: (string) $titleId,
                console: 'Switch'
            )['image'];
            $recent = $group['translations']->sortByDesc('created_at')->first();
            $buildCount = $group['translations']->flatMap->builds->pluck('build_id')->filter()->unique()->count();
            $gameLabel = \App\Models\Game::resolveTitleByTitleId($titleId, $group['label'] ?? $titleId);
            $dubbingCount = $group['translations']->where('has_dubbing', true)->count();
        @endphp

        <div class="col-12">
            <div class="card shadow-sm translation-group-card">
                <div class="card-body p-3 p-lg-4">
                    <div class="d-flex gap-3 align-items-start">
                        <div class="translation-group-cover d-none d-md-block">
                            <img src="{{ $imageEndpoint }}" alt="{{ $gameLabel }}" loading="lazy"
                                 onerror="this.onerror=null;this.src='{{ asset('assets/nogameimage.jpg') }}';">
                        </div>

                        <div class="translation-group-summary flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                                <div class="min-w-0">
                                    <div class="text-uppercase small fw-bold text-muted mb-1">
                                        {{ $titleId !== 'unknown' ? $titleId : __('TitleID indefinido') }}
                                    </div>
                                    <h3 class="h5 fw-bold mb-1 text-truncate">{{ $gameLabel }}</h3>
                                    <div class="text-muted small">
                                        {{ __('Atualizado') }} {{ $recent ? $recent->created_at->diffForHumans() : __('sem dados') }}
                                    </div>
                                </div>

                                <div class="d-flex flex-wrap gap-2 justify-content-end">
                                    <span class="badge bg-dark text-white">{{ $group['translations']->count() }} {{ __('pacote(s)') }}</span>
                                    <span class="badge bg-info text-dark">{{ $buildCount }} BID(s)</span>
                                    @if($dubbingCount > 0)
                                        <span class="badge bg-warning text-dark">{{ $dubbingCount }} {{ __('com dublagem') }}</span>
                                    @endif
                                </div>
                            </div>

                            <div class="chip-row mt-3">
                                <span class="chip"><i class="bi bi-search"></i> {{ __('Buscar por jogo ou TitleID') }}</span>
                                <span class="chip"><i class="bi bi-box-seam"></i> {{ $group['translations']->count() }} zip(s)</span>
                                <span class="chip"><i class="bi bi-cpu"></i> {{ $buildCount }} {{ __('BID(s) cadastrados') }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="list-group list-group-flush mt-3">
                        @foreach($group['translations'] as $translation)
                            @php
                                $buildNames = $translation->builds->pluck('build_label')->filter()->implode(', ');
                                $buildIds = $translation->builds->pluck('build_id')->filter()->take(3)->implode(', ');
                            @endphp
                            <div class="list-group-item px-0 translation-item bg-transparent">
                                <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
                                    <div class="min-w-0 flex-grow-1">
                                        <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
                                            <h4 class="h6 fw-bold mb-0 text-truncate">{{ $translation->title }}</h4>
                                            <span class="badge {{ $translation->visibility === 'public' ? 'bg-success' : 'bg-secondary' }} text-white text-uppercase">
                                                {{ $translation->visibility }}
                                            </span>
                                            @if($translation->has_dubbing)
                                                <span class="badge bg-warning text-dark">{{ __('Dublagem') }}</span>
                                            @endif
                                        </div>
                                        <div class="text-muted small">
                                            {{ $translation->description ?: __('Sem descrição cadastrada.') }}
                                        </div>
                                        <div class="meta-row mt-2 text-muted small">
                                            <span><i class="bi bi-box-seam me-1"></i>{{ $translation->archive_name }}</span>
                                            <span><i class="bi bi-collection me-1"></i>{{ $translation->builds->count() }} BID(s)</span>
                                            <span><i class="bi bi-hdd me-1"></i>{{ number_format(((int) $translation->archive_size) / 1024 / 1024, 2, ',', '.') }} MB</span>
                                            <span><i class="bi bi-clock me-1"></i>{{ $translation->updated_at->diffForHumans() }}</span>
                                        </div>
                                        <div class="meta-row mt-2">
                                            @if($buildNames !== '')
                                                <span class="text-muted small">{{ $buildNames }}</span>
                                            @endif
                                            @if($buildIds !== '')
                                                <span class="text-muted small">BIDs: {{ $buildIds }}</span>
                                            @else
                                                <span class="text-muted small">{{ __('Compatibilidade baseada em TitleID.') }}</span>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="d-flex flex-wrap gap-2 align-items-start justify-content-lg-end">
                                        @if($canManageTranslations && $translation->visibility === 'private')
                                            <form action="{{ route('translations.publish', $translation) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-success" onclick="return confirm('Publicar esta tradução agora?');">
                                                    <i class="bi bi-globe2 me-1"></i> {{ __('Publicar') }}
                                                </button>
                                            </form>
                                        @endif
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('translations.detail', $translation) }}">
                                            <i class="bi bi-eye me-1"></i> {{ __('Ver e editar') }}
                                        </a>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if($canManageTranslations && $titleId !== 'unknown')
                        <div class="d-flex justify-content-end mt-3">
                            <form action="{{ route('translations.destroy-by-titleid', ['titleid' => $titleId]) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Excluir todas as traduções deste TitleID? Esta ação remove os arquivos e não pode ser desfeita.');">
                                    <i class="bi bi-trash3 me-1"></i> {{ __('Excluir todas deste TitleID') }}
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @empty
        <div class="col-12 text-center py-5 text-muted">
            <i class="bi bi-translate display-1 opacity-25"></i>
            <p class="mt-3">{{ $emptyMessage }}</p>
        </div>
    @endforelse
</div>
