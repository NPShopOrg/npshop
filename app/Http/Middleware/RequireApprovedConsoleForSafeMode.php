<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RequireApprovedConsoleForSafeMode
{
    public function handle(Request $request, Closure $next)
    {
        if (!config('services.adsense.safe_mode', false)) {
            return $next($request);
        }

        $user = Auth::user();
        if (!$user) {
            abort(410, 'Resource unavailable.');
        }

        $hasApprovedConsole = $user->consoles()
            ->whereIn('status', ['approved', 'active', 'enabled', 'ok'])
            ->exists();

        if (!$hasApprovedConsole) {
            abort(410, 'Resource unavailable.');
        }

        return $next($request);
    }
}
