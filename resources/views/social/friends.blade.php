@extends('layouts.admin')
@section('title', __('Amigos'))

@section('content')
    <style>
        .friends-wrap { max-width: 1000px; margin: 0 auto; }
        .friends-head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; margin-bottom: 1.2rem; }
        .friends-head h1 { font-size: 1.4rem; font-weight: 800; margin: 0; }
        .friends-section { margin-bottom: 1.6rem; }
        .friends-section > h2 { font-size: .72rem; text-transform: uppercase; letter-spacing: .14em; color: #94a3b8; font-weight: 800; margin: 0 0 .7rem; display: flex; align-items: center; gap: .5rem; }
        .friends-section > h2 .pill { background: #eef2f7; color: #475569; border-radius: 999px; padding: .05rem .5rem; font-size: .7rem; }
        .friend-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: .7rem; }
        .friend-card { display: flex; align-items: center; gap: .7rem; border: 1px solid #e8edf4; border-radius: 14px; background: #fff; padding: .65rem .75rem; }
        .friend-card img { width: 46px; height: 46px; border-radius: 999px; object-fit: cover; background: #0f172a; flex: 0 0 auto; display: block; }
        .friend-av { position: relative; flex: 0 0 auto; }
        .friend-av .friend-online { position: absolute; bottom: 1px; right: 1px; width: 12px; height: 12px; border-radius: 50%; background: #22c55e; border: 2px solid #fff; box-shadow: 0 0 6px rgba(34,197,94,.5); }
        .friend-card .info { min-width: 0; flex: 1 1 auto; }
        .friend-card .nm { font-weight: 700; color: #0f172a; text-decoration: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: block; }
        .friend-card .nm:hover { color: #e60012; }
        .friend-card .sub { font-size: .72rem; color: #94a3b8; }
        .friend-actions { flex: 0 0 auto; display: flex; gap: .35rem; }
        .btn-follow { border: none; border-radius: 999px; padding: .3rem .8rem; font-size: .78rem; font-weight: 700; cursor: pointer; }
        .btn-follow.add { background: #e60012; color: #fff; }
        .btn-follow.rm { background: #eef2f7; color: #475569; }
        .btn-follow.ok { background: #16a34a; color: #fff; }
        .btn-follow.no { background: #fff; color: #b91c1c; border: 1px solid #fecaca; }
        .friends-empty { color: #94a3b8; font-size: .85rem; border: 1px dashed #d6deea; border-radius: 14px; padding: 1.2rem; text-align: center; }

        /* Código online + adicionar por código */
        .code-panel { display: grid; grid-template-columns: minmax(220px, 320px) 1fr; gap: .7rem; margin-bottom: 1.6rem; }
        @media (max-width: 640px) { .code-panel { grid-template-columns: 1fr; } }
        .code-box { border: 1px solid #e8edf4; border-radius: 14px; background: #fff; padding: .8rem .9rem; }
        .code-box .lbl { font-size: .68rem; text-transform: uppercase; letter-spacing: .14em; color: #94a3b8; font-weight: 800; margin-bottom: .35rem; }
        .code-val { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.18rem; font-weight: 800; color: #0f172a; letter-spacing: .02em; }
        .code-copy { border: none; background: #eef2f7; color: #475569; border-radius: 999px; padding: .25rem .7rem; font-size: .74rem; font-weight: 700; cursor: pointer; }
        .code-copy:hover { background: #e2e8f0; }
        .code-hint { font-size: .72rem; color: #94a3b8; margin-top: .45rem; }
        .code-form { display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; }
        .code-form input { flex: 1 1 200px; min-width: 0; border: 1px solid #e8edf4; border-radius: 999px; padding: .45rem .9rem; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .95rem; }
        .code-form input:focus { outline: none; border-color: #e60012; }
        .code-err { color: #b91c1c; font-size: .76rem; margin-top: .4rem; }

        /* Busca ao vivo */
        .search-wrap { position: relative; }
        .search-input { width: 100%; border: 1px solid #e8edf4; border-radius: 999px; padding: .5rem 1rem; font-size: .95rem; }
        .search-input:focus { outline: none; border-color: #e60012; }
        .search-drop { position: absolute; z-index: 40; left: .9rem; right: .9rem; top: calc(100% - .6rem); background: #fff; border: 1px solid #e8edf4; border-radius: 14px; box-shadow: 0 12px 30px rgba(15,23,42,.12); max-height: 320px; overflow-y: auto; }
        .search-row { display: flex; align-items: center; gap: .6rem; padding: .5rem .7rem; border-bottom: 1px solid #f1f5f9; }
        .search-row:last-child { border-bottom: none; }
        .search-row img { width: 34px; height: 34px; border-radius: 999px; object-fit: cover; background: #0f172a; }
        .search-row .nm { font-weight: 700; color: #0f172a; text-decoration: none; flex: 1 1 auto; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-size: .9rem; }
        .search-row .st { font-size: .72rem; color: #94a3b8; }
        .search-empty { padding: .7rem; font-size: .82rem; color: #94a3b8; text-align: center; }

        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .search-input { background: #0f141c; border-color: rgba(255,255,255,.08); color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .search-drop { background: #161b25; border-color: rgba(255,255,255,.1); box-shadow: 0 12px 30px rgba(0,0,0,.5); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .search-row { border-bottom-color: rgba(255,255,255,.06); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .search-row .nm { color: #eef2f7; }

        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .code-box { background: #161b25; border-color: rgba(255,255,255,.08); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .code-val { color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .code-copy { background: rgba(255,255,255,.08); color: #cbd5e1; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .code-form input { background: #0f141c; border-color: rgba(255,255,255,.08); color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .code-err { color: #fca5a5; }

        /* Tema escuro */
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .friends-head h1 { color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .friends-section > h2 .pill { background: rgba(255,255,255,.08); color: #aeb9c8; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .friend-card { background: #161b25; border-color: rgba(255,255,255,.08); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .friend-card .nm { color: #eef2f7; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .btn-follow.rm { background: rgba(255,255,255,.08); color: #cbd5e1; }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .btn-follow.no { background: transparent; color: #fca5a5; border-color: rgba(248,113,113,.4); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .friends-empty { border-color: rgba(255,255,255,.14); }
        :is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .friend-av .friend-online { border-color: #161b25; }
    </style>

    <div class="container py-3 friends-wrap">
        <div class="friends-head">
            <h1><i class="bi bi-people-fill text-danger me-2"></i>{{ __('Amigos') }}</h1>
            <a href="{{ route('posts.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-chat-square-text me-1"></i>{{ __('Ir ao mural') }}
            </a>
        </div>

        <div class="code-panel">
            <div class="code-box">
                <div class="lbl">{{ __('Seu código online') }}</div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="code-val" id="myFriendCode">{{ $myFriendCode ?? '—' }}</span>
                    @if($myFriendCode)
                        <button type="button" class="code-copy" id="copyCodeBtn"
                                data-code="{{ $myFriendCode }}">{{ __('Copiar') }}</button>
                    @endif
                </div>
                <div class="code-hint">{{ __('Passe este código para alguém te adicionar.') }}</div>
            </div>

            <div class="code-box">
                <div class="lbl">{{ __('Adicionar por código') }}</div>
                <form method="POST" action="{{ route('friends.add-code') }}" class="code-form">
                    @csrf
                    <input type="text" name="friend_code" inputmode="numeric" autocomplete="off"
                           placeholder="SW-0000-0000-0000" value="{{ old('friend_code') }}"
                           aria-label="{{ __('Código online') }}">
                    <button class="btn-follow add" type="submit">{{ __('Adicionar') }}</button>
                </form>
                @error('friend_code')
                    <div class="code-err">{{ $message }}</div>
                @enderror
                <div class="code-hint">{{ __('Perfis privados recebem uma solicitação em vez do follow direto.') }}</div>
            </div>
        </div>

        <div class="friends-section">
            <h2>{{ __('Adicionar amigos') }}</h2>
            <div class="code-box search-wrap">
                <input type="search" id="peopleSearch" autocomplete="off" class="search-input"
                       placeholder="{{ __('Buscar por nome (mín. 2 letras)') }}"
                       aria-label="{{ __('Buscar pessoas') }}">
                <div class="search-drop" id="peopleDrop" hidden></div>
                <div class="code-hint">
                    {{ __('Quem escolheu "só por código" não aparece aqui — peça o código online da pessoa.') }}
                </div>
            </div>
        </div>

        <div class="friends-section">
            <h2>{{ __('Quem pode te encontrar') }}</h2>
            <div class="code-box">
                <form method="POST" action="{{ route('friends.discovery') }}" class="d-flex flex-wrap align-items-center gap-3">
                    @csrf
                    <label class="d-flex align-items-center gap-2 mb-0" style="cursor:pointer;">
                        <input type="radio" name="social_discovery" value="searchable"
                               {{ $myDiscovery === 'searchable' ? 'checked' : '' }}>
                        <span>{{ __('Pesquisável') }}</span>
                    </label>
                    <label class="d-flex align-items-center gap-2 mb-0" style="cursor:pointer;">
                        <input type="radio" name="social_discovery" value="code_only"
                               {{ $myDiscovery === 'code_only' ? 'checked' : '' }}>
                        <span>{{ __('Só por código') }}</span>
                    </label>
                    <button class="btn-follow rm" type="submit">{{ __('Salvar') }}</button>
                </form>
                <div class="code-hint">
                    {{ __('Pesquisável: qualquer pessoa te acha pelo nome. Só por código: você some da busca e das sugestões, e só entra quem tiver o seu código online.') }}
                </div>
            </div>
        </div>

        @if($pendingRequests->isNotEmpty())
            <div class="friends-section">
                <h2>{{ __('Pedidos para te seguir') }} <span class="pill">{{ $pendingRequests->count() }}</span></h2>
                <div class="friend-grid">
                    @foreach($pendingRequests as $req)
                        @php($f = $req->follower)
                        @if($f)
                            <div class="friend-card">
                                <span class="friend-av">
                                    <img src="{{ $f->avatar_url ?? asset('assets/logo.png') }}" alt="{{ $f->name }}" onerror="this.src='{{ asset('assets/logo.png') }}'">
                                    @if(\App\Support\Presence::isOnline((int) $f->id))<span class="friend-online" title="{{ __('Online') }}"></span>@endif
                                </span>
                                <div class="info">
                                    <a class="nm" href="{{ route('player.profile', $f->id) }}">{{ $f->name }}</a>
                                    <div class="sub">{{ __('quer ser seu amigo') }}</div>
                                </div>
                                <div class="friend-actions">
                                    <form method="POST" action="{{ route('friends.accept', $req->id) }}">
                                        @csrf
                                        <button class="btn-follow ok" type="submit">{{ __('Aceitar') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('posts.follow-requests.destroy', [auth()->id(), $req->id]) }}">
                                        @csrf @method('DELETE')
                                        <button class="btn-follow no" type="submit">{{ __('Recusar') }}</button>
                                    </form>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        @endif

        <div class="friends-section">
            <h2>{{ __('Amigos') }} <span class="pill">{{ $friends->count() }}</span></h2>
            @if($friends->isNotEmpty())
                <div class="friend-grid">
                    @foreach($friends as $u)
                        <div class="friend-card">
                            <span class="friend-av">
                                <img src="{{ $u->avatar_url ?? asset('assets/logo.png') }}" alt="{{ $u->name }}" onerror="this.src='{{ asset('assets/logo.png') }}'">
                                @if(\App\Support\Presence::isOnline((int) $u->id))<span class="friend-online" title="{{ __('Online') }}"></span>@endif
                            </span>
                            <div class="info">
                                <a class="nm" href="{{ route('player.profile', $u->id) }}">{{ $u->name }}</a>
                                <div class="sub">{{ \App\Support\Presence::isOnline((int) $u->id) ? __('online agora') : __('amigos') }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="friends-empty">
                    {{ __('Você ainda não tem amigos. Busque pelo nome acima ou troque seu código online.') }}
                </div>
            @endif
        </div>

        @if($suggestions->isNotEmpty())
            <div class="friends-section">
                <h2>{{ __('Sugestões de amizade') }}</h2>
                <div class="friend-grid">
                    @foreach($suggestions as $u)
                        <div class="friend-card">
                            <span class="friend-av">
                                <img src="{{ $u->avatar_url ?? asset('assets/logo.png') }}" alt="{{ $u->name }}" onerror="this.src='{{ asset('assets/logo.png') }}'">
                                @if(\App\Support\Presence::isOnline((int) $u->id))<span class="friend-online" title="{{ __('Online') }}"></span>@endif
                            </span>
                            <div class="info">
                                <a class="nm" href="{{ route('player.profile', $u->id) }}">{{ $u->name }}</a>
                                <div class="sub">{{ trans_choice('{0}sem seguidores|{1}:count seguidor|[2,*]:count seguidores', (int) ($u->followers_count ?? 0), ['count' => (int) ($u->followers_count ?? 0)]) }}</div>
                            </div>
                            <div class="friend-actions">
                                <form method="POST" action="{{ route('friends.request', $u->id) }}">
                                    @csrf
                                    <button class="btn-follow add" type="submit">{{ __('Adicionar') }}</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <script>
        // Busca ao vivo: debounce de 250ms, uma requisição em voo por vez (aborta a anterior),
        // e o dropdown fecha ao clicar fora. O botão posta o pedido de amizade num form real
        // (CSRF + redirect de volta), sem fetch, pra manter o fluxo de flash message.
        (function () {
            const input = document.getElementById('peopleSearch');
            const drop = document.getElementById('peopleDrop');
            if (!input || !drop) return;

            const LBL = {
                friend: @json(__('amigos')),
                pending_out: @json(__('pedido enviado')),
                pending_in: @json(__('quer te adicionar')),
                add: @json(__('Adicionar')),
                none: @json(__('Ninguém encontrado.')),
            };
            const csrf = @json(csrf_token());
            const action = @json(route('friends.request', ['user' => '__ID__']));
            let timer = null, ctrl = null;

            const close = () => { drop.hidden = true; drop.innerHTML = ''; };

            const render = (rows) => {
                if (!rows.length) { drop.innerHTML = '<div class="search-empty">' + LBL.none + '</div>'; drop.hidden = false; return; }
                drop.innerHTML = rows.map((r) => {
                    const act = r.status === 'none'
                        ? '<form method="POST" action="' + action.replace('__ID__', r.id) + '">'
                          + '<input type="hidden" name="_token" value="' + csrf + '">'
                          + '<button class="btn-follow add" type="submit">' + LBL.add + '</button></form>'
                        : '<span class="st">' + (LBL[r.status] || '') + '</span>';
                    return '<div class="search-row">'
                        + '<img src="' + r.avatar + '" alt="">'
                        + '<a class="nm" href="' + r.url + '">' + r.name.replace(/[<>&]/g, '') + '</a>'
                        + act + '</div>';
                }).join('');
                drop.hidden = false;
            };

            input.addEventListener('input', function () {
                const q = this.value.trim();
                clearTimeout(timer);
                if (q.length < 2) { close(); return; }
                timer = setTimeout(() => {
                    if (ctrl) ctrl.abort();
                    ctrl = new AbortController();
                    fetch(@json(route('friends.search')) + '?q=' + encodeURIComponent(q), {
                        headers: { 'Accept': 'application/json' }, signal: ctrl.signal, credentials: 'same-origin',
                    })
                        .then((r) => r.json())
                        .then((j) => render(j.results || []))
                        .catch(() => {});
                }, 250);
            });

            document.addEventListener('click', (e) => {
                if (!drop.contains(e.target) && e.target !== input) close();
            });
        })();

        // Copiar o código online. navigator.clipboard exige contexto seguro; o fallback com
        // execCommand cobre http/webview antigo (o app e a Home do console abrem daqui).
        document.getElementById('copyCodeBtn')?.addEventListener('click', function () {
            const code = this.dataset.code || '';
            const done = () => { const t = this.textContent; this.textContent = '{{ __('Copiado!') }}'; setTimeout(() => (this.textContent = t), 1600); };
            if (navigator.clipboard?.writeText) {
                navigator.clipboard.writeText(code).then(done).catch(() => {});
                return;
            }
            const ta = document.createElement('textarea');
            ta.value = code; ta.setAttribute('readonly', ''); ta.style.position = 'absolute'; ta.style.left = '-9999px';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); done(); } catch (_) {}
            document.body.removeChild(ta);
        });
    </script>
@endsection
