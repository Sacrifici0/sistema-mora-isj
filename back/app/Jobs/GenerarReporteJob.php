<?php

namespace App\Jobs;

use App\Models\Reporte;
use App\Services\Reportes\BloqueoReporte;
use App\Services\Reportes\ReporteCartera;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class GenerarReporteJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $reporteId,
    ) {}

    public function handle(ReporteCartera $cartera): void
    {
        $bloqueo = app(BloqueoReporte::class);

        // Evitar ejecuciones simultáneas del mismo reporte.
        if (! $bloqueo->adquirir($this->reporteId)) {
            return;
        }

        try {
            $this->generar($cartera);
        } finally {
            $bloqueo->liberar($this->reporteId);
        }
    }

    private function generar(ReporteCartera $cartera): void
    {
        // Cambiar el estado únicamente si continúa pendiente.
        $actualizados = Reporte::query()
            ->whereKey($this->reporteId)
            ->where('estado', Reporte::PENDIENTE)
            ->update([
                'estado' => Reporte::PROCESANDO,
                'iniciado_en' => now(),
                'error' => null,
            ]);

        if ($actualizados !== 1) {
            return;
        }

        $reporte = Reporte::query()
            ->findOrFail($this->reporteId);

        $usuario = $reporte->usuario;

        // Verificar nuevamente los permisos del usuario.
        if (
            ! $usuario
            || ! Reporte::puedeExportar(
                $usuario,
                $reporte->tipo
            )
        ) {
            throw new RuntimeException(
                'El usuario no está autorizado a generar el reporte.'
            );
        }

        $disco = Storage::disk(config('reportes.disco'));

        $rutaTemporal = "reporte_{$reporte->id}.part.xlsx";
        $rutaFinal = "reporte_{$reporte->id}.xlsx";

        $nombreArchivo = match ($reporte->tipo) {
            Reporte::TIPO_CARTERA => 'Cartera.xlsx',

            default => throw new RuntimeException(
                'Tipo de reporte no implementado.'
            ),
        };

        try {
            // Generar el archivo según el tipo de reporte.
            $cantidad = match ($reporte->tipo) {
                Reporte::TIPO_CARTERA => $cartera->generar(
                    $reporte->parametros,
                    $disco->path($rutaTemporal)
                ),

                default => throw new RuntimeException(
                    'Tipo de reporte no implementado.'
                ),
            };

            // Verificar que el archivo se haya generado.
            if (! $disco->exists($rutaTemporal)) {
                throw new RuntimeException(
                    'No se generó el archivo esperado.'
                );
            }

            // Garantizar que el archivo sea privado.
            $disco->setVisibility($rutaTemporal, 'private');

            // Mover el archivo temporal a su ubicación final.
            if (! $disco->move($rutaTemporal, $rutaFinal)) {
                throw new RuntimeException(
                    'No se pudo guardar el archivo definitivo.'
                );
            }

            $finalizado = now();

            // Finalizar únicamente si el reporte continúa
            // en estado procesando.
            $actualizados = Reporte::query()
                ->whereKey($reporte->id)
                ->where('estado', Reporte::PROCESANDO)
                ->update([
                    'estado' => Reporte::COMPLETADO,
                    'nombre_archivo' => $nombreArchivo,
                    'ruta_archivo' => $rutaFinal,
                    'cantidad_registros' => $cantidad,
                    'finalizado_en' => $finalizado,
                    'expira_en' => $finalizado->copy()->addHours(
                        (int) config(
                            'reportes.horas_disponibilidad',
                            24
                        )
                    ),
                    'error' => null,
                ]);

            if ($actualizados !== 1) {
                throw new RuntimeException(
                    'El reporte ya no se encuentra en procesamiento.'
                );
            }

        } catch (Throwable $e) {
            // Eliminar archivos incompletos ante un error.
            try {
                $disco->delete([
                    $rutaTemporal,
                    $rutaFinal,
                ]);
            } catch (Throwable $errorLimpieza) {
                report($errorLimpieza);
            }

            throw $e;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $bloqueo = app(BloqueoReporte::class);

        // Evitar interferir con otro proceso activo.
        if (! $bloqueo->adquirir($this->reporteId)) {
            return;
        }

        try {
            $this->registrarFallo();
        } finally {
            $bloqueo->liberar($this->reporteId);
        }
    }

    private function registrarFallo(): void
    {
        // No sobrescribir reportes que ya finalizaron.
        $actualizados = Reporte::query()
            ->whereKey($this->reporteId)
            ->whereIn('estado', [
                Reporte::PENDIENTE,
                Reporte::PROCESANDO,
            ])
            ->update([
                'estado' => Reporte::FALLIDO,
                'finalizado_en' => now(),
                'ruta_archivo' => null,
                'error' => 'No fue posible generar el reporte. '
                    .'Podés solicitarlo nuevamente.',
            ]);

        if ($actualizados !== 1) {
            return;
        }

        // Eliminar cualquier archivo asociado al trabajo fallido.
        try {
            Storage::disk(config('reportes.disco'))->delete([
                "reporte_{$this->reporteId}.part.xlsx",
                "reporte_{$this->reporteId}.xlsx",
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}