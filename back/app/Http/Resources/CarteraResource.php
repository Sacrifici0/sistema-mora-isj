<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class CarteraResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'cm' => $this->padron->cm ?? null,
            'contribuyente' => [
                'id' => $this->padron->contribuyente->id ?? null,
                'codigo' => $this->padron->contribuyente->codigo_contribuyente ?? null,
                'nombre' => $this->padron->contribuyente->nombre ?? null,
            ],
            'pad_tipo' => $this->padron->pad_tipo ?? null,
            'tiene_contacto' => (bool) ($this->padron->contribuyente->contactos_activos ?? 0),
            'tiene_convenio' => (bool) ($this->padron->contribuyente->convenios_vigentes ?? 0),
            'tributo' => $this->tributo ? [
                'id' => $this->tributo->id,
                'nombre' => $this->tributo->nombre,
            ] : null,
            'fuente' => $this->fuente ? [
                'id' => $this->fuente->id,
                'nombre' => $this->fuente->nombre,
            ] : null,
            'segmento' => $this->rangoMora ? [
                'id' => $this->rangoMora->id,
                'nombre' => $this->rangoMora->nombre,
                'nivel' => $this->rangoMora->nivel,
            ] : null,
            'dias_mora' => $this->dias_mora,
            'importe_vencido' => (float)$this->importe_vencido,
            'importe_total' => (float)$this->importe_total,
            'facturas' => $this->facturas_count,
            'ultima_gestion' => $this->ultima_gestion,
            'estado' => $this->estado,
        ];
    }
}
