@props([
    'title' => __('Apoie o NPShop'),
    'preheader' => '',
    'ctaUrl' => '#',
    'ctaLabel' => __('Doar agora'),
])

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
</head>
<body style="margin:0; background:#f4f6fb; font-family:'Inter', 'Segoe UI', system-ui, sans-serif;">
    <div style="max-width:700px; margin:0 auto; padding:24px 16px;">
        <div style="background:#fff; border-radius:24px; padding:32px; box-shadow:0 20px 60px rgba(15,23,42,.12);">
            <div style="text-align:center; margin-bottom:24px;">
                <img src="{{ asset('assets/logo.png') }}" alt="NPShop" width="140" style="display:inline-block; margin-bottom:12px;" />
                <p style="margin:0; font-size:12px; color:#94a3b8; letter-spacing:.2em; text-transform:uppercase;">{{ $preheader }}</p>
            </div>
            <h1 style="margin-top:0; margin-bottom:16px; font-size:28px; color:#0f172a; line-height:1.2;">{{ $title }}</h1>
            <div style="font-size:16px; color:#475467; line-height:1.6;">
                {{ $slot }}
            </div>
            @if($ctaUrl)
                <div style="text-align:center; margin-top:32px;">
                    <a href="{{ $ctaUrl }}" style="background:#1d4ed8; color:#fff; text-decoration:none; padding:14px 38px; border-radius:999px; font-weight:600; display:inline-flex; align-items:center; justify-content:center; box-shadow:0 10px 20px rgba(29,78,216,.3);">
                        {{ $ctaLabel }}
                    </a>
                </div>
            @endif
            <p style="margin-top:32px; font-size:12px; color:#94a3b8; text-align:center;">{{ __('Receba novidades e impacto direto no servidor da comunidade.') }}</p>
        </div>
    </div>
</body>
</html>
