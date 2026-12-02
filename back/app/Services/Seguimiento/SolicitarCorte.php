<?php

namespace App\Services\Seguimiento;

use App\Jobs\GenerarCorteSeguimiento;
use App\Models\CorteMuestra;
use App\Models\Muestra;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SolicitarCorte
{
    public function __construct(
    private readonly GenerarCorte $generador,
    private readonly VentanaCierreAutomatico $ventana
) {}

    public function solicitar(
        int $muestraId,
        string $tipo,
        ?int $usuarioId = null,
        ?string $fechaProgramada = null
    ): bool {
        return DB::transaction(function () use (
            $muestraId,
            $tipo,
            $usuarioId,
            $fechaProgramada
        ) {
            $muestra = Muestra::query()
                ->lockForUpdate()
                ->findOrFail($muestraId);

            if (
                ! $muestra->generacionCompletada()
                || $muestra->estado !== 'activa'
            ) {
                throw ValidationException::withMessages([
                    'muestra' =>
                        'La muestra no está disponible para generar cortes.',
                ]);
            }

            if ($muestra->generacionCorteEnCurso()) {
                return false;
            }

            if ($tipo === CorteMuestra::AUTOMATICO) {
    if (
        $fechaProgramada === null
        || ! $this->ventana->vigente($fechaProgramada)
    ) {
        throw ValidationException::withMessages([
            'corte' =>
                'El cierre automático está fuera de la ventana de recuperación.',
        ]);
    }

    $existe = $muestra->cortes()
        ->where('tipo', CorteMuestra::AUTOMATICO)
        ->whereDate('fecha_programada', $fechaProgramada)
        ->exists();

    if ($existe) {
        return false;
    }
}

            $this->generador->exigirSinSincronizacion();

            $muestra->update([
                'estado_generacion_corte' =>
                    Muestra::GENERACION_PENDIENTE,

                'corte_solicitado_en' => now(),

                'error_generacion_corte' => null,
            ]);

            GenerarCorteSeguimiento::dispatch(
                $muestra->id,
                $tipo,
                $usuarioId,
                $fechaProgramada
            )
                ->onConnection('seguimiento')
                ->onQueue('seguimiento')
                ->beforeCommit();

            return true;
        });
    }
}