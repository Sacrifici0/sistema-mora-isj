<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(271026, 2)');
        DB::statement('CREATE INDEX contactos_institucionales_contacto_idx ON contactos_institucionales (contacto_id)');
        DB::statement('CREATE INDEX acciones_contacto_idx ON acciones (contacto_id) WHERE contacto_id IS NOT NULL');
        // La clave identifica el tipo y el valor normalizado originales. Ante una
        // corrección o baja se conserva el registro editado y su auditoría.
        DB::statement(<<<'SQL'
            CREATE TEMP TABLE duplicados_contacto ON COMMIT DROP AS
            SELECT id, destino FROM (
                SELECT id, modificado_manualmente, estado,
                    first_value(id) OVER (
                        PARTITION BY contribuyente_id, clave_institucional
                        ORDER BY modificado_manualmente DESC, id
                    ) AS destino
                FROM contactos
                WHERE contribuyente_id IS NOT NULL AND clave_institucional IS NOT NULL
            ) AS contactos_ordenados
            WHERE id <> destino AND NOT modificado_manualmente AND estado = 'activo'
            SQL);
        DB::statement('UPDATE contactos_institucionales o SET contacto_id = d.destino FROM duplicados_contacto d WHERE o.contacto_id = d.id');
        DB::statement('UPDATE acciones a SET contacto_id = d.destino FROM duplicados_contacto d WHERE a.contacto_id = d.id');
        DB::statement('DELETE FROM contactos c USING duplicados_contacto d WHERE c.id = d.id');
        DB::statement('UPDATE contactos SET padron_id = NULL WHERE contribuyente_id IS NOT NULL AND clave_institucional IS NOT NULL AND padron_id IS NOT NULL');
    }

    public function down(): void
    {
        // La consolidación de datos no se revierte: cada padrón permanece en los orígenes.
        DB::statement('DROP INDEX acciones_contacto_idx');
        DB::statement('DROP INDEX contactos_institucionales_contacto_idx');
    }
};
