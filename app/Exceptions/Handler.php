<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }

    public function render($request, Throwable $e)
    {
        $response = parent::render($request, $e);

        if ($this->shouldPrepareErrorTicketPrefill($request, $e, $response?->getStatusCode())) {
            $this->storeErrorTicketPrefill($request, $e);
        }

        return $response;
    }

    private function shouldPrepareErrorTicketPrefill(Request $request, Throwable $e, ?int $statusCode): bool
    {
        if (!$request->isMethod('GET')) {
            return false;
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return false;
        }

        if (!$request->hasSession()) {
            return false;
        }

        if (!$request->user()) {
            return false;
        }

        if ($statusCode !== 500) {
            return false;
        }

        if ($e instanceof HttpExceptionInterface && $e->getStatusCode() !== 500) {
            return false;
        }

        return true;
    }

    private function storeErrorTicketPrefill(Request $request, Throwable $e): void
    {
        $errorId = 'ERR-' . strtoupper((string) Str::ulid());
        $timestamp = now()->toIso8601String();
        $routeName = optional($request->route())->getName() ?: 'n/a';
        $url = $request->fullUrl();
        $method = strtoupper((string) $request->method());
        $exceptionClass = get_class($e);
        $exceptionMessage = trim((string) $e->getMessage());
        $messageLine = $exceptionMessage !== '' ? $exceptionMessage : 'Mensagem não disponível.';
        $messageLine = mb_substr($messageLine, 0, 1500);

        $payload = [
            'subject' => "Erro interno 500 ({$errorId})",
            'category' => 'bug',
            'priority' => 'high',
            'message' => implode("\n", [
                'Encontrei um erro 500 e abri este ticket automaticamente.',
                '',
                'ID do erro: ' . $errorId,
                'Data/Hora (servidor): ' . $timestamp,
                'Rota: ' . $routeName,
                'URL: ' . $url,
                'Método: ' . $method,
                'Exception: ' . $exceptionClass,
                'Mensagem: ' . $messageLine,
                'Arquivo: ' . $e->getFile() . ':' . $e->getLine(),
                'IP: ' . (string) $request->ip(),
                'User-Agent: ' . mb_substr((string) $request->userAgent(), 0, 500),
                '',
                'Descreva abaixo o que você estava fazendo no momento do erro:',
                '-',
            ]),
            'error_id' => $errorId,
            'timestamp' => $timestamp,
            'route' => $routeName,
            'url' => $url,
        ];

        $request->session()->flash('support_error_ticket_prefill', $payload);
    }
}
