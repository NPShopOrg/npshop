<?php

namespace App\Http\Middleware;

use App\Support\AdminGovernance;
use Closure;
use Illuminate\Http\Request;

class EnsureAdminRouteAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $routeName = $request->route()?->getName();

        if (AdminGovernance::canAccessRoute($user, $routeName)) {
            return $next($request);
        }

        abort(403, 'Acesso restrito ao domínio administrativo desta rota.');
    }
}
