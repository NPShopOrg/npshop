<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Nintendo\Services\NspSnifferService;
use App\Nintendo\Services\DriveRangeFetcher;
use App\Nintendo\Contracts\DriveFetcher;

class NintendoServiceProvider extends ServiceProvider
{
    public function register()
    {
        // DriveFetcher baseado no bearer do usuário atual
        $this->app->bind(DriveFetcher::class, function ($app) {
            $provider = function () {
                $u = \Auth::user();
                // sua ensureBearerFor(User) aqui:
                return app(\App\Http\Controllers\GoogleDriveController::class)->ensureBearerFor($u) ?? '';
            };
            return new DriveRangeFetcher($provider);
        });

        $this->app->singleton(NspSnifferService::class, fn($app) => new NspSnifferService($app->make(DriveFetcher::class)));
    }
}
