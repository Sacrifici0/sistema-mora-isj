<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditoriaResource extends JsonResource
{
    private bool $detalle = false;

    /** El listado no expone la IP ni los valores; el detalle sí (SEG-AUD-01). */
    public function conDetalle(): static
    {
        $this->detalle = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fecha_hora' => $this->fecha_hora,
            'usuario' => $this->usuario ? ['id' => $this->usuario->id, 'nombre' => $this->usuario->name] : null,
            'tipo_operacion' => $this->tipo_operacion,
            'entidad' => $this->entidad,
            'entidad_id' => $this->entidad_id,
            'accion' => $this->accion,
            'resultado' => $this->resultado,
            'fuente' => $this->fuente,
            $this->mergeWhen($this->detalle, function () {
                return [
                    'valores_antes' => $this->valores_antes,
                    'valores_despues' => $this->valores_despues,
                    'ip' => $this->ip,
                ];
            }),
        ];
    }
}
