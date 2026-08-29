<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public const HOME = '/dashboard';

    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    protected function configureRateLimiting()
    {
        /*
        |--------------------------------------------------------------------------
        | API geral (SEM BLOQUEIO AGRESSIVO)
        |--------------------------------------------------------------------------
        | Apenas proteção básica contra flood extremo.
        */

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(1000)
                ->by($request->ip());
        });

        /*
        |--------------------------------------------------------------------------
        | Device Poll (evita loop absurdo, mas NÃO bloqueia normal)
        |--------------------------------------------------------------------------
        */

        RateLimiter::for('device-poll', function (Request $request) {
            return Limit::perMinute(120)
                ->by($request->ip());
        });

        /*
        |--------------------------------------------------------------------------
        | Upload (leve proteção só)
        |--------------------------------------------------------------------------
        */

        RateLimiter::for('upload', function (Request $request) {
            return Limit::perMinute(60)
                ->by($request->ip());
        });

        RateLimiter::for('affiliate-out', function (Request $request) {
            return Limit::perMinute(120)
                ->by((string) ($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('sysmodule-pull', function (Request $request) {
            $key = $this->resolveDeviceRateKey($request);

            return Limit::perMinute(120)->by($key);
        });

        RateLimiter::for('sysmodule-progress', function (Request $request) {
            $key = $this->resolveDeviceRateKey($request);

            return Limit::perMinute(240)->by($key);
        });

        RateLimiter::for('device-logs', function (Request $request) {
            $key = $this->resolveDeviceRateKey($request);

            return Limit::perMinute(600)->by($key);
        });

        /*
        |--------------------------------------------------------------------------
        | IMPORTANTE
        |--------------------------------------------------------------------------
        | NÃO limitamos download aqui.
        | O controle real será feito no middleware
        | de processamento do proxyDriveFile().
        */
    }

    private function resolveDeviceRateKey(Request $request): string
    {
        $header = (string) ($request->header('X-Device-ID') ?? '');
        $body = (string) ($request->input('device_id') ?? '');

        $candidate = $header !== '' ? $header : $body;
        $normalized = strtoupper(preg_replace('/[^A-F0-9]/i', '', $candidate));

        if ($normalized !== '') {
            return 'device:' . $normalized;
        }

        return 'ip:' . Str::lower((string) $request->ip());
    }
}
