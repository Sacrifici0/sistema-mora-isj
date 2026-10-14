<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($datos, $request->boolean('recordarme'))) {
            throw ValidationException::withMessages([
                'email' => 'Las credenciales no son válidas.',
            ]);
        }

        $usuario = $request->user();

        if ($usuario->estado !== 'activo') {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => 'El usuario no esta habilitado para ingresar.',
            ]);
        }

        $request->session()->regenerate();
        $usuario->forceFill(['ultimo_acceso' => now()])->save();

        return response()->json($this->perfil($usuario));
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['mensaje' => 'Sesión cerrada.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->perfil($request->user()));
    }

    /** @return array<string, mixed> */
    private function perfil(\App\Models\User $usuario): array
    {
        $usuario->load('roles.permisos');

        return [
            'id' => $usuario->id,
            'nombre' => $usuario->name,
            'email' => $usuario->email,
            'estado' => $usuario->estado,
            'ultimo_acceso' => $usuario->ultimo_acceso,
            'roles' => $usuario->roles->pluck('nombre'),
            'permisos' => $usuario->roles->flatMap->permisos->pluck('nombre')->unique()->values(),
        ];
    }
}
