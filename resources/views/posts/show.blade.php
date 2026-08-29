@extends('layouts.admin')

@section('title', __('Post do mural'))
@section('breadcrumb', __('Comunidade / Discussão'))

@section('content')
    @php
        $viewer = auth()->user();
        $canSendDm = $post->user->canReceiveDirectMessagesFrom($viewer);
        $canSeeDirectContact = $post->user->canShareDirectContactWith($viewer);
        $liked = $post->likes->contains('user_id', auth()->id());
        $rootComments = $post->comments;
        $replyCount = $rootComments->sum(fn ($comment) => $comment->replies->count());
        $participants = collect([$post->user_id])
            ->merge($rootComments->pluck('user_id'))
            ->merge($rootComments->flatMap(fn ($comment) => $comment->replies->pluck('user_id')))
            ->filter()
            ->unique()
            ->count();
    @endphp

    <div class="discussion-layout row g-4">
        <div class="col-xl-8">
            <section class="discussion-hero mb-4">
                <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                    <div>
                        <div class="d-flex gap-2 flex-wrap mb-2">
                            <span class="badge {{ $post->is_public ? 'bg-success' : 'bg-secondary' }}">{{ $post->is_public ? __('Publico') : __('Privado') }}</span>
                            @if($post->is_announcement)
                                <span class="badge bg-warning text-dark">{{ __('Anuncio') }}</span>
                            @endif
                            @if($post->is_admin_broadcast)
                                <span class="badge bg-danger">{{ __('Anuncio oficial') }}</span>
                            @endif
                        </div>
                        <h1 class="discussion-title mb-2">{{ $post->title }}</h1>
                        <div class="discussion-meta">
                            <a class="text-decoration-none" href="{{ route('posts.user', ['user' => $post->user->id]) }}">{{ $post->user->name }}</a>
                            @include('partials.user_badges', ['user' => $post->user, 'limit' => 1, 'size' => 'sm', 'primaryOnly' => true])
                            <span>· {{ $post->created_at->format('d/m/Y H:i') }}</span>
                            <span>· {{ $participants }} {{ __('participante(s)') }}</span>
                        </div>
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="{{ url()->previous() }}" class="btn btn-outline-secondary btn-sm rounded-pill">{{ __('Voltar') }}</a>
                        <a href="{{ route('posts.index') }}" class="btn btn-outline-primary btn-sm rounded-pill">{{ __('Feed') }}</a>
                    </div>
                </div>
            </section>

            <article class="discussion-topic card border-0 shadow-sm mb-4">
                <div class="card-body p-4 p-lg-5">
                    <div class="d-flex align-items-start gap-3 mb-4">
                        <img src="{{ $post->user->avatar_url }}" width="56" height="56" class="rounded-circle discussion-avatar" alt="{{ $post->user->name }}">
                        <div class="flex-grow-1">
                            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                <strong>{{ $post->user->name }}</strong>
                                @include('partials.user_badges', ['user' => $post->user, 'limit' => 1, 'size' => 'sm', 'primaryOnly' => true])
                                <span class="text-muted small">{{ __('Post principal') }}</span>
                            </div>
                            <div class="discussion-body">{!! $post->formatted_body_html !!}</div>
                        </div>
                    </div>

                    @if($post->mediaItems->count() > 0)
                        <div class="discussion-media-grid mb-4">
                            @foreach($post->mediaItems as $mediaItem)
                                <img src="{{ $mediaItem->url }}" class="img-fluid rounded-4 w-100 discussion-media" alt="{{ __('imagem do post') }}" loading="lazy">
                            @endforeach
                        </div>
                    @elseif($post->media_url)
                        <div class="mb-4">
                            <img src="{{ $post->media_url }}" class="img-fluid rounded-4 w-100 discussion-media" alt="{{ __('imagem do post') }}" loading="lazy">
                        </div>
                    @endif

                    <div class="discussion-actions">
                        <form action="{{ route('posts.like', $post) }}" method="POST">
                            @csrf
                            <button class="btn btn-sm rounded-pill {{ $liked ? 'btn-danger' : 'btn-outline-secondary' }}" type="submit">
                                <i class="fas fa-heart me-1"></i>{{ $liked ? __('Remover curtida') : __('Curtir') }}
                            </button>
                        </form>
                        <form action="{{ route('posts.repost', $post) }}" method="POST">
                            @csrf
                            <button class="btn btn-sm btn-outline-success rounded-pill" type="submit">
                                <i class="fas fa-retweet me-1"></i>{{ __('Compartilhar') }}
                            </button>
                        </form>
                        @if($canSendDm)
                            <a href="{{ route('inbox.show', $post->user) }}" class="btn btn-sm btn-outline-dark rounded-pill">
                                <i class="fas fa-paper-plane me-1"></i>DM
                            </a>
                        @endif
                        @if($canSeeDirectContact && $post->user->phone_url)
                            <a href="{{ $post->user->phone_url }}" class="btn btn-sm btn-outline-secondary rounded-pill">
                                <i class="fas fa-phone me-1"></i>{{ __('Ligar') }}
                            </a>
                        @endif
                        @if($canSeeDirectContact && $post->user->whatsapp_url)
                            <a href="{{ $post->user->whatsapp_url }}" class="btn btn-sm btn-outline-success rounded-pill" target="_blank" rel="noopener">
                                <i class="fab fa-whatsapp me-1"></i>WhatsApp
                            </a>
                        @endif
                        <a href="#nova-resposta" class="btn btn-sm btn-primary rounded-pill">
                            <i class="fas fa-reply me-1"></i>{{ __('Responder') }}
                        </a>
                        @if($canManageAnnouncement)
                            <form action="{{ route('posts.announcement', $post) }}" method="POST">
                                @csrf
                                <button class="btn btn-sm {{ $post->is_announcement ? 'btn-outline-warning' : 'btn-warning text-dark' }} rounded-pill" type="submit">
                                    <i class="fas fa-bullhorn me-1"></i>{{ $post->is_announcement ? __('Remover anuncio') : __('Converter em anuncio') }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </article>

            @if($canEdit)
                <div class="card border-0 shadow-sm mb-4" id="editar-post">
                    <div class="card-body">
                        <h5 class="fw-bold mb-3">{{ __('Editar tópico') }}</h5>
                        <form action="{{ route('posts.update', $post) }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            @method('PATCH')
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label">{{ __('Titulo') }}</label>
                                    <input type="text" name="title" class="form-control" maxlength="120" value="{{ old('title', $post->title) }}" required>
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label">{{ __('Texto') }}</label>
                                    <textarea name="body" rows="7" class="form-control" maxlength="2000" required>{{ old('body', $post->body) }}</textarea>
                                    <small class="text-muted">{{ __('Aceita Markdown + menções por') }} <code>&#64;username</code>.</small>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">{{ __('Nova imagem') }}</label>
                                    <input type="file" name="media" class="form-control" accept="image/*">
                                    <input type="file" name="media_files[]" class="form-control mt-1" accept="image/*" multiple>
                                    @if($post->media_url || $post->mediaItems->count() > 0)
                                        <div class="form-check mt-2">
                                            <input class="form-check-input" type="checkbox" name="remove_media" id="remove_media" value="1">
                                            <label class="form-check-label" for="remove_media">{{ __('Remover imagem atual') }}</label>
                                        </div>
                                    @endif
                                </div>
                                <div class="col-md-3">
                                    <input type="hidden" name="is_public" value="0">
                                    <div class="form-check form-switch mt-2">
                                        <input class="form-check-input" type="checkbox" id="is_public" name="is_public" value="1" {{ old('is_public', $post->is_public) ? 'checked' : '' }}>
                                        <label class="form-check-label" for="is_public">{{ __('Publico') }}</label>
                                    </div>
                                </div>
                                @if($canManageAnnouncement)
                                    <div class="col-md-3">
                                        <input type="hidden" name="is_announcement" value="0">
                                        <div class="form-check form-switch mt-2">
                                            <input class="form-check-input" type="checkbox" id="is_announcement" name="is_announcement" value="1" {{ old('is_announcement', $post->is_announcement) ? 'checked' : '' }}>
                                            <label class="form-check-label" for="is_announcement">{{ __('Anuncio') }}</label>
                                        </div>
                                    </div>
                                @endif
                                <div class="col-12 text-end">
                                    <button class="btn btn-primary rounded-pill px-4" type="submit">{{ __('Salvar alteracoes') }}</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            <section class="card border-0 shadow-sm" id="discussao">
                <div class="card-body p-4 p-lg-5">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
                        <div>
                            <h5 class="fw-bold mb-1">{{ __('Discussão') }}</h5>
                            <div class="text-muted small">{{ $rootComments->count() }} {{ __('comentário(s) principais') }} · {{ $replyCount }} {{ __('resposta(s)') }}</div>
                        </div>
                        <a href="#nova-resposta" class="btn btn-sm btn-outline-primary rounded-pill">{{ __('Ir para resposta') }}</a>
                    </div>

                    <div class="discussion-thread">
                        @forelse($rootComments as $comment)
                            @include('posts.partials.comment_thread', ['post' => $post, 'comment' => $comment, 'depth' => 0, 'maxDepth' => 3])
                        @empty
                            <div class="discussion-empty">
                                <strong>{{ __('Ainda sem respostas') }}</strong>
                                <span>{{ __('Abra a discussão com a primeira resposta e puxe o tópico para o formato fórum.') }}</span>
                            </div>
                        @endforelse
                    </div>

                    <div class="discussion-reply-box mt-4" id="nova-resposta">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                            <div>
                                <h6 class="fw-bold mb-1">{{ __('Responder ao tópico') }}</h6>
                                <div class="small text-muted">{{ __('Use Markdown leve para deixar a discussão mais organizada.') }}</div>
                            </div>
                        </div>

                        <form action="{{ route('posts.comment', $post) }}" method="POST" class="discussion-reply-form">
                            @csrf
                            <div class="d-flex gap-1 flex-wrap mb-2">
                                <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="topic-reply-body" data-wrap="**">{{ __('Negrito') }}</button>
                                <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="topic-reply-body" data-wrap="_">{{ __('Itálico') }}</button>
                                <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="topic-reply-body" data-prefix="## ">{{ __('Título') }}</button>
                                <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="topic-reply-body" data-prefix="- ">{{ __('Lista') }}</button>
                                <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="topic-reply-body" data-prefix="> ">{{ __('Citação') }}</button>
                                <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="topic-reply-body" data-wrap="`">{{ __('Código') }}</button>
                            </div>
                            <textarea id="topic-reply-body" name="body" class="form-control" rows="4" placeholder="{{ __('Comente algo... use &#64;username') }}" required maxlength="800"></textarea>
                            <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
                                <div class="small text-muted">{{ __('As respostas aparecem encadeadas logo abaixo.') }}</div>
                                <button class="btn btn-primary rounded-pill px-4" type="submit">{{ __('Publicar resposta') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </section>
        </div>

        <div class="col-xl-4">
            <aside class="discussion-sidebar">
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body">
                        <h6 class="fw-bold mb-3">{{ __('Resumo do tópico') }}</h6>
                        <div class="discussion-stat-list">
                            <div><span>{{ __('Curtidas') }}</span><strong>{{ $post->like_count }}</strong></div>
                            <div><span>{{ __('Comentários') }}</span><strong>{{ $post->comment_count }}</strong></div>
                            <div><span>{{ __('Participantes') }}</span><strong>{{ $participants }}</strong></div>
                            <div><span>{{ __('Publicado') }}</span><strong>{{ $post->created_at->diffForHumans() }}</strong></div>
                        </div>
                    </div>
                </div>

                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body">
                        <h6 class="fw-bold mb-3">{{ __('Atalhos') }}</h6>
                        <div class="d-grid gap-2">
                            <a href="#discussao" class="btn btn-outline-primary rounded-pill">{{ __('Ver discussão') }}</a>
                            <a href="#nova-resposta" class="btn btn-outline-dark rounded-pill">{{ __('Responder') }}</a>
                            <a href="{{ route('posts.user', ['user' => $post->user->id]) }}" class="btn btn-outline-secondary rounded-pill">{{ __('Perfil do autor') }}</a>
                        </div>
                    </div>
                </div>

                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h6 class="fw-bold mb-3">{{ __('Sobre a formatação') }}</h6>
                        <div class="small text-muted d-flex flex-column gap-2">
                            <span><code>**texto**</code> {{ __('para negrito') }}</span>
                            <span><code>_texto_</code> {{ __('para itálico') }}</span>
                            <span><code>- item</code> {{ __('para lista') }}</span>
                            <span><code>&gt; citação</code> {{ __('para destacar trechos') }}</span>
                            <span><code>`codigo`</code> {{ __('para termos técnicos') }}</span>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </div>
@endsection

@push('styles')
    <style>
        .discussion-hero,
        .discussion-topic,
        .discussion-sidebar .card,
        .discussion-reply-box {
            border-radius: 28px;
        }

        .discussion-hero {
            background: linear-gradient(135deg, #f8f4ea 0%, #fcfcfb 60%, #eef4fb 100%);
            border: 1px solid rgba(15, 23, 42, 0.08);
            box-shadow: 0 16px 36px rgba(15, 23, 42, 0.08);
            padding: 1.5rem;
        }

        .discussion-title {
            font-size: clamp(1.8rem, 3vw, 2.8rem);
            letter-spacing: -0.04em;
        }

        .discussion-meta {
            display: flex;
            gap: 0.6rem;
            flex-wrap: wrap;
            color: #64748b;
            font-size: 0.92rem;
        }

        .discussion-avatar {
            object-fit: cover;
            border: 2px solid rgba(255, 255, 255, 0.9);
        }

        .discussion-body,
        .discussion-body p,
        .social-comment-body,
        .social-comment-body p {
            color: #334155;
            line-height: 1.7;
        }

        .discussion-body p:last-child,
        .social-comment-body p:last-child {
            margin-bottom: 0;
        }

        .discussion-body h1,
        .discussion-body h2,
        .discussion-body h3,
        .social-comment-body h1,
        .social-comment-body h2,
        .social-comment-body h3 {
            font-size: 1.08rem;
            margin: 0.9rem 0 0.55rem;
        }

        .discussion-body blockquote,
        .social-comment-body blockquote {
            border-left: 4px solid #cbd5e1;
            padding-left: 0.95rem;
            margin: 1rem 0;
            color: #475569;
        }

        .discussion-body code,
        .social-comment-body code {
            background: #e2e8f0;
            color: #0f172a;
            padding: 0.12rem 0.35rem;
            border-radius: 0.45rem;
        }

        .discussion-body pre,
        .social-comment-body pre {
            background: #0f172a;
            color: #f8fafc;
            padding: 1rem;
            border-radius: 1rem;
            overflow: auto;
        }

        .discussion-media-grid {
            display: grid;
            gap: 0.9rem;
        }

        .discussion-media {
            max-height: 520px;
            object-fit: cover;
            border: 1px solid rgba(15, 23, 42, 0.08);
        }

        .discussion-actions {
            display: flex;
            gap: 0.65rem;
            flex-wrap: wrap;
            align-items: center;
        }

        .discussion-thread {
            display: flex;
            flex-direction: column;
            gap: 0.95rem;
        }

        .social-comment {
            background: linear-gradient(180deg, rgba(248, 250, 252, 0.96), rgba(255, 255, 255, 0.96));
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: 22px;
            padding: 1rem;
        }

        .discussion-empty {
            display: flex;
            flex-direction: column;
            gap: 0.35rem;
            border: 1px dashed rgba(15, 23, 42, 0.14);
            border-radius: 22px;
            padding: 1.2rem;
            color: #64748b;
            text-align: center;
        }

        .discussion-reply-box {
            border: 1px solid rgba(15, 23, 42, 0.08);
            background: linear-gradient(180deg, rgba(248, 250, 252, 0.94), rgba(255, 255, 255, 1));
            padding: 1.25rem;
        }

        .discussion-reply-form textarea {
            border-radius: 18px;
        }

        .discussion-stat-list {
            display: grid;
            gap: 0.8rem;
        }

        .discussion-stat-list div {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            color: #475569;
            font-size: 0.95rem;
        }

        .discussion-stat-list strong {
            color: #0f172a;
        }

        .discussion-sidebar {
            position: sticky;
            top: 96px;
        }

        @media (max-width: 1199px) {
            .discussion-sidebar {
                position: static;
            }
        }
    </style>
@endpush
