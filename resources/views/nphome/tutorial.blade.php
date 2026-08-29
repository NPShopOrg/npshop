@extends('layouts.admin')

@section('title', 'NPHome — Tutorial')
@section('breadcrumb', 'NPHome · Tutorial')

@section('content')
<div class="nph-tut">
    <style>
        /* Usa as variáveis de tema do Bootstrap (data-bs-theme do layout) — adapta
           light/dark automaticamente, sem depender do prefers-color-scheme do SO. */
        .nph-tut { --acc:#e60012; --acc2:#00a1e6;
            --card:var(--bs-card-bg, var(--bs-body-bg, #fff));
            --ink:var(--bs-body-color, #141a24);
            --muted:var(--bs-secondary-color, #5b6472);
            --line:var(--bs-border-color, #e7ebf0);
            --bg:var(--bs-tertiary-bg, #f5f7fb);
            max-width:960px; margin:0 auto; }
        .nph-tut * { box-sizing:border-box; }
        .nph-hero { background:linear-gradient(135deg, rgba(230,0,18,.10), rgba(0,161,230,.10)); border:1px solid var(--line); border-radius:20px; padding:1.6rem 1.5rem; text-align:center; }
        .nph-hero .pill { display:inline-block; font-size:.72rem; font-weight:800; letter-spacing:.5px; text-transform:uppercase; color:#fff; background:var(--acc); padding:.25rem .6rem; border-radius:999px; }
        .nph-hero h1 { font-size:1.7rem; font-weight:900; color:var(--ink); margin:.7rem 0 .4rem; }
        .nph-hero p { color:var(--muted); font-size:1rem; max-width:620px; margin:0 auto; }
        .nph-cta { display:inline-flex; align-items:center; gap:.5rem; margin-top:1.1rem; background:var(--acc); color:#fff; font-weight:800; text-decoration:none; padding:.6rem 1.2rem; border-radius:999px; box-shadow:0 8px 20px rgba(230,0,18,.28); }
        .nph-steps { display:grid; gap:.9rem; margin:1.4rem 0; }
        .nph-step { display:flex; gap:1rem; background:var(--card); border:1px solid var(--line); border-radius:16px; padding:1.05rem 1.15rem; align-items:flex-start; }
        .nph-step .n { flex:0 0 auto; width:38px; height:38px; border-radius:50%; background:linear-gradient(135deg,var(--acc),var(--acc2)); color:#fff; font-weight:900; display:grid; place-items:center; font-size:1.05rem; }
        .nph-step h3 { font-size:1.02rem; font-weight:800; color:var(--ink); margin:.15rem 0 .25rem; }
        .nph-step p { color:var(--muted); font-size:.92rem; margin:0; }
        .nph-badge { display:inline-block; background:#10b981; color:#fff; font-weight:800; font-size:.78rem; padding:.1rem .5rem; border-radius:999px; }
        .nph-tips { background:var(--card); border:1px solid var(--line); border-left:4px solid var(--acc2); border-radius:14px; padding:1rem 1.15rem; }
        .nph-tips h4 { font-size:.95rem; font-weight:800; color:var(--ink); margin:0 0 .5rem; }
        .nph-tips ul { margin:0; padding-left:1.1rem; color:var(--muted); font-size:.9rem; }
        .nph-tips li { margin:.3rem 0; }
        .nph-games { display:flex; flex-wrap:wrap; gap:.4rem; margin-top:.7rem; }
        .nph-games span { font-size:.78rem; font-weight:700; color:var(--muted); background:var(--bg); border:1px solid var(--line); border-radius:999px; padding:.2rem .6rem; }
    </style>

    <div class="nph-hero">
        <span class="pill">{{ __('Novidade') }}</span>
        <h1>{{ __('NPHome — seu Pokémon Home no NPShop') }}</h1>
        <p>{{ __('Uma central única pros seus Pokémon, de todos os jogos. Veja sua coleção, monte sua Pokédex e leve um Pokémon de um jogo pro outro — e faça tudo pelo console.') }}</p>
        <a class="nph-cta" href="{{ route('nphome.index') }}"><i data-feather="box"></i> {{ __('Abrir minha NPHome') }}</a>
    </div>

    <div class="nph-steps">
        <div class="nph-step">
            <div class="n">1</div>
            <div><h3>{{ __('Sincronize seus saves') }}</h3>
                <p>{{ __('Toque em Sincronizar. A NPHome varre seus saves (Drive/JKSV) e monta sua coleção — cada save vira um snapshot datado, com histórico por Pokémon.') }}</p></div>
        </div>
        <div class="nph-step">
            <div class="n">2</div>
            <div><h3>{{ __('Explore sua coleção e a Pokédex') }}</h3>
                <p>{{ __('Todos os seus Pokémon unificados, de todos os jogos. A Pokédex mostra só o que você realmente capturou, com ficha, tipos, fraquezas e golpes por jogo.') }}</p></div>
        </div>
        <div class="nph-step">
            <div class="n">3</div>
            <div><h3>{{ __('Exporte um Pokémon') }}</h3>
                <p>{{ __('Escolha um Pokémon e um jogo destino compatível. A NPHome gera um save novo no seu Drive com ele num box vazio — sem sobrescrever nada — e válido (sem "bad egg").') }}</p></div>
        </div>
        <div class="nph-step">
            <div class="n">4</div>
            <div><h3>{{ __('Restaure no console') }}</h3>
                <p>{{ __('No NPShop do Switch: Saves → escolha o jogo → restaure o backup com o selo verde') }} <span class="nph-badge">NPHome: +Mew</span>. {{ __('O Pokémon aparece direto no jogo.') }}</p></div>
        </div>
    </div>

    <div class="nph-tips">
        <h4>{{ __('Bom saber') }}</h4>
        <ul>
            <li>{{ __('Entre jogos: leve um Pokémon do Let\'s Go pro Scarlet, do BDSP pro Sword… a NPHome converte automaticamente e só deixa escolher jogos onde aquela espécie (e forma regional) existe.') }}</li>
            <li>{{ __('Nada é sobrescrito: o Pokémon vai pra um box vazio do save, e cada envio fica registrado na sua linha do tempo.') }}</li>
            <li>{{ __('Tudo pelo console: você não precisa baixar nada no navegador — o save gerado aparece na lista de restore do NPShop, identificado.') }}</li>
        </ul>
        <div class="nph-games">
            <span>Sword / Shield</span><span>Scarlet / Violet</span><span>Legends Arceus</span><span>Legends Z-A</span><span>Brilliant Diamond / Shining Pearl</span><span>Let's Go</span>
        </div>
    </div>
</div>
@endsection
