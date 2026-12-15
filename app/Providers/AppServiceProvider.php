<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Auth\Providers\ErpUserProvider;
use App\Modules\Auth\Repositories\AuthRepository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Registrar el proveedor de autenticación ERP contra dbo.adm_usuario
        Auth::provider('erp', function ($app, array $config) {
            return new ErpUserProvider($app->make(AuthRepository::class));
        });
    }
}
