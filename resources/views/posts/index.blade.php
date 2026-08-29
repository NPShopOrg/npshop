@extends('layouts.admin')

@section('title', 'NP Social')
@section('breadcrumb', __('Comunidade / Social Feed'))

@section('content')
    <div class="social-shell row g-4">
        <div class="col-12">
            <section class="social-hero">
                <div class="row g-4 align-items-center">
                    <div class="col-lg-7">
                        <span class="social-pill social-pill-primary">{{ __('Rede social interna') }}</span>
                        <h1 class="social-hero-title mt-3 mb-2">NP Social</h1>
                        <p class="social-hero-copy mb-0">{{ __('Feed infinito, creators, reposts, DMs, comentários vivos e espaço pronto para campanhas patrocinadas.') }}</p>
                    </div>
                    <div class="col-lg-5">
                        <div class="social-hero-stats">
                            <div>
                                <small>{{ __('Seguindo') }}</small>
                                <strong>{{ $followingCount }}</strong>
                            </div>
                            <div>
                                <small>{{ __('Seguidores') }}</small>
                                <strong>{{ $followersCount }}</strong>
                            </div>
                            <div>
                                <small>{{ __('Modo') }}</small>
                                <strong>{{ ucfirst($mode) }}</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <div class="col-xl-8">
            @if(!$hasPushSubscription)
                <section class="social-mobile-banner mb-3">
                    <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                        <div>
                            <span class="social-pill social-pill-warning">{{ __('Telefone') }}</span>
                            <h5 class="fw-bold mb-1 mt-2">{{ __('Ative notificações no celular') }}</h5>
                            <p class="text-muted mb-0">{{ __('Receba likes, respostas, reposts e mensagens como app nativo.') }}</p>
                        </div>
                        <div class="d-flex gap-2 flex-wrap">
                            <button class="btn btn-dark rounded-pill" type="button" onclick="window.NPS?.enableNativePush?.()">{{ __('Ativar push') }}</button>
                            <a class="btn btn-outline-dark rounded-pill" href="{{ route('notifications.index') }}">{{ __('Central') }}</a>
                        </div>
                    </div>
                </section>
            @endif

            <section class="social-create-bar mb-3">
                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                    <div>
                        <div class="small text-uppercase fw-bold text-muted">{{ __('Novo conteúdo') }}</div>
                        <h5 class="mb-1 fw-bold">{{ __('Publicar no feed') }}</h5>
                        <p class="text-muted mb-0">{{ __('Crie um post, anúncio ou atualização sem poluir o topo do mural.') }}</p>
                    </div>
                    <a class="social-create-trigger" href="{{ route('posts.create') }}" aria-label="{{ __('Novo post') }}">
                        <span class="social-create-trigger-plus">+</span>
                        <span class="social-create-trigger-label">{{ __('Novo post') }}</span>
                    </a>
                </div>
            </section>

            <section class="social-tabs mb-3">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <ul class="nav nav-pills social-pills">
                        @foreach(['all' => __('Todos'), 'following' => __('Seguindo'), 'for_you' => __('Para você'), 'discover' => __('Descobrir'), 'admin' => __('Oficial')] as $key => $label)
                            <li class="nav-item">
                                <a class="nav-link {{ $mode === $key ? 'active' : '' }}" href="{{ route('posts.index', array_merge(request()->except('page'), ['mode' => $key])) }}">{{ $label }}</a>
                            </li>
                        @endforeach
                    </ul>
                    <div class="d-flex gap-2 flex-wrap">
                        @if(in_array($mode, ['for_you', 'discover'], true))
                            <a class="btn btn-sm {{ !empty($includeSeen) ? 'btn-outline-secondary' : 'btn-outline-primary' }} rounded-pill"
                               href="{{ route('posts.index', array_merge(request()->except('page'), ['mode' => $mode, 'seen' => !empty($includeSeen) ? 0 : 1])) }}">
                                {{ !empty($includeSeen) ? __('Ocultar vistos') : __('Incluir vistos') }}
                            </a>
                        @endif
                        <a class="btn btn-sm social-create-mini-btn rounded-pill" href="{{ route('posts.create') }}">+ Post</a>
                        <a class="btn btn-sm btn-outline-dark rounded-pill" href="{{ route('inbox.index') }}">Inbox</a>
                    </div>
                </div>
            </section>

            <div id="social-feed-list">
                @include('posts.partials.feed_items', ['feedItems' => $feedItems])
            </div>

            <div class="text-center py-3 {{ $feed->hasMorePages() ? '' : 'd-none' }}" id="social-feed-loading">
                <div class="spinner-border spinner-border-sm text-dark" role="status"></div>
            </div>
            <div id="social-feed-sentinel" data-next-page="{{ $feed->nextPageUrl() ? $feed->nextPageUrl() . (str_contains($feed->nextPageUrl(), '?') ? '&' : '?') . 'fragment=1' : '' }}"></div>
            <div class="d-none">{{ $feed->links('pagination::bootstrap-5') }}</div>
        </div>

        <div class="col-xl-4">
            @if(auth()->user()?->isSuperAdmin() && !empty($adminSignalMetrics))
                <div class="card shadow-sm border-0 rounded-4 mb-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="fw-bold mb-0">{{ __('Sinais do Feed') }}</h5>
                            <a class="btn btn-sm btn-outline-dark rounded-pill" href="{{ route('admin.social.dashboard') }}">{{ __('Painel social') }}</a>
                        </div>
                        <div class="small text-muted mb-2">{{ __('Engajamento dos sinais usados em Para você e Descobrir.') }}</div>
                        <div class="d-flex justify-content-between small mb-1">
                            <span>Follow</span>
                            <strong>{{ (float) ($adminSignalMetrics['follow_interaction_rate'] ?? 0) }}%</strong>
                        </div>
                        <div class="d-flex justify-content-between small mb-1">
                            <span>Discovery</span>
                            <strong>{{ (float) ($adminSignalMetrics['discover_interaction_rate'] ?? 0) }}%</strong>
                        </div>
                        <hr>
                        <div class="small text-muted">Likes (follow/discovery): {{ (int) ($adminSignalMetrics['follow_likes'] ?? 0) }} / {{ (int) ($adminSignalMetrics['discover_likes'] ?? 0) }}</div>
                        <div class="small text-muted">Comentários (follow/discovery): {{ (int) ($adminSignalMetrics['follow_comments'] ?? 0) }} / {{ (int) ($adminSignalMetrics['discover_comments'] ?? 0) }}</div>
                        <div class="small text-muted">Total interações: {{ (int) ($adminSignalMetrics['total_interactions'] ?? 0) }}</div>
                    </div>
                </div>
            @endif

            <div class="card shadow-sm border-0 rounded-4 mb-3">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">{{ __('Mensagens') }}</h5>
                    <p class="text-muted small">{{ __('DMs e inbox já estão ligados via mensageiro interno. Isso cobre a camada privada da rede social.') }}</p>
                    <div class="d-grid gap-2">
                        <a class="btn btn-dark rounded-pill" href="{{ route('inbox.index') }}">{{ __('Abrir inbox') }}</a>
                        <a class="btn btn-outline-primary rounded-pill" href="{{ route('notifications.index') }}">{{ __('Ver notificações') }}</a>
                        @if(auth()->user()?->isSuperAdmin())
                            <a class="btn btn-outline-dark rounded-pill" href="{{ route('admin.social.dashboard') }}">{{ __('Abrir painel social') }}</a>
                        @endif
                    </div>
                </div>
            </div>

            @if(($pendingIncomingFollowRequests->count() ?? 0) > 0 || ($pendingOutgoingFollowRequests->count() ?? 0) > 0)
                <div class="card shadow-sm border-0 rounded-4 mb-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="fw-bold mb-0">{{ __('Privacidade Social') }}</h5>
                            <a class="btn btn-sm btn-outline-dark rounded-pill" href="{{ route('posts.user', ['user' => auth()->id()]) }}">{{ __('Meu perfil') }}</a>
                        </div>

                        @if(($pendingIncomingFollowRequests->count() ?? 0) > 0)
                            <div class="mb-3">
                                <div class="small text-muted mb-2">{{ __('Solicitações aguardando sua aprovação') }}</div>
                                <div class="d-flex flex-column gap-2">
                                    @foreach($pendingIncomingFollowRequests as $requestFollow)
                                        <div class="d-flex align-items-center justify-content-between gap-2 rounded-4 border p-2">
                                            <div class="d-flex align-items-center gap-2">
                                                <img src="{{ $requestFollow->follower->avatar_url }}" width="36" height="36" class="rounded-circle" alt="{{ $requestFollow->follower->name }}">
                                                <div>
                                                    <strong class="small">{{ $requestFollow->follower->name }}</strong>
                                                    <div class="text-muted small">{{ $requestFollow->created_at->diffForHumans() }}</div>
                                                </div>
                                            </div>
                                            <div class="d-flex gap-1">
                                                @if(Route::has('posts.follow-requests.approve') && Route::has('posts.follow-requests.destroy'))
                                                    <form action="{{ route('posts.follow-requests.approve', ['user' => auth()->user(), 'follow' => $requestFollow]) }}" method="POST">
                                                        @csrf
                                                        <button class="btn btn-sm btn-success rounded-pill" type="submit">{{ __('Aprovar') }}</button>
                                                    </form>
                                                    <form action="{{ route('posts.follow-requests.destroy', ['user' => auth()->user(), 'follow' => $requestFollow]) }}" method="POST">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="btn btn-sm btn-outline-danger rounded-pill" type="submit">{{ __('Recusar') }}</button>
                                                    </form>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if(($pendingOutgoingFollowRequests->count() ?? 0) > 0)
                            <div>
                                <div class="small text-muted mb-2">{{ __('Solicitações enviadas por você') }}</div>
                                <div class="d-flex flex-column gap-2">
                                    @foreach($pendingOutgoingFollowRequests as $requestFollow)
                                        <div class="d-flex align-items-center justify-content-between gap-2 rounded-4 border p-2">
                                            <div>
                                                <strong class="small">{{ $requestFollow->user->name }}</strong>
                                                <div class="text-muted small">{{ __('Aguardando aprovação') }}</div>
                                            </div>
                                            @if(Route::has('posts.follow-requests.destroy'))
                                                <form action="{{ route('posts.follow-requests.destroy', ['user' => $requestFollow->user, 'follow' => $requestFollow]) }}" method="POST">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="btn btn-sm btn-outline-warning rounded-pill" type="submit">{{ __('Cancelar') }}</button>
                                                </form>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card shadow-sm border-0 rounded-4 mb-3">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">{{ __('Sugestões para seguir') }}</h5>
                    <ul class="list-unstyled mb-0">
                        @forelse($suggestedUsers as $user)
                            <li class="d-flex align-items-center justify-content-between mb-3">
                                <div class="d-flex gap-2 align-items-center">
                                    <img src="{{ $user->avatar_url }}" width="44" height="44" class="rounded-circle" alt="{{ $user->name }}">
                                    <div>
                                        <strong>{{ $user->name }}</strong>
                                        @include('partials.user_badges', ['user' => $user, 'limit' => 1, 'size' => 'sm', 'primaryOnly' => true])
                                        <p class="text-muted small mb-0">
                                            {{ $user->type }}
                                            @if($user->social_profile_private)
                                                · <i class="fas fa-lock"></i> {{ __('privado') }}
                                            @endif
                                        </p>
                                    </div>
                                </div>
                                <form action="{{ route('posts.follow', $user) }}" method="POST">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-primary rounded-pill" type="submit">
                                        {{ $user->social_profile_private ? __('Solicitar') : __('Seguir') }}
                                    </button>
                                </form>
                            </li>
                        @empty
                            <li><p class="text-muted small mb-0">{{ __('Sem sugestões no momento.') }}</p></li>
                        @endforelse
                    </ul>
                </div>
            </div>

            <div class="card shadow-sm border-0 rounded-4 mb-3">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">{{ __('Ranking Social (7 dias)') }}</h5>
                    <ul class="list-unstyled mb-0">
                        @forelse(($topSocialUsersWeek ?? collect()) as $i => $user)
                            <li class="d-flex align-items-center justify-content-between mb-3">
                                <div class="d-flex gap-2 align-items-center">
                                    <span class="badge bg-primary">#{{ $i + 1 }}</span>
                                    <img src="{{ $user->avatar_url }}" width="36" height="36" class="rounded-circle" alt="{{ $user->name }}">
                                    <div>
                                        <strong>{{ $user->name }}</strong>
                                        @include('partials.user_badges', ['user' => $user, 'limit' => 1, 'size' => 'sm', 'primaryOnly' => true])
                                        <div class="text-muted small">
                                            {{ (int)($user->week_posts_count ?? 0) }} posts ·
                                            {{ (int)($user->week_likes_received ?? 0) }} likes ·
                                            {{ (int)($user->week_comments_received ?? 0) }} comentários
                                        </div>
                                    </div>
                                </div>
                                <a class="btn btn-sm btn-outline-secondary rounded-pill" href="{{ route('posts.user', ['user' => $user->id]) }}">{{ __('Ver') }}</a>
                            </li>
                        @empty
                            <li><p class="text-muted small mb-0">{{ __('Sem pontuação social nesta semana.') }}</p></li>
                        @endforelse
                    </ul>
                </div>
            </div>

            <div class="card shadow-sm border-0 rounded-4 mb-3">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">{{ __('Top Badges da Semana') }}</h5>
                    <ul class="list-unstyled mb-0">
                        @forelse(($topBadgeUsersWeek ?? collect()) as $i => $user)
                            <li class="d-flex align-items-center justify-content-between mb-3">
                                <div class="d-flex gap-2 align-items-center">
                                    <span class="badge bg-dark">#{{ $i + 1 }}</span>
                                    <img src="{{ $user->avatar_url }}" width="36" height="36" class="rounded-circle" alt="{{ $user->name }}">
                                    <div>
                                        <strong>{{ $user->name }}</strong>
                                        @include('partials.user_badges', ['user' => $user, 'limit' => 1, 'size' => 'sm', 'primaryOnly' => true])
                                        <div class="text-muted small">{{ (int)($user->week_badges_count ?? 0) }} badges · {{ (int)($user->week_badges_score ?? 0) }} pts</div>
                                    </div>
                                </div>
                                <a class="btn btn-sm btn-outline-secondary rounded-pill" href="{{ route('posts.user', ['user' => $user->id]) }}">{{ __('Ver') }}</a>
                            </li>
                        @empty
                            <li><p class="text-muted small mb-0">{{ __('Sem movimentação de badges nesta semana.') }}</p></li>
                        @endforelse
                    </ul>
                </div>
            </div>

            <div class="card shadow-sm border-0 rounded-4">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">{{ __('Posts em destaque') }}</h5>
                    @foreach($topLiked as $post)
                        <div class="mb-3">
                            <a class="small d-block fw-bold text-decoration-none" href="{{ route('posts.show', $post) }}">{{ \Illuminate\Support\Str::limit($post->title, 40) }}</a>
                            <p class="text-muted small mb-1">{{ \Illuminate\Support\Str::limit($post->body, 60) }}</p>
                            <div class="d-flex justify-content-between small text-muted">
                                <span><i class="fas fa-heart text-danger"></i> {{ $post->like_count }}</span>
                                <span>{{ $post->user->name }} @include('partials.user_badges', ['user' => $post->user, 'limit' => 1, 'size' => 'sm', 'primaryOnly' => true])</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="social-mobile-dock d-xl-none">
        <a href="{{ route('posts.index') }}" class="{{ request()->routeIs('posts.index') ? 'active' : '' }}">
            <i class="fas fa-house"></i>
            <span>Feed</span>
        </a>
        <a href="{{ route('inbox.index') }}">
            <i class="fas fa-paper-plane"></i>
            <span>Inbox</span>
        </a>
        <a href="{{ route('notifications.index') }}">
            <i class="fas fa-bell"></i>
            <span>{{ __('Alertas') }}</span>
        </a>
        <a href="{{ route('posts.create') }}">
            <i class="fas fa-plus"></i>
            <span>{{ __('Postar') }}</span>
        </a>
    </div>

