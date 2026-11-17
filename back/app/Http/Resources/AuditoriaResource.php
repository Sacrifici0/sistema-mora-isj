<?php

namespace App\Http\Resources;

use App\Services\Auditoria\Auditor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditoriaResource extends JsonResource
{
    private bool $detalle = false;

    /** El listado no trae los valores antes y después; el detalle sí. */
    public function conDetalle(): static
    {
        $this->detalle = true;

        return $this;
    }

    /**
     * Color del resultado, sin columna propia: FALLIDA es peligro; EXITOSA es
     * advertencia si lo registrado quedó parcial o con incidencias.
     */
    private function nivel(): string
    {
        if ($this->resultado === Auditor::FALLIDA) {
            return 'peligro';
        }

        $despues = $this->valores_despues ?? [];
        $estado = strtolower((string) ($despues['estado'] ?? ''));

        return in_array($estado, ['parcial', 'con_incidencias'], true) || ! empty($despues['incidencias'])
            ? 'advertencia'
            : 'exito';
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
            'nivel' => $this->nivel(),
            'fuente' => $this->fuente,
            $this->mergeWhen($this->detalle, function () {
                return [
                    'valores_antes' => $this->valores_antes,
                    'valores_despues' => $this->valores_despues,
                ];
            }),
        ];
    }
}
