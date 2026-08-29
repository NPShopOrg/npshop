@php
    $adsenseClient = config('services.adsense.client');
    $adsenseSlot = config('services.adsense.dashboard_slot');
@endphp

@if(!empty($adsenseClient) && !empty($adsenseSlot))
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="small text-muted mb-2">{{ __('Publicidade') }}</div>
            <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ $adsenseClient }}" crossorigin="anonymous"></script>
            <ins class="adsbygoogle"
                 style="display:block"
                 data-ad-client="{{ $adsenseClient }}"
                 data-ad-slot="{{ $adsenseSlot }}"
                 data-ad-format="auto"
                 data-full-width-responsive="true"></ins>
            <script>
                (adsbygoogle = window.adsbygoogle || []).push({});
            </script>
        </div>
    </div>
@endif
