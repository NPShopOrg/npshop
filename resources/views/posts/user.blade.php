@extends('layouts.admin')

@section('title', 'Mural do usuário')
@section('breadcrumb', 'Comunidade / Perfil')

@section('content')
    @php
        use Illuminate\Support\Str;
        $viewer = auth()->user();
        $canSendDm = $owner->canReceiveDirectMessagesFrom($viewer);
        $canSeeDirectContact = $owner->canShareDirectContactWith($viewer);
        $canManageBlock = auth()->id() !== (int) $owner->id;
    @endphp
    <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
                    <div>
                        <h3 class="fw-bold mb-0">
                            {{ $owner->name }}
                            @include('partials.user_badges', ['user' => $owner, 'limit' => 1, 'size' => 'md', 'primaryOnly' => true])
                        </h3>
                        <div class="small text-muted">
                            {{ $owner->type }} · {{ $posts->total() }} {{ __('posts') }}
                            · {{ $owner->followers()->count() }} {{ __('seguidores') }}
                            · {{ $owner->following()->count() }} {{ __('seguindo') }}
                        </div>
                        <p class="text-muted small mt-1">
                            {{ $owner->isSuperAdmin() ? __('Super admin oficial') : ($owner->isDivulgador() ? __('Divulgador oficial') : __('Perfil comunitário')) }}
                        </p>
                        @if($owner->social_profile_private)
                            <span class="badge bg-dark-subtle text-dark border"><i class="fas fa-lock me-1"></i>{{ __('Perfil privado') }}</span>
                        @endif
                    </div>
                    <div class="d-flex gap-2">
                        <a href="{{ route('posts.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('Voltar ao mural') }}</a>
                        @if(auth()->id() !== (int) $owner->id && $canSendDm)
                            <a href="{{ route('inbox.show', $owner) }}" class="btn btn-outline-dark btn-sm">DM</a>
                        @endif
                        @if($canSeeDirectContact && $owner->phone_url)
                            <a href="{{ $owner->phone_url }}" class="btn btn-outline-secondary btn-sm">{{ __('Ligar') }}</a>
                        @endif
                        @if($canSeeDirectContact && $owner->whatsapp_url)
                            <a href="{{ $owner->whatsapp_url }}" class="btn btn-outline-success btn-sm" target="_blank" rel="noopener">WhatsApp</a>
                        @endif
                        @if($canManageBlock)
                            @if($isMuted ?? false)
                                <form action="{{ route('posts.unmute', $owner) }}" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-outline-secondary btn-sm" type="submit">{{ __('Dessilenciar') }}</button>
                                </form>
                            @elseif(!($isBlocked ?? false))
                                <form action="{{ route('posts.mute', $owner) }}" method="POST">
                                    @csrf
                                    <button class="btn btn-outline-warning btn-sm" type="submit">{{ __('Silenciar') }}</button>
                                </form>
                            @endif
                            @if($isBlocked ?? false)
                                <form action="{{ route('posts.unblock', $owner) }}" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-outline-secondary btn-sm" type="submit">{{ __('Desbloquear') }}</button>
                                </form>
                            @else
                                <form action="{{ route('posts.block', $owner) }}" method="POST" onsubmit="return confirm('Bloquear este usuário no social?');">
                                    @csrf
                                    <button class="btn btn-outline-danger btn-sm" type="submit">{{ __('Bloquear') }}</button>
                                </form>
                            @endif
                        @endif
                        @if($hasPendingFollowRequest ?? false)
                            <form action="{{ route('posts.follow-requests.destroy', ['user' => $owner, 'follow' => $pendingFollowRequest ?? 0]) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-outline-warning btn-sm" type="submit">{{ __('Cancelar solicitação') }}</button>
                            </form>
                        @else
                            <form action="{{ route('posts.follow', $owner) }}" method="POST">
                                @csrf
                                <button class="btn btn-{{ $isFollowing ? 'danger' : 'primary' }} btn-sm" type="submit">
                                    {{ $isFollowing ? __('Deixar de seguir') : __('Seguir') }}
                                </button>
                            </form>
                        @endif
                        @if($isFollowing && auth()->id() !== (int) $owner->id)
                            <form action="{{ route('posts.follow-notifications', $owner) }}" method="POST">
                                @csrf
                                <button class="btn btn-{{ $followNotifyEnabled ? 'outline-success' : 'outline-secondary' }} btn-sm" type="submit">
                                    <i class="fas {{ $followNotifyEnabled ? 'fa-bell' : 'fa-bell-slash' }}"></i>
                                    {{ $followNotifyEnabled ? __('Notificando posts') : __('Posts silenciados') }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
                @if($profileLocked ?? false)
                    <div class="alert alert-secondary border mt-3 mb-0">
                        <strong>{{ __('Perfil restrito.') }}</strong> {{ __('Este usuário deixou o perfil privado. Siga para desbloquear o mural e, se permitido, a DM.') }}
                    </div>
                @else
                    <p class="small text-muted mt-2">{{ __('Visualize o mural completo deste usuário, inclusive posts privados se forem seus.') }}</p>
                @endif
                @if(!empty($owner->creator_channel_name) || !empty($owner->creator_channel_url) || !empty($owner->creator_bio))
                    <div class="mt-2 p-3 rounded border bg-body-tertiary">
                        <div class="small text-muted mb-1">{{ __('Perfil de Criador') }}</div>
                        @if(!empty($owner->creator_channel_name))
                            <div><strong>{{ $owner->creator_channel_name }}</strong></div>
                        @endif
                        @if(!empty($owner->creator_channel_url))
                            <div>
                                <a href="{{ $owner->creator_channel_url }}" target="_blank" rel="noopener noreferrer">{{ $owner->creator_channel_url }}</a>
                            </div>
                        @endif
                        @if(!empty($owner->creator_bio))
                            <div class="small text-muted mt-1">{{ $owner->creator_bio }}</div>
                        @endif
                    </div>
                @endif

                @if(auth()->id() === (int) $owner->id && ($incomingFollowRequests->count() ?? 0) > 0)
                    <div class="mt-3 p-3 rounded border bg-body-tertiary">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <div>
                                <strong>{{ __('Solicitações para seguir') }}</strong>
                                <div class="small text-muted">{{ __('Aprove ou recuse quem quer entrar no seu perfil privado.') }}</div>
                            </div>
                            <span class="badge bg-warning text-dark">{{ $incomingFollowRequests->count() }}</span>
                        </div>

                        <div class="d-flex flex-column gap-2">
                            @foreach($incomingFollowRequests as $requestFollow)
                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 p-2 rounded border bg-white">
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="{{ $requestFollow->follower->avatar_url }}" width="36" height="36" class="rounded-circle" alt="{{ $requestFollow->follower->name }}">
                                        <div>
                                            <strong>{{ $requestFollow->follower->name }}</strong>
                                            <div class="small text-muted">{{ $requestFollow->created_at->diffForHumans() }}</div>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <form action="{{ route('posts.follow-requests.approve', ['user' => $owner, 'follow' => $requestFollow]) }}" method="POST">
                                            @csrf
                                            <button class="btn btn-sm btn-success" type="submit">{{ __('Aprovar') }}</button>
                                        </form>
                                        <form action="{{ route('posts.follow-requests.destroy', ['user' => $owner, 'follow' => $requestFollow]) }}" method="POST">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit">{{ __('Recusar') }}</button>
                                        </form>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if(auth()->id() === (int) $owner->id && ($approvedFollowers->count() ?? 0) > 0)
                    <div class="mt-3 p-3 rounded border bg-body-tertiary">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <div>
                                <strong>{{ __('Seguidores aprovados') }}</strong>
                                <div class="small text-muted">{{ __('Gerencie quem já pode ver seu perfil privado.') }}</div>
                            </div>
                            <span class="badge bg-primary">{{ $approvedFollowers->count() }}</span>
                        </div>

                        <div class="d-flex flex-column gap-2">
                            @foreach($approvedFollowers as $approvedFollow)
                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 p-2 rounded border bg-white">
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="{{ $approvedFollow->follower->avatar_url }}" width="36" height="36" class="rounded-circle" alt="{{ $approvedFollow->follower->name }}">
                                        <div>
                                            <strong>{{ $approvedFollow->follower->name }}</strong>
                                            <div class="small text-muted">{{ __('Aprovado') }} {{ optional($approvedFollow->approved_at)->diffForHumans() }}</div>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <a class="btn btn-sm btn-outline-dark" href="{{ route('posts.user', ['user' => $approvedFollow->follower->id]) }}">{{ __('Perfil') }}</a>
                                        <form action="{{ route('posts.follow-requests.destroy', ['user' => $owner, 'follow' => $approvedFollow]) }}" method="POST">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit">{{ __('Remover') }}</button>
                                        </form>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if(auth()->id() === (int) $owner->id && (($blockedUsers->count() ?? 0) > 0 || ($mutedUsers->count() ?? 0) > 0))
                    <div class="mt-3 p-3 rounded border bg-body-tertiary">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <div>
                                <strong>{{ __('Restrições sociais') }}</strong>
                                <div class="small text-muted">{{ __('Gerencie usuários bloqueados e silenciados.') }}</div>
                            </div>
                        </div>

                        @if(($blockedUsers->count() ?? 0) > 0)
                            <div class="mb-3">
                                <div class="small text-muted mb-2">{{ __('Bloqueados') }}</div>
                                <div class="d-flex flex-column gap-2">
                                    @foreach($blockedUsers as $block)
                                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 p-2 rounded border bg-white">
                                            <div class="d-flex align-items-center gap-2">
                                                <img src="{{ $block->blockedUser->avatar_url }}" width="36" height="36" class="rounded-circle" alt="{{ $block->blockedUser->name }}">
                                                <strong>{{ $block->blockedUser->name }}</strong>
                                            </div>
                                            <form action="{{ route('posts.unblock', $block->blockedUser) }}" method="POST">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-sm btn-outline-secondary" type="submit">{{ __('Desbloquear') }}</button>
                                            </form>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if(($mutedUsers->count() ?? 0) > 0)
                            <div>
                                <div class="small text-muted mb-2">{{ __('Silenciados') }}</div>
                                <div class="d-flex flex-column gap-2">
                                    @foreach($mutedUsers as $mute)
                                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 p-2 rounded border bg-white">
                                            <div class="d-flex align-items-center gap-2">
                                                <img src="{{ $mute->mutedUser->avatar_url }}" width="36" height="36" class="rounded-circle" alt="{{ $mute->mutedUser->name }}">
                                                <strong>{{ $mute->mutedUser->name }}</strong>
                                            </div>
                                            <form action="{{ route('posts.unmute', $mute->mutedUser) }}" method="POST">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-sm btn-outline-secondary" type="submit">{{ __('Dessilenciar') }}</button>
                                            </form>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        @unless($profileLocked ?? false)
            <div class="row g-3">
                @foreach($posts as $post)
                    <div class="col-12">
                        <div class="card border-0 shadow-sm">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <h5 class="mb-1">{{ $post->title }}</h5>
                                    <span class="badge bg-outline-{{ $post->is_public ? 'success' : 'secondary' }}">
                                        {{ $post->is_public ? __('Público') : __('Privado') }}
                                    </span>
                                </div>
                                <div class="d-flex gap-2 align-items-center small text-muted mb-2">
                                    <span>{{ $post->created_at->format('d/m/Y H:i') }}</span>
                                    @if($post->is_admin_broadcast)
                                        <span class="badge bg-danger bg-opacity-10 text-danger">{{ __('Anúncio oficial') }}</span>
                                    @endif
                                    @if($post->is_announcement)
                                        <a class="badge bg-warning text-dark text-decoration-none" href="{{ route('posts.show', $post) }}">{{ __('Anúncio') }}</a>
                                    @endif
                                </div>
                                @if($post->mediaItems->count() > 0)
                                    <div class="mb-2 d-grid gap-2">
                                        @foreach($post->mediaItems->take(3) as $mediaItem)
                                            <img src="{{ $mediaItem->url }}" class="img-fluid rounded-3 w-100" alt="{{ __('midia do post') }}" loading="lazy">
                                        @endforeach
                                    </div>
                                @elseif($post->media_url)
                                    <div class="mb-2">
                                        <img src="{{ $post->media_url }}" class="img-fluid rounded-3 w-100" alt="{{ __('midia do post') }}" loading="lazy">
                                    </div>
                                @endif
                                <div class="mb-2 post-body">{!! $post->formatted_body_html !!}</div>
                                <div class="d-flex gap-3 small text-muted">
                                    <span><i class="fas fa-heart me-1 text-danger"></i> {{ $post->like_count }}</span>
                                    <span><i class="fas fa-comment-alt me-1 text-primary"></i> {{ $post->comment_count }}</span>
                                </div>
                                <div class="mt-2">
                                    <a href="{{ route('posts.show', $post) }}" class="btn btn-sm btn-outline-primary">{{ __('Ver post') }}</a>
                                </div>
                                @if(auth()->user()?->isSuperAdmin() || auth()->id() === (int)$post->user_id)
                                    <div class="mt-3 d-flex flex-wrap gap-2 post-actions">
                                        @if(auth()->user()?->canCreateAnnouncements() && (auth()->user()?->isSuperAdmin() || auth()->id() === (int)$post->user_id))
                                            <form action="{{ route('posts.announcement', $post) }}" method="POST" class="post-action-item">
                                                @csrf
                                                <button class="btn btn-sm {{ $post->is_announcement ? 'btn-outline-warning' : 'btn-warning text-dark' }}" type="submit">
                                                    <i class="fas fa-bullhorn"></i>
                                                    {{ $post->is_announcement ? __('Remover anúncio') : __('Converter em anúncio') }}
                                                </button>
                                            </form>
                                        @endif
                                        @if(auth()->user()?->isSuperAdmin() && ($post->is_announcement || $post->is_admin_broadcast))
                                            <form action="{{ route('posts.discord.resend', $post) }}" method="POST" class="post-action-item">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-info" type="submit">
                                                    <i class="fab fa-discord"></i> {{ __('Reenviar') }} Discord
                                                </button>
                                            </form>
                                        @endif
                                        <a class="btn btn-sm btn-outline-primary post-action-item" href="{{ route('posts.show', $post) }}#editar-post">
                                            <i class="fas fa-pen"></i> {{ __('Editar') }}
                                        </a>
                                        <form action="{{ route('posts.destroy', $post) }}" method="POST" onsubmit="return confirm('Excluir este post?');" class="post-action-item">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit">
                                                <i class="fas fa-trash"></i> {{ __('Excluir') }}
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-4 d-flex justify-content-center">
                {{ $posts->links('pagination::bootstrap-5') }}
            </div>
        @endunless
    </div>
@endsection

@push('styles')
    <style>
        .post-actions .btn {
            white-space: normal;
            line-height: 1.2;
        }

        .post-body p:last-child {
            margin-bottom: 0;
        }

        @media (max-width: 576px) {
            .post-actions .post-action-item {
                width: 100%;
            }

            .post-actions .btn {
                width: 100%;
            }
        }
    </style>
@endpush
