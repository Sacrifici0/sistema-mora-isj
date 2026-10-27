<?php

namespace App\Services\Mora;

use App\Models\Deuda;
use App\Models\HistorialMora;
use App\Models\RangoMora;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class HistorialMoraService
{
    public function actualizar(
        Deuda $deuda,
        int $diasMora,
        string $motivo = 'Actualización de mora'
    ): void {
        if ($diasMora < 0) {
            throw new RuntimeException('Los días de mora no pueden ser negativos.');
        }

        DB::transaction(function () use ($deuda, $diasMora, $motivo) {
            $deuda = Deuda::query()
                ->lockForUpdate()
                ->findOrFail($deuda->id);

            $hoy = now();

            $rango = RangoMora::query()
                ->where('activo', true)
                ->where(function ($query) use ($deuda) {
                    $query->whereNull('tributo_id');

                    if ($deuda->tributo_id !== null) {
                        $query->orWhere('tributo_id', $deuda->tributo_id);
                    }
                })
                ->where('dia_desde', '<=', $diasMora)
                ->where(function ($query) use ($diasMora) {
                    $query->whereNull('dia_hasta')
                        ->orWhere('dia_hasta', '>=', $diasMora);
                })
                ->where(function ($query) use ($hoy) {
                    $query->whereNull('fecha_desde')
                        ->orWhereDate('fecha_desde', '<=', $hoy);
                })
                ->where(function ($query) use ($hoy) {
                    $query->whereNull('fecha_hasta')
                        ->orWhereDate('fecha_hasta', '>=', $hoy);
                })
                ->orderByRaw(
                    'CASE WHEN tributo_id IS NULL THEN 1 ELSE 0 END'
                )
                ->orderByDesc('version')
                ->first();

            if (!$rango) {
                throw new RuntimeException(
                    'No existe un rango de mora para los días indicados.'
                );
            }

            $historialActual = HistorialMora::query()
                ->where('deuda_id', $deuda->id)
                ->whereNull('fecha_hasta')
                ->lockForUpdate()
                ->first();

            if (
                $deuda->rango_mora_id === $rango->id &&
                $historialActual?->rango_mora_id === $rango->id
            ) {
                $deuda->update(['dias_mora' => $diasMora]);
                return;
            }

            if ($historialActual) {
                $historialActual->update([
                    'fecha_hasta' => $hoy,
                ]);
            }

            HistorialMora::create([
                'deuda_id' => $deuda->id,
                'rango_mora_id' => $rango->id,
                'fecha_desde' => $hoy,
                'fecha_hasta' => null,
                'dias_mora' => $diasMora,
                'motivo' => $motivo,
            ]);

            $deuda->update([
                'dias_mora' => $diasMora,
                'rango_mora_id' => $rango->id,
            ]);
        });
    }
}
