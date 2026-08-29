<!doctype html>
<html lang="pt-BR">
<head>
    @include('partials.analytics.gtag')
    <meta charset="utf-8">
    <title>{{ __('Autorizando dispositivo…') }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>body {
            font-family: system-ui, -apple-system, Segoe UI, Roboto, Ubuntu, Arial, sans-serif;
            padding: 24px
        }</style>
</head>
<body>
<div class="container py-4">
    <h1 class="h5 mb-3">{{ __('Conectando dispositivo…') }}</h1>

    <div class="card">
        <div class="card-body">
            <p class="mb-2">{{ __('Use uma câmera para ler o QR ou digitar o código:') }}</p>
            <div class="d-flex align-items-center gap-3">
                <span class="badge bg-primary fs-6">{{ $user_code }}</span>
                <div class="spinner-border text-secondary" role="status" aria-hidden="true"></div>
                <span class="text-muted">{{ __('Aguardando aprovação…') }}</span>
            </div>

            <div class="mt-3 small text-muted">
                {{ __('Esta página atualizará automaticamente quando o dispositivo for aprovado.') }}
            </div>
        </div>
    </div>
</div>
<script>
    (function () {
        const code = @json($user_code);
        const pollUrl = @json(route('device.user_code_status', ['code' => $user_code]));
        const redirectUrl = @json(route('devices.index'));

        let timer = null;

        async function poll() {
            try {
                const res = await fetch(pollUrl, {headers: {'Accept': 'application/json'}});
                const data = await res.json();
                if (data && data.ok && data.approved) {
                    window.location.href = redirectUrl; // ✅ redireciona quando aprovado
                    return;
                }
            } catch (e) {
                // silencioso
            }
            timer = setTimeout(poll, 2000);
        }

        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                if (timer) clearTimeout(timer);
            } else {
                poll();
            }
        });

        poll();
    })();
</script>
</body>
</html>

