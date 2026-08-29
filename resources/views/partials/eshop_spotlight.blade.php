{{-- Spotlight rotativo estilo eShop. Params: $featured (Collection de Game), $spotId (opcional). --}}
@php $spotId = $spotId ?? ('npsSpot' . substr(md5(uniqid()), 0, 6)); @endphp
@if(($featured ?? collect())->isNotEmpty())
<div class="nps-spot" id="{{ $spotId }}">
    @foreach($featured as $i => $g)
        @php $spotBg = $g->banner_url ?? $g->image_url ?? asset('assets/nogameimage.jpg'); @endphp
        <a class="nps-spot-slide {{ $i === 0 ? 'is-active' : '' }}"
           href="{{ route('shares.community.show', ['titleId' => $g->titleid]) }}" data-spot-slide="{{ $i }}">
            <div class="bg" style="background-image:url('{{ $spotBg }}')"></div>
            <div class="veil"></div>
            <div class="nps-spot-body">
                <span class="nps-spot-tag"><i class="bi bi-star-fill"></i>{{ __('Em destaque') }}</span>
                <h2>{{ $g->title ?? $g->titleid }}</h2>
                <div class="nps-spot-meta"><span><i class="bi bi-controller me-1"></i>{{ $g->console ?? 'Switch' }}</span></div>
                <div class="nps-spot-actions">
                    <span class="nps-spot-cta"><i class="bi bi-arrow-right-circle-fill"></i>{{ __('Ver jogo') }}</span>
                    @auth @include('partials.wishlist_button', ['titleid' => $g->titleid]) @endauth
                </div>
            </div>
        </a>
    @endforeach
    @if($featured->count() > 1)
        <div class="nps-spot-dots">
            @foreach($featured as $i => $g)
                <button type="button" class="{{ $i === 0 ? 'is-active' : '' }}" data-spot-dot="{{ $i }}" aria-label="{{ __('Destaque') }} {{ $i + 1 }}"></button>
            @endforeach
        </div>
    @endif
</div>
@endif

