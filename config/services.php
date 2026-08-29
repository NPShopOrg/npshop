<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */
    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],
    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'discord' => [
        'webhook_announcements' => env('DISCORD_WEBHOOK_ANNOUNCEMENTS'),
        'webhook_games' => env('DISCORD_WEBHOOK_GAMES'),
        'webhook_donations' => env('DISCORD_WEBHOOK_DONATIONS'),
        'client_id' => env('DISCORD_CLIENT_ID'),
        'client_secret' => env('DISCORD_CLIENT_SECRET'),
        'redirect' => env('DISCORD_REDIRECT_URI'),
        'bot_token' => env('DISCORD_BOT_TOKEN'),
        'public_key' => env('DISCORD_PUBLIC_KEY'),
        'guild_id' => env('DISCORD_GUILD_ID'),
        'roles' => [
            'beta' => env('DISCORD_ROLE_BETA'),
            'beta_testers' => env('DISCORD_ROLE_BETA_TESTERS', env('DISCORD_ROLE_BETA')),
            'premium' => env('DISCORD_ROLE_PREMIUM'),
        ],
        'nickname_sync_enabled' => (bool) env('DISCORD_NICKNAME_SYNC_ENABLED', false),
        'support_channel_id'   => env('DISCORD_SUPPORT_CHANNEL_ID', ''),
        'donation_channel_id'  => env('DISCORD_DONATION_CHANNEL_ID', ''),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'onedrive' => [
        'client_id' => env('ONEDRIVE_CLIENT_ID'),
        'client_secret' => env('ONEDRIVE_CLIENT_SECRET'),
        'redirect_uri' => env('ONEDRIVE_REDIRECT_URI'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        'picker_api_key' => env('GOOGLE_PICKER_API_KEY'),
    ],

    'github' => [
        'client_id' => env('GITHUB_CLIENT_ID'),
        'client_secret' => env('GITHUB_CLIENT_SECRET'),
        'redirect' => env('GITHUB_REDIRECT_URI'),
    ],

    'microsoft' => [
        'client_id' => env('MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
        'redirect' => env('MICROSOFT_REDIRECT_URI'),
        'tenant' => env('MICROSOFT_TENANT_ID', 'common'),
    ],
    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'mercadopago' => [
        'access_token' => env('MERCADOPAGO_ACCESS_TOKEN', ''),
        'public_key' => env('MERCADOPAGO_PUBLIC_KEY', ''),
        'mode' => env('MERCADOPAGO_MODE', 'live'),
    ],

    'twitch' => [
        'client_id' => env('TWITCH_CLIENT_ID', env('IGDB_CLIENT_ID')),
        'client_secret' => env('TWITCH_CLIENT_SECRET', env('IGDB_CLIENT_SECRET')),
        'redirect' => env('TWITCH_REDIRECT_URI'),
    ],

    'edizon' => [
        'repo_path' => env('EDIZON_REPO_PATH', base_path('resources/edizon/EdiZon_CheatsConfigsAndScripts')),
    ],

    'adsense' => [
        'enabled' => (bool) env('ADSENSE_ENABLED', false),
        'safe_mode' => (bool) env('ADSENSE_SAFE_MODE', false),
        'client' => env('ADSENSE_CLIENT', ''),
        'dashboard_slot' => env('ADSENSE_DASHBOARD_SLOT', ''),
    ],

    'google_analytics' => [
        'measurement_id' => env('GA4_MEASUREMENT_ID'),
        'api_secret' => env('GA4_API_SECRET'),
        'timeout' => (float) env('GA4_HTTP_TIMEOUT', 1),
        'queue' => (bool) env('GA4_QUEUE_EVENTS', false),
        'queue_connection' => env('GA4_QUEUE_CONNECTION', 'sync'),
    ],

    'igdb' => [
        'client_id' => env('IGDB_CLIENT_ID'),
        'client_secret' => env('IGDB_CLIENT_SECRET'),
        'redirect_uri' => env('IGDB_REDIRECT_URI'),
    ],

    'translation' => [
        'base_url' => env('TRANSLATION_BASE_URL'),
        'api_key' => env('TRANSLATION_API_KEY'),
        'provider' => env('TRANSLATION_PROVIDER', 'libretranslate'),
        'target_locale' => env('TRANSLATION_TARGET_LOCALE', 'pt-BR'),
        'storage_provider' => env('TRANSLATION_STORAGE_PROVIDER', 'b2'),
    ],

    'qbit' => [
        'url' => env('QBIT_URL'),
        'user' => env('QBIT_USER'),
        'pass' => env('QBIT_PASS'),
        'category' => env('QBIT_CATEGORY', 'laravel'),
        // Probe de conteúdo (último recurso). Roda HOST-SIDE (mesmo lugar do qBittorrent
        // e do TorrentCompletedJob); usa services.torrent.download_path para ler o parcial.
        // ON por padrão quando a infra existe; QBIT_PROBE_ENABLED=0 desliga.
        'probe_enabled' => (bool) env('QBIT_PROBE_ENABLED', true),
    ],

    'torrent' => [
        'download_path' => env('TORRENT_DOWNLOAD_PATH', '/data/torrents/completed'),
        'keep_seeding' => (bool) env('TORRENT_KEEP_SEEDING', false),
        // Auto-chunk v3: gerar chunks + manifest + install.json após o upload ao B2.
        'auto_chunk_v3' => (bool) env('TORRENT_AUTO_CHUNK_V3', true),
        'b2_queue' => env('TORRENT_B2_QUEUE', 'torrent-b2'),
        'chunk_queue' => env('TORRENT_CHUNK_QUEUE', 'torrent-chunk'),
    ],

    // Pipeline desktop app
    'pipeline' => [
        'app_secret'  => env('PIPELINE_APP_SECRET'),
        'b2_key_id'   => env('PIPELINE_B2_KEY_ID'),
        'b2_app_key'  => env('PIPELINE_B2_APP_KEY'),
        // Fonte do prod.keys servido ao cliente. Vazio => usa nsp-manifests.keys_path
        // (mesmo arquivo que o chunk-game-v3 usa). Nunca hardcode no controller.
        'prod_keys_path' => env('PIPELINE_PROD_KEYS_PATH'),
        // Contribuidores CONFIÁVEIS que sobem DIRETO pro catálogo (games/<tid>/<type>/),
        // pulando a quarentena (incoming/) e a promoção por cópia. Enquanto a
        // contribuição é de 1 curador, ele entra aqui. Outros seguem na quarentena.
        'contrib_trusted_uids' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('PIPELINE_CONTRIB_TRUSTED_UIDS', '19237'))
        ))),
        'update_version' => env('PIPELINE_UPDATE_VERSION', ''),
        'update_url' => env('PIPELINE_UPDATE_URL', ''),
        'update_sha256' => env('PIPELINE_UPDATE_SHA256', ''),
        'update_mandatory' => (bool) env('PIPELINE_UPDATE_MANDATORY', false),
        'update_min_version' => env('PIPELINE_UPDATE_MIN_VERSION', ''),
        'update_notes' => env('PIPELINE_UPDATE_NOTES', ''),
        'update_published_at' => env('PIPELINE_UPDATE_PUBLISHED_AT', ''),
    ],

    // NPHome — "Pokémon Home" do NPShop. LIBERADO GERAL (2026-08-05). Lista vazia =
    // todos os usuários logados. P/ re-gatear (ex.: manutenção), defina NPHOME_ALLOWED_UIDS.
    'nphome' => [
        'engine_url' => env('NPHOME_ENGINE_URL', 'http://127.0.0.1:8791'),
        'allowed_uids' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('NPHOME_ALLOWED_UIDS', ''))
        ))),
    ],

    'b2' => [
        'cdn_base' => rtrim((string) env('B2_CDN_BASE', ''), '/'),
        'cdn_token_auth' => (bool) env('B2_CDN_TOKEN_AUTH', false),
        'cdn_token_key' => env('B2_CDN_TOKEN_KEY', ''),
        'cdn_token_ttl' => (int) env('B2_CDN_TOKEN_TTL', 86400),
        'cdn_include_bucket_in_path' => (bool) env('B2_INCLUDE_BUCKET_IN_PATH', false),
        'download_ttl_seconds' => (int) env('B2_DOWNLOAD_TTL_SECONDS', 86400),
    ],


    'webpush' => [
        'vapid_public_key' => env('VAPID_PUBLIC_KEY'),
        'vapid_private_key' => env('VAPID_PRIVATE_KEY'),
        'vapid_subject' => env('VAPID_SUBJECT', 'mailto:community@example.invalid'),
    ],

    'libnx_eshop' => [
        // Exemplo: https://api.exemplo.com/libnx/eshop/search?query={query}
        'search_url' => env('LIBNX_ESHOP_SEARCH_URL', ''),
        // API oficial NLib (docs): GET /nx/:tid?lang=pt&fields=...
        'base_url' => env('LIBNX_ESHOP_BASE_URL', 'https://api.nlib.cc'),
    ],

    'affiliates' => [
        'outbound_signature_ttl_minutes' => (int) env('AFFILIATE_OUTBOUND_SIGNATURE_TTL_MINUTES', 43200),
        'eshop' => [
            'search_url' => env('AFFILIATE_ESHOP_SEARCH_URL', 'https://www.nintendo.com/us/search/#category=all&page=1&query={query}'),
            'affiliate_param' => env('AFFILIATE_ESHOP_PARAM', ''),
            'affiliate_code' => env('AFFILIATE_ESHOP_CODE', ''),
        ],
        'marketplaces' => [
            'amazon' => [
                'enabled' => (bool) env('AFFILIATE_AMAZON_ENABLED', true),
                'label' => env('AFFILIATE_AMAZON_LABEL', 'Amazon'),
                'search_url' => env('AFFILIATE_AMAZON_SEARCH_URL', 'https://www.amazon.com.br/s?k={query}'),
                'affiliate_param' => env('AFFILIATE_AMAZON_PARAM', 'tag'),
                'affiliate_code' => env('AFFILIATE_AMAZON_CODE', ''),
                'estimated_commission_rate' => (float) env('AFFILIATE_AMAZON_ESTIMATED_COMMISSION_RATE', 0.04),
            ],
            'mercadolivre' => [
                'enabled' => (bool) env('AFFILIATE_MERCADOLIVRE_ENABLED', true),
                'label' => env('AFFILIATE_MERCADOLIVRE_LABEL', 'Mercado Livre'),
                'search_url' => env('AFFILIATE_MERCADOLIVRE_SEARCH_URL', 'https://lista.mercadolivre.com.br/{query_slug}'),
                'affiliate_param' => env('AFFILIATE_MERCADOLIVRE_PARAM', ''),
                'affiliate_code' => env('AFFILIATE_MERCADOLIVRE_CODE', ''),
                'affiliate_url_template' => env('AFFILIATE_MERCADOLIVRE_URL_TEMPLATE', ''),
                'affiliate_prefer_social' => (bool) env('AFFILIATE_MERCADOLIVRE_PREFER_SOCIAL', false),
                'affiliate_extra_query' => env('AFFILIATE_MERCADOLIVRE_EXTRA_QUERY', ''),
                'estimated_commission_rate' => (float) env('AFFILIATE_MERCADOLIVRE_ESTIMATED_COMMISSION_RATE', 0.03),
                'site_id' => env('AFFILIATE_MERCADOLIVRE_SITE_ID', 'MLB'),
                'access_token' => env('AFFILIATE_MERCADOLIVRE_ACCESS_TOKEN', ''),
            ],
            'rakuten' => [
                'enabled' => (bool) env('AFFILIATE_RAKUTEN_ENABLED', false),
                'label' => env('AFFILIATE_RAKUTEN_LABEL', 'Rakuten'),
                'search_url' => env('AFFILIATE_RAKUTEN_SEARCH_URL', 'https://search.rakuten.co.jp/search/mall/{query}/'),
                'affiliate_param' => env('AFFILIATE_RAKUTEN_PARAM', ''),
                'affiliate_code' => env('AFFILIATE_RAKUTEN_CODE', ''),
                'estimated_commission_rate' => (float) env('AFFILIATE_RAKUTEN_ESTIMATED_COMMISSION_RATE', 0.02),
                'api_url' => env('AFFILIATE_RAKUTEN_API_URL', 'https://api.linksynergy.com/productsearch/1.0'),
                'access_token' => env('AFFILIATE_RAKUTEN_ACCESS_TOKEN', ''),
                'sid' => env('AFFILIATE_RAKUTEN_SID', ''),
                'language' => env('AFFILIATE_RAKUTEN_LANGUAGE', 'en_US'),
            ],
        ],
    ],

];
