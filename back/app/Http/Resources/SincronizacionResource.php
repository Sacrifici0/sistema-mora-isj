<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SincronizacionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ejecucion_id' => $this->ejecucion_id,
            'tipo' => $this->tipo,
            'disparo' => $this->disparo,
            'usuario' => $this->usuario ? ['id' => $this->usuario->id, 'nombre' => $this->usuario->name] : null,
            'origen' => $this->fuente?->nombre,
            'endpoint' => $this->endpoint,
            'estado' => $this->estado,
            'fecha_inicio' => $this->fecha_inicio,
            'fecha_fin' => $this->fecha_fin,
            'cantidad_registros' => $this->cantidad_registros,
            'cantidad_errores' => $this->cantidad_errores,
            'cantidad_creados' => $this->cantidad_creados,
            'cantidad_actualizados' => $this->cantidad_actualizados,
            'cantidad_sin_cambios' => $this->cantidad_sin_cambios,
            'cantidad_duplicados' => $this->cantidad_duplicados,
            'cantidad_ausentes' => $this->cantidad_ausentes,
            'detalle_error' => $this->detalle_error,
        ];
    }
}