@once
<style>
.nps-spot { position: relative; border-radius: 24px 24px 0 0; overflow: hidden; margin-bottom: 1.6rem; box-shadow: 0 26px 60px rgba(15,23,42,.28); background: #0b0e13; aspect-ratio: 16/7; min-height: 240px;
    /* Assinatura Nintendo: borda serrilhada embaixo do hero */
    --nps-th: 15px; --nps-tw: 28px;
    -webkit-mask: linear-gradient(#000 0 0) top / 100% calc(100% - var(--nps-th)) no-repeat, conic-gradient(from -45deg at bottom, #0000 25%, #000 0) bottom / var(--nps-tw) var(--nps-th) repeat-x;
            mask: linear-gradient(#000 0 0) top / 100% calc(100% - var(--nps-th)) no-repeat, conic-gradient(from -45deg at bottom, #0000 25%, #000 0) bottom / var(--nps-tw) var(--nps-th) repeat-x; }
.nps-spot-slide { position: absolute; inset: 0; opacity: 0; transition: opacity .7s ease; display: block; text-decoration: none; color: #fff; }
.nps-spot-slide.is-active { opacity: 1; z-index: 2; }
.nps-spot-slide .bg { position: absolute; inset: 0; background-size: cover; background-position: center; transform: scale(1.04); transition: transform 7s ease; }
.nps-spot-slide.is-active .bg { transform: scale(1.12); }
.nps-spot-slide .veil { position: absolute; inset: 0; background: linear-gradient(90deg, rgba(7,10,15,.92) 0%, rgba(7,10,15,.6) 42%, rgba(7,10,15,.05) 75%), linear-gradient(0deg, rgba(7,10,15,.85) 0%, rgba(7,10,15,0) 55%); }
.nps-spot-body { position: absolute; left: 0; bottom: 0; padding: 1.5rem 1.7rem; max-width: 620px; z-index: 3; }
.nps-spot-tag { display: inline-flex; align-items: center; gap: .4rem; font-size: .68rem; font-weight: 800; text-transform: uppercase; letter-spacing: .12em; background: var(--nps-red,#e60012); color: #fff; padding: .3rem .7rem; border-radius: 999px; margin-bottom: .7rem; }
.nps-spot-body h2 { font-size: 1.9rem; font-weight: 900; letter-spacing: -.02em; margin: 0 0 .35rem; line-height: 1.05; text-shadow: 0 2px 18px rgba(0,0,0,.5); color: #fff; }
.nps-spot-meta { font-size: .85rem; opacity: .82; margin-bottom: .9rem; display: flex; gap: .7rem; flex-wrap: wrap; }
.nps-spot-actions { display: flex; align-items: center; gap: .6rem; }
.nps-spot-cta { background: #fff; color: #0f172a; font-weight: 800; border: none; border-radius: 999px; padding: .6rem 1.3rem; font-size: .9rem; text-decoration: none; display: inline-flex; align-items: center; gap: .45rem; transition: transform .15s ease, box-shadow .15s ease; }
.nps-spot-cta:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(255,255,255,.2); color: #0f172a; }
.nps-spot-dots { position: absolute; right: 1.3rem; bottom: 1.3rem; z-index: 4; display: flex; gap: .4rem; }
.nps-spot-dots button { width: 9px; height: 9px; border-radius: 999px; border: none; cursor: pointer; background: rgba(255,255,255,.4); padding: 0; transition: all .2s ease; }
.nps-spot-dots button.is-active { background: #fff; width: 22px; }
@media (max-width: 575px) { .nps-spot { aspect-ratio: 4/5; min-height: 360px; } .nps-spot-slide .veil { background: linear-gradient(0deg, rgba(7,10,15,.95) 6%, rgba(7,10,15,.2) 60%, rgba(7,10,15,.4) 100%); } .nps-spot-body { padding: 1.2rem; max-width: 100%; } .nps-spot-body h2 { font-size: 1.45rem; } }
</style>
<script>
(function () {
    function initSpot(spot) {
        var slides = spot.querySelectorAll('[data-spot-slide]'),
            dots = spot.querySelectorAll('[data-spot-dot]');
        if (slides.length < 2) return;
        var idx = 0, timer = null;
        function go(n) { idx = (n + slides.length) % slides.length;
            slides.forEach(function (s, i) { s.classList.toggle('is-active', i === idx); });
            dots.forEach(function (d, i) { d.classList.toggle('is-active', i === idx); }); }
        function start() { stop(); timer = setInterval(function () { go(idx + 1); }, 6000); }
        function stop() { if (timer) { clearInterval(timer); timer = null; } }
        dots.forEach(function (d) { d.addEventListener('click', function (e) { e.preventDefault(); go(parseInt(d.getAttribute('data-spot-dot'), 10)); start(); }); });
        spot.addEventListener('mouseenter', stop);
        spot.addEventListener('mouseleave', start);

        // Swipe no mobile (arrastar horizontalmente troca de destaque)
        var tx = 0, ty = 0, tt = 0, swiping = false, justSwiped = false;
        spot.addEventListener('touchstart', function (e) {
            var t = e.changedTouches[0];
            tx = t.clientX; ty = t.clientY; tt = Date.now(); swiping = true;
            stop();
        }, { passive: true });
        spot.addEventListener('touchend', function (e) {
            if (!swiping) return;
            swiping = false;
            var t = e.changedTouches[0];
            var dx = t.clientX - tx, dy = t.clientY - ty, dt = Date.now() - tt;
            // gesto horizontal, rápido o suficiente e maior que o vertical → não é scroll
            if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy) * 1.4 && dt < 800) {
                justSwiped = true;
                if (dx < 0) { go(idx + 1); } else { go(idx - 1); }
            }
            start();
        }, { passive: true });
        // não navegar no link quando o gesto foi um swipe
        spot.addEventListener('click', function (e) {
            if (justSwiped) { e.preventDefault(); e.stopPropagation(); justSwiped = false; }
        }, true);

        start();
    }
    document.querySelectorAll('.nps-spot').forEach(initSpot);
})();
</script>
@endonce
