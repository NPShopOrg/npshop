<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SetLocale
{
    /** Idiomas suportados pelo app/site (pt-BR base). */
    public const SUPPORTED = ['pt', 'en', 'es', 'fr', 'de', 'it'];

    public function handle(Request $request, Closure $next)
    {
        $locale = session('locale');
        if (!in_array($locale, self::SUPPORTED, true)) {
            // 1) preferência salva do usuário; 2) idioma do navegador; 3) pt (base)
            if (\Auth::check() && in_array(\Auth::user()->lang ?? '', self::SUPPORTED, true)) {
                $locale = \Auth::user()->lang;
            } else {
                $locale = $request->getPreferredLanguage(self::SUPPORTED) ?: 'pt';
            }
            session(['locale' => $locale]);
        }
        app()->setLocale($locale);

        return $next($request);
    }

}
