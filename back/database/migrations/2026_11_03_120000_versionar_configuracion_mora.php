<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['clases_deudor', 'configuraciones_mora'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $table) => $table->integer('version')->default(1));
        }
        DB::table('permisos')->insertOrIgnore([
            'nombre' => 'administrar_clasificaciones_mora',
            'descripcion' => 'Administrar clasificaciones y rangos de mora',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permiso = DB::table('permisos')->where('nombre', 'administrar_clasificaciones_mora')->value('id');
        foreach (DB::table('roles')->where('nombre', 'ADMINISTRADOR')->pluck('id') as $rol) {
            DB::table('rol_permiso')->insertOrIgnore(['rol_id' => $rol, 'permiso_id' => $permiso]);
        }
    }

    public function down(): void
    {
        DB::table('permisos')->where('nombre', 'administrar_clasificaciones_mora')->delete();
        foreach (['clases_deudor', 'configuraciones_mora'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $table) => $table->dropColumn('version'));
        }
    }
};
