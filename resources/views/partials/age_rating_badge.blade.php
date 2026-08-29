@php
    $rating = strtoupper(trim((string) ($rating ?? '')));
    $palette = [
        'L' => ['label' => 'L', 'class' => 'nps-age-rating--l'],
        '10+' => ['label' => '10', 'class' => 'nps-age-rating--10'],
        '12+' => ['label' => '12', 'class' => 'nps-age-rating--12'],
        '14+' => ['label' => '14', 'class' => 'nps-age-rating--14'],
        '16+' => ['label' => '16', 'class' => 'nps-age-rating--16'],
        '18+' => ['label' => '18', 'class' => 'nps-age-rating--18'],
    ];
    $meta = $palette[$rating] ?? $palette['L'];
    $resolvedRating = array_key_exists($rating, $palette) ? $rating : 'L';
@endphp

<span class="nps-age-rating {{ $meta['class'] }}" title="{{ __('Classificação etária') }} {{ $resolvedRating }}" aria-label="{{ __('Classificação etária') }} {{ $resolvedRating }}">
    {{ $meta['label'] }}
</span>
