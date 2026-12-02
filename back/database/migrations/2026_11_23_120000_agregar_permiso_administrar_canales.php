<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('permisos')->insertOrIgnore([
            'nombre' => 'administrar_canales', 'descripcion' => 'Administrar canales',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Copia inicial: después de migrar, cada permiso se administra por separado.
        DB::statement(<<<'SQL'
            INSERT INTO rol_permiso (rol_id, permiso_id)
            SELECT rp.rol_id, nuevo.id
            FROM rol_permiso rp
            JOIN permisos anterior ON anterior.id = rp.permiso_id
            CROSS JOIN permisos nuevo
            WHERE anterior.nombre = 'administrar_tipos_accion' AND nuevo.nombre = 'administrar_canales'
            ON CONFLICT DO NOTHING
            SQL);
    }

    public function down(): void
    {
        DB::table('permisos')->where('nombre', 'administrar_canales')->delete();
    }
};
