<?php

namespace App\Http\Resources;

use App\Services\Cartera\ClasificacionDeudor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PadronResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cm' => $this->cm,
            'numero_padron' => $this->numero_padron,
            'matricula' => $this->matricula,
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
                    'importe_total' => $deuda->importe_total,
                    'importe_vencido' => $deuda->importe_vencido,
                    'tributos_informados' => $deuda->tributos_informados,
                    'clasificaciones_deudor' => ClasificacionDeudor::clasificar($this->pad_tipo, $deuda->tributos_informados),
                    'institucional' => $deuda->actualizado_institucional_en !== null,
                    'actualizado_institucional_en' => $deuda->actualizado_institucional_en?->toIso8601String(),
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
