<?php

namespace App\Http\Resources;

use App\Integrations\Institucional\CamposPendiente;
use App\Services\Cartera\MoraActual;
use Illuminate\Http\Resources\Json\JsonResource;

class CarteraResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            ...$this->resource->only([...array_keys(CamposPendiente::DEUDA), 'estado_campos_institucionales']),
            ...app(MoraActual::class)->presentar($this->resource, $this->padron->pad_tipo ?? null),
            'id' => $this->id,
            'cm' => $this->padron->cm ?? null,
            'contribuyente' => [
                'id' => $this->padron->contribuyente->id ?? null,
                'codigo' => $this->padron->contribuyente->codigo_contribuyente ?? null,
                'nombre' => $this->padron->contribuyente->nombre ?? null,
                'documento' => $this->padron->contribuyente->documento ?? null,
            ],
            'pad_tipo' => $this->padron->pad_tipo ?? null,
            'numero_padron' => $this->padron->numero_padron ?? null,
            'matricula' => $this->padron->matricula ?? null,
            'institucional' => $this->actualizado_institucional_en !== null,
            'tributos_informados' => $this->tributos_informados,
            'convenio_informado' => $this->convenio_informado,
            'tiene_contacto' => (bool) (($this->padron->contactos_activos ?? 0) || ($this->padron->contribuyente->contactos_activos ?? 0)),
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
            'importe_vencido' => $this->importe_vencido,
            'importe_total' => $this->importe_total,
            'facturas' => $this->facturas_count,
            'ultima_gestion' => $this->ultima_gestion,
            'cantidad_gestiones' => (int) $this->acciones_count,
            'acciones_sugeridas' => $this->acciones_sugeridas ?? [],
            'estado' => $this->estado,
            'tiene_pagos_informados' => (bool) $this->tiene_pagos_informados,
            'confirmacion_pago_id' => $this->confirmacion_pago_id,
            'pago_confirmado_en' => $this->pago_confirmado_en,
            'pago_confirmado_por' => $this->pago_confirmado_por,
            'revision_pendientes_abierta' => (bool) $this->revision_pendientes_abierta,
            'ultima_presencia_en' => $this->ultima_presencia_en,
            'ausencia_detectada_en' => $this->ausencia_detectada_en,
        ];
    }
}
