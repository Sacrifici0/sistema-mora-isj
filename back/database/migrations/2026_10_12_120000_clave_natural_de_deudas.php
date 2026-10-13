<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alinea `deudas` con lo que la API institucional entrega.
 *
 * `facturas/pendientes` devuelve una fila por padron, con TRIBUTOS_DEUDA como
 * texto separado por comas y un unico IMPORTE_DEUDA: no permite atribuir importe
 * ni antiguedad a cada tributo (docs/modelado/api-institucional.md, limite 2).
 * Por eso el tributo pasa a ser opcional y la clave natural de la deuda
 * sincronizada es el padron dentro de su fuente, que es el grano real del origen.
 *
 * NULLS NOT DISTINCT (PostgreSQL 15+) es necesario: sin eso, las deudas de
 * carga local, que no tienen fuente, podrian duplicarse porque Postgres trata
 * cada NULL como distinto.
 *
 * Decision provisional sujeta a DOM-06, DOM-07 e INT-08 del registro de
 * definiciones pendientes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE deudas ALTER COLUMN tributo_id DROP NOT NULL');

        DB::statement(
            'ALTER TABLE deudas ADD CONSTRAINT deudas_padron_fuente_unique '.
            'UNIQUE NULLS NOT DISTINCT (padron_id, fuente_id)'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE deudas DROP CONSTRAINT deudas_padron_fuente_unique');
        DB::statement('ALTER TABLE deudas ALTER COLUMN tributo_id SET NOT NULL');
    }
};
