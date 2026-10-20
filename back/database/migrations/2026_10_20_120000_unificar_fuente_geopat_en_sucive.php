<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La API v2.0.0 renombro los endpoints geopat/* como sucive/*: son la misma
 * fuente (patentes, multas), asi que GeoPat deja de existir como fuente propia.
 *
 * Si ya hay una fuente SUCIVE, se le pasan las referencias de GeoPat y GeoPat se
 * borra; si no, GeoPat se renombra. Una deuda que quedaria duplicada en
 * (padron_id, fuente_id) frena la migracion en lugar de perder datos.
 */
return new class extends Migration
{
    private const TABLAS = ['deudas', 'contactos', 'pagos_informados', 'sincronizaciones'];

    public function up(): void
    {
        $geopat = DB::table('fuentes')->where('nombre', 'GeoPat')->value('id');
        if ($geopat === null) {
            return;
        }

        $sucive = DB::table('fuentes')->where('nombre', 'SUCIVE')->value('id');
        if ($sucive === null) {
            DB::table('fuentes')->where('id', $geopat)->update(['nombre' => 'SUCIVE']);

            return;
        }

        $choques = DB::table('deudas as g')
            ->join('deudas as s', fn ($join) => $join->on('s.padron_id', '=', 'g.padron_id')->where('s.fuente_id', $sucive))
            ->where('g.fuente_id', $geopat)
            ->count();
        if ($choques > 0) {
            throw new RuntimeException("Hay {$choques} padrones con deuda en GeoPat y en SUCIVE: resolverlos antes de unificar las fuentes.");
        }

        foreach (self::TABLAS as $tabla) {
            DB::table($tabla)->where('fuente_id', $geopat)->update(['fuente_id' => $sucive]);
        }
        DB::table('fuentes')->where('id', $geopat)->delete();
    }

    /** Sin vuelta atras: despues de unificar no se sabe que filas eran de GeoPat. */
    public function down(): void
    {
    }
};
