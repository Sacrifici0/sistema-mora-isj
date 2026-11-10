<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auditoria\Auditor;
use App\Services\Seguridad\CatalogoPermisos;
use App\Services\Seguridad\SeguridadCuenta;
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

        if (! Auth::guard('web')->attempt($datos, $request->boolean('recordarme'))) {
            // El actor es desconocido: la cuenta intentada va como registro afectado, sin email ni contraseña.
            $this->registrarIngresoFallido(User::where('email', $datos['email'])->value('id'), null);

            throw ValidationException::withMessages([
                'email' => 'Las credenciales no son válidas.',
            ]);
        }

        $usuario = Auth::guard('web')->user();

        if ($usuario->estado !== 'activo') {
            Auth::guard('web')->logout();
            $this->registrarIngresoFallido($usuario->id, $usuario->id);

            throw ValidationException::withMessages([
                'email' => 'El usuario no está habilitado para ingresar.',
            ]);
        }

        $request->session()->regenerate();
        $request->session()->put('version_sesion', $usuario->version_sesion);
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

    public function cambiarPassword(Request $request, SeguridadCuenta $seguridad): JsonResponse
    {
        $datos = $request->validate([
            'password_actual' => ['required', 'string'],
            'password' => ['required', 'string', 'min:12', 'max:128', 'confirmed'],
        ], [
            'password_actual.required' => 'Ingresá tu contraseña actual.',
            'password.required' => 'Ingresá una nueva contraseña.',
            'password.min' => 'La contraseña debe tener al menos 12 caracteres.',
            'password.max' => 'La contraseña no puede superar los 128 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);
        $usuario = $seguridad->cambiarPassword($request->user(), $datos['password_actual'], $datos['password']);
        if ($request->hasSession()) {
            Auth::guard('web')->setUser($usuario);
            $request->session()->regenerate();
            $request->session()->put('version_sesion', $usuario->version_sesion);
            $request->session()->put('password_hash_web', $usuario->password);
        }

        return response()->json($this->perfil($usuario));
    }

    /** @return array<string, mixed> */
    private function perfil(User $usuario): array
    {
        $usuario->load('roles.permisos');
        $permisos = $usuario->roles->flatMap->permisos->pluck('nombre')
            ->reject(fn ($permiso) => array_key_exists($permiso, CatalogoPermisos::PROTEGIDOS));
        if ($usuario->roles->contains('nombre', CatalogoPermisos::ADMINISTRADOR)) {
            $permisos = $permisos->concat(array_keys(CatalogoPermisos::PROTEGIDOS));
        }

        return [
            'id' => $usuario->id,
            'nombre' => $usuario->name,
            'email' => $usuario->email,
            'estado' => $usuario->estado,
            'debe_cambiar_password' => $usuario->debe_cambiar_password,
            'ultimo_acceso' => $usuario->ultimo_acceso,
            'roles' => $usuario->roles->pluck('nombre'),
            'permisos' => $permisos->unique()->values(),
        ];
    }
}
