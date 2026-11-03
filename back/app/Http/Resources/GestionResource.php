<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $contribuyente = $this->deuda?->padron?->contribuyente;

        return [
            'id' => $this->id,
            'fecha_hora' => $this->fecha_hora,
            'estado' => $this->estado,
            'respuesta' => $this->respuesta,
            'resultado' => $this->resultado,
            'hubo_respuesta' => $this->hubo_respuesta,
            'cantidad_revisiones' => $this->whenCounted('revisiones'),
            'tipo_accion' => $this->tipoAccion ? ['id' => $this->tipoAccion->id, 'nombre' => $this->tipoAccion->nombre] : null,
            'canal' => $this->canal ? ['id' => $this->canal->id, 'nombre' => $this->canal->nombre] : null,
            'usuario' => $this->usuario ? ['id' => $this->usuario->id, 'nombre' => $this->usuario->name] : null,
            'deuda' => [
                    'id' => $this->deuda_id,
                    'numero_padron' => $this->deuda?->padron?->numero_padron,
                    'cm' => $this->deuda?->padron?->cm,
                    'contribuyente' => $contribuyente ? [
                            'id' => $contribuyente->id,
                            'nombre' => $contribuyente->nombre,
                            'documento' => $contribuyente->documento,
                    ] : null,
            ],
        ];
    }
}
