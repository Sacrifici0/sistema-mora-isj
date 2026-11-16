<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class VerificarCuenta
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        $revocada = $request->hasSession()
            && (int) $request->session()->get('version_sesion', 0) !== (int) $usuario->version_sesion;

        if ($usuario->estado !== 'activo' || $revocada) {
            if ($request->hasSession()) {
                Auth::guard('web')->logoutCurrentDevice();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json([
                'message' => 'Tu sesión terminó o tu cuenta fue desactivada. Volvé a ingresar.',
                'codigo' => 'SESION_REVOCADA',
            ], $usuario->estado !== 'activo' ? 403 : 401);
        }

        if ($usuario->debe_cambiar_password && ! $request->routeIs('auth.me', 'auth.logout', 'auth.password')) {
            return response()->json([
                'message' => 'Debés cambiar tu contraseña antes de continuar.',
                'codigo' => 'CAMBIO_PASSWORD_OBLIGATORIO',
            ], 403);
        }

        return $next($request);
    }
}
