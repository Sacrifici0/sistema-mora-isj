<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ConsultaCobrosSeguimiento;
use App\Services\Seguimiento\ImportarCobrosSeguimiento;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class ConsultarCobrosSeguimiento implements ShouldQueue
{

    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly int $consultaId
    ) {}

    public function handle(
        ImportarCobrosSeguimiento $importador
    ): void {
        $actualizadas = ConsultaCobrosSeguimiento::query()
            ->whereKey($this->consultaId)
            ->where(
                'estado',
                ConsultaCobrosSeguimiento::PENDIENTE
            )
            ->update([
                'estado' =>
                    ConsultaCobrosSeguimiento::PROCESANDO,
                'iniciada_en' => now(),
                'finalizada_en' => null,
                'error' => null,
            ]);

        if ($actualizadas === 0) {
            return;
        }

        $consulta = ConsultaCobrosSeguimiento::query()
            ->findOrFail($this->consultaId);

        $importador->importar($consulta);

        ConsultaCobrosSeguimiento::query()
            ->whereKey($this->consultaId)
            ->where(
                'estado',
                ConsultaCobrosSeguimiento::PROCESANDO
            )
            ->update([
                'estado' =>
                    ConsultaCobrosSeguimiento::COMPLETADA,
                'finalizada_en' => now(),
                'error' => null,
            ]);
    }

    public function failed(?Throwable $exception): void
    {
        DB::transaction(function () {
            $consulta = ConsultaCobrosSeguimiento::query()
                ->lockForUpdate()
                ->find($this->consultaId);

            if (!$consulta || !in_array(
                $consulta->estado,
                [
                    ConsultaCobrosSeguimiento::PENDIENTE,
                    ConsultaCobrosSeguimiento::PROCESANDO,
                ],
                true
            )) {
                return;
            }

            $importaciones = array_filter([
                $consulta->importacion_geo_id,
                $consulta->importacion_sucive_id,
            ]);

            DB::table('importaciones_cobros')
                ->whereIn('id', $importaciones)
                ->where('estado', 'en_curso')
                ->update([
                    'estado' => 'error',
                    'provisional' => true,
                    'fecha_fin' => now(),
                    'error' =>
                        'La consulta de seguimiento fue interrumpida.',
                ]);

            $consulta->update([
                'estado' =>
                    ConsultaCobrosSeguimiento::FALLIDA,
                'finalizada_en' => now(),
                'error' =>
                    'No se pudo completar la consulta de cobros.',
            ]);
        });
    }
}