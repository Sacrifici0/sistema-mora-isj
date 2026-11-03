<?php

namespace Database\Seeders;

use App\Models\ClaseDeudor;
use App\Models\ConfiguracionMora;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ClasificacionesMoraSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            DB::select('SELECT pg_advisory_xact_lock(271026, 5)');
            $general = ConfiguracionMora::firstOrCreate(['clase_deudor_id' => null], [
                'temprana_hasta' => 90, 'inicial_hasta' => 364,
            ]);
            foreach ([
                ['ciu', 'CIU', 'CIU', 'incluye', ['201', '301', '2401', '3101', '3801']],
                ['cir', 'CIR', 'CIR', 'incluye', ['101', '3802']],
                ['ley_12700', 'Impuesto Ley 12.700', 'SEM', 'incluye', ['35701', '801', '802']],
                ['concesiones', 'Concesiones', 'FAC', 'excluye', ['10206', '7502', '7503']],
                ['piscina_fraternidad', 'Instituciones Piscina Fraternidad', 'FAC', 'incluye', ['10206']],
                ['hogar_estudiantil', 'Hogar estudiantil', 'FAC', 'incluye', ['7502', '7503']],
            ] as [$codigo, $nombre, $padTipo, $modo, $codigos]) {
                $clase = ClaseDeudor::firstOrCreate(['codigo' => $codigo], [
                    'nombre' => $nombre, 'pad_tipo' => $padTipo, 'modo_codigos' => $modo,
                    'codigos' => $codigos, 'estado' => 'activo',
                ]);
                ConfiguracionMora::firstOrCreate(['clase_deudor_id' => $clase->id], [
                    'temprana_hasta' => $general->temprana_hasta, 'inicial_hasta' => $general->inicial_hasta,
                ]);
            }
        });
    }
}
