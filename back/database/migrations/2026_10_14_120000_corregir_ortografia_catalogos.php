<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CORRECCIONES = [
        'rangos_mora' => ['Tardia' => 'Tardía'],
        'tributos' => [
            'Contribucion inmobiliaria' => 'Contribución inmobiliaria',
            'Multas de transito' => 'Multas de tránsito',
        ],
        'tipos_accion' => ['Intimacion' => 'Intimación'],
    ];

    public function up(): void
    {
        foreach (self::CORRECCIONES as $tabla => $nombres) {
            foreach ($nombres as $anterior => $corregido) {
                DB::table($tabla)->where('nombre', $anterior)->update(['nombre' => $corregido]);
            }
        }
    }

    public function down(): void
    {
        // Una corrección ortográfica no debe reintroducir errores al revertir.
    }
};
