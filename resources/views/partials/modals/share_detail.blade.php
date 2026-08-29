@once
<style>
.nps-dl { display: grid; grid-template-columns: minmax(0, 170px) 1fr; gap: 1rem; align-items: center; }
.nps-dl-total { text-align: center; padding: .9rem; border-radius: 16px; background: linear-gradient(135deg, #e60012, #9f0f18); color: #fff; }
.nps-dl-total .lbl { display: block; font-size: .66rem; text-transform: uppercase; letter-spacing: .1em; opacity: .85; }
.nps-dl-total .val { display: block; font-size: 1.5rem; font-weight: 800; line-height: 1.1; margin-top: .2rem; }
.nps-dl-list { list-style: none; margin: 0; padding: 0; display: grid; gap: .45rem; }
.nps-dl-list li { display: flex; align-items: center; gap: .6rem; font-size: .86rem; }
.nps-dl-list li i { color: #e60012; width: 1.2rem; text-align: center; }
.nps-dl-list li span { flex: 1 1 auto; color: #475569; }
.nps-dl-list li b { font-weight: 700; }
:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .nps-dl-list li span { color: #9aa6b6; }
@media (max-width: 520px) { .nps-dl { grid-template-columns: 1fr; } }
</style>
@endonce
@php
    $updates = collect($game->updates ?? [])->sortByDesc(fn ($update) => (int) ($update->version_int ?? 0))
        ->unique(fn ($update) => (int) ($update->version_int ?? 0))
        ->values();
    $dlcs = collect($game->dlcs ?? [])->unique(fn ($dlc) => (string) ($dlc->program_id ?? $dlc->id))->values();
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
    $detailMeta = nps_resolve_detail_metadata(
        $game->gameData,
        $game->retroMetadata,
        $game->title,
        (string) $game->titleid,
        (string) ($game->eshop_nsuid ?? ''),
        (string) ($game->eshop_region ?? ''),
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
    $ageRating = strtoupper(trim((string)($game->age_rating ?? data_get($game->gameData, 'age_rating') ?? '')));
    $facts = collect([
        ['label' => __('Console'), 'value' => $consoleName],
        ['label' => __('Classificação'), 'value' => $ageRating !== '' ? $ageRating : 'L'],
        ['label' => __('eShop'), 'value' => !empty($eshopMeta['region']) ? 'Nintendo eShop ' . $eshopMeta['region'] : null],
        ['label' => __('Avaliacao'), 'value' => data_get($detailMeta, 'rating')],
        ['label' => __('Votos'), 'value' => !empty($detailMeta['rating_count']) ? number_format((int) $detailMeta['rating_count'], 0, ',', '.') : null],
        ['label' => __('Publicadora'), 'value' => data_get($detailMeta, 'publisher')],
        ['label' => __('Desenvolvedora'), 'value' => data_get($detailMeta, 'developer')],
        ['label' => __('Genero'), 'value' => data_get($detailMeta, 'genre')],
        ['label' => __('Ano'), 'value' => data_get($detailMeta, 'release_year')],
        ['label' => __('Franquia'), 'value' => data_get($detailMeta, 'franchise') ?? null],
        ['label' => __('Idiomas'), 'value' => data_get($detailMeta, 'languages') ?? null],
    ])->filter(fn($entry) => filled($entry['value']))->take(8)->values();
    $baseSize = (int) ($game->fileSize ?? 0);
    $updatesSize = (int) $updates->sum('size_bytes');
    $dlcsSize = (int) $dlcs->sum('size_bytes');
    $totalSize = $baseSize + $updatesSize + $dlcsSize;
    $nsw = $game->nswpediaMetadata ?? null;
    $reqFirmware = $nsw->required_firmware ?? null;
    $gameVersion = $nsw->version ?? null;
    $sourcesCount = isset($mirrorsCount) ? (int) $mirrorsCount : null;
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
                                    @include('partials.console_icon', ['console' => $consoleName, 'label' => $consoleName, 'showText' => true])
                                </span>
                                @include('partials.age_rating_badge', ['rating' => $ageRating])
                                @if($offer)
                                    <span class="badge bg-warning text-dark">
                                        <i class="bi bi-tag-fill me-1"></i>{{ $offer['display_amount'] }}
                                    </span>
                                    @if(($offer['region'] ?? '') === 'BR')
                                        <span class="badge bg-success">eShop BR</span>
                                    @endif
                                @endif
                            </div>
                            @if($updates->isNotEmpty() || $dlcs->isNotEmpty())
                                <div class="detail-modal-chip-row">
                                    <span class="badge {{ $updates->isNotEmpty() ? 'bg-success' : 'bg-secondary' }} fw-semibold">
                                        {{ $updates->isNotEmpty() ? __('Inclui atualizações') : __('Sem atualizações') }}
                                    </span>
                                    <span class="badge {{ $dlcs->isNotEmpty() ? 'bg-info text-dark' : 'bg-secondary' }} fw-semibold">
                                        {{ $dlcs->isNotEmpty() ? __('Inclui conteúdos extras') : __('Sem conteúdos extras') }}
                                    </span>
                                </div>
                            @endif
                            <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                                <h3 class="modal-title fw-bold mb-0">{{ $detailMeta['title'] ?: $game->title }}</h3>
                                @auth
                                    @include('partials.wishlist_button', ['titleid' => $game->titleid, 'title' => $game->title])
                                @endauth
                            </div>
                            <p class="detail-modal-description">{{ \Illuminate\Support\Str::limit($detailMeta['description'] ?? __('Informações não disponíveis.'), 260) }}</p>
                            @if(!empty($detailMeta['storyline']))
                                <p class="detail-modal-description mt-2">{{ \Illuminate\Support\Str::limit($detailMeta['storyline'], 180) }}</p>
                            @endif
                        </div>
                        <div class="d-grid gap-3">
                            <div class="detail-modal-console-card">
                                @if($consoleArt)
                                    <img src="{{ $consoleArt }}" alt="{{ $consoleName }}" class="detail-modal-console-art">
                                @endif
                                <div>
                                    <small>{{ __('Plataforma') }}</small>
                                    <div class="fw-bold">{{ $consoleName }}</div>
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
                </div>
            </div>
        </div>
        <div class="pt-3">
        <div class="p-4">
            @if(!empty($detailMeta['screenshots']))
                @php $npsShots = array_slice($detailMeta['screenshots'], 0, 12); @endphp
                <div class="detail-modal-section mb-4">
                    <div class="card-body p-3 p-lg-4">
                        <div class="nps-gallery">
                            <img class="nps-shot nps-shot-featured" src="{{ $npsShots[0] }}" data-nps-shot="{{ $npsShots[0] }}" alt="{{ $game->title }}" onerror="this.style.display='none'">
                            @if(count($npsShots) > 1)
                                <div class="nps-thumbs">
                                    @foreach(array_slice($npsShots, 1) as $ss)
                                        <img class="nps-shot" src="{{ $ss }}" data-nps-shot="{{ $ss }}" alt="{{ $game->title }} screenshot" loading="lazy" onerror="this.style.display='none'">
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endif
            <div class="detail-modal-section mb-4">
                <div class="card-body p-4">
                    <h6 class="detail-modal-section-title">{{ __('O que você leva') }}</h6>
                    <div class="nps-dl">
                        <div class="nps-dl-total">
                            <span class="lbl">{{ __('Tamanho total') }}</span>
                            <span class="val">{{ $formatBytes($totalSize) }}</span>
                        </div>
                        <ul class="nps-dl-list">
                            <li><i class="bi bi-controller"></i><span>{{ __('Jogo base') }}</span><b>{{ $formatBytes($baseSize) }}</b></li>
                            @if($updates->isNotEmpty())<li><i class="bi bi-arrow-up-circle"></i><span>{{ $updates->count() }} {{ __('atualização(ões)') }}</span><b>{{ $formatBytes($updatesSize) }}</b></li>@endif
                            @if($dlcs->isNotEmpty())<li><i class="bi bi-archive"></i><span>{{ $dlcs->count() }} {{ __('DLC(s)') }}</span><b>{{ $formatBytes($dlcsSize) }}</b></li>@endif
                            @if($sourcesCount)<li><i class="bi bi-hdd-network"></i><span>{{ __('Fontes disponíveis') }}</span><b>{{ $sourcesCount }}</b></li>@endif
                            @if($reqFirmware)<li><i class="bi bi-cpu"></i><span>{{ __('Firmware mínimo') }}</span><b>{{ $reqFirmware }}</b></li>@endif
                            @if($gameVersion)<li><i class="bi bi-tag"></i><span>{{ __('Versão') }}</span><b>{{ $gameVersion }}</b></li>@endif
                        </ul>
                    </div>
                </div>
            </div>
            @if(!empty($detailMeta['description']) || !empty($detailMeta['storyline']))
                <div class="detail-modal-section mb-4">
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
            @endif


            @if($updates->isNotEmpty() || $dlcs->isNotEmpty())
                <div class="detail-modal-section mb-4">
                    <div class="card-body p-4 p-lg-4">
                        <h6 class="detail-modal-section-title">{{ __('Conteudo catalogado') }}</h6>
                        <div class="detail-modal-content-grid">
                            @if($updates->isNotEmpty())
                                <div class="detail-modal-content-column">
                                    <div class="detail-modal-content-heading">
                                        <span class="badge bg-primary">{{ __('Atualizações') }}</span>
                                        <span class="small text-muted">{{ $updates->count() }} {{ __('disponiveis') }}</span>
                                    </div>
                                    <div class="detail-modal-content-list">
                                        @foreach($updates as $update)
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
                            @endif
                            @if($dlcs->isNotEmpty())
                                <div class="detail-modal-content-column">
                                    <div class="detail-modal-content-heading">
                                        <span class="badge bg-info text-dark">{{ __('Conteúdos extras') }}</span>
                                        <span class="small text-muted">{{ $dlcs->count() }} {{ __('disponiveis') }}</span>
                                    </div>
                                    <div class="detail-modal-content-list">
                                        @foreach($dlcs as $dlc)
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
                            @endif
                        </div>
                    </div>
                </div>
            @endif

            @if(!empty(data_get($detailMeta, 'rating')) || !empty($detailMeta['release_date']) || !empty(data_get($detailMeta, 'franchise')) || !empty($detailMeta['game_modes']) || !empty($detailMeta['themes']) || !empty($detailMeta['player_perspectives']))
                <div class="detail-modal-section mb-4">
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
            @endif

            @if(!empty($detailMeta['game_modes']) || !empty($detailMeta['themes']) || !empty($detailMeta['player_perspectives']))
                <div class="detail-modal-section mb-4">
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
            @endif


            @if($totalSize > 0)
                <div class="mb-2 small text-muted"><i class="bi bi-hdd-stack me-1"></i>{{ __('Tamanho total estimado:') }} <strong>{{ $formatBytes($totalSize) }}</strong></div>
            @endif
            <div class="d-flex flex-wrap gap-2 nps-detail-actions">
                @if($hasGame)
                    <a href="{{ route('game.index', ['q' => $game->titleid]) }}" class="btn btn-outline-success">
                        <i class="fas fa-check-circle me-1"></i> {{ __('No seu catálogo em Jogos') }}
                    </a>
                @else
                    <a href="{{ route('game.index') }}" class="btn btn-primary">
                        <i class="bi bi-cloud-arrow-up me-1"></i> {{ __('Importar em Jogos') }}
                    </a>
                @endif
            </div>
        </div>
        </div>
    </div>
</div>

@once
<style>
.nps-shot { cursor: zoom-in; transition: transform .15s ease; }
.nps-shot:hover { transform: scale(1.03); }
.nps-gallery { display: grid; gap: .55rem; }
.nps-shot-featured { width: 100%; aspect-ratio: 16/9; object-fit: cover; border-radius: 16px; }
.nps-thumbs { display: flex; gap: .5rem; overflow-x: auto; padding-bottom: .25rem; }
.nps-thumbs::-webkit-scrollbar { height: 6px; }
.nps-thumbs .nps-shot { width: 140px; height: 80px; object-fit: cover; border-radius: 10px; flex: 0 0 auto; }
.nps-lightbox { position: fixed; inset: 0; z-index: 20000; background: rgba(8, 10, 15, .92); display: none; align-items: center; justify-content: center; }
.nps-lightbox.open { display: flex; }
.nps-lightbox .nps-lb-img { max-width: 92vw; max-height: 86vh; border-radius: 12px; box-shadow: 0 20px 60px rgba(0, 0, 0, .6); }
.nps-lb-close { position: absolute; top: 14px; right: 18px; background: transparent; border: none; color: #fff; font-size: 2.2rem; line-height: 1; cursor: pointer; }
.nps-lb-nav { position: absolute; top: 50%; transform: translateY(-50%); background: rgba(255, 255, 255, .12); border: none; color: #fff; width: 46px; height: 46px; border-radius: 999px; font-size: 1.3rem; cursor: pointer; }
.nps-lb-nav.prev { left: 14px; } .nps-lb-nav.next { right: 14px; }
.nps-lb-nav:hover { background: rgba(255, 255, 255, .22); }
@media (max-width: 575px) { .nps-lb-nav { width: 40px; height: 40px; } }
</style>
<script>
(function () {
    if (window.__npsShotInit) return; window.__npsShotInit = true;
    var box, shots = [], idx = 0;
    function ensure() {
        if (box) return box;
        box = document.createElement('div');
        box.className = 'nps-lightbox';
        box.innerHTML = '<button class="nps-lb-close" aria-label="Fechar">&times;</button>'
            + '<button class="nps-lb-nav prev" aria-label="Anterior">&#10094;</button>'
            + '<img class="nps-lb-img" alt="">'
            + '<button class="nps-lb-nav next" aria-label="Proxima">&#10095;</button>';
        document.body.appendChild(box);
        box.addEventListener('click', function (e) { if (e.target === box || e.target.classList.contains('nps-lb-close')) close(); });
        box.querySelector('.prev').addEventListener('click', function (e) { e.stopPropagation(); step(-1); });
        box.querySelector('.next').addEventListener('click', function (e) { e.stopPropagation(); step(1); });
        return box;
    }
    function open(list, i) { shots = list; idx = i; ensure().classList.add('open'); render(); document.addEventListener('keydown', key); }
    function close() { if (box) box.classList.remove('open'); document.removeEventListener('keydown', key); }
    function step(d) { if (!shots.length) return; idx = (idx + d + shots.length) % shots.length; render(); }
    function render() { box.querySelector('.nps-lb-img').src = shots[idx]; }
    function key(e) { if (e.key === 'Escape') close(); else if (e.key === 'ArrowLeft') step(-1); else if (e.key === 'ArrowRight') step(1); }
    document.addEventListener('click', function (e) {
        var t = e.target.closest('.nps-shot'); if (!t) return; e.preventDefault();
        var g = t.closest('.nps-gallery, .detail-modal-gallery'); if (!g) return;
        var imgs = Array.prototype.slice.call(g.querySelectorAll('.nps-shot'));
        open(imgs.map(function (x) { return x.getAttribute('data-nps-shot'); }), imgs.indexOf(t));
    });
})();
</script>
@endonce
