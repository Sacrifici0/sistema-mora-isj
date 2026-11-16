<?php

namespace App\Console\Commands;

use App\Services\Sincronizacion\ConsultasRevision;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EncolarCobrosRevision extends Command
{
    protected $signature = 'revisiones:encolar-cobros';

    protected $description = 'Encola los casos ausentes abiertos que todavía no tienen una consulta de cobros.';

    public function handle(ConsultasRevision $consultas): int
    {
        $cantidad = 0;
        DB::table('revisiones_pendientes as r')->join('deudas as d', 'd.id', '=', 'r.deuda_id')
            ->where('r.estado', 'abierta')->whereNotNull('d.ausencia_detectada_en')->whereNull('d.confirmacion_pago_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('consultas_revision as c')->whereColumn('c.revision_id', 'r.id'))
            ->select('r.id')->chunkById(100, function ($casos) use ($consultas, &$cantidad) {
                foreach ($casos as $caso) {
                    try {
                        $consultas->solicitar($caso->id);
                        $cantidad++;
                    } catch (ValidationException) {
                        // El caso pudo cerrarse mientras se recorría el lote.
                    }
                }
            }, 'r.id', 'id');
        $this->info("Consultas de cobros encoladas: {$cantidad}.");

        return self::SUCCESS;
    }
}
