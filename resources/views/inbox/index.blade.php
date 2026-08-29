@extends('layouts.admin')

@section('title', 'Inbox')
@section('breadcrumb', __('Comunidade / Inbox'))

@section('content')
    <div class="row g-4 inbox-shell">
        <div class="col-xl-4">
            <section class="inbox-panel inbox-list-panel">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <span class="inbox-kicker">DMs</span>
                        <h1 class="inbox-title mb-0">Inbox</h1>
                    </div>
                    <a class="btn btn-sm btn-outline-dark rounded-pill" href="{{ route('posts.index') }}">{{ __('Voltar ao feed') }}</a>
                </div>

                <div class="inbox-section-label">{{ __('Conversas') }}</div>
                <div class="inbox-list">
                    @forelse($conversations as $conversation)
                        <a href="{{ route('inbox.show', $conversation->partner) }}" class="inbox-list-item {{ optional($selectedUser)->id === $conversation->partner->id ? 'is-active' : '' }}">
                            <img src="{{ $conversation->partner->avatar_url }}" width="46" height="46" class="rounded-circle" alt="{{ $conversation->partner->name }}">
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <strong class="text-truncate">{{ $conversation->partner->name }}</strong>
                                    <small class="text-muted">{{ optional($conversation->last_message_at)->diffForHumans() }}</small>
                                </div>
                                <div class="text-muted small text-truncate">{{ \Illuminate\Support\Str::limit(trim((string) $conversation->last_message->body), 72) }}</div>
                            </div>
                            @if($conversation->unread_count > 0)
                                <span class="inbox-badge">{{ min($conversation->unread_count, 99) }}</span>
                            @endif
                        </a>
                    @empty
                        <div class="inbox-empty">
                            <strong>{{ __('Sem conversas ainda') }}</strong>
                            <span>{{ __('Use o atalho de DM no mural para iniciar uma conversa.') }}</span>
                        </div>
                    @endforelse
                </div>

                @if($suggestedContacts->isNotEmpty())
                    <div class="inbox-section-label mt-4">{{ __('Contatos rápidos') }}</div>
                    <div class="d-flex flex-column gap-2">
                        @foreach($suggestedContacts as $contact)
                            <a href="{{ route('inbox.show', $contact) }}" class="inbox-contact-chip">
                                <img src="{{ $contact->avatar_url }}" width="38" height="38" class="rounded-circle" alt="{{ $contact->name }}">
                                <span>{{ $contact->name }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        <div class="col-xl-8">
            <section class="inbox-panel inbox-thread-panel">
                @if($selectedUser)
                    <div class="inbox-thread-head">
                        <div class="d-flex align-items-center gap-3">
                            <img src="{{ $selectedUser->avatar_url }}" width="54" height="54" class="rounded-circle" alt="{{ $selectedUser->name }}">
                            <div>
                                <h2 class="mb-1">{{ $selectedUser->name }}</h2>
                                <div class="text-muted small">
                                    @if($canSendMessage)
                                        {{ __('DM liberada') }}
                                    @else
                                        {{ __('DM restrita pela privacidade do perfil') }}
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="d-flex gap-2 flex-wrap">
                            <a class="btn btn-sm btn-outline-secondary rounded-pill" href="{{ route('posts.user', ['user' => $selectedUser->id]) }}">{{ __('Perfil') }}</a>
                            <a class="btn btn-sm btn-outline-dark rounded-pill" href="{{ route('posts.index') }}">{{ __('Feed') }}</a>
                        </div>
                    </div>

                    <div class="inbox-thread-body">
                        @forelse($messages as $message)
                            @php($isOwn = (int) $message->sender_id === (int) auth()->id())
                            <article class="inbox-message {{ $isOwn ? 'is-own' : '' }}">
                                <div class="inbox-message-meta">
                                    <strong>{{ $isOwn ? __('Você') : $message->sender->name }}</strong>
                                    <small>{{ $message->created_at->diffForHumans() }}</small>
                                </div>
                                <div class="inbox-message-copy">{{ $message->body }}</div>
                            </article>
                        @empty
                            <div class="inbox-empty thread-empty">
                                <strong>{{ __('Nenhuma mensagem ainda') }}</strong>
                                <span>{{ __('Essa conversa começa vazia. Envie a primeira DM abaixo.') }}</span>
                            </div>
                        @endforelse
                    </div>

                    <form action="{{ route('inbox.store', $selectedUser) }}" method="POST" class="inbox-composer">
                        @csrf
                        <textarea name="body" rows="3" class="form-control rounded-4" maxlength="2000" placeholder="{{ $canSendMessage ? __('Escreva sua mensagem privada...') : __('Este usuário restringiu DMs.') }}" {{ $canSendMessage ? '' : 'disabled' }}></textarea>
                        <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mt-3">
                            <div class="small text-muted">{{ __('Privacidade respeitada conforme as regras do perfil.') }}</div>
                            <button class="btn btn-dark rounded-pill px-4" type="submit" {{ $canSendMessage ? '' : 'disabled' }}>{{ __('Enviar') }}</button>
                        </div>
                    </form>
                @else
                    <div class="inbox-empty inbox-empty-large">
                        <strong>{{ __('Selecione uma conversa') }}</strong>
                        <span>{{ __('O inbox agora existe no próprio app e substitui os links quebrados de `/chats`.') }}</span>
                    </div>
                @endif
            </section>
        </div>
    </div>
@endsection

@push('styles')
    <style>
        .inbox-shell {
            --inbox-bg: linear-gradient(135deg, #f8fafc 0%, #ffffff 55%, #f3f6fb 100%);
            --inbox-stroke: rgba(15, 23, 42, 0.08);
            --inbox-shadow: 0 18px 42px rgba(15, 23, 42, 0.08);
        }

        .inbox-panel {
            background: var(--inbox-bg);
            border: 1px solid var(--inbox-stroke);
            border-radius: 28px;
            box-shadow: var(--inbox-shadow);
            padding: 1.25rem;
            height: 100%;
        }

        .inbox-kicker {
            display: inline-flex;
            padding: 0.28rem 0.72rem;
            border-radius: 999px;
            background: #dbeafe;
            color: #1d4ed8;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .inbox-title {
            font-size: clamp(1.8rem, 3vw, 2.4rem);
            letter-spacing: -0.04em;
        }

        .inbox-section-label {
            color: #64748b;
            font-size: 0.76rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            margin-bottom: 0.8rem;
        }

        .inbox-list {
            display: flex;
            flex-direction: column;
            gap: 0.65rem;
        }

        .inbox-list-item,
        .inbox-contact-chip {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            padding: 0.8rem;
            border-radius: 20px;
            text-decoration: none;
            color: #0f172a;
            background: rgba(255, 255, 255, 0.8);
            border: 1px solid rgba(15, 23, 42, 0.06);
        }

        .inbox-list-item.is-active {
            border-color: rgba(37, 99, 235, 0.24);
            box-shadow: inset 0 0 0 1px rgba(37, 99, 235, 0.1);
            background: rgba(239, 246, 255, 0.92);
        }

        .inbox-badge {
            min-width: 1.45rem;
            height: 1.45rem;
            padding: 0 0.3rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            background: #0f172a;
            color: #fff;
            font-size: 0.72rem;
            font-weight: 700;
        }

        .inbox-thread-panel {
            display: flex;
            flex-direction: column;
            gap: 1rem;
            min-height: 42rem;
        }

        .inbox-thread-head {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            align-items: center;
            flex-wrap: wrap;
            padding-bottom: 1rem;
            border-bottom: 1px solid rgba(15, 23, 42, 0.08);
        }

        .inbox-thread-body {
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
            flex: 1;
            min-height: 22rem;
        }

        .inbox-message {
            max-width: min(42rem, 88%);
            padding: 0.9rem 1rem;
            border-radius: 22px;
            background: rgba(255, 255, 255, 0.94);
            border: 1px solid rgba(15, 23, 42, 0.08);
        }

        .inbox-message.is-own {
            margin-left: auto;
            background: #0f172a;
            color: #f8fafc;
        }

        .inbox-message-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            font-size: 0.78rem;
            margin-bottom: 0.45rem;
        }

        .inbox-message.is-own .inbox-message-meta,
        .inbox-message.is-own small {
            color: rgba(248, 250, 252, 0.78);
        }

        .inbox-message-copy {
            white-space: pre-wrap;
            word-break: break-word;
            line-height: 1.55;
        }

        .inbox-empty {
            display: flex;
            flex-direction: column;
            gap: 0.35rem;
            padding: 1rem;
            border-radius: 22px;
            color: #475569;
            background: rgba(255, 255, 255, 0.76);
            border: 1px dashed rgba(15, 23, 42, 0.12);
        }

        .inbox-empty-large {
            height: 100%;
            min-height: 28rem;
            align-items: center;
            justify-content: center;
            text-align: center;
        }

        .thread-empty {
            min-height: 12rem;
            justify-content: center;
        }

        @media (max-width: 991px) {
            .inbox-thread-panel {
                min-height: 0;
            }

            .inbox-message {
                max-width: 100%;
            }
        }
    </style>
@endpush