@endsection

@push('styles')
    <style>
        .social-shell {
            --social-bg: linear-gradient(180deg, #f4f6fb 0%, #fbfcfe 48%, #eef2f7 100%);
            --social-stroke: rgba(15, 23, 42, 0.08);
            --social-card: rgba(255, 255, 255, 0.98);
            --social-shadow: 0 18px 40px rgba(15, 23, 42, 0.07);
            --social-copy: #334155;
            --social-red: #d71920;
            --social-red-dark: #b40f17;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-shell {
            --social-bg: linear-gradient(180deg, #172233 0%, #1b283a 48%, #142031 100%);
            --social-stroke: rgba(148, 163, 184, 0.18);
            --social-card: rgba(22, 31, 45, 0.98);
            --social-shadow: 0 20px 44px rgba(0, 0, 0, 0.24);
            --social-copy: #c7d4e5;
        }

        .social-hero,
        .social-create-bar,
        .social-tabs,
        .social-mobile-banner {
            background: var(--social-bg);
            border: 1px solid var(--social-stroke);
            border-radius: 28px;
            box-shadow: var(--social-shadow);
            padding: 1.5rem;
        }

        .social-create-bar {
            border-style: dashed;
        }

        .social-create-trigger {
            border: 0;
            background: var(--social-red);
            color: #fff;
            border-radius: 999px;
            padding: 0.7rem 1.15rem 0.7rem 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 0.7rem;
            font-weight: 700;
            box-shadow: 0 16px 30px rgba(215, 25, 32, 0.25);
        }

        .social-create-trigger:hover,
        .social-submit-btn:hover,
        .social-submit-btn:focus,
        .social-submit-btn:active,
        .social-create-mini-btn:hover {
            background: var(--social-red-dark) !important;
            color: #fff !important;
            border-color: var(--social-red-dark) !important;
        }

        .social-create-trigger-plus {
            width: 2.25rem;
            height: 2.25rem;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.16);
            font-size: 1.45rem;
            line-height: 1;
        }

        .social-create-trigger-label {
            white-space: nowrap;
        }

        .social-create-mini-btn,
        .social-submit-btn {
            background: var(--social-red) !important;
            color: #fff !important;
            border: 1px solid var(--social-red) !important;
        }

        .social-submit-btn:disabled {
            background: var(--social-red) !important;
            color: #fff !important;
            border-color: var(--social-red) !important;
            opacity: 0.85;
        }

        .social-submit-btn-block {
            font-size: 1rem;
            font-weight: 800;
            letter-spacing: 0.01em;
            box-shadow: 0 16px 30px rgba(215, 25, 32, 0.2);
        }

        .social-create-modal {
            border: 0;
            border-radius: 28px;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.18);
        }

        .social-upload-block {
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 22px;
            padding: 1rem;
            background: rgba(248, 250, 252, 0.65);
        }

        .social-upload-block-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 0.9rem;
            flex-wrap: wrap;
        }

        .social-dropzone {
            border: 1.5px dashed rgba(15, 23, 42, 0.18);
            border-radius: 22px;
            background: #fff;
            min-height: 12rem;
            padding: 1rem;
            cursor: pointer;
            transition: border-color .18s ease, background-color .18s ease, transform .18s ease;
        }

        .social-dropzone:hover,
        .social-dropzone.is-dragover {
            border-color: rgba(215, 25, 32, 0.38);
            background: rgba(255, 248, 248, 0.98);
            transform: translateY(-1px);
        }

        .social-dropzone-empty {
            min-height: 9.5rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            gap: 0.45rem;
            color: #64748b;
        }

        .social-dropzone-empty i {
            font-size: 1.5rem;
            color: var(--social-red);
        }

        .social-primary-crop-shell {
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
        }

        .social-primary-crop-stage {
            width: 100%;
            min-height: 20rem;
            max-height: 28rem;
            overflow: hidden;
            border-radius: 18px;
            background: #edf2f7;
        }

        .social-primary-crop-stage img {
            display: block;
            max-width: 100%;
        }

        .social-primary-toolbar {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .social-gallery-preview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
            gap: 0.8rem;
        }

        .social-gallery-card {
            position: relative;
            border-radius: 18px;
            overflow: hidden;
            border: 1px solid rgba(15, 23, 42, 0.08);
            background: #f8fafc;
            aspect-ratio: 1 / 1;
        }

        .social-gallery-card img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .social-gallery-remove {
            position: absolute;
            top: 0.45rem;
            right: 0.45rem;
            width: 1.85rem;
            height: 1.85rem;
            border-radius: 999px;
            border: 0;
            background: rgba(15, 23, 42, 0.74);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .cropper-view-box,
        .cropper-face {
            border-radius: 18px;
        }

        .cropper-line,
        .cropper-point {
            background-color: var(--social-red);
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .modal-header,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .modal-body,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .modal-footer {
            background: var(--nps-theme-surface) !important;
            border-color: var(--nps-theme-border) !important;
            color: var(--nps-theme-text) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .modal-title,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .form-label,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .fw-semibold,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .fw-bold {
            color: var(--nps-theme-text) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .text-muted,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .small.text-muted,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .form-check-label {
            color: var(--nps-theme-text-soft) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-upload-block {
            background: linear-gradient(180deg, var(--nps-theme-surface-soft) 0%, #1a2637 100%) !important;
            border-color: var(--nps-theme-border) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-dropzone {
            background: #101926 !important;
            border-color: rgba(148, 163, 184, 0.22) !important;
            color: var(--nps-theme-text) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-dropzone:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-dropzone.is-dragover {
            background: #162234 !important;
            border-color: rgba(215, 25, 32, 0.5) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-dropzone-empty {
            color: var(--nps-theme-text-soft) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-primary-crop-stage,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-gallery-card {
            background: #101926 !important;
            border-color: var(--nps-theme-border) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-gallery-remove {
            background: rgba(2, 6, 23, 0.78) !important;
            color: #fff !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-crop-action,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-format-insert,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-primary-upload-trigger,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-primary-remove-trigger,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-gallery-trigger {
            background: var(--nps-theme-surface-soft) !important;
            border-color: var(--nps-theme-border) !important;
            color: var(--nps-theme-text) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-crop-action:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-format-insert:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-primary-upload-trigger:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-primary-remove-trigger:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-gallery-trigger:hover {
            background: var(--nps-theme-surface-strong) !important;
            color: #fff !important;
        }

        .social-submit-btn-primary,
        .social-submit-btn-primary:hover,
        .social-submit-btn-primary:focus,
        .social-submit-btn-primary:active,
        .social-submit-btn-primary:disabled,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:focus,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:active,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:disabled {
            background: var(--social-red) !important;
            color: #fff !important;
            border-color: var(--social-red) !important;
            background-image: none !important;
            --bs-btn-bg: var(--social-red) !important;
            --bs-btn-border-color: var(--social-red) !important;
            --bs-btn-color: #fff !important;
            --bs-btn-hover-bg: var(--social-red-dark) !important;
            --bs-btn-hover-border-color: var(--social-red-dark) !important;
            --bs-btn-hover-color: #fff !important;
            --bs-btn-active-bg: var(--social-red-dark) !important;
            --bs-btn-active-border-color: var(--social-red-dark) !important;
            --bs-btn-active-color: #fff !important;
        }

        .social-submit-btn-primary:hover,
        .social-submit-btn-primary:focus,
        .social-submit-btn-primary:active,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:hover,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:focus,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-modal .social-submit-btn-primary:active {
            background: var(--social-red-dark) !important;
            border-color: var(--social-red-dark) !important;
        }

        .social-hero-title {
            font-size: clamp(2rem, 4vw, 3.4rem);
            letter-spacing: -0.04em;
        }

        .social-hero-copy {
            color: var(--social-copy);
            max-width: 50rem;
        }

        .social-hero-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.9rem;
        }

        .social-hero-stats div,
        .social-card,
        .social-ad-card {
            background: var(--social-card);
            border: 1px solid var(--social-stroke);
            box-shadow: var(--social-shadow);
            border-radius: 26px;
        }

        .social-hero-stats div {
            padding: 1rem;
        }

        .social-hero-stats small {
            display: block;
            color: #64748b;
            margin-bottom: 0.35rem;
        }

        .social-hero-stats strong {
            font-size: 1.35rem;
        }

        .social-card,
        .social-ad-card {
            padding: 1rem;
            position: relative;
        }

        .social-card {
            border-radius: 30px;
            border-color: rgba(15, 23, 42, 0.09);
            box-shadow: 0 14px 30px rgba(15, 23, 42, 0.06);
        }

        #social-feed-list {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .social-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.35rem 0.75rem;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .social-pill-primary { background: #dbeafe; color: #1d4ed8; }
        .social-pill-warning { background: #fef3c7; color: #92400e; }
        .social-pill-danger { background: #fee2e2; color: #b91c1c; }
        .social-pill-muted { background: #e2e8f0; color: #475569; }

        .social-pills .nav-link {
            border-radius: 999px;
            color: #334155;
        }

        .social-pills .nav-link.active {
            background: #111827;
            color: #fff;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-hero,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-bar,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-tabs,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-mobile-banner,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-hero-stats div {
            background: var(--social-bg) !important;
            border-color: var(--social-stroke) !important;
            color: #ecf3ff !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-hero-title,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-hero-stats strong,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-tabs h1,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-tabs h2,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-tabs h3,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-tabs h4,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-tabs h5,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-bar h5,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-mobile-banner h5 {
            color: #f8fbff !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-hero-copy,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-hero-stats small,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-bar .text-muted,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-create-bar .small.text-muted,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-mobile-banner .text-muted,
        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-mobile-banner .small.text-muted {
            color: #b8c6d9 !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pill-primary {
            background: rgba(59, 130, 246, 0.16) !important;
            color: #93c5fd !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pill-warning {
            background: rgba(245, 158, 11, 0.16) !important;
            color: #fcd34d !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pill-danger {
            background: rgba(239, 68, 68, 0.16) !important;
            color: #fca5a5 !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pill-muted {
            background: rgba(148, 163, 184, 0.16) !important;
            color: #cbd5e1 !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pills .nav-link {
            background: transparent !important;
            color: #cbd5e1 !important;
            border: 1px solid transparent;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pills .nav-link:hover {
            background: rgba(148, 163, 184, 0.08) !important;
            color: #f8fbff !important;
            border-color: rgba(148, 163, 184, 0.18) !important;
        }

        body:is([data-theme="dark"], .dark, [data-bs-theme="dark"]) .social-pills .nav-link.active {
            background: #e11d2e !important;
            color: #fff !important;
            box-shadow: 0 10px 22px rgba(225, 29, 46, 0.24);
        }

        .social-avatar {
            object-fit: cover;
            border: 2px solid rgba(255, 255, 255, 0.9);
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.12);
        }

        .social-media {
            max-height: 290px;
            object-fit: cover;
            border: 1px solid rgba(15, 23, 42, 0.08);
        }

        .social-post-body,
        .social-post-body p {
            color: var(--social-copy);
            font-size: 0.96rem;
            line-height: 1.55;
        }

        .social-post-body.is-collapsed {
            display: -webkit-box;
            -webkit-line-clamp: 4;
            -webkit-box-orient: vertical;
            overflow: hidden;
            position: relative;
        }

        .social-post-body.is-expanded {
            display: block;
        }

        .social-post-body p:last-child {
            margin-bottom: 0;
        }

        .social-post-title {
            font-size: 1.02rem;
            line-height: 1.35;
            letter-spacing: -0.01em;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .social-post-body-feed {
            max-width: 100%;
        }

        .social-post-body-feed p,
        .social-post-body-quote p {
            margin-bottom: 0.45rem;
        }

        .social-post-body-feed,
        .social-post-body-quote {
            white-space: normal;
            word-break: break-word;
        }

        .social-post-body h1,
        .social-post-body h2,
        .social-post-body h3,
        .social-comment-body h1,
        .social-comment-body h2,
        .social-comment-body h3 {
            font-size: 0.98rem;
            line-height: 1.35;
            margin: 0.45rem 0 0.35rem;
            font-weight: 700;
        }

        .social-post-body blockquote,
        .social-comment-body blockquote {
            border-left: 3px solid #cbd5e1;
            padding-left: 0.7rem;
            color: #475569;
            margin: 0.55rem 0;
            font-size: 0.93rem;
        }

        .social-post-body code,
        .social-comment-body code {
            background: #e2e8f0;
            color: #0f172a;
            padding: 0.12rem 0.36rem;
            border-radius: 0.4rem;
            font-size: 0.87em;
        }

        .social-post-body pre,
        .social-comment-body pre {
            background: #0f172a;
            color: #f8fafc;
            padding: 0.75rem;
            border-radius: 1rem;
            overflow: auto;
            font-size: 0.84rem;
        }

        .social-post-body ul,
        .social-post-body ol {
            margin-bottom: 0.5rem;
            padding-left: 1.1rem;
        }

        .social-post-body li {
            margin-bottom: 0.15rem;
        }

        .social-stats-row {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            color: #64748b;
            font-size: 0.87rem;
            align-items: center;
            padding-top: 0.9rem;
            border-top: 1px solid rgba(15, 23, 42, 0.07);
        }

        .social-thread-link {
            color: #0f172a;
            font-weight: 600;
            text-decoration: none;
        }

        .social-thread-link:hover {
            text-decoration: underline;
        }

        .social-actions-row {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            flex-wrap: wrap;
        }

        .social-actions-row form {
            margin: 0;
        }

        .social-action-icon {
            width: 2.35rem;
            height: 2.35rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            border: 1px solid rgba(15, 23, 42, 0.12);
            background: #fff;
            color: #475569;
            text-decoration: none;
            transition: transform 0.15s ease, border-color 0.15s ease, color 0.15s ease, background 0.15s ease;
        }

        .social-action-icon:hover {
            color: #0f172a;
            border-color: rgba(15, 23, 42, 0.22);
            transform: translateY(-1px);
        }

        .social-action-icon.is-active.is-like {
            color: #dc2626;
            border-color: rgba(220, 38, 38, 0.18);
            background: rgba(254, 242, 242, 0.95);
        }

        .social-action-icon.is-disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .social-inline-form textarea,
        .social-inline-form input {
            border-radius: 18px;
        }

        .social-quote-card {
            border: 1px solid rgba(15, 23, 42, 0.08);
            background: linear-gradient(180deg, rgba(248, 250, 252, 0.95), rgba(241, 245, 249, 0.95));
            border-radius: 22px;
            padding: 0.85rem;
        }

        .social-quote-title {
            font-size: 0.94rem;
            line-height: 1.35;
        }

        .social-comment {
            background: rgba(248, 250, 252, 0.95);
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 18px;
            padding: 0.85rem;
        }

        .social-mobile-dock {
            position: sticky;
            bottom: calc(12px + env(safe-area-inset-bottom, 0px));
            z-index: 30;
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.55rem;
            margin-top: 1rem;
            padding: 0.75rem;
            background: rgba(255, 255, 255, 0.94);
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 22px;
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.12);
            backdrop-filter: blur(14px);
        }

        .social-mobile-dock a,
        .social-mobile-dock button {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 0.25rem;
            min-height: 56px;
            border: 0;
            background: transparent;
            color: #475569;
            text-decoration: none;
            border-radius: 16px;
            font-size: 0.78rem;
        }

        .social-mobile-dock a.active,
        .social-mobile-dock a:hover,
        .social-mobile-dock button:hover {
            background: rgba(17, 24, 39, 0.08);
            color: #111827;
        }

        .social-mobile-dock button {
            color: var(--social-red);
        }

        @media (max-width: 767px) {
            .social-hero-stats {
                grid-template-columns: 1fr;
            }

            .social-create-trigger {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
@endpush

@push('script-page')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const sentinel = document.getElementById('social-feed-sentinel');
            const list = document.getElementById('social-feed-list');
            const loading = document.getElementById('social-feed-loading');

            if (!sentinel || !list) {
                return;
            }

            let nextPage = sentinel.dataset.nextPage || '';
            let busy = false;

            const io = new IntersectionObserver(async (entries) => {
                const entry = entries[0];
                if (!entry?.isIntersecting || busy || !nextPage) {
                    return;
                }

                busy = true;
                loading?.classList.remove('d-none');

                try {
                    const response = await fetch(nextPage, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        }
                    });

                    if (!response.ok) {
                        throw new Error('feed');
                    }

                    const data = await response.json();
                    if (data.html) {
                        list.insertAdjacentHTML('beforeend', data.html);
                    }

                    nextPage = data.next_page_url
                        ? data.next_page_url + (data.next_page_url.includes('?') ? '&' : '?') + 'fragment=1'
                        : '';

                    if (!nextPage) {
                        io.disconnect();
                        sentinel.remove();
                    } else {
                        sentinel.dataset.nextPage = nextPage;
                    }
                } catch (error) {
                    io.disconnect();
                } finally {
                    busy = false;
                    loading?.classList.add('d-none');
                }
            }, {
                rootMargin: '600px 0px 600px 0px'
            });

            io.observe(sentinel);
        });
    </script>
@endpush
