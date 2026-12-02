<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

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
        ]);
    }
}
