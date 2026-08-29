<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Autorizar NPShop Companion') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f6f8fc; color: #333; display: flex; align-items: center; justify-content: center; height: 100vh; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .card { background-color: #ffffff; border: 1px solid #d1d9e6; border-radius: 12px; padding: 2.5rem; max-width: 450px; text-align: center; box-shadow: 0 10px 25px rgba(0,0,0,0.05); }
        .btn-primary { background-color: #e60012; border: none; color: #fff; font-weight: bold; }
        .btn-primary:hover { background-color: #ff1a1a; color: #fff; }
        .logo { max-width: 120px; margin-bottom: 1.5rem; }
        .op-id { background: #eee; padding: 5px 10px; border-radius: 4px; font-family: monospace; font-size: 0.9rem; }
    </style>
</head>
<body>
    <div class="card">
        <img src="{{ url('assets/logo.png') }}" alt="NPShop Logo" class="logo">
        <h3 class="mb-3">{{ __('Autorizar Aplicativo') }}</h3>
        <p class="mb-4">{{ __('O') }} <strong>NPShop Online Companion</strong> {{ __('deseja se conectar à sua conta.') }}</p>
        
        <div class="mb-4 text-start small border p-3 rounded bg-light">
            <strong>{{ __('Detalhes da Operação:') }}</strong><br>
            <span class="text-muted">{{ __('Acesso:') }}</span> Multiplayer LDN Relay Orchestration<br>
            <span class="text-muted">{{ __('Token ID:') }}</span> <span class="op-id">{{ substr($token, 0, 8) }}...</span>
        </div>
        
        <form action="{{ route('companion.login.approve') }}" method="POST">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <button type="submit" class="btn btn-primary w-100 py-2">{{ __('Autorizar Aplicativo') }}</button>
        </form>
        <p class="mt-3 small text-muted">{{ __('Se você não solicitou este login, pode fechar esta aba com segurança.') }}</p>
    </div>
</body>
</html>
