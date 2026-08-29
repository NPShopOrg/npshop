{{-- Board social dedicado: Notícias + Atividade dos amigos.
     Autossuficiente (estilos + scripts próprios), reutiliza o partial de item do feed. --}}
@php
    $boardNews = ($announcementPosts ?? collect());
    $boardFeed = $socialFeed ?? [];
@endphp

@once
    <style>
        .social-board {
            --hub-accent: #e60012;
            --hub-text: #0f172a;
            --hub-muted: #64748b;
            --hub-faint: #94a3b8;
            --hub-pill: #f1f5f9;
            --hub-pill-border: #e2e8f0;
            --hub-hover: rgba(15, 23, 42, .05);
            --hub-rule: #eef2f7;
            --hub-tile-bg: #e9eef5;
            --hub-dot-ring: #f4f7fb;
            --hub-card: #ffffff;
            --hub-card-border: #e8edf4;

            display: grid;
            gap: 1.35rem;
            color: var(--hub-text);
        }

        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-board {
            --hub-text: #eef2f7;
            --hub-muted: #aeb9c8;
            --hub-faint: #8b97a8;
            --hub-pill: rgba(255, 255, 255, .07);
            --hub-pill-border: rgba(255, 255, 255, .1);
            --hub-hover: rgba(255, 255, 255, .07);
            --hub-rule: rgba(255, 255, 255, .05);
            --hub-tile-bg: #0b0e13;
            --hub-dot-ring: #161b25;
            --hub-card: var(--nps-theme-surface, #161b25);
            --hub-card-border: rgba(255, 255, 255, .08);
        }

        .social-board .social-card {
            background: var(--hub-card);
            border: 1px solid var(--hub-card-border);
            border-radius: 20px;
            padding: 1.2rem 1.3rem 1.35rem;
            box-shadow: 0 4px 16px rgba(15, 23, 42, .04);
        }

        .social-board .hub-feed-head { font-size: .7rem; text-transform: uppercase; letter-spacing: .14em; color: var(--hub-faint); font-weight: 800; margin: 0 0 .9rem; }

        .social-board .hub-news { display: grid; gap: .5rem; }
        .social-board .hub-news-item { display: flex; align-items: center; gap: .7rem; padding: .7rem .8rem; border-radius: 12px; text-decoration: none; color: var(--hub-text); background: var(--hub-pill); border: 1px solid var(--hub-pill-border); transition: filter .15s ease; }
        .social-board .hub-news-item:hover { filter: brightness(.97); }
        .social-board .hub-news-ico { width: 34px; height: 34px; border-radius: 9px; display: grid; place-items: center; color: #fff; background: linear-gradient(135deg, #e60012, #ff5a3c); flex: 0 0 auto; }
        .social-board .hub-news-body { min-width: 0; }
        .social-board .hub-news-body .t { font-size: .9rem; font-weight: 700; line-height: 1.25; }
        .social-board .hub-news-body small { color: var(--hub-faint); font-size: .74rem; }

        .social-board .hub-feed-item { display: flex; align-items: center; gap: .8rem; padding: .7rem .5rem; border-radius: 14px; color: var(--hub-text); transition: background .15s ease; }
        .social-board .hub-feed-item:hover { background: var(--hub-hover); }
        .social-board .hub-feed-item + .hub-feed-item { border-top: 1px solid var(--hub-rule); }
        .social-board .hub-feed-main { display: flex; align-items: center; gap: .8rem; flex: 1 1 auto; min-width: 0; text-decoration: none; color: inherit; }
        .social-board .hub-av { width: 42px; height: 42px; border-radius: 999px; object-fit: cover; flex: 0 0 auto; background: var(--hub-tile-bg); display: block; }
        .social-board .hub-av-wrap { position: relative; flex: 0 0 auto; }
        .social-board .hub-online-dot { position: absolute; bottom: 0; right: 0; width: 12px; height: 12px; border-radius: 50%; background: #22c55e; border: 2px solid var(--hub-dot-ring); box-shadow: 0 0 6px rgba(34, 197, 94, .5); }
        .social-board .hub-feed-body { flex: 1 1 auto; min-width: 0; }
        .social-board .hub-feed-body .line { font-size: .9rem; line-height: 1.3; }
        .social-board .hub-feed-body .line b { font-weight: 700; }
        .social-board .hub-game { display: inline-block; font-size: .74rem; font-weight: 700; color: var(--hub-text); background: var(--hub-pill); border-radius: 7px; padding: .05rem .4rem; margin-left: .15rem; }
        .social-board .hub-feed-body small { color: var(--hub-faint); font-size: .74rem; }
        .social-board .hub-ev-icon { flex: 0 0 auto; width: 32px; height: 32px; border-radius: 9px; display: grid; place-items: center; font-size: .95rem; color: #fff; }
        .social-board .hub-ev-icon.type-achievement { background: linear-gradient(135deg, #f5c33b, #e09e0b); }
        .social-board .hub-ev-icon.type-progress { background: linear-gradient(135deg, #e60012, #ff5a3c); }
        .social-board .hub-ev-icon.type-post { background: linear-gradient(135deg, #6d28d9, #8b5cf6); }
        .social-board .hub-ev-icon.type-library { background: linear-gradient(135deg, #16a34a, #22c55e); }

        .social-board .hub-react { flex: 0 0 auto; display: inline-flex; align-items: center; gap: .25rem; background: var(--hub-pill); border: 1px solid var(--hub-pill-border); color: var(--hub-muted); border-radius: 999px; padding: .28rem .58rem; font-size: .8rem; cursor: pointer; transition: filter .15s ease, color .15s ease, transform .1s ease; }
        .social-board .hub-react:hover { filter: brightness(.97); }
        .social-board .hub-react.on { background: rgba(230, 0, 18, .16); border-color: rgba(230, 0, 18, .45); color: #e60012; }
        .social-board .hub-react:active { transform: scale(.92); }
        .social-board .hub-react-wrap { position: relative; flex: 0 0 auto; }
        .social-board .hub-react-face { font-size: .98rem; line-height: 1; }
        .social-board .hub-react-pop { position: absolute; bottom: calc(100% + 6px); right: 0; display: none; gap: .05rem; padding: .25rem; border-radius: 999px; background: var(--hub-card); border: 1px solid var(--hub-pill-border); box-shadow: 0 10px 24px rgba(0, 0, 0, .28); z-index: 5; }
        .social-board .hub-react-wrap.open .hub-react-pop { display: flex; }
        .social-board .hub-react-opt { border: none; background: transparent; cursor: pointer; font-size: 1.15rem; line-height: 1; padding: .2rem .28rem; border-radius: 999px; transition: transform .1s ease, background .15s ease; }
        .social-board .hub-react-opt:hover { transform: scale(1.25); }
        .social-board .hub-react-opt.sel { background: rgba(230, 0, 18, .15); }

        .social-board .hub-empty { color: var(--hub-faint); font-size: .9rem; padding: 1.2rem; border: 1px dashed var(--hub-pill-border); border-radius: 14px; text-align: center; }
        .social-board .hub-empty a { color: var(--hub-accent); font-weight: 600; }
        .social-board .hub-feed-loading { text-align: center; color: var(--hub-faint); font-size: .8rem; padding: .6rem; }
    </style>
@endonce

<div class="social-board">
    @if($boardNews->isNotEmpty())
        <div class="social-card">
            <div class="hub-feed-head">{{ __('Notícias') }}</div>
            <div class="hub-news">
                @foreach($boardNews as $post)
                    <a class="hub-news-item" href="{{ route('posts.show', $post->id) }}">
                        <span class="hub-news-ico"><i class="bi bi-megaphone-fill"></i></span>
                        <div class="hub-news-body">
                            <div class="t">{{ $post->title ?: \Illuminate\Support\Str::limit(strip_tags((string) $post->body), 70) }}</div>
                            <small>{{ optional($post->user)->name }} · {{ optional($post->created_at)?->diffForHumans() }}</small>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <div class="social-card">
        <div class="hub-feed-head">{{ __('Atividade dos amigos') }}</div>
        <div class="hub-feed-list" data-feed-list
             data-feed-url="{{ route('activity.feed') }}"
             data-feed-offset="{{ count($boardFeed) }}">
            @forelse($boardFeed as $e)
                @include('home.partials.activity_item', ['e' => $e])
            @empty
                <div class="hub-empty">
                    {{ __('Siga outros jogadores para ver as conquistas e novidades deles aqui.') }}
                    <a href="{{ route('posts.index') }}">{{ __('Ir ao mural') }}</a>
                </div>
            @endforelse
        </div>
        @if(count($boardFeed) >= 25)
            <div class="hub-feed-sentinel" data-feed-sentinel></div>
            <div class="hub-feed-loading" data-feed-loading hidden>{{ __('Carregando…') }}</div>
        @endif
    </div>
</div>

@once
<script>
// Reações do feed de atividade
(function () {
    const TYPES = { like: '👍', love: '❤️', fire: '🔥', trophy: '🏆', wow: '😮' };
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function sendReact(btn, type, wrap) {
        const url = btn.getAttribute('data-react-url');
        if (!url || btn.dataset.busy) return;
        btn.dataset.busy = '1';
        fetch(url, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf(), 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ type }),
        })
            .then((r) => r.json())
            .then((d) => {
                const vr = d.viewer_reaction || null;
                btn.classList.toggle('on', !!vr);
                const face = btn.querySelector('.hub-react-face');
                if (face) face.textContent = vr ? (TYPES[vr] || '❤️') : '🤍';
                const c = btn.querySelector('.hub-react-count');
                if (c) c.textContent = d.count ?? 0;
                if (wrap) wrap.querySelectorAll('.hub-react-opt').forEach((o) => o.classList.toggle('sel', o.getAttribute('data-type') === vr));
            })
            .catch(() => {})
            .finally(() => { delete btn.dataset.busy; if (wrap) wrap.classList.remove('open'); });
    }

    document.addEventListener('click', function (ev) {
        const opt = ev.target.closest('.hub-react-opt');
        if (opt) {
            ev.preventDefault();
            const wrap = opt.closest('.hub-react-wrap');
            const btn = wrap && wrap.querySelector('.hub-react');
            if (btn) sendReact(btn, opt.getAttribute('data-type'), wrap);
            return;
        }
        const trigger = ev.target.closest('.hub-react');
        if (trigger) {
            ev.preventDefault();
            const wrap = trigger.closest('.hub-react-wrap');
            document.querySelectorAll('.hub-react-wrap.open').forEach((w) => { if (w !== wrap) w.classList.remove('open'); });
            if (wrap) wrap.classList.toggle('open');
            return;
        }
        document.querySelectorAll('.hub-react-wrap.open').forEach((w) => w.classList.remove('open'));
    });
})();
// Scroll infinito do feed
(function () {
    const list = document.querySelector('[data-feed-list]');
    const sentinel = document.querySelector('[data-feed-sentinel]');
    if (!list || !sentinel || !('IntersectionObserver' in window)) return;
    const loading = document.querySelector('[data-feed-loading]');
    const url = list.getAttribute('data-feed-url');
    let offset = parseInt(list.getAttribute('data-feed-offset') || '0', 10);
    let done = false;
    let busy = false;

    function load() {
        if (busy || done) return;
        busy = true;
        if (loading) loading.hidden = false;
        fetch(url + (url.includes('?') ? '&' : '?') + 'offset=' + offset, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((r) => r.json())
            .then((d) => {
                if (d.html && d.html.trim()) {
                    list.insertAdjacentHTML('beforeend', d.html);
                    offset += (d.count || 0);
                }
                if (!d.count || d.count < (d.limit || 0)) { done = true; observer.disconnect(); }
            })
            .catch(() => { done = true; })
            .finally(() => { busy = false; if (loading) loading.hidden = true; });
    }

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((e) => { if (e.isIntersecting) load(); });
    }, { rootMargin: '250px' });
    observer.observe(sentinel);
})();
</script>
@endonce
