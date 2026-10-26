<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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

        // Presupuesto compartido entre los seis listados, por usuario.
        RateLimiter::for('consultas-institucionales', function (Request $request) {
            $limite = config('services.institucional.consultas_por_minuto');
            return Limit::perMinute($limite)->by((string) ($request->user()?->id ?? $request->ip()))
                ->response(function (Request $request, array $headers) use ($limite) {
                    $segundos = (int) ($headers['Retry-After'] ?? 60);
                    return response()->json([
                        'message' => "Alcanzaste el límite de {$limite} consultas por minuto. Esperá {$segundos} segundos antes de reintentar.",
                    ], 429, $headers)->header('Cache-Control', 'no-store');
                });
        });
    }
}
