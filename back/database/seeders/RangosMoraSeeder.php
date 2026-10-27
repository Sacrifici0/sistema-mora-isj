<?php

namespace Database\Seeders;

use App\Models\RangoMora;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RangosMoraSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            DB::select('SELECT pg_advisory_xact_lock(271026, 4)');

            foreach ([
                ['nombre' => 'Temprana', 'dia_desde' => 0, 'dia_hasta' => 90, 'nivel' => 1],
                ['nombre' => 'Inicial', 'dia_desde' => 91, 'dia_hasta' => 365, 'nivel' => 2],
                ['nombre' => 'Tardía', 'dia_desde' => 366, 'dia_hasta' => null, 'nivel' => 3],
            ] as $rango) {
                RangoMora::firstOrCreate(
                    ['tributo_id' => null, 'nombre' => $rango['nombre']],
                    [...$rango, 'activo' => true, 'version' => 1]
                );
            }
        });
    }
}
