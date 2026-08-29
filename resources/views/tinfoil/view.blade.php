<style>
    .tinfoil-access {
        --n-red: #e60012;
        --n-red-dark: #a40011;
        --n-ink: #151515;
        --n-soft: #f4f6fa;
    }
    .tinfoil-access .hero {
        border-radius: 16px;
        background: linear-gradient(145deg, var(--n-red) 0%, var(--n-red-dark) 100%);
        color: #fff;
        padding: 1rem 1.1rem;
        box-shadow: 0 12px 30px rgba(230, 0, 18, 0.22);
    }
    .tinfoil-access .hero h4 {
        font-weight: 900;
        letter-spacing: -0.2px;
        font-size: 1.35rem;
        margin-bottom: .35rem;
    }
    .tinfoil-access .hero p {
        margin: 0;
        font-size: 1.02rem;
        color: #fff;
        opacity: .95;
    }
    .tinfoil-access .step-card {
        border: 1px solid #e5e9f3;
        border-radius: 14px;
        padding: .95rem 1rem;
        background: #fff;
    }
    .tinfoil-access .step-title {
        font-size: 1.08rem;
        font-weight: 800;
        color: var(--n-ink);
        margin-bottom: .35rem;
    }
    .tinfoil-access .step-text {
        font-size: 1rem;
        color: #2a2d33;
        margin: 0;
    }
    .tinfoil-access .btn-dot {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 26px;
        height: 26px;
        border-radius: 999px;
        font-size: .88rem;
        font-weight: 800;
        margin-right: .25rem;
        color: #fff;
    }
    .tinfoil-access .dot-a { background: #2eaf54; }
    .tinfoil-access .dot-b { background: #ff6a13; }
    .tinfoil-access .dot-x { background: #2f7fe6; }
    .tinfoil-access .dot-y { background: #f0be1f; color: #1f1f1f; }
    .tinfoil-access .cred-table {
        border: 1px solid #dfe5f2;
        border-radius: 14px;
        overflow: hidden;
    }
    .tinfoil-access .cred-row {
        display: grid;
        grid-template-columns: 150px 1fr;
        border-bottom: 1px solid #eef2f8;
    }
    .tinfoil-access .cred-row:last-child { border-bottom: 0; }
    .tinfoil-access .cred-key {
        background: var(--n-soft);
        color: #525968;
        font-size: .92rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .4px;
        padding: .85rem .95rem;
    }
    .tinfoil-access .cred-val {
        padding: .85rem .95rem;
        font-size: 1.04rem;
        font-weight: 800;
        color: #131722;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
        word-break: break-word;
        background: #fff;
    }
    .tinfoil-access .hint {
        background: #f7f9fd;
        border: 1px solid #e6ebf5;
        border-radius: 12px;
        padding: .8rem .9rem;
        font-size: .98rem;
        color: #2c313a;
    }
    @media (max-width: 576px) {
        .tinfoil-access .hero h4 { font-size: 1.18rem; }
        .tinfoil-access .hero p { font-size: .98rem; }
        .tinfoil-access .cred-row { grid-template-columns: 1fr; }
        .tinfoil-access .cred-key { padding-bottom: .4rem; }
        .tinfoil-access .cred-val { padding-top: .3rem; font-size: 1rem; }
    }
</style>

<div class="tinfoil-access">
    <div class="hero mb-3">
        <h4><i class="fas fa-gamepad me-2"></i>{{ __('Acesso Tinfoil Premium') }}</h4>
        <p>{{ __('Use os dados abaixo para conectar o File Browser no console.') }}</p>
    </div>

    <div class="hint mb-3">
        <div class="fw-bold mb-1">{{ __('Como funciona o acesso') }}</div>
        <div>{{ __('Este acesso faz parte do benefício premium anual por apoio. Ele não é um plano recorrente: quando as doações aprovadas somam 49,90 coins ou mais dentro de até 12 meses, o acesso premium fica liberado por 12 meses a partir da doação que completou esse valor. 1 coin = 1 unidade da moeda do seu pagamento.') }}</div>
    </div>

    <div class="step-card mb-3">
        <div class="step-title">{{ __('Passos rápidos no console') }}</div>
        <p class="step-text mb-2">
            {{ __('Abra o') }} <strong>File Browser</strong> {{ __('e crie um novo registro com o botão') }}
            <span class="btn-dot dot-b">-</span>.
        </p>
        <p class="step-text">
            {{ __('Depois de preencher, finalize com o botão') }}
            <span class="btn-dot dot-x">X</span>
            {{ __('para salvar.') }}
        </p>
    </div>

@php
    $publicBase = nps_public_base_url();
    $publicScheme = parse_url($publicBase, PHP_URL_SCHEME) ?: 'https';
    $publicPort = parse_url($publicBase, PHP_URL_PORT);
    $publicPath = parse_url($publicBase, PHP_URL_PATH) ?: '/';
@endphp

    <div class="cred-table mb-3">
        <div class="cred-row">
            <div class="cred-key">{{ __('Protocol') }}</div>
            <div class="cred-val">{{ $publicScheme }}</div>
        </div>
        <div class="cred-row">
            <div class="cred-key">{{ __('Host') }}</div>
            <div class="cred-val">{{ nps_public_host_label() }}</div>
        </div>
        <div class="cred-row">
            <div class="cred-key">{{ __('Port') }}</div>
            <div class="cred-val">{{ $publicPort ?: ($publicScheme === 'https' ? 443 : 80) }}</div>
        </div>
        <div class="cred-row">
            <div class="cred-key">{{ __('Path') }}</div>
            <div class="cred-val">{{ $publicPath }}</div>
        </div>
        <div class="cred-row">
            <div class="cred-key">{{ __('Username') }}</div>
            <div class="cred-val">{{ $access->username }}</div>
        </div>
        <div class="cred-row">
            <div class="cred-key">{{ __('Password') }}</div>
            <div class="cred-val">{{ __('(a senha cadastrada para este usuário)') }}</div>
        </div>
        <div class="cred-row">
            <div class="cred-key">{{ __('Title') }}</div>
            <div class="cred-val">NPShop</div>
        </div>
        <div class="cred-row">
            <div class="cred-key">{{ __('Enabled') }}</div>
            <div class="cred-val">YES</div>
        </div>
    </div>

    <div class="hint mb-3">
        <div class="fw-bold mb-1">{{ __('Mapa de botões') }}</div>
        <div>
            <span class="btn-dot dot-a">A</span>
            <span class="btn-dot dot-b">B</span>
            <span class="btn-dot dot-x">X</span>
            <span class="btn-dot dot-y">Y</span>
            <span class="ms-1">{{ __('Use o') }} <strong>-</strong> {{ __('para criar e') }} <strong>X</strong> {{ __('para salvar.') }}</span>
        </div>
    </div>
</div>
