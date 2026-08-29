@props(['console'])

<x-ui.card class="console-card h-100">
    <div class="console-card-top">
        <img
            src="{{ $console->image }}"
            alt="{{ $console->name }}"
            class="console-image"
            loading="lazy">
    </div>

    <div class="console-card-copy">
        <div class="console-name">{{ $console->name }}</div>
        <div class="console-model">{{ $console->model }}</div>
    </div>

    <div class="console-card-footer">
        <span class="console-status">{{ $console->status }}</span>
        <a href="{{ route('devices.index') }}" class="console-link">{{ __('Gerenciar') }}</a>
    </div>
</x-ui.card>
