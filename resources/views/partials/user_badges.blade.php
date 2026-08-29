@php
    $badgeSize = $size ?? 'sm';
    $badgeLimit = isset($limit) ? (int)$limit : 3;
    $primaryOnly = (bool)($primaryOnly ?? false);
    $allBadges = collect($user->badges ?? [])->where('is_active', true)->sortByDesc('priority')->values();
    $primary = null;
    if (!empty($user->primaryBadge) && ($user->primaryBadge->is_active ?? true)) {
        $primary = $user->primaryBadge;
    } elseif (!empty($user->primary_badge_id)) {
        $primary = $allBadges->firstWhere('id', (int)$user->primary_badge_id);
    }

    if ($primaryOnly) {
        $badges = collect($primary ? [$primary] : [])->take(1);
    } else {
        if ($primary) {
            $allBadges = collect([$primary])->merge($allBadges->reject(fn($b) => (int)$b->id === (int)$primary->id));
        }
        $badges = $allBadges->take(max(1, $badgeLimit));
    }

    $dim = match ($badgeSize) {
        'lg' => '26px',
        'md' => '22px',
        default => '18px',
    };
    $font = match ($badgeSize) {
        'lg' => '.95rem',
        'md' => '.82rem',
        default => '.72rem',
    };
@endphp

@if($badges->isNotEmpty())
    <span class="d-inline-flex align-items-center gap-1 nps-user-badges">
        @foreach($badges as $badge)
            <span
                class="rounded-circle d-inline-flex align-items-center justify-content-center border"
                style="width: {{ $dim }}; height: {{ $dim }}; background: {{ $badge->bg_color ?? '#eef2ff' }}; color: {{ $badge->color ?? '#4338ca' }}; font-size: {{ $font }}; border-color: rgba(15,23,42,.08) !important;"
                title="{{ $badge->name }} - {{ $badge->description }}"
                data-bs-toggle="tooltip"
            >
                <i class="bi {{ $badge->icon ?? 'bi-award' }}"></i>
            </span>
        @endforeach
    </span>
@endif
