<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PadronResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cm' => $this->cm,
            'pad_tipo' => $this->pad_tipo,
            'estado' => $this->estado,

            'contribuyente' => $this->whenLoaded(
                'contribuyente',
                fn () => [
                    'id' => $this->contribuyente->id,
                    'codigo' => $this->contribuyente->codigo_contribuyente,
                    'nombre' => $this->contribuyente->nombre,
                ]
            ),

            'cantidad_deudas' => $this->whenCounted('deudas'),

            'deudas' => $this->whenLoaded(
                'deudas',
                fn () => $this->deudas->map(fn ($deuda) => [
                    'id' => $deuda->id,
                    'estado' => $deuda->estado,
                    'importe_total' => (float) $deuda->importe_total,
                    'importe_vencido' => (float) $deuda->importe_vencido,
                    'dias_mora' => $deuda->dias_mora,
                    'fecha_primera_vencida' => $deuda->fecha_primera_vencida?->format('Y-m-d'),
                    'tributo' => $deuda->tributo?->nombre,
                    'fuente' => $deuda->fuente?->nombre,
                    'rango_mora' => $deuda->rangoMora?->nombre,
                ])->all()
            ),
        ];
    }
}
