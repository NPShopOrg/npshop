<?php

namespace App\Nintendo\Providers;

use Illuminate\Support\ServiceProvider;
use App\Nintendo\Contracts\DriveFetcher;
use App\Nintendo\Services\DriveRangeFetcher;
use App\Nintendo\Services\NspSnifferService;
use App\Http\Controllers\GoogleDriveController;
use App\Models\User;

class NintendoServiceProvider extends ServiceProvider
{
    /**
     * Registra bindings de serviços da camada Nintendo.
     */
    public function register(): void
    {
        /**
         * DriveFetcher → DriveRangeFetcher
         * - Usa um Closure como token provider que SEMPRE busca um bearer válido
         *   (renova com refresh_token por dentro de ensureBearerFor()).
         * - Tenta o usuário autenticado; se não houver, usa um fallback (ajuste conforme sua regra).
         */
        $this->app->bind(DriveFetcher::class, function ($app) {
            /** @var GoogleDriveController $ctrl */
            $ctrl = $app->make(GoogleDriveController::class);

            $tokenProvider = function () use ($app, $ctrl): string {
                // 1) usuário autenticado
                $auth = $app['auth'] ?? null;
                $user = $auth?->user();

                // 2) fallback (ajuste para sua regra: dono do dispositivo, user padrão, etc.)
                if (!$user) {
                    $user = User::find(1);
                }

                // Se ainda não houver usuário, devolve string vazia (vai resultar em 401 e retry falhará)
                if (!$user) {
                    return '';
                }

                // ensureBearerFor() já lida com refresh_token e persiste o token novo
                return (string) $ctrl->ensureBearerFor($user);
            };

            return new DriveRangeFetcher($tokenProvider);
        });

        /**
         * NspSnifferService → singleton, injeta o DriveFetcher já configurado acima.
         */
        $this->app->singleton(NspSnifferService::class, function ($app) {
            return new NspSnifferService($app->make(DriveFetcher::class));
        });
    }

    public function boot(): void
    {
        // sem-op — nada a fazer no boot por enquanto
    }
}
