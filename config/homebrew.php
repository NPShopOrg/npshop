<?php

return [
    'min_supported_app_version' => env('HOMEBREW_MIN_APP_VERSION', '2.5.1'),

    // Kill-switch da fila de install do sysmodule (app puxa via /install-queue/pull).
    // Desligado (false) => pull não serve NADA e enqueue rejeita: o console nunca
    // recebe job pra instalar. Usado quando a fila crasha as versões atuais do app.
    'install_queue_enabled' => env('HOMEBREW_INSTALL_QUEUE_ENABLED', true),

    // Segredo compartilhado p/ chamadas internas confiáveis do MITM/local relay.
    // Vazio = desliga o caminho interno (só DeviceAuth normal).
    'nps_internal_secret' => env('NPS_INTERNAL_SECRET', ''),

    // Base HTTP do online/auth.js. No export comunitário, cai no APP_URL atual
    // até a comunidade plugar seu próprio relay/capture stack.
    'online_auth_base' => env('NPS_ONLINE_AUTH_BASE', rtrim((string) env('APP_URL', 'http://localhost'), '/')),

    // Chave opcional para rotas HTTP internas de operação comunidade/comunidade.
    'internal_online_key' => env('INTERNAL_ONLINE_KEY', ''),

    'community_min_app_version' => env('HOMEBREW_COMMUNITY_MIN_APP_VERSION', env('HOMEBREW_MIN_APP_VERSION', '2.5.1')),
    // [modelo torrent] DESLIGADO: 0 desativa a concessao (o proprio
    // FirstDeviceTrialService retorna false quando trialBytes <= 0). Nao ha mais
    // franquia de banda a liberar -- o download vem do swarm, nao da nossa banda.
    // Para retomar, basta um valor > 0 aqui ou no env.
    'first_device_trial_bytes' => (int) env('HOMEBREW_FIRST_DEVICE_TRIAL_BYTES', 0),
    'first_device_trial_days' => (int) env('HOMEBREW_FIRST_DEVICE_TRIAL_DAYS', 3),
    // console_state user binding strategy:
    // - enforce: ignore user_id from payload and use approved device binding
    // - shadow: keep legacy payload user_id behavior while logging divergence
    'console_state_user_binding_mode' => env('HOMEBREW_CONSOLE_STATE_USER_BINDING_MODE', 'enforce'),
    'github_repo' => env('HOMEBREW_GITHUB_REPO', 'NPShop/NPShopSwitch'),
    'github_asset_name' => env('HOMEBREW_GITHUB_ASSET_NAME', 'NPShopSwitch.nro'),
    'cdn_base' => rtrim((string) env('HOMEBREW_CDN_BASE', rtrim((string) env('APP_URL', 'http://localhost'), '/') . '/file/npshop'), '/'),
    'tinfoil_public_key_path' => env('HOMEBREW_TINFOIL_PUBLIC_KEY_PATH', ''),
    'tinfoil_use_zlib' => env('HOMEBREW_TINFOIL_USE_ZLIB', false),
    'b2_tiny_range_proxy_max_bytes' => (int) env('HOMEBREW_B2_TINY_RANGE_PROXY_MAX_BYTES', 256 * 1024),
];
