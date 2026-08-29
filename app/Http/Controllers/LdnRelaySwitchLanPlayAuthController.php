<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class LdnRelaySwitchLanPlayAuthController extends Controller
{
    public function __invoke(string $relayKey): JsonResponse
    {
        $expectedKey = (string) config('ldn-relay.api_key', '');

        if ($expectedKey === '' || !hash_equals($expectedKey, (string) $relayKey)) {
            return response()->json([
                'ok' => false,
                'message' => 'Invalid relay key.',
            ], 403);
        }

        return response()->json([
            'ok' => true,
            'relay_host' => (string) config('ldn-relay.public_host', nps_public_host_label()),
            'relay_port' => (int) config('ldn-relay.public_udp_port', (int) config('ldn-relay.udp_port', 39000)),
            'relay_api_base_url' => (string) config('ldn-relay.api_base_url', nps_public_base_url() . '/api/consoles/ldn-relay'),
        ]);
    }
}

