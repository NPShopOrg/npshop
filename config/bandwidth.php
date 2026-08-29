<?php

return [
    // Hard lock: only app telemetry (hb/downloads/report) can account bandwidth usage.
    'telemetry_only_accounting' => (bool) env('BANDWIDTH_TELEMETRY_ONLY_ACCOUNTING', true),
    // Real usage policy: quota debit is always 1:1 against completed downloads.
    'fair_use' => [
        'enabled' => (bool) env('BANDWIDTH_FAIR_USE_ENABLED', false),
        'quota_numerator' => (int) env('BANDWIDTH_FAIR_USE_NUMERATOR', 1),
        'quota_denominator' => (int) env('BANDWIDTH_FAIR_USE_DENOMINATOR', 1),
    ],
    'monthly_limits' => [
        'basic' => 0,
        'toad' => 50 * 1024 * 1024 * 1024,
        'yoshi' => 140 * 1024 * 1024 * 1024,
        'luigi' => 220 * 1024 * 1024 * 1024,
        'mario' => 320 * 1024 * 1024 * 1024,
        'fire_mario' => 440 * 1024 * 1024 * 1024,
        'galaxy' => 640 * 1024 * 1024 * 1024,
        'rainbow_star' => 900 * 1024 * 1024 * 1024,
    ],
    'weekly_limits' => [
        'basic' => 0,
    ],
    'grant_overage_multiplier' => 1.15,
    'grant_reuse_seconds' => (int) env('BANDWIDTH_GRANT_REUSE_SECONDS', 120),
    'grant_signature_key' => env('BANDWIDTH_GRANT_SIGNATURE_KEY', env('APP_KEY')),
    'legacy_header_client_bypass_grant_signature' => env('BANDWIDTH_LEGACY_HEADER_CLIENT_BYPASS_GRANT_SIGNATURE', true),
    'bunny_log_accounting_enabled' => (bool) env('BANDWIDTH_BUNNY_LOG_ACCOUNTING_ENABLED', false),
    'fallback_accounting' => [
        'enabled' => env('BANDWIDTH_FALLBACK_ACCOUNTING_ENABLED', false),
        'before_hours' => env('BANDWIDTH_FALLBACK_ACCOUNTING_HOURS', 6),
        'limit' => env('BANDWIDTH_FALLBACK_ACCOUNTING_LIMIT', 1000),
        'max_mbps' => (float) env('BANDWIDTH_FALLBACK_MAX_MBPS', 20),
        'expected_fraction' => (float) env('BANDWIDTH_FALLBACK_EXPECTED_FRACTION', 0.35),
    ],
];
