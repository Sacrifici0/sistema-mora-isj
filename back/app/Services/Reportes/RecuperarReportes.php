<?php

namespace App\Services\Reportes;

use App\Jobs\GenerarReporteJob;
use App\Models\Reporte;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RecuperarReportes
{
    public function __construct(
        private readonly BloqueoReporte $bloqueo
    ) {}

    public function recuperar(): int
    {
        $retryAfter = (int) config(
            'queue.connections.reportes.retry_after',
            1860
        );

        $margen = (int) config(
            'reportes.margen_recuperacion_segundos',
            300
        );

        $limite = now()->subSeconds(
            $retryAfter + $margen
        );

        $cantidad = 0;

        Reporte::query()
            ->where(function ($consulta) use ($limite) {
                $consulta
                    ->where(function ($pendientes) use ($limite) {
                        $pendientes
                            ->where('estado', Reporte::PENDIENTE)
                            ->where('created_at', '<=', $limite);
                    })
                    ->orWhere(function ($procesando) use ($limite) {
                        $procesando
                            ->where('estado', Reporte::PROCESANDO)
                            ->where('iniciado_en', '<=', $limite);
                    });
            })
            ->chunkById(100, function ($reportes) use (
                $limite,
                &$cantidad
            ) {
                foreach ($reportes as $reporte) {
                    if ($this->recuperarReporte(
                        $reporte->id,
                        $limite
                    )) {
                        $cantidad++;
                    }
                }
            });

        return $cantidad;
    }

    private function recuperarReporte(
        int $reporteId,
        $limite
    ): bool {
        if (! $this->bloqueo->adquirir($reporteId)) {
            return false;
        }

        try {
            $reporte = Reporte::query()->find($reporteId);

            if (! $reporte || ! $reporte->enCurso()) {
                return false;
            }

            // Volver a comprobar el tiempo después
            // de adquirir el bloqueo.
            $referencia = $reporte->estado === Reporte::PENDIENTE
                ? $reporte->created_at
                : $reporte->iniciado_en;

            if (
                $referencia === null
                || $referencia->greaterThan($limite)
            ) {
                return false;
            }

            // Un reporte pendiente puede estar esperando
            // detrás de otros trabajos de la cola.
            if (
                $reporte->estado === Reporte::PENDIENTE
                && $this->tieneTrabajoEnCola($reporteId)
            ) {
                return false;
            }

            // El bloqueo garantiza que otro proceso
            // cooperante no esté generando este reporte.
            $disco = Storage::disk(
                config('reportes.disco')
            );

            $disco->delete([
                "reporte_{$reporteId}.part.xlsx",
                "reporte_{$reporteId}.xlsx",
            ]);

            $actualizados = Reporte::query()
                ->whereKey($reporteId)
                ->where('estado', $reporte->estado)
                ->update([
                    'estado' => Reporte::FALLIDO,
                    'finalizado_en' => now(),
                    'ruta_archivo' => null,
                    'error' =>
                        'La generación del reporte se interrumpió. '
                        .'Podés solicitarlo nuevamente.',
                ]);

            return $actualizados === 1;
        } finally {
            $this->bloqueo->liberar($reporteId);
        }
    }

    private function tieneTrabajoEnCola(
        int $reporteId
    ): bool {
        $tabla = config(
            'queue.connections.reportes.table',
            'jobs'
        );

        $cola = config(
            'queue.connections.reportes.queue',
            'reportes'
        );

        $conexion = config(
            'queue.connections.reportes.connection'
        );

        $trabajos = DB::connection($conexion)
            ->table($tabla)
            ->where('queue', $cola)
            ->select('id', 'payload')
            ->lazyById(100);

        foreach ($trabajos as $trabajo) {
            try {
                $payload = json_decode(
                    $trabajo->payload,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                $datos = $payload['data'] ?? [];

                if (
                    ($datos['commandName'] ?? null)
                    !== GenerarReporteJob::class
                ) {
                    continue;
                }

                $comando = $datos['command'] ?? null;

                if (! is_string($comando)) {
                    return true;
                }

                $job = unserialize($comando, [
                    'allowed_classes' => [
                        GenerarReporteJob::class,
                    ],
                ]);

                if (! $job instanceof GenerarReporteJob) {
                    return true;
                }

                if ($job->reporteId === $reporteId) {
                    return true;
                }
            } catch (Throwable $e) {
                report($e);

                // Ante un payload que no podemos interpretar,
                // evitar cancelar una solicitud válida.
                return true;
            }
        }

        return false;
    }
}