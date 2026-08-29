<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureLdnRelayKey
{
    public function handle(Request $request, Closure $next)
    {
        $configuredKey = trim((string) config('ldn-relay.api_key'));

        $providedKey = trim((string) $request->header('X-Ldn-Relay-Key'));
        if ($configuredKey !== '' && $providedKey !== '' && !hash_equals($configuredKey, $providedKey)) {
            return response()->json([
                'message' => 'Unauthorized relay client.',
            ], 401);
        }

        return $next($request);
    }
}

