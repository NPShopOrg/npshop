@php
    $provider = strtolower(trim((string) ($provider ?? '')));
@endphp

@if($provider === 'amazon')
    <span class="offers-store-mark amazon" aria-label="Amazon">
        <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false">
            <path fill="currentColor" d="M15.2 16.2c-.5.4-1.2.7-2 .7-.9 0-1.7-.3-2.2-.9-.5-.6-.8-1.3-.8-2.3 0-1.1.4-1.9 1.1-2.6.7-.6 1.7-.9 2.9-.9h1v-.4c0-.8-.4-1.2-1.3-1.2-.7 0-1.6.2-2.6.7l-.6-1.7c1.1-.5 2.3-.8 3.5-.8 1.2 0 2.1.3 2.7.8.6.6.9 1.4.9 2.6v3.4c0 .8.1 1.3.3 1.7h-2.4l-.5-.9Zm0-1.8v-1.5h-.7c-1.2 0-1.8.4-1.8 1.2 0 .3.1.6.3.8.2.2.5.3.9.3.5 0 .9-.3 1.3-.8Z"/>
            <path fill="#ff9900" d="M6 18.1c3.4 2 8.1 2.4 12 .9.6-.2 1.1.4.5.9-1.8 1.6-4.8 2.6-7.6 2.6-2 0-4.3-.6-5.9-1.9-.5-.4 0-.9.5-.5Zm12.7-1c.4-.5 1.7-.6 2.3-.5.2 0 .3.2.1.3-.2.2-.3 1.5-.2 2 .1.2-.1.3-.3.2-.4-.3-.9-1.4-1.9-2Z"/>
        </svg>
    </span>
@elseif($provider === 'mercadolivre')
    <span class="offers-store-mark mercadolivre" aria-label="Mercado Livre">
        <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false">
            <rect x="2" y="5" width="20" height="14" rx="7" fill="#ffe600"/>
            <path fill="#1f2937" d="M8.1 12.2c.5-.8 1.1-1.2 1.9-1.2.7 0 1.3.3 2 .9.7-.6 1.3-.9 2-.9.8 0 1.4.4 1.9 1.2l1 1.6-1.4.9-1-1.6c-.2-.3-.4-.5-.6-.5-.3 0-.7.3-1.1.8l-.8.9-.8-.9c-.4-.5-.8-.8-1.1-.8-.2 0-.4.2-.6.5l-1 1.6-1.4-.9 1-1.6Z"/>
            <path fill="#1f2937" d="M7.4 10.3c.8 0 1.5.6 1.5 1.4 0 .8-.7 1.4-1.5 1.4s-1.4-.6-1.4-1.4c0-.8.6-1.4 1.4-1.4Zm9.2 0c.8 0 1.4.6 1.4 1.4 0 .8-.6 1.4-1.4 1.4s-1.5-.6-1.5-1.4c0-.8.7-1.4 1.5-1.4Z"/>
        </svg>
    </span>
@else
    <span class="offers-store-mark generic">{{ strtoupper(substr($provider ?: '?', 0, 1)) }}</span>
@endif
