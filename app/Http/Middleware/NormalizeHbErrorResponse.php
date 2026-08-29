<?php

namespace App\Http\Middleware;

use App\Support\HbErrorCatalog;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NormalizeHbErrorResponse
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (!$response instanceof JsonResponse) {
            return $response;
        }

        $status = (int) $response->getStatusCode();
        $data = $response->getData(true);
        if (!is_array($data)) {
            return $response;
        }

        $hasErrorShape = isset($data['error']) || isset($data['code']) || $status >= 400;
        if (!$hasErrorShape) {
            return $response;
        }

        $this->logRejection($request, $status, $data);

        $response->setData(HbErrorCatalog::decorate($data, $status));
        return $response;
    }

    /**
     * Registra QUAL erro o console levou.
     *
     * Os controllers hb devolvem dezenas de 4xx distintos por `error` (só o
     * SaveUploadController tem ~15) e nenhum deles logava nada — do lado do
     * servidor a falha era invisível, e a única saída era pedir o log do console.
     * Aqui é um ponto único: cobre todos os returns atuais e os que vierem, sem
     * depender de alguém lembrar de logar no return novo.
     *
     * 5xx fica de fora: exceção real já cai no handler com stack trace.
     */
    private function logRejection(Request $request, int $status, array $data): void
    {
        if ($status < 400 || $status >= 500) {
            return;
        }

        \Illuminate\Support\Facades\Log::warning('hb_rejected', [
            'route'     => $request->path(),
            'status'    => $status,
            'error'     => (string) ($data['error'] ?? $data['code'] ?? ''),
            'hint'      => (string) ($data['hint'] ?? $data['message'] ?? ''),
            'device_id' => (string) ($request->header('X-Device-ID') ?? $request->input('device_id') ?? ''),
            'app'       => (string) $request->userAgent(),
        ]);
    }
}

