<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ContribuyenteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo_contribuyente,
            'nombre' => $this->nombre,
            'tipo_persona' => $this->tipo_persona,
            'documento' => $this->documento,
            'estado' => $this->estado,

            'cantidad_padrones' => $this->whenCounted('padrones'),

            'padrones' => PadronResource::collection($this->whenLoaded('padrones')),
        ];
    }
}
