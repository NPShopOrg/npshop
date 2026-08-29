<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Cache;

class LimitConcurrentRequests
{
    public function handle($request, Closure $next, $max = 3)
    {
        $ip = $request->ip();
        $key = "concurrent:{$ip}";

        \Log::warning('REQ', [
            'ip' => request()->ip(),
            'url' => request()->path()
        ]);


        $current = Cache::increment($key);

        if ($current > $max) {
            Cache::decrement($key);
            return response()->json([
                'error' => 'Too many concurrent requests'
            ], 429);
        }

        try {
            return $next($request);
        } finally {
            Cache::decrement($key);
        }
    }
}
