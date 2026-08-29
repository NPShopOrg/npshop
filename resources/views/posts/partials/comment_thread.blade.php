@php
    $depth = $depth ?? 0;
    $maxDepth = $maxDepth ?? 2;
@endphp

<div class="social-comment bg-light border rounded-4 mb-2" id="comment-{{ $comment->id }}">
    <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <strong class="small">{{ $comment->user->name }}</strong>
                @include('partials.user_badges', ['user' => $comment->user, 'limit' => 1, 'size' => 'sm', 'primaryOnly' => true])
                <a href="#comment-{{ $comment->id }}" class="small text-muted text-decoration-none">#{{ $comment->id }}</a>
            </div>
            <div class="mb-0 small text-muted social-comment-body">{!! $comment->formatted_body_html !!}</div>
            <div class="small text-muted mt-1 d-flex gap-2 align-items-center flex-wrap">
                <span>{{ $comment->created_at->diffForHumans() }}</span>
                <span><i class="fas fa-heart text-danger"></i> {{ (int) ($comment->like_count ?? 0) }}</span>
            </div>
            @php $likedComment = $comment->likes->contains('user_id', auth()->id()); @endphp
            <form action="{{ route('posts.comment-like', $comment) }}" method="POST" class="mt-1">
                @csrf
                <button class="btn btn-sm btn-outline-secondary rounded-pill py-0 px-2" type="submit">
                    <i class="fas fa-heart me-1 {{ $likedComment ? 'text-danger' : '' }}"></i>
                    {{ $likedComment ? __('Descurtir') : __('Curtir') }}
                </button>
            </form>
        </div>
        @if($depth < $maxDepth)
            <button
                class="btn btn-sm btn-outline-primary"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#reply-form-{{ $comment->id }}"
                aria-expanded="false"
                aria-controls="reply-form-{{ $comment->id }}"
            >
                {{ __('Responder') }}
            </button>
        @endif
    </div>

    @if($depth < $maxDepth)
        <div class="collapse mt-2" id="reply-form-{{ $comment->id }}">
            <form action="{{ route('posts.comment', $post) }}" method="POST">
                @csrf
                <input type="hidden" name="parent_id" value="{{ $comment->id }}">
                <div class="d-flex gap-1 flex-wrap mb-2">
                    <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="reply-body-{{ $comment->id }}" data-wrap="**">B</button>
                    <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="reply-body-{{ $comment->id }}" data-wrap="_">I</button>
                    <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="reply-body-{{ $comment->id }}" data-prefix="> ">{{ __('Citar') }}</button>
                    <button class="btn btn-sm btn-outline-secondary social-format-insert" type="button" data-target="reply-body-{{ $comment->id }}" data-prefix="- ">{{ __('Lista') }}</button>
                </div>
                <div class="input-group input-group-sm">
                    <textarea id="reply-body-{{ $comment->id }}" name="body" class="form-control" rows="2" placeholder="Responda com &#64;username..." required maxlength="800"></textarea>
                    <button class="btn btn-primary" type="submit">{{ __('Enviar') }}</button>
                </div>
            </form>
        </div>
    @endif

    @if($comment->replies->count() > 0)
        <div class="mt-2 ms-2 border-start ps-2">
            @foreach($comment->replies as $reply)
                @include('posts.partials.comment_thread', [
                    'post' => $post,
                    'comment' => $reply,
                    'depth' => $depth + 1,
                    'maxDepth' => $maxDepth,
                ])
            @endforeach
        </div>
    @endif
</div>
