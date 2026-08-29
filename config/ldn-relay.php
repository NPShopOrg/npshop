<?php

$appUrl = rtrim((string) env('APP_URL', 'http://localhost'), '/');
$appHost = parse_url($appUrl, PHP_URL_HOST);
if (!is_string($appHost) || $appHost === '') {
    $appHost = '127.0.0.1';
}

return [
    'public_host' => env('LDN_RELAY_PUBLIC_HOST', $appHost),
    'public_udp_port' => (int) env('LDN_RELAY_PUBLIC_UDP_PORT', (int) env('LDN_RELAY_UDP_PORT', 39000)),
    'api_base_url' => env('LDN_RELAY_API_BASE_URL', $appUrl . '/api/consoles/ldn-relay'),
    'udp_host' => env('LDN_RELAY_UDP_HOST', '0.0.0.0'),
    'udp_port' => (int) env('LDN_RELAY_UDP_PORT', 39000),
    'relay_public_host' => env('LDN_RELAY_PUBLIC_HOST', '127.0.0.1'),
    'relay_container_image' => env('LDN_RELAY_CONTAINER_IMAGE', 'htynkn/switch-lan-play-server'),
    'relay_port_range_start' => env('LDN_RELAY_PORT_RANGE_START', 12000),
    'relay_port_range_end' => env('LDN_RELAY_PORT_RANGE_END', 13000),
    'relay_region' => env('LDN_RELAY_REGION', 'sa-east-1'),
    'relay_cleanup_minutes' => env('LDN_RELAY_CLEANUP_MINUTES', 5),
    'relay_health_interval' => env('LDN_RELAY_HEALTH_INTERVAL', 60),
    'relay_max_rooms' => env('LDN_RELAY_MAX_ROOMS', 100),
    'relay_max_players_per_room' => env('LDN_RELAY_MAX_PLAYERS_PER_ROOM', 8),
    'relay_docker_enabled' => env('LDN_RELAY_DOCKER_ENABLED', true),
    'relay_docker_socket' => env('LDN_RELAY_DOCKER_SOCKET', 'unix:///var/run/docker.sock'),
    'relay_use_redis' => env('LDN_RELAY_USE_REDIS', true),
    'relay_metrics_enabled' => env('LDN_RELAY_METRICS_ENABLED', true),
];
