<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackWebUsage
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

        analytics()->track('page_hit', [
            'endpoint' => '/' . ltrim($request->path(), '/'),
            'method' => $request->method(),
            'status' => $status,
        ]);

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

    private function trackServerError(Request $request, int $status): void
    {
        analytics()->track('server_error', [
            'endpoint' => '/' . ltrim($request->path(), '/'),
            'method' => $request->method(),
            'status' => $status,
        ]);
    }
}
