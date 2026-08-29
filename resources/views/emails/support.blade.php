<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body {
            font-family: 'Inter', system-ui, sans-serif;
            background: #f3f4f6;
            color: #1f2937;
            margin: 0;
            padding: 0;
        }
        .container {
            width: 100%;
            padding: 32px 16px;
            box-sizing: border-box;
        }
        .card {
            max-width: 600px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 12px;
            padding: 32px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.15);
        }
        .brand {
            font-weight: 700;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: 0.2em;
            font-size: 12px;
        }
        h1 {
            margin-top: 0;
            font-size: 24px;
        }
        .body {
            margin: 24px 0;
            line-height: 1.6;
        }
        .meta {
            background: #f9fafb;
            border-radius: 8px;
            padding: 16px;
            font-size: 14px;
        }
        .meta-item + .meta-item {
            margin-top: 8px;
        }
        .footer {
            font-size: 12px;
            color: #6b7280;
            text-align: center;
            margin-top: 32px;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="card">
        <div class="brand">NPShop Support</div>
        <h1>{{ $title }}</h1>
        <div class="body">{!! nl2br(e($body)) !!}</div>

        @if(!empty($meta))
            <div class="meta">
                <strong>{{ __('Contexto') }}</strong>
                @foreach($meta as $label => $value)
                    <div class="meta-item">
                        <strong>{{ $label }}:</strong>
                        <span>{{ $value }}</span>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="footer">{{ __('Enviado via infraestrutura NPShop.') }}</div>
    </div>
</div>
</body>
</html>
