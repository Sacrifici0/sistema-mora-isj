<?php

namespace App\Services\Seguridad;

use App\Models\User;
use App\Services\Auditoria\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SeguridadCuenta
{
    public function __construct(private readonly Auditor $auditor) {}

    public function cambiarPassword(User $usuario, string $actual, string $nueva): User
    {
        return DB::transaction(function () use ($usuario, $actual, $nueva) {
            $cuenta = User::lockForUpdate()->findOrFail($usuario->id);
            abort_unless($cuenta->estado === 'activo' && (int) $cuenta->version_sesion === (int) $usuario->version_sesion, 401);
            if (! Hash::check($actual, $cuenta->password)) {
                throw ValidationException::withMessages(['password_actual' => 'La contraseña actual no es correcta.']);
            }
            if (Hash::check($nueva, $cuenta->password)) {
                throw ValidationException::withMessages(['password' => 'La nueva contraseña debe ser diferente de la actual.']);
            }
            $cuenta->forceFill(['password' => $nueva, 'debe_cambiar_password' => false])->save();
            $this->revocarSesiones($cuenta);
            $this->auditor->registrar(Auditor::ACTUALIZAR, 'usuario', $cuenta->id, accion: 'Cambiar contraseña');

            return $cuenta;
        });
    }

    // UsuariosService aplica la autorización administrativa y las protecciones antes de invocarlas.
    public function restablecerPassword(User $usuario, string $temporal): void
    {
        validator(['password' => $temporal], ['password' => ['required', 'string', 'min:12', 'max:128']])->validate();
        DB::transaction(function () use ($usuario, $temporal) {
            $cuenta = User::lockForUpdate()->findOrFail($usuario->id);
            $cuenta->forceFill(['password' => $temporal, 'debe_cambiar_password' => true])->save();
            $this->revocarSesiones($cuenta);
            $this->auditor->registrar(Auditor::ACTUALIZAR, 'usuario', $cuenta->id, accion: 'Restablecer contraseña');
        });
    }

    public function desactivar(User $usuario): void
    {
        DB::transaction(function () use ($usuario) {
            $cuenta = User::lockForUpdate()->findOrFail($usuario->id);
            $cuenta->forceFill(['estado' => 'inactivo'])->save();
            $this->revocarSesiones($cuenta);
            $this->auditor->registrar(Auditor::ACTUALIZAR, 'usuario', $cuenta->id, accion: 'Desactivar cuenta');
        });
    }

    private function revocarSesiones(User $usuario): void
    {
        $usuario->forceFill([
            'version_sesion' => $usuario->version_sesion + 1,
            'remember_token' => Str::random(60),
        ])->save();
        $usuario->tokens()->delete();
    }
}
