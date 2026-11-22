<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GestionDetalleResource extends GestionResource
{
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'descripcion' => $this->descripcion,
            'contacto' => $this->contacto ? ['id' => $this->contacto->id, 'tipo' => $this->contacto->tipo, 'valor' => $this->contacto->valor] : null,
            'revisiones' => $this->revisiones->map(fn ($revision) => [
                'id' => $revision->id,
                'fecha_hora' => $revision->fecha_hora,
                'resultado' => $revision->resultado,
                'observacion' => $revision->observacion,
                'usuario' => $revision->usuario ? ['id' => $revision->usuario->id, 'nombre' => $revision->usuario->name] : null,
            ])->values()->all(),
            'cobro_relacionado' => $this->cobroRelacionado(),
        ]);
    }

    /**
     * El primer cobro por pago (motivo PAGO) del padrón con fecha igual o posterior a la gestión:
     * es la evidencia de que la gestión terminó en pago.
     */
    private function cobroRelacionado(): ?array
    {
        $padron = $this->deuda?->padron_id;
        if ($padron === null || $this->fecha_hora === null) {
            return null;
        }
        $cobro = DB::table('cobros_informados')->where('padron_id', $padron)->where('motivo_anulacion', \App\Http\Controllers\Api\CobroController::PAGO)
            ->where('fecha_cobro', '>=', $this->fecha_hora->format('Y-m-d'))
            ->orderBy('fecha_cobro')->orderByRaw('hora_cobro NULLS LAST')->orderBy('id')
            ->first(['id', 'fecha_cobro', 'importe_informado']);

        return $cobro ? ['id' => $cobro->id, 'fecha_cobro' => $cobro->fecha_cobro,
            'importe_informado' => $cobro->importe_informado === null ? null : (string) $cobro->importe_informado] : null;
    }
}
