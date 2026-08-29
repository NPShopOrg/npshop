<?php

return [
    'schema' => env('NSP_MANIFEST_SCHEMA', 'nps-v1'),

    'cdn_base_url' => rtrim(
        (string) env('NSP_MANIFEST_CDN_BASE_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/') . '/file/npshop'),
        '/'
    ),

    'hactool_binary' => env('NSP_MANIFEST_HACTOOL_BINARY', '/usr/local/bin/hactool'),
    'keys_path' => env('NSP_MANIFEST_KEYS_PATH', ''),

    'temporary_directory' => env(
        'NSP_MANIFEST_TEMP_DIR',
        storage_path('app/tmp_nsp_manifests')
    ),

    // The NSP and its extracted NCAs coexist while one package is processed.
    'free_space_reserve_bytes' => (int) env(
        'NSP_MANIFEST_FREE_SPACE_RESERVE_BYTES',
        2 * 1024 * 1024 * 1024
    ),
];
