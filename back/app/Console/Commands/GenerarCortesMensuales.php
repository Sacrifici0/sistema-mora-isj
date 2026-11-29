<?php

namespace App\Console\Commands;

use App\Models\CorteMuestra;
use App\Models\Muestra;
use App\Services\Seguimiento\GenerarCorte;
use App\Services\Seguimiento\SolicitarCorte;
use App\Services\Seguimiento\VentanaCierreAutomatico;
use Illuminate\Console\Command;
use Throwable;
use Carbon\CarbonImmutable;

class GenerarCortesMensuales extends Command
{
    protected $signature = 'cortes:generar';

    protected $description =
        'Solicita los cortes automáticos pendientes de seguimiento';

    public function handle(
        SolicitarCorte $solicitar,
        GenerarCorte $generador,
        VentanaCierreAutomatico $ventana
    ): int {
        $fecha = $ventana->fechaPendiente();

        if ($fecha === null) {
            return self::SUCCESS;
        }

        if ($generador->sincronizacionEnCurso()) {
            $this->info(
                'Sincronización activa. Se reintentará el cierre.'
            );

            return self::SUCCESS;
        }

        $periodicidades = $ventana->periodicidades($fecha);
        $limiteCaptura = CarbonImmutable::parse(
    $fecha,
    VentanaCierreAutomatico::ZONA_HORARIA
)
    ->setTime(23, 30, 0)
    ->utc();

        $solicitadas = 0;
        $fallidas = 0;

        $muestras = Muestra::query()
            ->where('estado', 'activa')
            ->where(
                'estado_generacion',
                Muestra::GENERACION_COMPLETADA
            )
            ->whereIn(
                'periodicidad_meses',
                $periodicidades
            )
->where(function ($query) use ($limiteCaptura) {
    $query
        ->where('capturada_en', '<=', $limiteCaptura)
        ->orWhere(function ($query) use ($limiteCaptura) {
            $query
                ->whereNull('capturada_en')
                ->where(
                    'created_at',
                    '<=',
                    $limiteCaptura->toDateTimeString()
                );
        });
})            ->whereDoesntHave('cortes', function ($query) use ($fecha) {
                $query
                    ->where('tipo', CorteMuestra::AUTOMATICO)
                    ->whereDate('fecha_programada', $fecha);
            })
            ->orderBy('id')
            ->cursor();

        foreach ($muestras as $muestra) {
            if (! $ventana->vigente($fecha)) {
                break;
            }

            if ($generador->sincronizacionEnCurso()) {
                break;
            }

            try {
                $aceptada = $solicitar->solicitar(
                    $muestra->id,
                    CorteMuestra::AUTOMATICO,
                    null,
                    $fecha
                );

                if ($aceptada) {
                    $solicitadas++;
                }
            } catch (Throwable $e) {
                report($e);

                $fallidas++;

                $this->error(
                    "No se pudo solicitar el corte de la muestra {$muestra->id}."
                );
            }
        }

        $this->info(
            "Cierre {$fecha}. Cortes solicitados: {$solicitadas}."
        );

        return $fallidas === 0
            ? self::SUCCESS
            : self::FAILURE;
    }
}