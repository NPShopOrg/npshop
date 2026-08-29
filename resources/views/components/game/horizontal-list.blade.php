@props(['games'])

<div class="game-scroll">
    @forelse($games as $game)
        @php
            $gameLabel = trim((string) ($game->title ?? $game->filename ?? __('Jogo')));
            $assets = nps_resolve_game_assets(
                titleId: (string) ($game->titleid ?? ''),
                console: (string) ($game->console ?? 'Switch'),
                image: (string) ($game->image ?? ''),
                banner: (string) ($game->banner ?? '')
            );
            $image = (string) ($assets['image'] ?? asset('assets/nogameimage.jpg'));
        @endphp

        <a href="{{ route('game.index') }}" class="game-card text-decoration-none">
            <img
                    src="{{ $image }}"
                    alt="{{ $gameLabel }}"
                    loading="lazy"
                    onerror="this.onerror=null;this.src='{{ asset('assets/nogameimage.jpg') }}';">

            <span>{{ \Illuminate\Support\Str::limit($gameLabel, 26) }}</span>
        </a>
    @empty
        <x-ui.card class="empty-card">
            <div class="empty-copy">
                <strong>{{ __('Sua biblioteca ainda está vazia') }}</strong>
                <span>{{ __('Os jogos recentes vão aparecer aqui assim que você começar a montar sua coleção.') }}</span>
            </div>
        </x-ui.card>
    @endforelse
</div>
