<?php

namespace Database\Seeders;

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AuthSeeder extends Seeder
{
    public function run(): void
    {
        $admin = Rol::firstOrCreate(['nombre' => 'ADMINISTRADOR'], ['descripcion' => 'Rol de administrador']);
        $notificador = Rol::firstOrCreate(['nombre' => 'NOTIFICADOR'], ['descripcion' => 'Rol de notificador']);
        $aprobador = Rol::firstOrCreate(['nombre' => 'APROBADOR'], ['descripcion' => 'Rol de aprobador']);
        $analista = Rol::firstOrCreate(['nombre' => 'ANALISTA'], ['descripcion' => 'Rol de analista']);

        $permisos = [
            ['nombre' => 'ver_cartera', 'descripcion' => 'Ver cartera'],
            ['nombre' => 'registrar_acciones', 'descripcion' => 'Registrar acciones'],
            ['nombre' => 'editar_contactos', 'descripcion' => 'Editar contactos'],
            ['nombre' => 'validar_acciones', 'descripcion' => 'Validar acciones'],
            ['nombre' => 'configurar_rangos', 'descripcion' => 'Configurar rangos de mora'],
            ['nombre' => 'administrar_tipos_accion', 'descripcion' => 'Administrar tipos de acción'],
            ['nombre' => 'administrar_clasificaciones_mora', 'descripcion' => 'Administrar clasificaciones y rangos de mora'],
            ['nombre' => 'ver_auditoria', 'descripcion' => 'Ver auditoría'],
            ['nombre' => 'exportar', 'descripcion' => 'Exportar datos'],
            ['nombre' => 'ver_sincronizacion', 'descripcion' => 'Ver estado de la sincronización'],
            ['nombre' => 'sincronizar', 'descripcion' => 'Ejecutar la sincronización con la API institucional'],
            ['nombre' => 'ver_seguimiento', 'descripcion' => 'Ver muestras y cortes de seguimiento'],
            ['nombre' => 'gestionar_seguimiento', 'descripcion' => 'Crear muestras y generar cortes de seguimiento'],
        ];

        foreach ($permisos as $permiso) {
            Permiso::firstOrCreate(['nombre' => $permiso['nombre']], ['descripcion' => $permiso['descripcion']]);
        }

        // Reparto provisional sujeto a USR-01; resolver por nombre, no por ID.
        $porNombre = fn (array $nombres) => Permiso::whereIn('nombre', $nombres)->pluck('id')->toArray();
        $admin->permisos()->sync(Permiso::pluck('id')->toArray());
        $analista->permisos()->sync($porNombre(['ver_cartera', 'registrar_acciones', 'editar_contactos', 'ver_auditoria', 'ver_seguimiento', 'gestionar_seguimiento']));
        $notificador->permisos()->sync($porNombre(['ver_cartera', 'registrar_acciones']));
        $aprobador->permisos()->sync($porNombre(['ver_cartera', 'validar_acciones', 'ver_auditoria', 'ver_seguimiento']));

        $usuarios = [
            ['silvana.pereyra@imsj.gub.uy', 'Silvana Pereyra', $admin],
            ['martin.cabrera@imsj.gub.uy', 'Martín Cabrera', $analista],
            ['lorena.bentancor@imsj.gub.uy', 'Lorena Bentancor', $notificador],
            ['gustavo.methol@imsj.gub.uy', 'Gustavo Methol', $aprobador],
        ];

        foreach ($usuarios as [$email, $nombre, $rol]) {
            $usuario = User::firstOrCreate(['email' => $email], [
                'name' => $nombre,
                'password' => Hash::make('password'),
                'estado' => 'activo',
            ]);
            $usuario->roles()->sync([$rol->id]);
        }
    }
}
