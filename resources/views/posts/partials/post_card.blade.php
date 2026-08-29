@php
    $liked = $post->likes->contains('user_id', auth()->id());
    $reposted = !empty($post->reposted_post_id) && $post->repostedPost;
    $author = $post->user;
    $original = $post->repostedPost;
    $viewer = auth()->user();
    $canSendDm = $author->canReceiveDirectMessagesFrom($viewer);
    $canSeeDirectContact = $author->canShareDirectContactWith($viewer);
    $isMuted = $author->isMutedBy($viewer);
    $isBlocked = $author->hasBlocked($viewer) || $author->isBlockedBy($viewer);
    $postPlainBody = trim(preg_replace('/\s+/', ' ', strip_tags((string) $post->formatted_body_html)) ?? '');
    $postPreview = \Illuminate\Support\Str::limit($postPlainBody, 200, '...');
    $postHiddenOverflow = mb_strlen($postPlainBody) > 200;
    $originalPlainBody = $reposted && $original
        ? trim(preg_replace('/\s+/', ' ', strip_tags((string) $original->formatted_body_html)) ?? '')
        : '';
    $originalPreview = $originalPlainBody !== ''
        ? \Illuminate\Support\Str::limit($originalPlainBody, 140, '...')
        : '';
    $originalHiddenOverflow = mb_strlen($originalPlainBody) > 140;
@endphp

