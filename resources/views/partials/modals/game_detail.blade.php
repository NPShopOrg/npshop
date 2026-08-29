@php
    $updates = $game->updates ?? collect();
    $dlcs = $game->dlcs ?? collect();
    $updatesList = collect($updates)
        ->sortByDesc(fn ($update) => (int) ($update->version_int ?? 0))
        ->unique(fn ($update) => (int) ($update->version_int ?? 0))
        ->values();
    $dlcsList = collect($dlcs)
        ->unique(fn ($dlc) => (string) ($dlc->program_id ?? $dlc->id))
        ->values();
    $formatBytes = static function ($bytes): string {
        $bytes = max(0, (int) $bytes);
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return number_format($bytes, $i === 0 ? 0 : 1, ',', '.') . ' ' . $units[$i];
    };
    $consoleName = trim((string)($game->console ?? 'Switch')) ?: 'Switch';
    $consoleLabel = $consoleName;
    $detailMeta = nps_resolve_detail_metadata(
        $game->gameData,
        $game->retroMetadata,
        $game->title,
        $game->titleid,
        $game->eshop_nsuid,
        $game->eshop_region,
        $consoleName
    );
    $assets = nps_resolve_game_assets(
        titleId: (string)$game->titleid,
        console: $consoleName,
        image: (string)($game->image ?? $detailMeta['cover'] ?? ''),
        banner: (string)($game->banner ?? $detailMeta['hero'] ?? '')
    );
    $storefront = app(\App\Services\GameStorefrontService::class)->forGame($game);
    $offer = $storefront['offer'] ?? null;
    $eshopMeta = $storefront['eshop'] ?? null;
    $priceHistory = collect($offer['history'] ?? [])->take(5);
    $purchaseLinks = collect($storefront['links'] ?? [])->take(6);
    $consoleArt = nps_console_media_asset($consoleName);
    $facts = collect([
        ['label' => __('Console'), 'value' => $consoleLabel],
        ['label' => __('eShop'), 'value' => !empty($eshopMeta['region']) ? 'Nintendo eShop ' . $eshopMeta['region'] : null],
        ['label' => __('Avaliacao'), 'value' => data_get($detailMeta, 'rating')],
        ['label' => __('Votos'), 'value' => !empty($detailMeta['rating_count']) ? number_format((int) $detailMeta['rating_count'], 0, ',', '.') : null],
        ['label' => __('Publicadora'), 'value' => data_get($detailMeta, 'publisher')],
        ['label' => __('Desenvolvedora'), 'value' => data_get($detailMeta, 'developer')],
        ['label' => __('Genero'), 'value' => data_get($detailMeta, 'genre')],
        ['label' => __('Ano'), 'value' => data_get($detailMeta, 'release_year')],
        ['label' => __('Franquia'), 'value' => data_get($detailMeta, 'franchise') ?? null],
        ['label' => __('Idiomas'), 'value' => data_get($detailMeta, 'languages')],
    ])->filter(fn($entry) => filled($entry['value']))->take(8)->values();
    $ageRating = strtoupper(trim((string)($game->age_rating ?? data_get($game->gameData, 'age_rating') ?? '')));
