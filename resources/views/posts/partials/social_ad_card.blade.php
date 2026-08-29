<article class="social-card social-ad-card mb-3">
    <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
        <div>
            <span class="social-pill social-pill-warning">{{ __('Patrocinado') }}</span>
            <h5 class="fw-bold mb-1 mt-2">{{ $ad->headline }}</h5>
            <p class="text-muted mb-0">{{ $ad->body }}</p>
        </div>
        <div class="text-end">
            <div class="small text-muted">{{ $ad->name }}</div>
            <div class="small text-muted">{{ number_format((float) $ad->ctr, 2, ',', '.') }}% CTR</div>
        </div>
    </div>

    @if($ad->image_url)
        <div class="mb-3">
            <img src="{{ $ad->image_url }}" class="social-media rounded-4 w-100" alt="{{ $ad->headline }}" loading="lazy">
        </div>
    @endif

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="small text-muted">
            {{ number_format((int) $ad->impression_count, 0, ',', '.') }} {{ __('impressões') }} ·
            {{ number_format((int) $ad->click_count, 0, ',', '.') }} {{ __('cliques') }}
        </div>
        <a class="btn btn-sm btn-dark rounded-pill px-3" href="{{ route('social.ads.click', $ad) }}" target="_blank" rel="noopener">
            {{ $ad->cta_label }}
        </a>
    </div>
</article>