<article class="social-card mb-3">
    <div class="d-flex justify-content-between align-items-start gap-3">
        <div class="d-flex gap-3 align-items-start">
            <img src="{{ $author->avatar_url }}" width="52" height="52" class="rounded-circle social-avatar" alt="{{ $author->name }}">
            <div class="flex-grow-1">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <a class="fw-semibold text-decoration-none text-dark" href="{{ route('posts.user', ['user' => $author->id]) }}">{{ $author->name }}</a>
                    @include('partials.user_badges', ['user' => $author, 'limit' => 1, 'size' => 'sm', 'primaryOnly' => true])
                    <span class="text-muted small">{{ $post->created_at->diffForHumans() }}</span>
                    @if($post->is_announcement)
                        <span class="social-pill social-pill-warning">{{ __('Anúncio') }}</span>
                    @endif
                    @if($post->is_admin_broadcast)
                        <span class="social-pill social-pill-danger">{{ __('Oficial') }}</span>
                    @endif
                    @if(!$post->is_public)
                        <span class="social-pill social-pill-muted">{{ __('Privado') }}</span>
                    @endif
                </div>

                <h5 class="social-post-title mb-2">{{ $post->title }}</h5>
                <div class="social-post-body social-post-body-feed">
                    <p class="mb-0">{{ $postPreview }}</p>
                </div>
                @if($postHiddenOverflow)
                    <a class="btn btn-link btn-sm px-0 mt-2 text-decoration-none social-read-more" href="{{ route('posts.show', $post) }}">{{ __('Ler post completo') }}</a>
                @endif
            </div>
        </div>

        <div class="dropdown">
            <button class="btn btn-sm btn-light rounded-pill border" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fas fa-ellipsis-h"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0">
                <li><a class="dropdown-item" href="{{ route('posts.show', $post) }}">{{ __('Abrir post') }}</a></li>
                <li><a class="dropdown-item" href="{{ route('posts.user', ['user' => $author->id]) }}">{{ __('Ver perfil') }}</a></li>
                @if($canSendDm)
                    <li><a class="dropdown-item" href="{{ route('inbox.show', $author) }}">{{ __('Enviar DM') }}</a></li>
                @endif
                @if($canSeeDirectContact && $author->phone_url)
                    <li><a class="dropdown-item" href="{{ $author->phone_url }}">{{ __('Ligar') }}</a></li>
                @endif
                @if($canSeeDirectContact && $author->whatsapp_url)
                    <li><a class="dropdown-item" href="{{ $author->whatsapp_url }}" target="_blank" rel="noopener">WhatsApp</a></li>
                @endif
                @if(auth()->id() !== (int) $author->id && !$isBlocked)
                    <li>
                        <form action="{{ $isMuted ? route('posts.unmute', $author) : route('posts.mute', $author) }}" method="POST">
                            @csrf
                            @if($isMuted)
                                @method('DELETE')
                            @endif
                            <button class="dropdown-item" type="submit">{{ $isMuted ? __('Dessilenciar feed') : __('Silenciar feed') }}</button>
                        </form>
                    </li>
                @endif
                @if(auth()->id() !== (int) $author->id)
                    <li>
                        <form action="{{ $isBlocked ? route('posts.unblock', $author) : route('posts.block', $author) }}" method="POST">
                            @csrf
                            @if($isBlocked)
                                @method('DELETE')
                            @endif
                            <button class="dropdown-item text-{{ $isBlocked ? 'secondary' : 'danger' }}" type="submit">{{ $isBlocked ? __('Desbloquear') : __('Bloquear usuário') }}</button>
                        </form>
                    </li>
                @endif
                @if(auth()->id() === (int) $post->user_id || auth()->user()?->isSuperAdmin())
                    <li><a class="dropdown-item" href="{{ route('posts.show', $post) }}#editar-post">{{ __('Editar') }}</a></li>
                @endif
            </ul>
        </div>
    </div>

    @if($reposted)
        <div class="social-quote-card mt-3">
            <div class="small text-muted mb-2">
                <i class="fas fa-retweet me-1"></i> {{ __('Compartilhou de') }}
                <a class="text-decoration-none" href="{{ route('posts.user', ['user' => $original->user->id]) }}">{{ $original->user->name }}</a>
            </div>
            <div class="fw-semibold mb-1 social-quote-title">{{ $original->title }}</div>
            @if($originalPreview !== '')
                <div class="text-muted small social-post-body social-post-body-quote">
                    <p class="mb-0">{{ $originalPreview }}</p>
                </div>
            @endif
            @if($originalHiddenOverflow)
                <a class="btn btn-link btn-sm px-0 mt-2 text-decoration-none social-read-more" href="{{ route('posts.show', $original) }}">{{ __('Abrir original') }}</a>
            @endif
            @if($original->mediaItems->count() > 0)
                <div class="mt-2 d-grid gap-2">
                    @foreach($original->mediaItems->take(3) as $mediaItem)
                        <img src="{{ $mediaItem->url }}" class="social-media rounded-4 w-100" alt="{{ __('mídia compartilhada') }}" loading="lazy">
                    @endforeach
                </div>
            @elseif($original->media_url)
                <div class="mt-2">
                    <img src="{{ $original->media_url }}" class="social-media rounded-4 w-100" alt="{{ __('mídia compartilhada') }}" loading="lazy">
                </div>
            @endif
        </div>
    @elseif($post->mediaItems->count() > 0)
        <div class="mt-3 d-grid gap-2">
            @foreach($post->mediaItems->take(3) as $mediaItem)
                <img src="{{ $mediaItem->url }}" class="social-media rounded-4 w-100" alt="{{ __('mídia do post') }}" loading="lazy">
            @endforeach
        </div>
    @elseif($post->media_url)
        <div class="mt-3">
            <img src="{{ $post->media_url }}" class="social-media rounded-4 w-100" alt="{{ __('mídia do post') }}" loading="lazy">
        </div>
    @endif

    <div class="social-stats-row mt-3">
        <span><i class="fas fa-heart text-danger me-1"></i>{{ (int) $post->like_count }}</span>
        <span><i class="fas fa-comment-dots text-primary me-1"></i>{{ (int) $post->comment_count }}</span>
        <span><i class="fas fa-retweet text-success me-1"></i>{{ (int) ($post->share_count ?? 0) }}</span>
        <a class="social-thread-link ms-auto" href="{{ route('posts.show', $post) }}">{{ __('Abrir discussão') }}</a>
    </div>

    <div class="social-actions-row mt-3">
        <form action="{{ route('posts.like', $post) }}" method="POST">
            @csrf
            <button class="social-action-icon {{ $liked ? 'is-active is-like' : '' }}" type="submit" title="{{ $liked ? __('Curtido') : __('Curtir') }}" aria-label="{{ $liked ? __('Curtido') : __('Curtir') }}">
                <i class="fas fa-heart"></i>
            </button>
        </form>
        <button class="social-action-icon" type="button" data-bs-toggle="collapse" data-bs-target="#repost-form-{{ $post->id }}" aria-expanded="false" title="{{ __('Compartilhar') }}" aria-label="{{ __('Compartilhar') }}">
            <i class="fas fa-retweet"></i>
        </button>
        <a class="social-action-icon" href="{{ route('posts.show', $post) }}" title="{{ __('Abrir discussão') }}" aria-label="{{ __('Abrir discussão') }}">
            <i class="fas fa-comment"></i>
        </a>
        @if($canSendDm)
            <a class="social-action-icon" href="{{ route('inbox.show', $author) }}" title="{{ __('Enviar DM') }}" aria-label="{{ __('Enviar DM') }}">
                <i class="fas fa-paper-plane"></i>
            </a>
        @else
            <button class="social-action-icon is-disabled" type="button" disabled title="{{ __('DM restrita') }}" aria-label="{{ __('DM restrita') }}">
                <i class="fas fa-lock"></i>
            </button>
        @endif
    </div>

    @if($canSeeDirectContact && ($author->phone_url || $author->whatsapp_url))
        <div class="d-flex gap-2 flex-wrap mt-3">
            @if($author->phone_url)
                <a class="btn btn-sm btn-outline-secondary rounded-pill" href="{{ $author->phone_url }}">
                    <i class="fas fa-phone me-1"></i>{{ __('Ligar') }}
                </a>
            @endif
            @if($author->whatsapp_url)
                <a class="btn btn-sm btn-outline-success rounded-pill" href="{{ $author->whatsapp_url }}" target="_blank" rel="noopener">
                    <i class="fab fa-whatsapp me-1"></i>WhatsApp
                </a>
            @endif
        </div>
    @endif

    <div class="collapse mt-3" id="repost-form-{{ $post->id }}">
        <form action="{{ route('posts.repost', $post) }}" method="POST" class="social-inline-form">
            @csrf
            <textarea name="repost_message" rows="2" class="form-control" maxlength="280" placeholder="{{ __('Adicione uma observação opcional antes de compartilhar.') }}"></textarea>
            <div class="d-flex justify-content-end mt-2">
                <button class="btn btn-sm btn-success rounded-pill px-3" type="submit">{{ __('Publicar no meu feed') }}</button>
            </div>
        </form>
    </div>
</article>
