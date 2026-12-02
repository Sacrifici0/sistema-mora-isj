<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deudas', fn (Blueprint $t) => $t->string('persona_informada')->nullable());
        // Usar la última fila aplicada, no una observación rechazada por conflicto.
        DB::statement(<<<'SQL'
            UPDATE deudas d SET persona_informada = NULLIF(trim(v.datos::jsonb->>'PERSONA'), '')
            FROM (
                SELECT DISTINCT ON (deuda_id) deuda_id, version_id
                FROM observaciones_institucionales
                WHERE deuda_id IS NOT NULL AND resultado IN ('creadas', 'actualizadas', 'sin_cambios')
                ORDER BY deuda_id, id DESC
            ) o JOIN versiones_pendientes_institucionales v ON v.id = o.version_id
            WHERE d.id = o.deuda_id
            SQL);
    }

    public function down(): void
    {
        Schema::table('deudas', fn (Blueprint $t) => $t->dropColumn('persona_informada'));
    }
};
