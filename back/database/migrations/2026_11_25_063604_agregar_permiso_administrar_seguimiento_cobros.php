<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('permisos')->insertOrIgnore([
            'nombre' => 'administrar_seguimiento_cobros',
            'descripcion' => 'Administrar período de seguimiento de cobros',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permiso = DB::table('permisos')
            ->where(
                'nombre',
                'administrar_seguimiento_cobros'
            )
            ->value('id');

        foreach (
            DB::table('roles')
                ->where('nombre', 'ADMINISTRADOR')
                ->pluck('id') as $rol
        ) {
            DB::table('rol_permiso')->insertOrIgnore([
                'rol_id' => $rol,
                'permiso_id' => $permiso,
            ]);
        }
    }

    public function down(): void
    {
        $permiso = DB::table('permisos')
            ->where(
                'nombre',
                'administrar_seguimiento_cobros'
            )
            ->value('id');

        if ($permiso !== null) {
            DB::table('rol_permiso')
                ->where('permiso_id', $permiso)
                ->delete();

            DB::table('permisos')
                ->where('id', $permiso)
                ->delete();
        }
    }
};