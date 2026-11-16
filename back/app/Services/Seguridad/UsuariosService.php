<?php

namespace App\Services\Seguridad;

use App\Models\Rol;
use App\Models\User;
use App\Services\Auditoria\Auditor;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UsuariosService
{
    public function __construct(private readonly Auditor $auditor, private readonly SeguridadCuenta $seguridad) {}

    public function guardar(User $actor, ?int $id, array $datos): User
    {
        return $this->administrar($actor, function () use ($actor, $id, $datos) {
            $usuario = $id ? User::lockForUpdate()->findOrFail($id) : new User;
            $antes = $id ? $this->datosAuditables($usuario) : null;
            $correo = mb_strtolower(trim($datos['email']));
            if (User::whereRaw('lower(email) = ?', [$correo])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw ValidationException::withMessages(['email' => 'Ya existe un usuario con ese correo.']);
            }
            $adminId = Rol::where('nombre', CatalogoPermisos::ADMINISTRADOR)->value('id');
            $mantieneAdmin = in_array((int) $adminId, array_map('intval', $datos['roles']), true);
            if ($id && ! $mantieneAdmin) {
                $this->protegerAdministrador($actor, $usuario);
            }
            $usuario->fill(['name' => $datos['nombre'], 'email' => $correo]);
            if (! $id) {
                $usuario->forceFill(['password' => $datos['password'], 'debe_cambiar_password' => true, 'estado' => 'activo']);
            } elseif ($usuario->isDirty('email')) {
                $usuario->email_verified_at = null;
            }
            $usuario->save();
            $usuario->roles()->sync($datos['roles']);
            $despues = $this->datosAuditables($usuario);
            if ($antes !== $despues) {
                $this->auditor->registrar($id ? Auditor::ACTUALIZAR : Auditor::CREAR, 'usuario', $usuario->id, $antes, $despues);
            }

            return $usuario->load('roles');
        });
    }

    public function estado(User $actor, int $id, string $estado): User
    {
        return $this->administrar($actor, function () use ($actor, $id, $estado) {
            $usuario = User::lockForUpdate()->findOrFail($id);
            if ($estado === 'inactivo') {
                if ($usuario->id === $actor->id) {
                    throw ValidationException::withMessages(['estado' => 'No podés desactivar tu propia cuenta.']);
                }
                $this->protegerAdministrador($actor, $usuario);
            }
            if ($usuario->estado !== $estado) {
                if ($estado === 'inactivo') {
                    $this->seguridad->desactivar($usuario);
                } else {
                    $usuario->update(['estado' => 'activo']);
                    $this->auditor->registrar(Auditor::ACTUALIZAR, 'usuario', $id,
                        ['estado' => 'inactivo'], ['estado' => 'activo'], accion: 'Reactivar cuenta');
                }
            }

            return $usuario->refresh()->load('roles');
        });
    }

    public function restablecerPassword(User $actor, int $id, string $password): User
    {
        return $this->administrar($actor, function () use ($id, $password) {
            $usuario = User::lockForUpdate()->findOrFail($id);
            $this->seguridad->restablecerPassword($usuario, $password);

            return $usuario->refresh()->load('roles');
        });
    }

    private function administrar(User $actor, Closure $operacion): User
    {
        return DB::transaction(function () use ($actor, $operacion) {
            // Un bloqueo común serializa altas, bajas y cambios de roles administrativos.
            // Revalidar al actor después de esperar evita que opere con permisos revocados.
            Rol::where('nombre', CatalogoPermisos::ADMINISTRADOR)->lockForUpdate()->firstOrFail();
            $actual = User::lockForUpdate()->findOrFail($actor->id);
            abort_unless($actual->estado === 'activo' && ! $actual->debe_cambiar_password
                && $actual->version_sesion === $actor->version_sesion
                && $actual->tienePermiso('administrar_usuarios'), 403, 'No tenés permiso para administrar usuarios.');

            return $operacion();
        });
    }

    private function protegerAdministrador(User $actor, User $usuario): void
    {
        if (! $usuario->roles()->where('nombre', CatalogoPermisos::ADMINISTRADOR)->exists()) {
            return;
        }
        if ($usuario->id === $actor->id) {
            throw ValidationException::withMessages(['roles' => 'No podés quitarte tu propio rol de Administrador.']);
        }
        if ($usuario->estado === 'activo' && ! User::where('estado', 'activo')->where('id', '!=', $usuario->id)
            ->whereHas('roles', fn ($q) => $q->where('nombre', CatalogoPermisos::ADMINISTRADOR))->exists()) {
            throw ValidationException::withMessages(['roles' => 'Debe quedar al menos un administrador activo.']);
        }
    }

    private function datosAuditables(User $usuario): array
    {
        return [
            'nombre' => $usuario->name, 'email' => $usuario->email, 'estado' => $usuario->estado,
            'roles' => $usuario->roles()->orderBy('roles.id')->pluck('roles.id')->all(),
        ];
    }
}
