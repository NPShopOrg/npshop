<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Erro') | NPShop</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('assets/logo.png') }}">
    <style>
        body {
            margin: 0;
            min-height: 100vh;
            font-family: "Segoe UI", system-ui, sans-serif;
            background:
                radial-gradient(circle at top left, rgba(37, 99, 235, .18), transparent 30%),
                radial-gradient(circle at bottom right, rgba(22, 163, 74, .12), transparent 28%),
                linear-gradient(180deg, #f8fbff 0%, #eef3f9 100%);
            color: #0f172a;
        }

        .error-shell {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }

        .error-card {
            width: min(100%, 780px);
            background: rgba(255, 255, 255, .96);
            border: 1px solid #dbe4ee;
            border-radius: 28px;
            box-shadow: 0 24px 60px rgba(15, 23, 42, .10);
            overflow: hidden;
        }

        .error-card-inner {
            padding: 2rem;
        }

        .error-brand {
            display: inline-flex;
            align-items: center;
            gap: .85rem;
            margin-bottom: 1.25rem;
            text-decoration: none;
            color: inherit;
        }

        .error-brand img {
            width: 56px;
            height: 56px;
            border-radius: 16px;
            box-shadow: 0 10px 24px rgba(37, 99, 235, .22);
        }

        .error-brand strong {
            display: block;
            font-size: 1.1rem;
        }

        .error-brand span {
            display: block;
            color: #64748b;
            font-size: .92rem;
        }

        .error-code {
            display: inline-flex;
            padding: .45rem .85rem;
            border-radius: 999px;
            background: #eff6ff;
            color: #1d4ed8;
            font-size: .82rem;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
        }

        h1 {
            font-size: clamp(2rem, 5vw, 3.6rem);
            line-height: 1;
            margin: 1rem 0 .6rem;
        }

        .error-lead {
            font-size: 1.02rem;
            line-height: 1.65;
            color: #475569;
            margin: 0;
        }

        .error-help {
            margin-top: 1.5rem;
            padding: 1rem 1.1rem;
            border-radius: 20px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
        }

        .error-help strong {
            display: block;
            margin-bottom: .45rem;
            font-size: .92rem;
        }

        .error-help p {
            margin: 0;
            color: #64748b;
            line-height: 1.6;
        }

        .error-actions {
            display: flex;
            flex-wrap: wrap;
            gap: .75rem;
            margin-top: 1.6rem;
        }

        .error-actions a,
        .error-actions button {
            appearance: none;
            border: 0;
            text-decoration: none;
            cursor: pointer;
            padding: .95rem 1.15rem;
            border-radius: 16px;
            font-weight: 800;
            font-size: .95rem;
        }

        .error-actions .primary {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #fff;
            box-shadow: 0 14px 28px rgba(37, 99, 235, .2);
        }

        .error-actions .secondary {
            background: #fff;
            color: #0f172a;
            border: 1px solid #dbe4ee;
        }

        .error-footer {
            margin-top: 1rem;
            color: #64748b;
            font-size: .88rem;
        }

        @media (max-width: 767.98px) {
            .error-card-inner {
                padding: 1.25rem;
            }

            .error-actions {
                flex-direction: column;
            }

            .error-actions a,
            .error-actions button {
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <div class="error-shell">
        <div class="error-card">
            <div class="error-card-inner">
                <a class="error-brand" href="{{ url('/') }}">
                    <img src="{{ asset('assets/logo.png') }}" alt="NPShop">
                    <span>
                        <strong>NPShop</strong>
                        <span>{{ __('Comunidade, automação e premium acessível') }}</span>
                    </span>
                </a>

                <span class="error-code">@yield('code', 'Erro')</span>
                <h1>@yield('headline', 'Algo saiu do esperado')</h1>
                <p class="error-lead">@yield('message', 'Tente novamente em instantes ou volte para a página inicial.')</p>

                <div class="error-help">
                    <strong>{{ __('O que fazer agora') }}</strong>
                    <p>@yield('help', 'Recarregue a página, volte para a home ou tente novamente mais tarde. Se persistir, avise o suporte com o horário e a ação que gerou o erro.')</p>
                </div>

                <div class="error-actions">
                    <a href="{{ url('/') }}" class="primary">{{ __('Ir para a home') }}</a>
                    <button type="button" class="secondary" onclick="window.history.back()">{{ __('Voltar') }}</button>
                    @yield('extra-actions')
                </div>

                <div class="error-footer">
                    {{ __('Se continuar acontecendo, envie os detalhes para') }} <strong>{{ nps_support_email() }}</strong>.
                </div>
            </div>
        </div>
    </div>
</body>
</html>
