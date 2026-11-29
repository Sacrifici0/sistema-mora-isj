<?php

namespace App\Jobs;

use App\Models\CorteMuestra;
use App\Models\Muestra;
use App\Services\Seguimiento\GenerarCorte;
use App\Services\Seguimiento\VentanaCierreAutomatico;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class GenerarCorteSeguimiento implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $muestraId,
        public readonly string $tipo,
        public readonly ?int $usuarioId = null,
        public readonly ?string $fechaProgramada = null
    ) {}

    public function handle(
        GenerarCorte $generador,
        VentanaCierreAutomatico $ventana
    ): void {
        $actualizada = Muestra::query()
            ->whereKey($this->muestraId)
            ->where(
                'estado_generacion_corte',
                Muestra::GENERACION_PENDIENTE
            )
            ->update([
                'estado_generacion_corte' =>
                    Muestra::GENERACION_PROCESANDO,

                'error_generacion_corte' => null,
            ]);

        if ($actualizada === 0) {
            return;
        }

        DB::transaction(function () use ($generador, $ventana) {

            $generador->bloquearCaptura();

            $muestra = Muestra::query()
                ->lockForUpdate()
                ->findOrFail($this->muestraId);

            if (
                $muestra->estado_generacion_corte
                !== Muestra::GENERACION_PROCESANDO
            ) {
                return;
            }

            if (
                ! $muestra->generacionCompletada()
                || $muestra->estado !== 'activa'
            ) {
                throw ValidationException::withMessages([
                    'muestra' =>
                        'La muestra no está disponible para generar cortes.',
                ]);
            }

            if ($this->tipo === CorteMuestra::AUTOMATICO) {

                if ($this->fechaProgramada === null) {
                    throw ValidationException::withMessages([
                        'corte' =>
                            'El cierre automático no tiene fecha programada.',
                    ]);
                }

                $existe = $muestra->cortes()
                    ->where('tipo', CorteMuestra::AUTOMATICO)
                    ->whereDate(
                        'fecha_programada',
                        $this->fechaProgramada
                    )
                    ->exists();

                if ($existe) {
                    $muestra->update([
                        'estado_generacion_corte' =>
                            Muestra::GENERACION_COMPLETADA,

                        'error_generacion_corte' => null,
                    ]);

                    return;
                }

                if (! $ventana->vigente($this->fechaProgramada)) {
                    throw ValidationException::withMessages([
                        'corte' =>
                            'Venció la ventana de recuperación del cierre automático.',
                    ]);
                }

                if (! in_array(
                    $muestra->periodicidad_meses,
                    $ventana->periodicidades($this->fechaProgramada),
                    true
                )) {
                    throw ValidationException::withMessages([
                        'corte' =>
                            'La periodicidad de la muestra no corresponde al cierre.',
                    ]);
                }
            }

            $corte = $generador->generar(
                $muestra,
                $this->tipo,
                $this->usuarioId,
                $this->fechaProgramada
            );

            if (
                $this->tipo === CorteMuestra::AUTOMATICO
                && ! $ventana->vigente(
                    $this->fechaProgramada,
                    $corte->generado_en
                )
            ) {
                throw ValidationException::withMessages([
                    'corte' =>
                        'La captura se inició fuera de la ventana de recuperación.',
                ]);
            }

            $muestra->update([
                'estado_generacion_corte' =>
                    Muestra::GENERACION_COMPLETADA,

                'error_generacion_corte' => null,
            ]);
        });
    }

    public function failed(?Throwable $exception): void
    {
        $mensaje = 'No se pudo completar la generación del corte.';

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
            ->whereIn('estado_generacion_corte', [
                Muestra::GENERACION_PENDIENTE,
                Muestra::GENERACION_PROCESANDO,
            ])
            ->update([
                'estado_generacion_corte' =>
                    Muestra::GENERACION_FALLIDA,

                'error_generacion_corte' => $mensaje,
            ]);
    }
}