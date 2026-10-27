<?php

namespace App\Services\Acciones;

use App\Models\ConfiguracionAccionMora;
use App\Models\Deuda;
use App\Services\Cartera\MoraActual;
use Illuminate\Support\Carbon;

class AccionesDisponiblesService
{
    public function para(Deuda $deuda): array
    {
        $deuda = app(MoraActual::class)->proyectar(Deuda::query())->with('rangoMora')->findOrFail($deuda->id);
        if (is_null($deuda->rango_mora_id)) {
            return [
                'deuda_id' => $deuda->id,
                'segmento' => null,
                'acciones' => [],
                'message' => 'La deuda todavía no tiene un segmento de mora asignado.',
            ];
        }

        $rango = $deuda->rangoMora;
        $hoy = Carbon::today();

        $configuraciones = ConfiguracionAccionMora::query()
            ->with(['tipoAccion', 'canal'])
            ->where('rango_mora_id', $rango->id)
            ->where('habilitado', true)
            ->where(fn ($q) => $q->whereNull('fecha_desde')->orWhereDate('fecha_desde', '<=', $hoy))
            ->where(fn ($q) => $q->whereNull('fecha_hasta')->orWhereDate('fecha_hasta', '>=', $hoy))
            ->whereHas('tipoAccion', fn ($q) => $q->where('estado', 'activo'))
            ->where(fn ($q) => $q->whereNull('canal_id')->orWhereHas('canal', fn ($c) => $c->where('activo', true)))
            ->get();

        $acciones = $configuraciones
            ->map(fn ($c) => [
                'tipo_accion_id' => $c->tipoAccion->id,
                'nombre' => $c->tipoAccion->nombre,
                'descripcion' => $c->tipoAccion->descripcion,
                'canal' => $c->canal ? ['id' => $c->canal->id, 'nombre' => $c->canal->nombre] : null,
            ])
            ->sortBy('nombre')
            ->values()
            ->all();

        return [
            'deuda_id' => $deuda->id,
            'segmento' => [
                'id' => $rango->id,
                'nombre' => $rango->nombre,
                'nivel' => $rango->nivel,
            ],
            'acciones' => $acciones,
            'message' => null,
        ];
    }
}
