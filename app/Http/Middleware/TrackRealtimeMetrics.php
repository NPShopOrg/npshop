<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TrackRealtimeMetrics
{
    public function handle(Request $request, Closure $next): Response
    {
        $identity = $this->resolveIdentity($request);
        $this->runTelemetrySafely(fn () => telemetry()->touchUser($identity));

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $this->runTelemetrySafely(function () use ($request): void {
                telemetry()->incrementError('5xx');
                telemetry()->incrementError('all');
                telemetry()->captureApiRequest($this->resolveEndpoint($request));
            });
            throw $e;
        }

        $this->runTelemetrySafely(fn () => telemetry()->captureApiRequest($this->resolveEndpoint($request)));
        if ($response->getStatusCode() >= 500) {
            $this->runTelemetrySafely(function (): void {
                telemetry()->incrementError('5xx');
                telemetry()->incrementError('all');
            });
        } elseif ($response->getStatusCode() >= 400) {
            $this->runTelemetrySafely(function (): void {
                telemetry()->incrementError('4xx');
                telemetry()->incrementError('all');
            });
        }

        $this->runTelemetrySafely(fn () => $this->logControllerUsage($request));

        return $response;
    }

    protected function resolveIdentity(Request $request): string
    {
        $user = $request->user();
        $device = $request->header('X-Device-Id') ?: $request->header('device_id') ?: $request->query('device_id');
        if ($device) {
            return Str::lower("device:{$device}");
        }

        if ($user) {
            return Str::of("user:{$user->id}")->lower()->__toString();
        }

        return Str::of('ip:' . $request->ip())->lower()->__toString();
    }

    protected function resolveEndpoint(Request $request): string
    {
        $routeName = optional($request->route())->getName();
        if ($routeName) {
            return Str::lower("{$request->method()} {$routeName}");
        }

        return Str::lower("{$request->method()} {$request->path()}");
    }

    private function logControllerUsage(Request $request): void
    {
        $action = optional($request->route())->getActionName();
        if (!is_string($action) || $action === 'Closure') {
            return;
        }

        if (!str_contains($action, '@')) {
            return;
        }

        [$controller, $method] = explode('@', $action);

        requestStats()->track($controller, $method);
    }

    private function runTelemetrySafely(callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable) {
            // Telemetry falhas nunca devem quebrar requests de usuario.
        }
    }
}
