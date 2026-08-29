@foreach($feedItems as $item)
    @if(($item['type'] ?? null) === 'ad')
        @include('posts.partials.social_ad_card', ['ad' => $item['ad']])
    @else
        @include('posts.partials.post_card', ['post' => $item['post']])
    @endif
@endforeach
