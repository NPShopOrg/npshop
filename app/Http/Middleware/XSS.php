<?php

namespace App\Http\Middleware;

use App\Models\Utility;
use Closure;
use App\Models\Payment;
use App\Models\LandingPageSections;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class XSS
{
    use \RachidLaasri\LaravelInstaller\Helpers\MigrationsHelper;

    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure $next
     *
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (\Auth::check()) {
            $authType = \App\Models\User::normalizeAccountType(\Auth::user()->type);
            if ($authType === 'super admin') {
                $migrations = $this->getMigrations();
            }

        }

        // Evita I/O massivo em produção: log detalhado apenas para rotas tinfoil em debug.
        if (config('app.debug') && str_starts_with((string) $request->path(), 'tinfoil/')) {
            Log::info('Tinfoil Request', [
                'method' => $request->method(),
                'url' => $request->fullUrl(),
                'headers' => $request->headers->all(),
                'body' => $request->getContent(),
                'ip' => $request->ip(),
            ]);
        }

        $input = $request->all();
        array_walk_recursive($input, function (&$input) {
            $input = strip_tags($input);
        });
        $request->merge($input);

        return $next($request);
    }
}
