<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClasificacionMoraResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $perfil = $this->configuracionMora;

        return [
            'id' => $this->id, 'codigo' => $this->codigo, 'nombre' => $this->nombre,
            'descripcion' => $this->descripcion, 'pad_tipo' => $this->pad_tipo,
            'modo_codigos' => $this->modo_codigos, 'codigos' => $this->codigos,
            'estado' => $this->estado, 'version' => (int) $this->version,
            'usa_configuracion_general' => $perfil === null,
            'configuracion' => $perfil ? [
                'temprana_hasta' => $perfil->temprana_hasta,
                'inicial_hasta' => $perfil->inicial_hasta,
                'rangos' => $perfil->rangos(),
            ] : null,
        ];
    }
}
