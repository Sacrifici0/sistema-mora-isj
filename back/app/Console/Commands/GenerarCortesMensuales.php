<?php

namespace App\Console\Commands;

use App\Models\CorteMuestra;
use App\Models\Muestra;
use App\Services\Seguimiento\GenerarCorte;
use Illuminate\Console\Command;
use Throwable;

class GenerarCortesMensuales extends Command
{
    protected $signature = 'cortes:generar';

    protected $description = 'Genera el corte automático de cada muestra activa según su periodicidad. No repite el corte del mismo día.';

    public function handle(GenerarCorte $generador): int
    {
        $hoy = now('America/Montevideo');
        $fecha = $hoy->toDateString();
        $fallidas = 0;
        // Las cuatrimestrales cierran en abril, agosto y diciembre.
        $periodicidades = $hoy->month % 4 === 0 ? [1, 4] : [1];

        foreach (Muestra::where('estado', 'activa')->whereIn('periodicidad_meses', $periodicidades)->orderBy('id')->get() as $muestra) {
            $existe = $muestra->cortes()->where('tipo', CorteMuestra::AUTOMATICO)->whereDate('fecha_corte', $fecha)->exists();
            if ($existe) {
                continue;
            }
            // Un cierre no se puede capturar después: el fallo de una no frena a las demás.
            try {
                $generador->generar($muestra, CorteMuestra::AUTOMATICO);
            } catch (Throwable $e) {
                report($e);
                $fallidas++;
                $this->error("No se pudo generar el corte de la muestra {$muestra->id}.");
            }
        }

        return $fallidas === 0 ? self::SUCCESS : self::FAILURE;
    }
}
