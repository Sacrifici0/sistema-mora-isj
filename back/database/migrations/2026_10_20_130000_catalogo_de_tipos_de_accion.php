<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * GM-27: el catalogo de tipos de accion se administra desde la interfaz.
 *
 * - Nombre unico y estado cerrado: la baja es logica (estado = inactivo) para
 *   no perder las referencias de `acciones` (GES-01).
 * - La configuracion por segmento admite canal opcional. Con el UNIQUE comun,
 *   dos filas con canal_id NULL para el mismo segmento y tipo no chocan, porque
 *   Postgres trata cada NULL como distinto; NULLS NOT DISTINCT lo corrige.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE tipos_accion ADD CONSTRAINT tipos_accion_nombre_unique UNIQUE (nombre)');
        DB::statement("ALTER TABLE tipos_accion ADD CONSTRAINT tipos_accion_estado_check CHECK (estado IN ('activo', 'inactivo'))");

        DB::statement('ALTER TABLE configuracion_accion_mora DROP CONSTRAINT configuracion_accion_mora_rango_mora_id_tipo_accion_id_canal_id');
        DB::statement(
            'ALTER TABLE configuracion_accion_mora ADD CONSTRAINT configuracion_accion_mora_unique '.
            'UNIQUE NULLS NOT DISTINCT (rango_mora_id, tipo_accion_id, canal_id)'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE configuracion_accion_mora DROP CONSTRAINT configuracion_accion_mora_unique');
        DB::statement(
            'ALTER TABLE configuracion_accion_mora ADD CONSTRAINT configuracion_accion_mora_rango_mora_id_tipo_accion_id_canal_id '.
            'UNIQUE (rango_mora_id, tipo_accion_id, canal_id)'
        );

        DB::statement('ALTER TABLE tipos_accion DROP CONSTRAINT tipos_accion_estado_check');
        DB::statement('ALTER TABLE tipos_accion DROP CONSTRAINT tipos_accion_nombre_unique');
    }
};