@endphp
<div class="modal-content overflow-hidden border-0 detail-modal-shell">
    <button type="button" class="detail-modal-close" data-bs-dismiss="modal" aria-label="{{ __('Fechar') }}">
        <i class="bi bi-x-lg"></i>
    </button>
    <div class="modal-body p-0">
        <div class="detail-modal-top">
            <div class="detail-modal-banner">
                <img src="{{ $assets['banner'] }}" class="detail-modal-banner-media" alt="{{ $game->title }}" onerror="this.style.display='none'">
            </div>
            <div class="detail-modal-summary d-flex align-items-center p-3 p-lg-4">
                <div class="w-100 pe-lg-4">
                    <div class="detail-modal-summary-grid">
                        <div>
                            <div class="detail-modal-chip-row">
                                <span class="badge bg-primary-subtle text-primary-emphasis">
                                    @include('partials.console_icon', ['console' => $consoleName, 'label' => $consoleLabel, 'showText' => true])
                                </span>
                                <span class="badge bg-dark">{{ __('Jogo base') }}</span>
                                @include('partials.age_rating_badge', ['rating' => $ageRating])
                                @if($updates->isNotEmpty())
                                    <span class="badge bg-primary">{{ __('Atualizações') }}: {{ $updates->count() }}</span>
                                @endif
                                @if($dlcs->isNotEmpty())
                                    <span class="badge bg-info text-dark">{{ __('Conteúdos extras') }}: {{ $dlcs->count() }}</span>
                                @endif
                            </div>
                            <div class="detail-modal-chip-row">
                                <span class="badge {{ $updatesList->isNotEmpty() ? 'bg-success' : 'bg-secondary' }} fw-semibold">
                                    {{ $updatesList->isNotEmpty() ? __('Inclui atualizações') : __('Sem atualizações') }}
                                </span>
                                <span class="badge {{ $dlcsList->isNotEmpty() ? 'bg-info text-dark' : 'bg-secondary' }} fw-semibold">
                                    {{ $dlcsList->isNotEmpty() ? __('Inclui conteúdos extras') : __('Sem conteúdos extras') }}
                                </span>
                            </div>
                            <h3 class="modal-title fw-bold mb-2">{{ $detailMeta['title'] ?: $game->title }}</h3>
                            @if(!empty($detailMeta['description']))
                                <p class="detail-modal-description">{{ \Illuminate\Support\Str::limit($detailMeta['description'], 260) }}</p>
                            @endif
                            @if(!empty($detailMeta['storyline']))
                                <p class="detail-modal-description mt-2">{{ \Illuminate\Support\Str::limit($detailMeta['storyline'], 180) }}</p>
                            @endif
                        </div>
                        <div class="d-grid gap-3">
                            <div class="detail-modal-console-card">
                                @if($consoleArt)
                                    <img src="{{ $consoleArt }}" alt="{{ $consoleLabel }}" class="detail-modal-console-art">
                                @endif
                                <div>
                                    <small>{{ __('Plataforma') }}</small>
                                    <div class="fw-bold">{{ $consoleLabel }}</div>
                                </div>
                            </div>
                            @if(!empty(data_get($detailMeta, 'rating')))
                                <div class="detail-modal-rating-card">
                                    <span class="detail-modal-rating-label">{{ __('Avaliacao IGDB') }}</span>
                                    <div class="detail-modal-rating-value">
                                        <span class="detail-modal-rating-score">{{ number_format((float) ($detailMeta['rating_value'] ?? 0), 0) }}</span>
                                        <span class="detail-modal-rating-meta">/100</span>
                                    </div>
                                    @if(!empty($detailMeta['rating_count']))
                                        <div class="detail-modal-rating-meta mt-2">{{ number_format((int) $detailMeta['rating_count'], 0, ',', '.') }} {{ __('votos') }}</div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                    @if($facts->isNotEmpty())
                        <div class="detail-modal-fact-grid">
                            @foreach($facts as $fact)
                                <div class="detail-modal-fact">
                                    <span class="label">{{ $fact['label'] }}</span>
                                    <span class="value">{{ $fact['value'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    @if(!empty($canManageAgeRating))
                        <div class="mt-3 p-3 border rounded-3 bg-light-subtle">
                            <form action="{{ route('game.age-rating.update', ['game' => $game->id]) }}" method="POST" class="d-flex flex-wrap gap-2 align-items-end">
                                @csrf
                                <div>
                                    <label class="form-label small mb-1">{{ __('Classificação etária (admin)') }}</label>
                                    <select name="age_rating" class="form-select form-select-sm">
                                        @foreach(($ageRatingOptions ?? []) as $ratingOption)
                                            <option value="{{ $ratingOption }}" {{ $ageRating === strtoupper((string) $ratingOption) ? 'selected' : '' }}>
                                                {{ $ratingOption === '' ? __('Sem classificação') : $ratingOption }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-sm btn-primary">
                                    <i class="bi bi-save me-1"></i>{{ __('Salvar') }}
                                </button>
                            </form>
                        </div>
                    @endif
                    @if($offer || $purchaseLinks->isNotEmpty())
                        <div class="mt-3">
                            <div class="detail-modal-chip-row mb-2">
                                @if($offer)
                                    <span class="badge bg-warning text-dark">
                                        <i class="bi bi-tag-fill me-1"></i>{{ $offer['display_amount'] }}
                                    </span>
                                    @if(($offer['region'] ?? '') === 'BR')
                                        <span class="badge bg-success">eShop BR</span>
                                    @endif
                                    @if(!empty($offer['discount_percent']))
                                        <span class="badge bg-danger">-{{ $offer['discount_percent'] }}%</span>
                                    @endif
                                @endif
                            </div>
                            @if($purchaseLinks->isNotEmpty())
                                <div class="d-flex flex-wrap gap-2">
                                    @foreach($purchaseLinks as $link)
                                        <a href="{{ $link['url'] }}"
                                           class="btn btn-sm btn-light fw-semibold"
                                           target="_blank"
                                           rel="noopener noreferrer sponsored">
                                            <i class="bi bi-cart3 me-1"></i>{{ $link['label'] }}
                                            @if(!empty($link['is_affiliate']))
                                                <span class="ms-1 text-muted">{{ __('Afiliado') }}</span>
                                            @endif
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
        <div class="pt-3">
            <div class="row g-3">
                @if(!empty($detailMeta['description']) || !empty($detailMeta['storyline']))
                    <div class="col-12">
                        <div class="detail-modal-section">
                            <div class="card-body p-4 p-lg-4">
                                <h6 class="detail-modal-section-title">{{ __('Sinopse') }}</h6>
                                @if(!empty($detailMeta['description']))
                                    <p class="detail-modal-copy">{{ $detailMeta['description'] }}</p>
                                @endif
                                @if(!empty($detailMeta['storyline']))
                                    <p class="detail-modal-copy">{{ $detailMeta['storyline'] }}</p>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                <div class="col-12">
                    <div class="detail-modal-section">
                        <div class="card-body p-4 p-lg-4">
                            <h6 class="detail-modal-section-title">{{ __('Conteudo catalogado') }}</h6>
                            <div class="detail-modal-content-grid">
                                @if($updatesList->isNotEmpty())
                                    <div class="detail-modal-content-column">
                                        <div class="detail-modal-content-heading">
                                            <span class="badge bg-primary">{{ __('Atualizações') }}</span>
                                            <span class="small text-muted">{{ $updatesList->count() }} {{ __('disponiveis') }}</span>
                                        </div>
                                        <div class="detail-modal-content-list">
                                            @foreach($updatesList as $update)
                                                <div class="detail-modal-content-item">
                                                    <span class="badge bg-primary-subtle text-primary-emphasis border">{{ __('Atualização') }}</span>
                                                    <div class="detail-modal-content-main">
                                                        <strong>{{ __('Pacote de atualização') }} {{ $loop->iteration }}</strong>
                                                        <div class="text-muted small">
                                                            <span>{{ $formatBytes($update->size_bytes ?? 0) }}</span>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @else
                                    <div class="detail-modal-content-column">
                                        <div class="detail-modal-content-heading">
                                            <span class="badge bg-secondary">{{ __('Atualizações') }}</span>
                                            <span class="small text-muted">{{ __('nenhum disponivel') }}</span>
                                        </div>
                                        <div class="detail-modal-content-list">
                                            <div class="detail-modal-content-item">
                                                <span class="badge bg-secondary-subtle text-secondary-emphasis border">{{ __('Info') }}</span>
                                                <div class="detail-modal-content-main">
                                                    <strong>{{ __('Nenhuma atualização encontrada para este jogo.') }}</strong>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endif
                                @if($dlcsList->isNotEmpty())
                                    <div class="detail-modal-content-column">
                                        <div class="detail-modal-content-heading">
                                            <span class="badge bg-info text-dark">{{ __('Conteúdos extras') }}</span>
                                            <span class="small text-muted">{{ $dlcsList->count() }} {{ __('disponiveis') }}</span>
                                        </div>
                                        <div class="detail-modal-content-list">
                                            @foreach($dlcsList as $dlc)
                                                @php
                                                    $dlcName = trim((string) ($dlc->name ?? ''));
                                                    if ($dlcName === '') {
                                                        $dlcName = trim((string) ($dlc->short_name ?? ''));
                                                    }
                                                    if ($dlcName === '') {
                                                        $dlcName = __('DLC sem nome');
                                                    }
                                                @endphp
                                                <div class="detail-modal-content-item">
                                                    <span class="badge bg-info-subtle text-info-emphasis border">{{ __('DLC') }}</span>
                                                    <div class="detail-modal-content-main">
                                                        <strong>{{ $dlcName }}</strong>
                                                        <div class="text-muted small">
                                                            <span>{{ $formatBytes($dlc->size_bytes ?? 0) }}</span>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @else
                                    <div class="detail-modal-content-column">
                                        <div class="detail-modal-content-heading">
                                            <span class="badge bg-secondary">{{ __('Conteúdos extras') }}</span>
                                            <span class="small text-muted">{{ __('nenhum disponivel') }}</span>
                                        </div>
                                        <div class="detail-modal-content-list">
                                            <div class="detail-modal-content-item">
                                                <span class="badge bg-secondary-subtle text-secondary-emphasis border">{{ __('Info') }}</span>
                                                <div class="detail-modal-content-main">
                                                    <strong>{{ __('Nenhuma DLC encontrada para este jogo.') }}</strong>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="detail-modal-section">
                        <div class="card-body p-4 p-lg-4">
                            <h6 class="detail-modal-section-title">{{ __('Ficha tecnica') }}</h6>
                            <div class="row g-2 small">
                                @if(!empty(data_get($detailMeta, 'rating')))
                                    <div class="col-md-6"><strong>{{ __('Avaliacao:') }}</strong> {{ data_get($detailMeta, 'rating') }}@if(!empty($detailMeta['rating_count'])) <span class="text-muted">({{ number_format((int) $detailMeta['rating_count'], 0, ',', '.') }} {{ __('votos') }})</span>@endif</div>
                                @endif
                                @if(!empty($detailMeta['publisher']))
                                    <div class="col-md-6"><strong>{{ __('Publisher:') }}</strong> {{ data_get($detailMeta, 'publisher') }}</div>
                                @endif
                                @if(!empty(data_get($detailMeta, 'developer')))
                                    <div class="col-md-6"><strong>{{ __('Developer:') }}</strong> {{ data_get($detailMeta, 'developer') }}</div>
                                @endif
                                @if(!empty(data_get($detailMeta, 'genre')))
                                    <div class="col-md-6"><strong>{{ __('Genero:') }}</strong> {{ data_get($detailMeta, 'genre') }}</div>
                                @endif
                                @if(!empty($detailMeta['release_date']))
                                    <div class="col-md-6"><strong>{{ __('Lancamento:') }}</strong> {{ $detailMeta['release_date'] }}</div>
                                @endif
                                @if(!empty(data_get($detailMeta, 'franchise')))
                                    <div class="col-md-6"><strong>{{ __('Franquia:') }}</strong> {{ data_get($detailMeta, 'franchise') }}</div>
                                @endif
                                @if(!empty($detailMeta['game_modes']))
                                    <div class="col-md-6"><strong>{{ __('Modos:') }}</strong> {{ implode(', ', $detailMeta['game_modes']) }}</div>
                                @endif
                                @if(!empty($detailMeta['themes']))
                                    <div class="col-md-6"><strong>{{ __('Temas:') }}</strong> {{ implode(', ', $detailMeta['themes']) }}</div>
                                @endif
                                @if(!empty($detailMeta['player_perspectives']))
                                    <div class="col-md-6"><strong>{{ __('Perspectiva:') }}</strong> {{ implode(', ', $detailMeta['player_perspectives']) }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
                @if(!empty($detailMeta['game_modes']) || !empty($detailMeta['themes']) || !empty($detailMeta['player_perspectives']))
                    <div class="col-12">
                        <div class="detail-modal-section">
                            <div class="card-body p-4 p-lg-4">
                                <h6 class="detail-modal-section-title">{{ __('Atributos') }}</h6>
                                <div class="detail-modal-tag-list">
                                    @foreach($detailMeta['game_modes'] ?? [] as $item)
                                        <span class="detail-modal-tag">{{ $item }}</span>
                                    @endforeach
                                    @foreach($detailMeta['themes'] ?? [] as $item)
                                        <span class="detail-modal-tag">{{ $item }}</span>
                                    @endforeach
                                    @foreach($detailMeta['player_perspectives'] ?? [] as $item)
                                        <span class="detail-modal-tag">{{ $item }}</span>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
                @if(!empty($detailMeta['screenshots']))
                    <div class="col-12">
                        <div class="detail-modal-section">
                            <div class="card-body p-4 p-lg-4">
                                <h6 class="detail-modal-section-title">{{ __('Screenshots') }}</h6>
                                <div class="detail-modal-gallery">
                                    @foreach(array_slice($detailMeta['screenshots'], 0, 8) as $ss)
                                        <img src="{{ $ss }}" alt="{{ $game->title }} screenshot" loading="lazy" onerror="this.style.display='none'">
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
