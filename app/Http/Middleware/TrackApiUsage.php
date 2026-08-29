<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackApiUsage
{
    public function handle(Request $request, Closure $next)
    {
        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $this->trackServerError($request, 500);
            throw $e;
        }

        $status = $this->resolveStatus($response);

        $this->trackApiHit($request, $status);

        if ($status >= 500) {
            $this->trackServerError($request, $status);
        }

        return $response;
    }

    private function resolveStatus($response): int
    {
        if ($response instanceof Response) {
            return $response->getStatusCode();
        }

        return 0;
    }

    private function trackApiHit(Request $request, int $status): void
    {
        if (! $this->shouldTrackRequest($request)) {
            return;
        }

        analytics()->track('api_hit', [
            'endpoint' => '/' . ltrim($request->path(), '/'),
            'method' => $request->method(),
            'status' => $status,
        ]);
    }

    private function shouldTrackRequest(Request $request): bool
    {
        return $request->is('api/hb') || $request->is('api/hb/*');
    }

    private function trackServerError(Request $request, int $status): void
    {
        analytics()->track('server_error', [
            'endpoint' => '/' . ltrim($request->path(), '/'),
            'method' => $request->method(),
            'status' => $status,
        ]);
    }
}
