<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LocalNspController extends Controller
{
    public function serve(Request $request): StreamedResponse|\Illuminate\Http\Response
    {
        $path    = (string) $request->query('path', '');
        $expires = (int)   $request->query('expires', 0);
        $sig     = (string) $request->query('sig', '');

        \Log::info('LOCAL_NSP_DEBUG', [
            'path' => $path, 'expires' => $expires, 'now' => time(),
            'expired' => $expires < time(), 'full_url' => $request->fullUrl(),
        ]);

        if ($expires < time()) {
            return response('Link expirado', 403);
        }

        $expected = hash_hmac('sha256', $path . '|' . $expires, (string) config('app.key'));
        if (!hash_equals($expected, $sig)) {
            return response('Assinatura inválida', 403);
        }

        $localPath = storage_path('nim_local/' . ltrim($path, '/'));

        if (!file_exists($localPath)) {
            return response('Arquivo não encontrado', 404);
        }

        // X-Accel-Redirect: nginx serve o arquivo direto do disco, sem passar por PHP.
        // Range requests são tratados pelo nginx automaticamente.
        $internalPath = '/nim-local-internal/' . ltrim($path, '/');

        return response('', 200, [
            'X-Accel-Redirect' => $internalPath,
            'Content-Type'     => 'application/octet-stream',
            'Accept-Ranges'    => 'bytes',
            'Cache-Control'    => 'no-store',
        ]);
    }
}
