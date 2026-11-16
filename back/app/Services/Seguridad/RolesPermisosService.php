<?php

namespace App\Services\Seguridad;

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Services\Auditoria\Auditor;
use Closure;
use Illuminate\Support\Facades\DB;

class RolesPermisosService
{
    public function __construct(private readonly Auditor $auditor) {}

    public function obtener(User $actor): array
    {
        return $this->conBloqueo($actor, fn () => $this->matriz());
    }

    public function guardar(User $actor, array $datos): array
    {
        return $this->conBloqueo($actor, function () use ($datos) {
            $antes = $this->matriz();
            abort_unless(hash_equals($antes['version'], $datos['version']), 409,
                'Los permisos cambiaron desde que abriste la matriz. Actualizala y revisá los cambios antes de guardar.');
            foreach ($datos['roles'] as $fila) {
                $rol = Rol::findOrFail($fila['id']);
                $previos = $rol->permisos()->orderBy('nombre')->pluck('nombre')->all();
                $nuevos = array_values(array_unique($fila['permisos']));
                sort($nuevos);
                if ($previos === $nuevos) {
                    continue;
                }
                // Crear entradas de catálogo que aún no hayan sido sembradas en este entorno.
                $ids = array_map(fn ($nombre) => Permiso::firstOrCreate(['nombre' => $nombre],
                    ['descripcion' => CatalogoPermisos::EDITABLES[$nombre]])->id, $nuevos);
                $rol->permisos()->sync($ids);
                $this->auditor->registrar(Auditor::ACTUALIZAR, 'rol', $rol->id,
                    ['permisos' => $previos], ['permisos' => $nuevos], accion: 'Modificar permisos del rol');
            }

            return $this->matriz();
        });
    }

    private function conBloqueo(User $actor, Closure $operacion): array
    {
        return DB::transaction(function () use ($actor, $operacion) {
            // Mismo orden de bloqueo que UsuariosService para serializar cambios administrativos.
            Rol::where('nombre', CatalogoPermisos::ADMINISTRADOR)->lockForUpdate()->firstOrFail();
            $actual = User::lockForUpdate()->findOrFail($actor->id);
            abort_unless($actual->estado === 'activo' && ! $actual->debe_cambiar_password
                && $actual->version_sesion === $actor->version_sesion
                && $actual->tienePermiso('administrar_roles_permisos'), 403, 'No tenés permiso para administrar roles y permisos.');

            return $operacion();
        });
    }

    private function matriz(): array
    {
        $roles = Rol::with('permisos')->whereIn('nombre', ['ADMINISTRADOR', 'ANALISTA', 'NOTIFICADOR', 'APROBADOR'])
            ->orderBy('id')->get()->map(function (Rol $rol) {
                $permisos = $rol->permisos->pluck('nombre')->all();
                $protegido = $rol->nombre === CatalogoPermisos::ADMINISTRADOR;
                if ($protegido) {
                    $permisos = array_values(array_unique([...$permisos, ...array_keys(CatalogoPermisos::PROTEGIDOS)]));
                }
                sort($permisos);

                return ['id' => $rol->id, 'nombre' => $rol->nombre, 'protegido' => $protegido, 'permisos' => $permisos];
            })->all();
        $permisos = [];
        foreach (CatalogoPermisos::todos() as $nombre => $descripcion) {
            $permisos[] = ['nombre' => $nombre, 'descripcion' => $descripcion, 'protegido' => isset(CatalogoPermisos::PROTEGIDOS[$nombre])];
        }

        return ['version' => hash('sha256', json_encode([$roles, $permisos], JSON_THROW_ON_ERROR)), 'roles' => $roles, 'permisos' => $permisos];
    }
}
