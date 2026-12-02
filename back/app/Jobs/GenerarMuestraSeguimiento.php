<?php

namespace App\Jobs;

use App\Models\Muestra;
use App\Services\Seguimiento\GenerarMuestra;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Validation\ValidationException;
use Throwable;

class GenerarMuestraSeguimiento implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $muestraId
    ) {}

    public function handle(GenerarMuestra $generador): void
    {
        $actualizada = Muestra::query()
            ->whereKey($this->muestraId)
            ->where(
                'estado_generacion',
                Muestra::GENERACION_PENDIENTE
            )
            ->update([
                'estado_generacion' =>
                    Muestra::GENERACION_PROCESANDO,

                'generacion_iniciada_en' => now(),

                'error_generacion' => null,
            ]);

        if ($actualizada === 0) {
            return;
        }

        $generador->generar($this->muestraId);
    }

    public function failed(?Throwable $exception): void
{
    $mensaje = 'No se pudo completar la generación de la muestra.';

    if ($exception instanceof ValidationException) {
        $mensaje = collect($exception->errors())
            ->flatten()
            ->first() ?? $mensaje;
    }

    if ($exception !== null) {
        report($exception);
    }

    Muestra::query()
        ->whereKey($this->muestraId)
        ->whereIn('estado_generacion', [
            Muestra::GENERACION_PENDIENTE,
            Muestra::GENERACION_PROCESANDO,
        ])
        ->update([
            'estado_generacion' =>
                Muestra::GENERACION_FALLIDA,

            'generacion_finalizada_en' => now(),

            'error_generacion' => $mensaje,
        ]);
}
}
