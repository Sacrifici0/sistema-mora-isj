<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Los permisos de la base alimentan el Gate, asi que las rutas usan el
        // middleware 'can:<permiso>' de Laravel sin middleware propio.
        // Devolver null (y no false) deja pasar al resto de la autorizacion.
        Gate::before(fn (User $usuario, string $permiso) => $usuario->tienePermiso($permiso) ?: null);
    }
}
