<?php

namespace Database\Seeders;

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Services\Seguridad\CatalogoPermisos;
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

        foreach (CatalogoPermisos::todos() as $nombre => $descripcion) {
            Permiso::firstOrCreate(['nombre' => $nombre], ['descripcion' => $descripcion]);
        }

        // Solo inicializar roles nuevos: una matriz vacía también puede ser intencional.
        $porNombre = fn (array $nombres) => Permiso::whereIn('nombre', $nombres)->pluck('id')->toArray();
        if ($admin->wasRecentlyCreated) {
            $admin->permisos()->sync($porNombre(array_keys(CatalogoPermisos::todos())));
        }
        // Garantizar también la exportación de seguimiento en instalaciones existentes.
        $admin->permisos()->syncWithoutDetaching($porNombre([...array_keys(CatalogoPermisos::PROTEGIDOS), 'ver_seguimiento', 'exportar']));
        if ($analista->wasRecentlyCreated) {
            $analista->permisos()->sync($porNombre(['ver_cartera', 'registrar_acciones', 'editar_contactos', 'ver_auditoria', 'ver_seguimiento', 'gestionar_seguimiento']));
        }
        if ($notificador->wasRecentlyCreated) {
            $notificador->permisos()->sync($porNombre(['ver_cartera', 'registrar_acciones']));
        }
        if ($aprobador->wasRecentlyCreated) {
            $aprobador->permisos()->sync($porNombre([
                'ver_cartera',
                'validar_acciones',
                'confirmar_pagos',
                'ver_auditoria',
                'ver_seguimiento',
            ]));
        }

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
            if ($usuario->wasRecentlyCreated) {
                $usuario->roles()->sync([$rol->id]);
            }
        }
    }
}
