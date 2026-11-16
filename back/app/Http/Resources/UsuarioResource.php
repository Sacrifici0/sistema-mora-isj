<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UsuarioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'nombre' => $this->name, 'email' => $this->email,
            'estado' => $this->estado, 'debe_cambiar_password' => $this->debe_cambiar_password,
            'ultimo_acceso' => $this->ultimo_acceso?->toISOString(),
            'roles' => $this->roles->map(fn ($rol) => ['id' => $rol->id, 'nombre' => $rol->nombre])->values(),
        ];
    }
}
