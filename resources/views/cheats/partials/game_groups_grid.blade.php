@php
    $showValidationForm = (bool)($showValidationForm ?? false);
    $emptyMessage = $emptyMessage ?? 'Nenhum cheat encontrado para os filtros aplicados.';
    $modalPrefix = $modalPrefix ?? 'cheats';
    $renderHeavyModal = (int) ($gameGroups->count() ?? 0) <= 2;
@endphp

<div class="row g-3" id="cheatsGrid">
    @forelse($gameGroups as $group)
        @php
            $groupWorks = $group['cheats']->sum(fn($cheat) => $cheat->validations->where('result', 'works')->count());
            $groupFails = $group['cheats']->sum(fn($cheat) => $cheat->validations->where('result', 'fails')->count());
            $sampleCheat = $group['cheats']->first();
            $consoleName = trim($sampleCheat->metadata['game_platform'] ?? '') ?: 'Switch';
            $titleId = $group['titleId'];
            $imageEndpoint = nps_resolve_game_assets(
                titleId: (string)$titleId,
                console: $consoleName
            )['image'];
            $recent = $group['cheats']->sortByDesc('created_at')->first();
            $gameLabel = \App\Models\Game::resolveTitleByTitleId(
                $titleId,
                $sampleCheat->metadata['game_title'] ?? $group['label'] ?? $titleId
            );
            $buildCoverage = $group['cheats']->flatMap(fn($cheat) => $cheat->builds->pluck('build_label'))
                ->filter()
                ->unique()
                ->values();
            $bidCoverage = $group['cheats']->pluck('pid')
                ->filter()
                ->unique()
                ->values();
            $sortedCheats = $group['cheats']->sortByDesc(function ($cheat) {
                $works = $cheat->validations->where('result', 'works')->count();
                $fails = $cheat->validations->where('result', 'fails')->count();
                $score = ($works * 10) - ($fails * 4);
                $freshness = optional($cheat->created_at)->timestamp ?? 0;

                return ($score * 1000000000) + $freshness;
            })->values();
            $featuredCheatId = optional($sortedCheats->first())->id;
        @endphp
        <div class="col-sm-6 col-lg-4 col-xl-3 game-card-wrapper">
            <div class="card h-100 shadow-sm border">
                <div class="position-relative">
                    <div class="ratio ratio-1x1">
                        <img src="{{ $imageEndpoint }}" class="card-img-top object-fit-cover" alt="{{ $gameLabel }}" loading="lazy"
                             onerror="this.onerror=null;this.src='{{ asset('assets/nogameimage.jpg') }}';">
                    </div>
                    <div class="position-absolute top-0 start-0 m-2 d-flex gap-2 flex-wrap">
                        <span class="badge bg-dark bg-opacity-75 text-white small">{{ $consoleName }}</span>
                        <span class="badge bg-info text-dark small">{{ $group['cheats']->count() }} cheats</span>
                    </div>
                </div>
                <div class="card-body d-flex flex-column gap-2 p-3">
                    <div>
                        <h6 class="card-title fw-bold mb-1 text-truncate">{{ $gameLabel }}</h6>
                        <div class="small text-muted mb-2">
                            <div>{{ __('Atualizado') }} {{ $recent ? $recent->created_at->diffForHumans() : '—' }}</div>
                            <div><code>{{ $titleId !== 'unknown' ? $titleId : __('sem titleid') }}</code></div>
                        </div>
                    </div>
                    <div class="game-card-kicker">
                        <span class="chip"><i class="bi bi-check2-circle text-success"></i> {{ $groupWorks }} OK</span>
                        <span class="chip"><i class="bi bi-x-circle text-danger"></i> {{ $groupFails }} {{ __('falhas') }}</span>
                        <span class="chip"><i class="bi bi-cpu"></i> {{ max(1, $buildCoverage->count()) }} builds</span>
                    </div>
                    @if($sortedCheats->isNotEmpty())
                        <div class="small text-muted mb-2">
                            <strong class="text-dark">{{ __('Melhor ponto de partida:') }}</strong> {{ $sortedCheats->first()->title }}
                        </div>
                    @endif
                    <div class="mt-2">
                        <div class="small text-muted mb-1">{{ __('BIDs disponíveis') }}</div>
                        <div class="d-flex flex-wrap gap-1">
                            @forelse($bidCoverage->take(6) as $bid)
                                <span class="badge bg-light text-dark border" title="{{ $bid }}">
                                    <code>{{ \Illuminate\Support\Str::limit((string) $bid, 18, '...') }}</code>
                                </span>
                            @empty
                                <span class="text-muted small">{{ __('Sem BID informado') }}</span>
                            @endforelse
                            @if($bidCoverage->count() > 6)
                                <span class="badge bg-secondary">+{{ $bidCoverage->count() - 6 }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="mt-3">
                        @if($renderHeavyModal)
                            <a class="btn btn-sm btn-outline-primary w-100"
                               href="{{ route('cheats.detail', array_filter(['titleid' => $titleId, 'manage' => $showValidationForm ? 1 : null])) }}">
                                <i class="bi bi-info-circle me-1"></i> {{ __('Ver cheats') }}
                            </a>
                        @else
                            <a class="btn btn-sm btn-outline-primary w-100"
                               href="{{ route('cheats.manage', array_merge(request()->query(), ['titleid' => $titleId, 'page' => 1])) }}">
                                <i class="bi bi-filter-circle me-1"></i> {{ __('Abrir jogo') }}
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @empty
        <div class="col-12 text-center py-5 text-muted">
            <i class="bi bi-joystick display-1 opacity-25"></i>
            <p class="mt-3">{{ $emptyMessage }}</p>
        </div>
    @endforelse
</div>
