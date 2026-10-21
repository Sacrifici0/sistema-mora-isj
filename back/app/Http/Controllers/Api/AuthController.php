<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auditoria\Auditor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly Auditor $auditor) {}

    public function login(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($datos, $request->boolean('recordarme'))) {
            // El actor es desconocido: la cuenta intentada va como registro afectado, sin email ni contraseña.
            $this->registrarIngresoFallido(User::where('email', $datos['email'])->value('id'), null);

            throw ValidationException::withMessages([
                'email' => 'Las credenciales no son válidas.',
            ]);
        }

        $usuario = $request->user();

        if ($usuario->estado !== 'activo') {
            Auth::logout();
            $this->registrarIngresoFallido($usuario->id, $usuario->id);

            throw ValidationException::withMessages([
                'email' => 'El usuario no esta habilitado para ingresar.',
            ]);
        }

        $request->session()->regenerate();
        $usuario->forceFill(['ultimo_acceso' => now()])->save();
        $this->auditor->registrar(Auditor::INICIAR_SESION, 'sesion', $usuario->id);

        return response()->json($this->perfil($usuario));
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auditor->registrar(Auditor::CERRAR_SESION, 'sesion', $request->user()?->id);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['mensaje' => 'Sesión cerrada.']);
    }

    private function registrarIngresoFallido(?int $cuentaId, ?int $actorId): void
    {
        $this->auditor->registrar(Auditor::INICIAR_SESION, 'sesion', $cuentaId, resultado: Auditor::FALLIDA, userId: $actorId);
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
