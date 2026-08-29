{{-- Um item do feed de atividade. Espera $e (evento normalizado). --}}
<div class="hub-feed-item">
    <a class="hub-feed-main" href="{{ $e['link'] ?? '#' }}">
        <span class="hub-av-wrap">
            <img class="hub-av" src="{{ $e['actor']['avatar'] ?? asset('assets/logo.png') }}"
                 alt="{{ $e['actor']['name'] ?? '' }}" onerror="this.src='{{ asset('assets/logo.png') }}'">
            @if(!empty($e['actor']['online']))<span class="hub-online-dot" title="{{ __('Online') }}"></span>@endif
        </span>
        <div class="hub-feed-body">
            <div class="line">
                <b>{{ $e['actor']['name'] ?? __('Jogador') }}</b>
                {{ $e['text'] ?? '' }}
                @if(!empty($e['game']['title']))
                    <span class="hub-game">{{ $e['game']['title'] }}</span>
                @endif
            </div>
            <small>{{ optional($e['at'] ?? null)?->diffForHumans() ?? '' }}</small>
        </div>
        <span class="hub-ev-icon type-{{ $e['type'] ?? 'post' }}"><i class="bi {{ $e['icon'] ?? 'bi-dot' }}"></i></span>
    </a>
    @if(!empty($e['id']))
        @php($vr = $e['viewer_reaction'] ?? null)
        <div class="hub-react-wrap">
            <button type="button" class="hub-react {{ $vr ? 'on' : '' }}"
                    data-react-url="{{ route('activity.react', $e['id']) }}"
                    aria-haspopup="true" aria-label="{{ __('Reagir') }}">
                <span class="hub-react-face">{{ $vr ? (\App\Models\ActivityReaction::TYPES[$vr] ?? '❤️') : '🤍' }}</span>
                <span class="hub-react-count">{{ (int) ($e['reactions_count'] ?? 0) }}</span>
            </button>
            <div class="hub-react-pop" role="menu">
                @foreach(\App\Models\ActivityReaction::TYPES as $rk => $emoji)
                    <button type="button" class="hub-react-opt {{ $vr === $rk ? 'sel' : '' }}" data-type="{{ $rk }}" aria-label="{{ $rk }}">{{ $emoji }}</button>
                @endforeach
            </div>
        </div>
    @endif
</div>
