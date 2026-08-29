@php
    /**
     * Grade reutilizável de medalhas (conquistas).
     * Espera $items = lista de conquistas (cada uma com earned/title/description/icon/tier/progress).
     * Opcional: $emptyText.
     */
    $items = $items ?? [];
    $emptyText = $emptyText ?? __('Nenhuma conquista disponível ainda.');
    $tierLabels = ['bronze' => __('Bronze'), 'silver' => __('Prata'), 'gold' => __('Ouro'), 'platinum' => __('Platina')];
@endphp

@once
    <style>
        .save-ach-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: .7rem; }
        .save-ach-medal {
            display: flex; gap: .7rem; align-items: flex-start;
            border: 1px solid #e8edf4; border-radius: 14px; padding: .7rem .8rem; background: #fff;
            position: relative; overflow: hidden;
        }
        .save-ach-medal .ico { flex: 0 0 auto; width: 40px; height: 40px; border-radius: 11px; display: grid; place-items: center; font-size: 1.15rem; color: #fff; }
        .save-ach-medal .body { min-width: 0; }
        .save-ach-medal .ttl { font-size: .82rem; font-weight: 700; color: #0f172a; line-height: 1.15; }
        .save-ach-medal .desc { font-size: .72rem; color: #64748b; margin-top: .15rem; line-height: 1.2; }
        .save-ach-medal .tier { font-size: .6rem; font-weight: 800; text-transform: uppercase; letter-spacing: .08em; margin-top: .35rem; display: inline-block; }
        .save-ach-medal[data-tier="bronze"] .ico { background: linear-gradient(135deg, #c87f3e, #9a5a25); }
        .save-ach-medal[data-tier="bronze"] .tier { color: #9a5a25; }
        .save-ach-medal[data-tier="silver"] .ico { background: linear-gradient(135deg, #aab4c2, #7b8694); }
        .save-ach-medal[data-tier="silver"] .tier { color: #7b8694; }
        .save-ach-medal[data-tier="gold"] .ico { background: linear-gradient(135deg, #f5c33b, #e09e0b); }
        .save-ach-medal[data-tier="gold"] .tier { color: #b9810a; }
        .save-ach-medal[data-tier="platinum"] .ico { background: linear-gradient(135deg, #5eead4, #22b8cf); }
        .save-ach-medal[data-tier="platinum"] .tier { color: #0e9aa8; }
        .save-ach-medal.locked { background: #f8fafc; border-style: dashed; }
        .save-ach-medal.locked .ico { background: #e2e8f0 !important; color: #94a3b8; }
        .save-ach-medal.locked .ttl { color: #64748b; }
        .save-ach-medal.locked .tier { color: #cbd5e1 !important; }
        .save-ach-mini-bar { height: 5px; border-radius: 999px; background: #e9eef5; overflow: hidden; margin-top: .4rem; }
        .save-ach-mini-bar > span { display: block; height: 100%; background: #cbd5e1; border-radius: 999px; }
        .save-ach-empty { font-size: .8rem; color: #94a3b8; padding: .4rem 0; }
        @media (max-width: 575px) { .save-ach-grid { grid-template-columns: 1fr 1fr; } }

        /* Tema escuro */
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-medal { background: #161b25; border-color: rgba(255,255,255,.08); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-medal .ttl { color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-medal .desc { color: #9aa6b6; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-medal.locked { background: #12161e; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-medal.locked .ico { background: rgba(255,255,255,.08) !important; color: #8b97a8; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-medal.locked .ttl { color: #aeb9c8; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-medal.locked .tier { color: #475569 !important; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-mini-bar { background: rgba(255,255,255,.1); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-mini-bar > span { background: #5b6677; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .save-ach-empty { color: #8b97a8; }
    </style>
@endonce

@if(!empty($items))
    <div class="save-ach-grid">
        @foreach($items as $a)
            @php $isEarned = !empty($a['earned']); $prog = $a['progress'] ?? null; @endphp
            <div class="save-ach-medal {{ $isEarned ? '' : 'locked' }}" data-tier="{{ $a['tier'] ?? 'bronze' }}">
                <div class="ico"><i class="bi {{ $isEarned ? ($a['icon'] ?? 'bi-award-fill') : 'bi-lock-fill' }}"></i></div>
                <div class="body">
                    <div class="ttl">{{ $a['title'] ?? '' }}</div>
                    <div class="desc">{{ $a['description'] ?? '' }}</div>
                    @if(!$isEarned && is_array($prog) && ($prog['target'] ?? 0) > 0)
                        <div class="save-ach-mini-bar"><span style="width: {{ (int) ($prog['percent'] ?? 0) }}%"></span></div>
                    @else
                        <span class="tier">{{ $tierLabels[$a['tier'] ?? 'bronze'] ?? ($a['tier'] ?? '') }}</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@else
    <div class="save-ach-empty">{{ $emptyText }}</div>
@endif
