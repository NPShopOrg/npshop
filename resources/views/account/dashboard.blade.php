@extends('layouts.account')

@section('account-content')
    <x-account.section :title="__('Grupo de família')">
        <x-ui.card>
            <div class="family-members">
                <div class="family-highlight">
                    <div class="family-avatar">
                        {{ \Illuminate\Support\Str::of($familySummary['owner_name'] ?? 'N')->substr(0, 1)->upper() }}
                    </div>
                    <div>
                        <strong>{{ $familySummary['owner_name'] ?? __('Titular da conta') }}</strong>
                        <span>{{ __('Conta principal') }} · {{ $familySummary['account_type'] ?? __('Usuário') }}</span>
                    </div>
                </div>

                <div class="family-metrics">
                    <div class="family-metric">
                        <strong>{{ (int) ($familySummary['console_count'] ?? 0) }}</strong>
                        <span>{{ __('Consoles') }}</span>
                    </div>
                    <div class="family-metric">
                        <strong>{{ (int) ($familySummary['games_count'] ?? 0) }}</strong>
                        <span>{{ __('Jogos') }}</span>
                    </div>
                    <div class="family-metric">
                        <strong>{{ (int) ($familySummary['saves_count'] ?? 0) }}</strong>
                        <span>{{ __('Saves') }}</span>
                    </div>
                </div>
            </div>
        </x-ui.card>
    </x-account.section>

    <x-account.section :title="__('Consoles')">
        @if(collect($consoles)->isNotEmpty())
            <div class="console-grid">
                @foreach($consoles as $console)
                    <x-console.card :console="$console" />
                @endforeach
            </div>
        @else
            <x-ui.card class="empty-card">
                <div class="empty-copy">
                    <strong>{{ __('Nenhum console conectado ainda') }}</strong>
                    <span>{{ __('Quando um Nintendo Switch for vinculado, ele aparece aqui com o ícone oficial e acesso rápido ao gerenciamento.') }}</span>
                </div>
            </x-ui.card>
        @endif
    </x-account.section>

    <x-account.section :title="__('Jogos')">
        <x-game.horizontal-list :games="$games" />
    </x-account.section>
@endsection
