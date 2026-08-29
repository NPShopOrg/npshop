{{-- Botão de wishlist (coração) reutilizável.
     Params: $titleid (obrigatório), $title (opcional), $variant ('icon'|'full', default 'icon'). --}}
@php
    $wlTitleId = strtoupper(trim((string) ($titleid ?? '')));
    $wlOn = nps_is_wishlisted($wlTitleId);
    $wlVariant = $variant ?? 'icon';
@endphp
@if($wlTitleId !== '')
<button type="button"
        class="nps-wish-btn {{ $wlOn ? 'is-on' : '' }} nps-wish-{{ $wlVariant }}"
        data-wish-titleid="{{ $wlTitleId }}"
        aria-pressed="{{ $wlOn ? 'true' : 'false' }}"
        title="{{ $wlOn ? __('Na sua lista de desejos') : __('Adicionar à lista de desejos') }}">
    <i class="bi {{ $wlOn ? 'bi-heart-fill' : 'bi-heart' }}"></i>
    @if($wlVariant === 'full')
        <span class="nps-wish-label">{{ $wlOn ? __('Na lista de desejos') : __('Lista de desejos') }}</span>
    @endif
</button>
@endif
