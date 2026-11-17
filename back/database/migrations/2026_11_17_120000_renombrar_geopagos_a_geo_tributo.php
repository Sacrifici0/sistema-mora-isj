<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El origen institucional se llama Geo Tributo. Se renombra la fuente y las
 * claves guardadas en las ejecuciones, porque los reintentos buscan la fuente
 * por ese nombre. Las rutas de la API externa no cambian.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->renombrar('GeoPagos', 'Geo Tributo');
    }

    public function down(): void
    {
        $this->renombrar('Geo Tributo', 'GeoPagos');
    }

    private function renombrar(string $de, string $a): void
    {
        DB::table('fuentes')->where('nombre', $de)->update(['nombre' => $a]);
        // Reemplazo del string JSON completo, entre comillas: no toca textos que lo contengan.
        foreach (['ejecuciones_sincronizacion' => 'origenes', 'ejecuciones_cobros' => 'tareas'] as $tabla => $columna) {
            DB::update("UPDATE {$tabla} SET {$columna} = replace({$columna}::text, ?, ?)::json", [json_encode($de), json_encode($a)]);
        }
    }
};
