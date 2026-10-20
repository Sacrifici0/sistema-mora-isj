<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TipoAccionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'estado' => $this->estado,
            'cantidad_acciones' => $this->whenCounted('acciones'),

            'segmentos' => $this->whenLoaded(
                'configuraciones',
                fn () => $this->configuraciones
                    ->sortBy(fn ($configuracion) => $configuracion->rangoMora?->nivel)
                    ->map(fn ($configuracion) => [
                        'rango_mora_id' => $configuracion->rango_mora_id,
                        'nombre' => $configuracion->rangoMora?->nombre,
                        'canal' => $configuracion->canal
                            ? ['id' => $configuracion->canal->id, 'nombre' => $configuracion->canal->nombre]
                            : null,
                    ])->values()->all()
            ),
        ];
    }
}
