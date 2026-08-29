<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Badges de {{ $profileUser->name }} | NPShop</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
</head>
<body class="bg-light">
<div class="container py-4 py-md-5">
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body p-4">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div>
                    <h3 class="mb-1">
                        {{ $profileUser->name }}
                        @if($profileUser->primaryBadge)
                            <span class="badge rounded-pill ms-1"
                                  style="background: {{ $profileUser->primaryBadge->bg_color }}; color: {{ $profileUser->primaryBadge->color }};">
                                <i class="bi {{ $profileUser->primaryBadge->icon }}"></i> {{ $profileUser->primaryBadge->name }}
                            </span>
                        @endif
                    </h3>
                    <div class="text-muted small">{{ __('Perfil público de conquistas no NPShop') }}</div>
                </div>
                <a href="{{ route('home') }}" class="btn btn-sm btn-outline-secondary">{{ __('Visitar NPShop') }}</a>
            </div>
            <div class="row g-2 mt-2">
                <div class="col-6 col-md-4"><div class="border rounded p-2 bg-white"><small class="text-muted d-block">{{ __('Jogos') }}</small><strong>{{ $stats['games'] }}</strong></div></div>
                <div class="col-6 col-md-4"><div class="border rounded p-2 bg-white"><small class="text-muted d-block">{{ __('Saves') }}</small><strong>{{ $stats['saves'] }}</strong></div></div>
                <div class="col-6 col-md-4"><div class="border rounded p-2 bg-white"><small class="text-muted d-block">{{ __('Posts') }}</small><strong>{{ $stats['posts'] }}</strong></div></div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <h5 class="mb-3">{{ __('Badges desbloqueados') }}</h5>
            <div class="row g-2">
                @forelse($profileUser->badges as $badge)
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="border rounded p-3 bg-white h-100">
                            <div class="d-flex align-items-center gap-2">
                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center border"
                                      style="width:34px;height:34px;background: {{ $badge->bg_color }};color: {{ $badge->color }};">
                                    <i class="bi {{ $badge->icon }}"></i>
                                </span>
                                <div>
                                    <strong class="d-block small">{{ $badge->name }}</strong>
                                    <small class="text-muted">{{ $badge->description }}</small>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12">
                        <div class="text-muted">{{ __('Nenhuma badge desbloqueada ainda.') }}</div>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</div>
</body>
</html>

