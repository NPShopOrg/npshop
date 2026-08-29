<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class LogTinfoilRequests
{
    public function handle(Request $request, Closure $next)
    {
        // Heurística simples p/ detectar Tinfoil
        $looksLikeTinfoil = $request->headers->has('Version')
            || $request->headers->has('UAUTH')
            || $request->headers->has('UID')
            || (stripos($request->userAgent() ?? '', 'tinfoil') !== false);

        if ($looksLikeTinfoil || $request->is('tinfoil')) {
            // --- Headers brutos (com Authorization mascarado) ---
            $headersMasked = collect($request->headers->all())->mapWithKeys(function ($vals, $key) {
                $k = strtolower($key);
                if ($k === 'authorization') {
                    // mantém forma "Scheme abcdefgh… (len=N)"
                    $raw = $vals[0] ?? '';
                    $scheme = trim(strtok($raw, ' '));
                    $token  = trim(substr($raw, strlen($scheme)));
                    $preview = $token !== '' ? substr($token, 0, 8) . '…' : '';
                    return [$key => ["{$scheme} {$preview} (len=" . strlen($token) . ")"]];
                }
                return [$key => $vals];
            });

            // --- Authorization em múltiplas fontes ---
            $authHeader =
                $request->header('Authorization') ?:
                    $request->headers->get('authorization') ?:
                        $request->server('HTTP_AUTHORIZATION') ?:
                            $request->server('REDIRECT_HTTP_AUTHORIZATION');

            $hasBasic = false;
            $basicDecodedUser = null;
            $basicDecodedPassLen = null;

            if ($authHeader && Str::startsWith($authHeader, 'Basic ')) {
                $hasBasic = true;
                $b64 = trim(substr($authHeader, 6));
                $decoded = base64_decode($b64, true);
                if ($decoded !== false && $decoded !== '') {
                    [$u, $p] = array_pad(explode(':', $decoded, 2), 2, '');
                    $basicDecodedUser    = $u !== '' ? $u : null;
                    $basicDecodedPassLen = $p !== '' ? strlen($p) : 0;
                }
            }

            // --- Variáveis de servidor comumente usadas ---
            $serverPeek = array_intersect_key($_SERVER, array_flip([
                'HTTP_AUTHORIZATION',
                'REDIRECT_HTTP_AUTHORIZATION',
                'PHP_AUTH_USER',
                'PHP_AUTH_PW',
                'HTTPS',
                'SERVER_PROTOCOL',
                'REMOTE_ADDR',
                'HTTP_X_FORWARDED_FOR',
                'HTTP_X_REAL_IP',
            ]));

            // --- Metadados úteis ---
            $meta = [
                'path'    => $request->path(),
                'method'  => $request->method(),
                'ip'      => $request->ip(),
                'xff'     => $request->header('X-Forwarded-For'),
                'xreal'   => $request->header('X-Real-IP'),
                'ua'      => $request->userAgent(),
                'is_tinfoil' => $looksLikeTinfoil,
                'has_authorization' => $authHeader ? true : false,
                'has_basic' => $hasBasic,
                'basic_user' => $basicDecodedUser,                // SEM a senha
                'basic_pass_len' => $basicDecodedPassLen,         // só o tamanho
            ];

            Log::channel('stack')->debug('[TINFOIL] inbound', [
                'meta'    => $meta,
                'headers' => $headersMasked,
                'server'  => $serverPeek,
                'query'   => $request->query(),
            ]);
        }

        return $next($request);
    }
}
