<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Login Concluído') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f6f8fc; color: #333; display: flex; align-items: center; justify-content: center; height: 100vh; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .card { background-color: #ffffff; border: 1px solid #d1d9e6; border-radius: 12px; padding: 2.5rem; max-width: 450px; text-align: center; box-shadow: 0 10px 25px rgba(0,0,0,0.05); }
        .text-success { color: #e60012 !important; }
        .logo { max-width: 80px; margin-bottom: 1rem; }
    </style>
</head>
<body>
    <div class="card">
        <img src="{{ url('assets/logo.png') }}" alt="NPShop Logo" class="logo">
        <h1 class="display-4 text-success mb-3">✓</h1>
        <h3 class="mb-3">{{ __('Tudo Certo!') }}</h3>
        <p class="text-muted">{{ __('A autenticação foi concluída com sucesso. Você já pode fechar esta aba e voltar para o aplicativo NPShop Companion.') }}</p>
    </div>
    
    <script>
        // Tenta fechar a aba automaticamente após 3 segundos
        setTimeout(() => {
            window.close();
        }, 3000);
    </script>
</body>
</html>
