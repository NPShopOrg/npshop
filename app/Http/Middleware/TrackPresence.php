<?php

namespace App\Http\Middleware;

use App\Support\Presence;
use Closure;
use Illuminate\Http\Request;

class TrackPresence
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user) {
            Presence::touch((int) $user->id);
        }

        return $next($request);
    }
}
